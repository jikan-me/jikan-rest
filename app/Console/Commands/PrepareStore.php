<?php

namespace App\Console\Commands;

use App\Storage\CatalogueSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PrepareStore extends Command
{
    protected $signature = 'jikan:prepare-store';

    protected $description = 'Provision the configured SQL catalogue';

    public function handle(): int
    {
        if (!in_array(config('database.default'), ['pgsql'], true)) {
            $this->error('Choose a supported SQL connection.');

            return 1;
        }
        CatalogueSchema::install(DB::connection());
        $this->info('Catalogue ready');

        return 0;
    }
}
