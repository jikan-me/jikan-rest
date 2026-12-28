<?php

namespace App\Console\Commands;

use App\Storage\DocumentStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class CatalogueMetrics extends Command
{
    protected $signature = 'metrics:catalogue';

    protected $description = 'Sample catalogue counts outside request processing';

    public function handle(DocumentStore $store): int
    {
        $counts = [];
        foreach (array_keys(ReconcileSearch::MODELS) as $family) {
            $counts[$family] = $store->count($family);
        }
        Cache::store(config('jikan.metrics_store'))->put('jikan.metrics.catalogue', ['timestamp' => time(), 'counts' => $counts], 3600);

        return 0;
    }
}
