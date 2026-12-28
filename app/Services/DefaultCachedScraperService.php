<?php

namespace App\Services;

use App\Contracts\CachedScraperService;
use App\Contracts\Repository;
use App\JikanApiModel;
use App\Support\CachedData;
use App\Support\HttpHelper;
use App\Support\SourceCircuitBreaker;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Jikan\Exception\BadResponseException as JikanBadResponseException;
use Jikan\MyAnimeList\MalClient;
use JMS\Serializer\SerializerInterface;
use MongoDB\BSON\UTCDateTime;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A service which scrapes data from MAL if cache is expired or empty
 */
final class DefaultCachedScraperService implements CachedScraperService
{
    public function __construct(
        private readonly Repository $repository,
        private readonly MalClient $jikan,
        private readonly SerializerInterface $serializer,
    ) {}

    /**
     * Finds cached scraper results by cacheKey, if not found scrapes them from MAL via the provided callback.
     */
    public function findList(string $cacheKey, \Closure $getMalDataCallback, ?int $page = null): CachedData
    {
        $results = $this->get($cacheKey);

        if ($this->breaker()->isOpen()) {
            if ($results->isEmpty()) {
                abort(503, 'MyAnimeList is temporarily unavailable.');
            }

            return $results->asFallback($this->breaker()->retryAfter());
        }

        if ($this->needsRefresh($results)) {
            $page = $page ?? 1;

            try {
                // most of the time callback uses a call to the jikan lib, which scrapes some info from MAL
                $data = $getMalDataCallback($this->jikan, $page);
            } catch (JikanBadResponseException $e) {
                if (in_array($e->getCode(), [429, 500, 502, 503, 504], true)) {
                    $this->breaker()->recordFailure();
                }
                if ($this->canServeStale($e, $results, $cacheKey)) {
                    return $results->asFallback($this->breaker()->retryAfter());
                }
                throw $e;
            }

            $this->breaker()->recordSuccess();
            $scraperResponse = $this->serializeScraperResult(Collection::unwrap($data));
            $results = $this->updateCacheByKey($cacheKey, $results, $scraperResponse);
        }

        return $results;
    }

    /**
     * Finds cached scraper results by id in the database, if not found scrapes them from MAL.
     *
     * @throws NotFoundHttpException
     */
    public function find(int $id, string $cacheKey): CachedData
    {
        // Negative cache: a recently-scraped "not found" id is served fast
        // (404) instead of paying another synchronous MAL scrape — boundaries
        // the huge-id / non-existent-id request vector.
        // The cached value records which 404 shape the first miss produced, so a
        // replay is byte-identical to the original response.
        $miss = Cache::get($this->missKey($id));
        if ($miss === self::MISS_UPSTREAM_404) {
            throw new JikanBadResponseException('Resource does not exist (cached miss)', 404);
        }
        if ($miss !== null) {
            throw new NotFoundHttpException;
        }

        $results = null;
        try {
            $dbResults = $this->repository->getAllByMalId($id);
            $results = $this->dbResultSetToCachedData($dbResults);

            if ($this->breaker()->isOpen()) {
                if ($results->isEmpty()) {
                    abort(503, 'MyAnimeList is temporarily unavailable.');
                }

                return $results->asFallback($this->breaker()->retryAfter());
            }

            $forced = Cache::has($this->missKey($id).':dirty');
            $modified = $results->lastModified();
            $expiry = $results->expiry();
            $window = max(0, (int) config('jikan.entity_swr'));
            if ($window && $modified !== null && ($results['airing'] ?? $results['publishing'] ?? false)) {
                $expiry = $modified + intdiv($expiry - $modified, 2);
            }
            $now = Carbon::now()->unix();
            if ($this->needsRefresh($results) || $forced || $now > $expiry) {
                if (!$forced && $modified !== null && $now <= $expiry + $window && $window > 0) {
                    $lock = Cache::lock($this->missKey($id).':refresh', max(60, 3 * (int) config('jikan.source_timeout')));
                    if ($lock->get()) {
                        \Illuminate\Support\defer(function () use ($id, $cacheKey, $results, $lock) {
                            try {
                                if (!$this->breaker()->isOpen()) {
                                    $this->refreshEntity($id, $cacheKey, $results);
                                }
                            } catch (JikanBadResponseException $e) {
                                if (in_array($e->getCode(), [429, 500, 502, 503, 504], true)) {
                                    $this->breaker()->recordFailure();
                                }
                                report($e);
                            } finally {
                                $lock->release();
                            }
                        });
                    }

                    return $results->asFallback();
                }
                $results = $this->refreshEntity($id, $cacheKey, $results);
                if ($forced) {
                    Cache::forget($this->missKey($id).':dirty');
                }
            }

            $this->raiseNotFoundIfEmpty($results);

            return $results;
        } catch (NotFoundHttpException $e) {
            $this->rememberMiss($id, self::MISS_NOT_FOUND);
            throw $e;
        } catch (JikanBadResponseException $e) {
            // MAL answering 404 surfaces from the parser as a Jikan
            // BadResponseException (not NotFoundHttpException) — the common
            // case for non-existent ids, so it must be negative-cached too.
            if ($e->getCode() === 404) {
                $this->rememberMiss($id, self::MISS_UPSTREAM_404);
            }
            if (in_array($e->getCode(), [429, 500, 502, 503, 504], true)) {
                $this->breaker()->recordFailure();
            }
            if ($this->canServeStale($e, $results, $cacheKey)) {
                return $results->asFallback($this->breaker()->retryAfter());
            }
            throw $e;
        }
    }

