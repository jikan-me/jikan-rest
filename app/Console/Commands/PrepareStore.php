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
        if (!in_array(config('database.default'), ['pgsql', 'sqlite'], true)) {
            $this->error('Choose a supported SQL connection.');

            return 1;
        }
        if (config('database.default') === 'sqlite') {
            $path = config('database.connections.sqlite.database');
            if (!file_exists($path) && $path !== ':memory:' && !touch($path)) {
                throw new \RuntimeException('SQLite path is not writable');
            }
        }
        CatalogueSchema::install(DB::connection());
        $this->info('Catalogue ready');

        return 0;
    }
}
