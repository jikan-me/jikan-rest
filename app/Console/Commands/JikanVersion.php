<?php

namespace App\Console\Commands;

use App\Operations\Readiness;
use Illuminate\Console\Command;

final class JikanVersion extends Command
{
    protected $signature = 'jikan:version';

    protected $description = 'Report installed versions and providers';

    public function handle(): int
    {
        $this->line(json_encode(['app' => config('app.version'), 'php' => PHP_VERSION, 'parser' => JIKAN_PARSER_VERSION, 'channel' => config('jikan.update_channel'), 'providers' => Readiness::providers()], JSON_THROW_ON_ERROR));

        return 0;
    }
}
