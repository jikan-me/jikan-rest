<?php

namespace App\Console\Commands;

use App\Support\IndexLeases;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class IndexWorkers extends Command
{
    protected $signature = 'indexer:workers';

    protected $description = 'List active worker heartbeats without exposing URLs';

    public function handle(): int
    {
        $active = [];
        for ($i = 0; $i < IndexLeases::slots(); $i++) {
            $row = Cache::get("index:heartbeat:$i");
            if ($row) {
                $active[] = ['slot' => $i] + $row;
            }
        }
        $this->line(json_encode(['limit' => IndexLeases::slots(), 'active' => $active], JSON_THROW_ON_ERROR));

        return 0;
    }
}