    public function invalidateEntity(int $id): void
    {
        Cache::forget($this->missKey($id));
        Cache::put($this->missKey($id).':dirty', true, 86400);
    }

    private function refreshEntity(int $id, string $cacheKey, CachedData $results): CachedData
    {
        $response = $this->repository->scrape($id);
        $this->raiseNotFoundIfErrors($response);
        $this->breaker()->recordSuccess();

        return $this->updateCacheById($id, $cacheKey, $results, $response);
    }

    private const MISS_NOT_FOUND = 1;

    private const MISS_UPSTREAM_404 = 2;

    /**
     * MAL answers 405 to some scrapes of pages it still serves in a browser; an expired copy beats an error then.
     */
    private function canServeStale(JikanBadResponseException $e, ?CachedData $results, string $cacheKey): bool
    {
        if (!in_array($e->getCode(), [405, 429, 500, 502, 503, 504], true) || $results === null || $results->isEmpty() || !$results->isExpired()) {
            return false;
        }

        Log::warning('Upstream returned 405, serving stale data', ['cache_key' => $cacheKey]);

        return true;
    }

    private function breaker(): SourceCircuitBreaker
    {
        return app(SourceCircuitBreaker::class);
    }

    private function missKey(int $id): string
    {
        return 'scrape:miss:'.$this->repository->tableName().':'.$id;
    }

    private function rememberMiss(int $id, int $kind): void
    {
        Cache::put($this->missKey($id), $kind, (int) config('jikan.scrape_miss_ttl', 60));
    }

    public function findByKey(string $key, mixed $val, string $cacheKey): CachedData
    {
        $dbResults = $this->repository->where($key, $val)->get();
        $results = $this->dbResultSetToCachedData($dbResults);

        if ($this->breaker()->isOpen()) {
            if ($results->isEmpty()) {
                abort(503, 'MyAnimeList is temporarily unavailable.');
            }

            return $results->asFallback($this->breaker()->retryAfter());
        }

        if ($this->needsRefresh($results)) {
            try {
                $scraperResponse = $this->repository->scrape($val);
            } catch (JikanBadResponseException $e) {
                if (in_array($e->getCode(), [429, 500, 502, 503, 504], true)) {
                    $this->breaker()->recordFailure();
                }
                if ($this->canServeStale($e, $results, $cacheKey)) {
                    return $results->asFallback($this->breaker()->retryAfter());
                }
                throw $e;
            }

            $this->breaker()->recordSuccess();
            $this->raiseNotFoundIfErrors($scraperResponse);

            $response = $this->prepareScraperResponse($cacheKey, $results->isEmpty(), $scraperResponse);
            $response[$key] = $val;

            if ($results->isEmpty()) {
                $this->repository->insert($response);
            } elseif ($results->isExpired()) {
                $this->repository->where($key, $val)->update($response);
            }

            $dbResults = $this->repository->where($key, $val)->get();
            $results = $this->dbResultSetToCachedData($dbResults);
        }

        $this->raiseNotFoundIfEmpty($results);

        return $results;
    }

