<?php

namespace App\Console\Commands;

use App\Console\Commands\Indexer\Checkpoint;
use App\Editorial\EditorialCatalogue;
use App\Editorial\EditorialIndex;
use App\Storage\DocumentStore;
use App\Support\IndexLeases;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class EditorialIndexer extends Command
{
    protected $signature = 'indexer:news {--pages=1} {--id=} {--resume} {--failed} {--search-only}';

    protected $description = 'Populate local news metadata and synchronize configured search';

    protected string $family = 'news';

    public function handle(EditorialCatalogue $catalogue, DocumentStore $store, EditorialIndex $index, IndexLeases $leases): int
    {
        $family = $this->family;
        $file = "indexer/editorial-$family.json";
        $id = $this->option('id');
        $pages = filter_var($this->option('pages'), FILTER_VALIDATE_INT);
        if (!$pages || $pages < 1 || $pages > 1000 || ($id !== null && (!ctype_digit($id) || (int) $id < 1)) || count(array_filter([$id !== null, $this->option('resume'), $this->option('failed'), $this->option('search-only')])) > 1) {
            return 2;
        }
        $guard = new Checkpoint("editorial-$family");
        $jobs = [];
        if ($this->option('resume') || $this->option('failed')) {
            if (!Storage::exists($file)) {
                return 0;
            }
            $jobs = json_decode((string) Storage::get($file), true, flags: JSON_THROW_ON_ERROR);
        } elseif (!$this->option('search-only')) {
            if (Storage::exists($file)) {
                $this->error('Pending work exists. Use --resume.');

                return 1;
            }
            if ($id !== null) {
                $jobs[] = ['detail', (int) $id];
            } else {
                if ($family === 'articles') {
                    $jobs[] = ['pinned', 1];
                }
                foreach (range(1, $pages) as $number) {
                    $jobs[] = ['recent', $number];
                }
            }
        }
        while ($jobs) {
            Checkpoint::write($file, json_encode($jobs, JSON_THROW_ON_ERROR));
            [$kind,$number] = $jobs[0];
            try {
                $feed = $leases->run("editorial/$family/$kind/$number", 120, fn () => $catalogue->refresh($family, $kind, $number, true));
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return 1;
            }
            array_shift($jobs);
            if ($kind === 'recent' && !$feed['more']) {
                break;
            }
            if ($jobs) {
                sleep(2);
            }
        }
        $index->sync($store, $family);
        if (!$this->option('search-only') && Storage::exists($file)) {
            Storage::delete($file);
        }

        return 0;
    }
}
