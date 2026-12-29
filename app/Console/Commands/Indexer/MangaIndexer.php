<?php

namespace App\Console\Commands\Indexer;

use App\Exceptions\Console\FileNotFoundException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Class MangaIndexer
 */
class MangaIndexer extends Command
{
    /**
     * The name and signature of the console command.
     *`
     *
     * @var string
     */
    protected $signature = 'indexer:manga
                            {--failed : Run only entries that failed to index last time}
                            {--resume : Resume from the last position}
                            {--reverse : Start from the end of the array}
                            {--index=0 : Start from a specific index}
                            {--delay=3 : Set a delay between requests}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Index all manga';

    /**
     * @var array<int, int>
     */
    private array $ids;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->ids = [];
    }

    /**
     * Execute the console command.
     *
     * @return void
     *
     * @throws FileNotFoundException
     */
    public function handle()
    {
        $guard = new Checkpoint('items-manga');

        $failed = $this->option('failed');
        $resume = $this->option('resume');
        $reverse = $this->option('reverse');
        $delay = $this->option('delay') ?? 3;
        $index = $this->option('index') ?? 0;

        $index = (int) $index;
        $delay = (int) $delay;

        $this->info("Info: MangaIndexer uses purarue/mal-id-cache fetch available MAL IDs and updates/indexes them\n\n");

        if ($failed && Storage::exists('indexer/indexer_manga.failed')) {
            $this->ids = $this->loadFailedMalIds();
        }

        if (!$failed) {
            $this->ids = $this->fetchMalIds();
        }

        // start from the end
        if ($reverse) {
            $this->ids = array_reverse($this->ids);
        }

        // Resume
        if ($resume && Storage::exists('indexer/indexer_manga.save')) {
            $index = (int) Storage::get('indexer/indexer_manga.save');

            $this->info("Resuming from index: {$index}");
        }

        // check if index even exists
        if ($index > 0 && !isset($this->ids[$index])) {
            $index = 0;
            $this->warn('Invalid index; set back to 0');
        }

        // initialize and index
        Checkpoint::write('indexer/indexer_manga.save', '0');

        echo "Loading MAL IDs\n";
        $count = count($this->ids);
        $failedIds = [];
        $success = [];

        echo "{$count} entries available\n";
        for ($i = $index; $i <= ($count - 1); $i++) {
            $id = $this->ids[$i];

            $url = config('app.url')."/v4/manga/{$id}";

            echo 'Indexing/Updating '.($i + 1)."/{$count} {$url} [MAL ID: {$id}] \n";

            try {
                $response = IndexSource::read($url);

                if (isset($response['error']) && $response['status'] != 404) {
                    echo "[SKIPPED] Failed to fetch {$url} - {$response['error']}\n";
                    $failedIds[] = $id;
                    Checkpoint::write('indexer/indexer_manga.failed', json_encode($failedIds, JSON_THROW_ON_ERROR));
                }

                sleep($delay);
            } catch (\Exception $e) {
                echo "[SKIPPED] Failed to fetch {$url}\n";
                $failedIds[] = $id;
                Checkpoint::write('indexer/indexer_manga.failed', json_encode($failedIds, JSON_THROW_ON_ERROR));
            }

            $success[] = $id;
            Checkpoint::write('indexer/indexer_manga.save', (string) $i);
        }

        Storage::delete('indexer/indexer_manga.save');

        echo "---------\nIndexing complete\n";
        echo count($success)." entries indexed or updated\n";
        echo count($failedIds)." entries failed to index or update. Re-run with --failed to requeue failed entries only\n";
    }

    /**
     * @url https://github.com/purarue/mal-id-cache
     */
    /**
     * @return array<int, int>
     */
    private function fetchMalIds(): array
    {
        $this->info("Fetching MAL ID Cache https://raw.githubusercontent.com/purarue/mal-id-cache/master/cache/manga_cache.json...\n");

        $ids = IndexSource::read('https://raw.githubusercontent.com/purarue/mal-id-cache/master/cache/manga_cache.json');

        $ids = array_merge($ids['sfw'], $ids['nsfw']);
        sort($ids, SORT_NUMERIC);
        Checkpoint::write('indexer/manga_mal_id.json', json_encode($ids, JSON_THROW_ON_ERROR));

        return json_decode(Storage::get('indexer/manga_mal_id.json'));
    }

    /**
     * @throws FileNotFoundException
     */
    /**
     * @return array<int, int>
     */
    private function loadFailedMalIds(): array
    {
        if (!Storage::exists('indexer/indexer_manga.failed')) {
            throw new FileNotFoundException('"indexer/indexer_manga.failed" does not exist');
        }

        return json_decode(Storage::get('indexer/indexer_manga.failed'));
    }
}
