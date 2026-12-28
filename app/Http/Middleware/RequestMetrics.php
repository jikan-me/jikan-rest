<?php

namespace App\Http\Middleware;

use App\Operations\Readiness;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RequestMetrics
{
    private const TOOLS = ['get_anime', 'search_anime', 'search_manga', 'search_characters', 'compare_anime', 'get_seasonal_anime', 'get_anime_relations'];

    private const KEY = 'jikan.metrics.v1';

    public function handle(Request $request, Closure $next): Response
    {
        if ((!config('jikan.metrics_token') && !config('jikan.request_json')) || !$request->is('v4/*', 'mcp')) {
            return $next($request);
        }
        $start = hrtime(true);
        $response = $next($request);
        try {
            $elapsed = (int) ((hrtime(true) - $start) / 1000);
            $body = (string) $response->getContent();
            $name = $request->route()?->getName() ?? 'other';
            if (str_starts_with($name, 'generated::')) {
                $name = $request->route()?->uri() ?? 'other';
            }
            $error = $response->getStatusCode() >= 400;
            if ($request->is('mcp')) {
                $name = 'mcp.other';
                if ($response->isSuccessful() && $request->json('method') === 'tools/call') {
                    $tool = $request->json('params.name');
                    $name = 'mcp.'.(in_array($tool, self::TOOLS, true) ? $tool : 'unknown');
                    $rpc = json_decode($body, true);
                    $error = isset($rpc['error']) || !empty($rpc['result']['isError']);
                }
            }
            $cache = $response->headers->has('X-Jikan-Cached') ? 'stale' : $request->attributes->get('jikan_cache');
            $sample = ['calls' => 1, 'errors' => (int) $error, 'bytes' => strlen($body), 'latency_us' => $elapsed,
                'hits' => (int) ($cache === 'hit'), 'misses' => (int) ($cache === 'miss'), 'stale' => (int) ($cache === 'stale')];
            if (config('jikan.request_json')) {
                $requestId = (string) Str::uuid();
                $response->headers->set('X-Request-ID', $requestId);
                try {
                    Log::info('http.request', [
                        'request_id' => $requestId, 'route' => $name, 'status' => $response->getStatusCode(),
                        'duration_us' => $elapsed, 'cache' => $cache, 'providers' => Readiness::providers(),
                    ]);
                } catch (Throwable) {
                    // A broken log sink should not suppress metrics.
                }
            }
            if (!config('jikan.metrics_token')) {
                return $response;
            }
            $store = Cache::store(config('jikan.metrics_store'));
            $locks = $store->getStore();
            if (!$locks instanceof LockProvider) {
                return $response;
            }
            $locks->lock(self::KEY.'.lock', 5)->get(function () use ($name, $sample, $store): void {
                $rows = $store->get(self::KEY, []);
                foreach ($sample as $key => $value) {
                    $rows[$name][$key] = ($rows[$name][$key] ?? 0) + $value;
                }
                $store->forever(self::KEY, $rows);
            });
            if (config('jikan.metrics_stderr')) {
                file_put_contents('php://stderr', json_encode(['endpoint' => $name] + $sample)."\n");
            }
        } catch (Throwable) {
            // A failed metrics backend must never change an API result.
        }

        return $response;
    }

    public function __invoke(Request $request): Response
    {
        $token = config('jikan.metrics_token');
        abort_unless(is_string($token) && $token !== '', 404);
        if (!hash_equals($token, (string) $request->bearerToken())) {
            return response('', 401, ['WWW-Authenticate' => 'Bearer realm="metrics"']);
        }
        $store = Cache::store(config('jikan.metrics_store'));

        if ($request->query('format') === 'prometheus' || $request->prefers(['application/json', 'text/plain']) === 'text/plain') {
            $rows = $store->get(self::KEY, []);
            $lines = [];
            foreach (['calls' => 'requests', 'errors' => 'errors', 'bytes' => 'response_bytes', 'latency_us' => 'duration_seconds', 'hits' => 'cache_hits', 'misses' => 'cache_misses', 'stale' => 'cache_stale'] as $key => $metric) {
                $series = "jikan_{$metric}_total";
                $lines[] = "# TYPE $series counter";
                foreach ($rows as $name => $row) {
                    $value = $row[$key] ?? 0;
                    if ($key === 'latency_us') {
                        $value /= 1000000;
                    }
                    $lines[] = $series.'{route="'.self::label($name).'"} '.$value;
                }
            }
            $lines[] = '# TYPE jikan_search_document_gap gauge';
            foreach ($store->get('jikan.metrics.search')['document_gap'] ?? [] as $model => $gap) {
                if (is_numeric($gap)) {
                    $lines[] = 'jikan_search_document_gap{model="'.self::label($model).'"} '.$gap;
                }
            }

            return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8', 'Cache-Control' => 'private, no-store']);
        }

        return response()->json(['endpoints' => $store->get(self::KEY, []), 'search' => $store->get('jikan.metrics.search')], 200, ['Cache-Control' => 'private, no-store']);
    }

    private static function label(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', "\n" => '\\n', '"' => '\\"']);
    }
}