    public function get(string $cacheKey): CachedData
    {
        $dbResults = $this->getByCacheKey($cacheKey);

        return $this->dbResultSetToCachedData($dbResults);
    }

    /**
     * @param  Collection<int, mixed>  $dbResults
     */
    private function dbResultSetToCachedData(Collection $dbResults): CachedData
    {
        if (!$dbResults->isEmpty()) {
            $item = $dbResults->first();

            return $this->dbRecordToCachedData($item);
        } else {
            $item = collect();
        }

        return CachedData::from($item);
    }

    private function dbRecordToCachedData(mixed $item): CachedData
    {
        if ($item instanceof JikanApiModel) {
            return CachedData::fromModel($item);
        }

        if (is_object($item)) {
            return CachedData::fromArray((array) $item);
        }

        return CachedData::fromArray($item);
    }

    private function raiseNotFoundIfEmpty(CachedData $results): void
    {
        if ($results->isEmpty()) {
            abort(404, 'Resource not found.');
        }
    }

    private function raiseNotFoundIfErrors(mixed $response): void
    {
        if (HttpHelper::hasError($response)) {
            abort(404, 'Resource not found.');
        }
    }

    /**
     * @param  array<string, mixed>  $scraperResponse
     */
    private function updateCacheById(int $id, string $cacheKey, CachedData $results, array $scraperResponse): CachedData
    {
        $response = $this->prepareScraperResponse($cacheKey, $results->isEmpty(), $scraperResponse);

        if ($results->isEmpty()) {
            $this->repository->insert($response);
        } else {
            $this->repository->queryByMalId($id)->update($response);
        }

        $dbResult = $this->repository->getByMalId($id);
        if ($dbResult === null) {
            return CachedData::from(collect());
        }

        return $this->dbRecordToCachedData($dbResult);
    }

    /**
     * @param  array<string, mixed>  $scraperResponse
     */
    private function updateCacheByKey(string $cacheKey, CachedData $results, array $scraperResponse): CachedData
    {
        $response = $this->prepareScraperResponse($cacheKey, $results->isEmpty(), $scraperResponse);

        // insert cache if resource doesn't exist
        if ($results->isEmpty()) {
            $this->repository->insert($response);
        } elseif ($results->isExpired()) {
            $this->getQueryableByCacheKey($cacheKey)->update($response);
        }

        return $this->get($cacheKey);
    }

    /**
     * @param  array<string, mixed>  $scraperResponse
     * @return array<string, mixed>
     */
    private function prepareScraperResponse(string $cacheKey, bool $resultsEmpty, array $scraperResponse): array
    {
        $timestamp = config('database.default') === 'mongodb' ? new UTCDateTime(Carbon::now()->getTimestampMs()) : Carbon::now()->utc()->toISOString();
        $meta = [];
        if ($resultsEmpty) {
            $meta = [
                // Using Carbon here for testability
                'createdAt' => $timestamp,
                'request_hash' => $cacheKey,
            ];
        }

        // Update `modifiedAt` meta
        // Using Carbon here for testability
        $meta['modifiedAt'] = $timestamp;

        // join meta data with response
        return $meta + $scraperResponse;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function getByCacheKey(string $cacheKey): Collection
    {
        return $this->getQueryableByCacheKey($cacheKey)->get();
    }

    private function getQueryableByCacheKey(string $cacheKey): Builder
    {
        return $this->repository->where('request_hash', $cacheKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeScraperResult(mixed $data): array
    {
        return $this->serializer->toArray($data);
    }

    private function needsRefresh(CachedData $results): bool
    {
        $miss = $results->isEmpty() || $results->isExpired();
        if (config('jikan.metrics_token') && app()->bound('request')) {
            request()->attributes->set('jikan_cache', $miss ? 'miss' : 'hit');
        }

        return $miss;
    }
}
