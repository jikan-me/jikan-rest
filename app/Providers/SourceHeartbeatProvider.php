<?php

namespace App\Providers;

use App\Events\SourceHeartbeatEvent;
use App\Storage\DocumentStore;
use Illuminate\Support\ServiceProvider;

/**
 * Source-heartbeat (MAL availability) storage & scoring.
 *
 * Heartbeat events are stored in the MongoDB "failovers" collection with an
 * atomic insertOne per request (previously a non-atomic read-modify-write of a
 * failovers.json file, which raced under Octane multi-worker). The failover
 * lock and the last-downtime marker live in the "failovers_meta" collection
 * (one small doc per key). Reads apply the recency window + size cap through
 * pruneFails(); every accessor goes to storage per call, so there is no
 * in-memory state that could leak between Octane requests.
 */
class SourceHeartbeatProvider extends ServiceProvider
{
    const BAD_HEALTH_STATUSES = [403, 500, 501, 502, 503, 504, 505];

    public static function isFailoverEnabled(): bool
    {
        return app(DocumentStore::class)->find('failovers_meta', '_id', 'lock') !== null;
    }

    public static function getLastDowntime(): int
    {
        $doc = app(DocumentStore::class)->find('failovers_meta', '_id', 'last_downtime');

        return $doc && isset($doc['timestamp']) ? (int) $doc['timestamp'] : 0;
    }

    /**
     * Atomically record a single heartbeat event, then drop events outside the
     * recency window so the collection cannot grow unbounded. The read path
     * applies the same window again via pruneFails().
     */
    public static function recordEvent(int $status, int $health): void
    {
        app(DocumentStore::class)->query('failovers')->insert([
            'timestamp' => time(),
            'status' => $status,
            'health' => $health,
        ]);

        app(DocumentStore::class)->expire('failovers', 'timestamp', time() - config('jikan.source_bad_health_range'));
    }

    /**
     * Read recorded heartbeat events as [timestamp, status, health] arrays
     * (recency window + size cap applied in-memory).
     *
     * @return array[]
     */
    /**
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public static function getRecentEvents(): array
    {
        $cursor = app(DocumentStore::class)->scan('failovers');

        $events = [];
        foreach ($cursor as $doc) {
            $events[] = [
                (int) ($doc['timestamp'] ?? 0),
                (int) ($doc['status'] ?? 0),
                (int) ($doc['health'] ?? SourceHeartbeatEvent::BAD_HEALTH),
            ];
        }

        return self::pruneFails($events);
    }

    public static function setFailoverLock(int $timestamp): void
    {
        app(DocumentStore::class)->upsert('failovers_meta', '_id', ['_id' => 'lock', 'timestamp' => $timestamp]);
    }

    public static function clearFailoverLock(): void
    {
        app(DocumentStore::class)->query('failovers_meta')->where('_id', 'lock')->delete();
    }

    public static function getFailoverLockTimestamp(): int
    {
        $doc = app(DocumentStore::class)->find('failovers_meta', '_id', 'lock');

        return $doc && isset($doc['timestamp']) ? (int) $doc['timestamp'] : 0;
    }

    public static function setLastDowntime(int $timestamp): void
    {
        app(DocumentStore::class)->upsert('failovers_meta', '_id', ['_id' => 'last_downtime', 'timestamp' => $timestamp]);
    }

    public static function clearEvents(): void
    {
        app(DocumentStore::class)->query('failovers')->delete();
    }

    public static function getHeartbeatScore(): float
    {
        $fails = self::getRecentEvents();

        $score = 0;
        $totalFails = count($fails);

        foreach ($fails as $fail) {
            if ((int) $fail[2] === SourceHeartbeatEvent::GOOD_HEALTH) {
                $score++;
            }
        }

        return $score / max($totalFails, 1);
    }

    /**
     * Drop heartbeats outside the recency window and cap the stored sample.
     * Entries may be malformed in storage (null/strings) and are filtered out,
     * so the input type is deliberately loose.
     *
     * @param  array<int, mixed>  $fails  entries as [timestamp, status, health] (may be malformed)
     * @return array<int, array<mixed>>
     */
    public static function pruneFails(array $fails): array
    {
        // remove events older than SOURCE_BAD_HEALTH_RANGE (keeps recent ones)
        $cutoff = time() - config('jikan.source_bad_health_range');

        $fails = array_values(array_filter(
            $fails,
            fn ($fail): bool => is_array($fail) && isset($fail[0]) && (int) $fail[0] >= $cutoff
        ));

        // cap the sample at SOURCE_BAD_HEALTH_MAX_STORE
        if (count($fails) > config('jikan.source_bad_health_max_store')) {
            $fails = array_slice($fails, 0 - config('jikan.source_bad_health_max_store'));
        }

        return $fails;
    }

    public static function getHeartbeatStatus(): string
    {
        $score = self::getHeartbeatScore();

        if ($score > 0.5 && $score < config('jikan.source_good_health_score')) {
            return 'LEARNING';
        }

        if ($score <= 0.5) {
            return 'UNHEALTHY';
        }

        return 'HEALTHY';
    }
}
