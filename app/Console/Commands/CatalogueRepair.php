<?php

namespace App\Console\Commands;

use App\Storage\DocumentStore;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class CatalogueRepair extends Command
{
    protected $signature = 'catalogue:repair {manifest} {--apply} {--resume} {--limit=25} {--delay=3}';

    protected $description = 'Compare a trusted ID manifest to the catalogue and retry confirmed gaps';

    private const FAMILIES = ['anime', 'manga', 'characters', 'people', 'producers', 'clubs', 'magazines'];

    public function handle(DocumentStore $store): int
    {
        $raw = file_get_contents($this->argument('manifest'));
        if ($raw === false) {
            return 2;
        }
        $expected = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($expected) || !$expected || array_diff(array_keys($expected), self::FAMILIES)) {
            return 2;
        }
        $known = [];
        $duplicates = [];
        $orphans = [];
        $missing = [];
        $invalid = 0;
        $links = [];
        foreach ($expected as $family => $ids) {
            if (!is_array($ids) || !array_is_list($ids)) {
                return 2;
            }
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) {
                    return 2;
                }
            }
            $wanted = array_fill_keys($ids, true);
            $seen = [];
            foreach ($store->scan($family) as $row) {
                $id = $row['mal_id'] ?? null;
                if (!is_int($id) || $id < 1) {
                    $invalid++;

                    continue;
                }
                $key = "$family/$id";
                if (isset($seen[$id])) {
                    $duplicates[$key] = true;
                }
                if (!isset($wanted[$id])) {
                    $orphans[$key] = true;
                }
                $seen[$id] = true;
                foreach ($row['relations'] ?? [] as $group) {
                    foreach ($group['entry'] ?? [] as $entry) {
                        $target = $entry['type'] ?? null;
                        $ref = $entry['mal_id'] ?? null;
                        if (!is_string($target) || !is_int($ref) || $ref < 1) {
                            $invalid++;

                            continue;
                        }
                        if (isset($expected[$target])) {
                            $links["$target/$ref"] = $key;
                        }
                    }
                }
            }
            foreach (array_diff_key($wanted, $seen) as $id => $_) {
                $missing[] = "$family/$id";
            }
            $known[$family] = $seen;
        }
        $broken = [];
        foreach ($links as $target => $source) {
            [$family,$id] = explode('/', $target);
            if (!isset($known[$family][$id])) {
                $broken[$target] = $source;
            }
        }
        $report = ['invalid' => $invalid];
        foreach (['duplicates' => array_keys($duplicates), 'orphans' => array_keys($orphans), 'missing' => $missing, 'broken' => array_keys($broken)] as $kind => $items) {
            $report[$kind] = count($items);
            $report[$kind.'_sample'] = array_slice($items, 0, 10);
        }
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));
        if (!$this->option('apply')) {
            return $missing || $duplicates || $orphans || $invalid || $broken ? 1 : 0;
        }
        $limit = (int) $this->option('limit');
        if ($limit < 1 || $limit > 1000) {
            return 2;
        }
        $name = 'repair/'.hash('sha256', config('database.default').$raw).'.json';
        $lock = Cache::lock('catalogue:repair', 86400);
        if (!$lock->get()) {
            return 2;
        }
        try {
            $disk = Storage::disk('local');
            $pending = $missing;
            if ($this->option('resume') && $disk->exists($name)) {
                $prior = json_decode((string) $disk->get($name), true, 512, JSON_THROW_ON_ERROR);
                $pending = array_values(array_unique(array_merge(array_intersect($prior, $missing), $missing)));
            }
            foreach (array_slice($pending, 0, $limit) as $i => $path) {
                if ($i) {
                    sleep(max(1, min(30, (int) $this->option('delay'))));
                }
                [$family,$id] = explode('/', $path);
                $ok = $store->find($family, 'mal_id', (int) $id) !== null;
                $stop = false;
                if (!$ok && $family !== 'magazines') {
                    try {
                        $response = Http::withoutRedirecting()->timeout(25)->get(rtrim(config('app.url'), '/').'/v4/'.$path);
                        $ok = $response->successful() && $store->find($family, 'mal_id', (int) $id) !== null;
                        $stop = $response->status() === 429;
                    } catch (ConnectionException) {
                        $stop = true;
                    }
                }
                array_shift($pending);
                if (!$ok) {
                    $pending[] = $path;
                }
                if (!$disk->put($name, json_encode($pending, JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Cannot checkpoint repairs');
                }
                if ($stop) {
                    break;
                }
            }
            $this->info('Pending: '.count($pending));

            return $pending || $duplicates || $orphans || $invalid || $broken ? 1 : 0;
        } finally {
            $lock->release();
        }
    }
}
