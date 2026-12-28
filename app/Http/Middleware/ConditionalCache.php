<?php

namespace App\Http\Middleware;

use App\Support\HttpHelper;
use App\Support\JikanConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds weak ETags and per-endpoint Cache-Control to successful GET responses,
 * and answers If-None-Match with a 304 when the representation is unchanged.
 */
final class ConditionalCache
{
    public function __construct(private readonly JikanConfig $jikanConfig) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (!in_array($request->method(), ['GET', 'HEAD'], true) || !$response->isOk() || $response->headers->hasCacheControlDirective('no-store')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return $response;
        }

        $etag = 'W/"'.hash('sha256', $content).'"';
        $response->headers->set('ETag', $etag);

        $response->setVary('Accept-Encoding', false);
        $ttl = $this->jikanConfig->cacheTtlForEndpoint(HttpHelper::getRouteName($request));
        if ($request->headers->has('Authorization') || $request->headers->has('Cookie') || $response->headers->has('Set-Cookie') || $response->headers->has('X-Jikan-Cached')) {
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }
        if ($ttl !== null && $ttl > 0) {
            $policy = 'public, max-age='.$ttl;
            $shared = min($ttl, max(0, (int) config('jikan.cdn_ttl')));
            if ($shared > 0) {
                $policy .= ', s-maxage='.$shared;
            }
            if ($response->headers->hasCacheControlDirective('no-transform')) {
                $policy .= ', no-transform';
            }
            $response->headers->set('Cache-Control', $policy);
        }

        $ifNoneMatch = $request->headers->get('If-None-Match');
        $date = $request->headers->get('If-Modified-Since');
        $modified = $response->getLastModified();
        $since = $date ? \DateTimeImmutable::createFromFormat(DATE_RFC7231, $date, new \DateTimeZone('UTC')) : false;
        $unchanged = $since && $since->format(DATE_RFC7231) === $date && $modified && $modified->getTimestamp() > 0 && $modified <= $since;
        if ($ifNoneMatch !== null ? $this->matches($ifNoneMatch, $etag) : $unchanged) {
            $response->setNotModified();
        }

        return $response;
    }

    private function matches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            if (trim($candidate) === '*') {
                return true;
            }

            if ($this->normalize($candidate) === $this->normalize($etag)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $etag): string
    {
        return trim(preg_replace('/^W\//', '', trim($etag)), '"');
    }
}
