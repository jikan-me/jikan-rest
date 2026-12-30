<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** Bound retries to one deadline, independently of the public request path. */
final class IndexerHttp
{
    public function __construct(private readonly SourceCircuitBreaker $health) {}

    public function get(string $url, int $seconds): Response
    {
        return app(IndexLeases::class)->run($url, $seconds, fn (\Closure $pulse) => $this->send($url, $seconds, $pulse));
    }

    /** @param \Closure():bool $prepare */
    public function refresh(string $url, \Closure $prepare): ?Response
    {
        return app(IndexLeases::class)->run($url, 30, fn (\Closure $pulse) => $prepare() ? $this->send($url, 30, $pulse) : null);
    }

    /** @param \Closure():void $pulse */
    private function send(string $url, int $seconds, \Closure $pulse): Response
    {
        $origin = 'indexer:'.hash('sha256', (string) parse_url($url, PHP_URL_HOST).':'.parse_url($url, PHP_URL_PORT));
        $budget = min(3, max(0, (int) config('jikan.index_retries')));
        $end = hrtime(true) + max(1, $seconds) * 1000000000;
        for ($attempt = 0; ; $attempt++) {
            if ($this->health->isOpen($origin) || Cache::has($origin.':pause')) {
                throw new ConnectionException('Index source cooling down');
            }
            $failures = $this->health->failureCount($origin);
            if ($failures > 0) {
                $delay = min(4000, 250 * (2 ** min(4, $failures - 1))) + random_int(0, 100);
                if (hrtime(true) + $delay * 1000000 >= $end) {
                    throw new ConnectionException('Retry budget exhausted');
                }
                Sleep::for($delay)->milliseconds();
            }
            $remaining = ($end - hrtime(true)) / 1e9;
            if ($remaining <= 0) {
                throw new ConnectionException('Request deadline exceeded');
            }
            try {
                $response = Http::withoutRedirecting()->withOptions(['progress' => $pulse])->connectTimeout(min(5, $remaining))->timeout($remaining)->get($url);
            } catch (ConnectionException $e) {
                $this->health->recordFailure($origin);
                if ($attempt >= $budget) {
                    throw $e;
                }

                continue;
            }
            if (!in_array($response->status(), [408, 429, 500, 502, 503, 504], true)) {
                $this->health->recordSuccess($origin);

                return $response;
            }
            $this->health->recordFailure($origin);
            $after = $response->header('Retry-After');
            if ($response->status() === 429 || $after !== '') {
                $wait = ctype_digit($after) ? (int) $after : ((strtotime($after) ?: time() + 60) - time());
                Cache::put($origin.':pause', true, max(1, $wait));

                return $response;
            }
            if ($attempt >= $budget || $this->health->isOpen($origin)) {
                return $response;
            }
        }
    }
}
