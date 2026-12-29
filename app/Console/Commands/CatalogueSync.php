<?php

namespace App\Console\Commands;

use App\Console\Commands\Indexer\RetryLedger;
use App\Storage\DocumentStore;
use App\Support\CachedData;
use App\Support\IndexerHttp;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

final class CatalogueSync extends Command
{
    protected $signature = 'catalogue:sync {manifest} {--family=} {--age=86400} {--limit=25} {--apply}';

    protected $description = 'Report coverage and refresh failed, missing and oldest entries first';

    private const FAMILIES = ['anime', 'manga', 'characters', 'people', 'clubs', 'producers'];

    public function handle(DocumentStore $store, IndexerHttp $http): int
    {
        $age = (int) $this->option('age');
        $limit = (int) $this->option('limit');
        $raw = file_get_contents($this->argument('manifest'));
        if (!$raw || $age < 1 || $limit < 1 || $limit > 1000) {
            return 2;
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        unset($raw);
        if (!is_array($data) || !$data || array_diff(array_keys($data), self::FAMILIES)) {
            return 2;
        }
        $selected = $this->option('family');
        if ($selected !== null) {
            if (!isset($data[$selected])) {
                return 2;
            }
            $data = [$selected => $data[$selected]];
        }
        $cutoff = now()->getTimestamp() - $age;
        $queue = new \SplMaxHeap;
        $report = [];
        foreach ($data as $family => $ids) {
            if (!is_array($ids) || !array_is_list($ids) || !$ids) {
                return 2;
            }
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) {
                    return 2;
                }
            }
            $times = array_fill_keys($ids, null);
            foreach ($store->scan($family, freshnessOnly: true) as $row) {
                $id = $row['mal_id'] ?? null;
                if (is_int($id) && array_key_exists($id, $times)) {
                    $times[$id] = self::stamp($row);
                }
            }
            $failed = array_fill_keys((new RetryLedger($family === 'characters' ? 'character' : $family, 0, 1, true))->ids(), true);
            $missing = $stale = $retry = 0;
            foreach ($times as $id => $time) {
                if ($time === null) {
                    $missing++;
                } elseif ($time < $cutoff) {
                    $stale++;
                } else {
                    continue;
                }
                $pending = isset($failed[$id]) || Cache::has("sync:failed:$family:$id");
                if ($pending) {
                    $retry++;
                }
                if ($this->option('apply') && !Cache::has("sync:defer:$family:$id")) {
                    $queue->insert([$pending ? 0 : ($time === null ? 1 : 2), $time ?? 0, $family, $id]);
                    if ($queue->count() > $limit) {
                        $queue->extract();
                    }
                }
            }
            $total = count($times);
            unset($times, $failed, $data[$family]);
            $report[$family] = ['expected' => $total, 'missing' => $missing, 'stale' => $stale, 'retry' => $retry,
                'coverage_pct' => round(100 * ($total - $missing) / $total, 2), 'fresh_pct' => round(100 * ($total - $missing - $stale) / $total, 2)];
        }

        $this->line(json_encode($report, JSON_THROW_ON_ERROR));
        if (!$this->option('apply')) {
            return 0;
        }
        $attempted = $errors = 0;
        foreach (array_reverse(iterator_to_array($queue, false)) as [,, $family,$id]) {
            if ($attempted >= $limit) {
                break;
            }
            if (Cache::has("sync:defer:$family:$id")) {
                continue;
            }
            if ($attempted) {
                sleep(1);
            }
            $attempted++;
            $ok = false;
            $pause = false;
            try {
                $response = $http->refresh(rtrim(config('app.url'), '/')."/v4/$family/$id", static function () use ($store, $family, $id, $cutoff): bool {
                    if (self::stamp($store->find($family, 'mal_id', $id) ?? []) >= $cutoff) {
                        return false;
                    }
                    $miss = "scrape:miss:$family:$id";
                    Cache::forget($miss);
                    Cache::put($miss.':dirty', true, 90);

                    return true;
                });
                if ($response === null) {
                    $attempted--;

                    continue;
                }
                $pause = $response->status() === 429;
                $ok = $response->ok() && (int) $response->json('data.mal_id') === $id && self::stamp($store->find($family, 'mal_id', $id) ?? []) >= $cutoff;
            } catch (ConnectionException) {
                $pause = true;
            }
            if ($ok) {
                Cache::forget("sync:failed:$family:$id");
            } else {
                $errors++;
                Cache::put("sync:failed:$family:$id", true, 86400);
                Cache::put("sync:defer:$family:$id", true, 300);
            }
            if ($pause) {
                break;
            }
        }
        $this->info("Attempted $attempted, failed $errors");

        return $errors ? 1 : 0;
    }

    /** @param array<string,mixed> $row */
    private static function stamp(array $row): int
    {
        try {
            return CachedData::fromArray($row)->lastModified() ?? 0;
        } catch (\Exception) {
            return 0;
        }
    }
}
