<?php

namespace App\Console\Commands\Indexer;

use App\Storage\DocumentStore;
use App\Support\HttpHelper;
use Illuminate\Console\Command;
use Jikan\Request\Magazine\MagazinesRequest;

class CommonIndexer extends Command
{
    /**
     * The name and signature of the console command.
     *`
     *
     * @var string
     */
    protected $signature = 'indexer:common';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Index common endpoint metadata: Magazines (producers: indexer:producers)';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {

        echo "Note: If an entry already exists, it will be updated instead.\n\n";

        /**
         * Magazines
         */
        echo "Indexing Magazines...\n";
        $results = \json_decode(
            app('SerializerV4')->serialize(
                app('JikanParser')
                    ->getMagazines(new MagazinesRequest),
                'json'
            ),
            true
        )['magazines'];

        if (HttpHelper::hasError($results)) {
            echo "FAILED: {$results->original['error']}\n";

            return;
        }

        $itemCount = count($results);
        echo "Parsed {$itemCount} magazines\n";
        foreach ($results as $i => $item) {
            if (($item['mal_id'] ?? null) === null) {
                continue; // magazine without an id (jikan >= v5.0.0-beta.3 returns null)
            }
            $result = app(DocumentStore::class)->query('magazines')
                ->updateOrInsert(
                    [
                        'mal_id' => $item['mal_id'],
                    ],
                    [
                        'mal_id' => $item['mal_id'],
                        'name' => $item['name'],
                        'url' => $item['url'],
                        'count' => $item['count'],
                    ]
                );
            echo "Indexing {$i}/{$itemCount} \r";
        }

        echo str_pad('Indexing complete', 10).PHP_EOL;
    }
}
