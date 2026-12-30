<?php

namespace App\Console\Commands;

use App\Operations\Readiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Meilisearch\Client;
use Throwable;

final class JikanDoctor extends Command
{
    protected $signature = 'jikan:doctor {--json} {--config-only : Skip network and storage checks}';

    protected $description = 'Inspect required settings and active services without printing credentials';

    public function handle(): int
    {
        $invalid = Readiness::invalid();
        $failed = [];
        $pending = null;
        if (!$invalid && !$this->option('config-only')) {
            try {
                $pending = Readiness::pending();
            } catch (Throwable) {
                $failed[] = config('database.default');
            }
            try {
                Cache::get('jikan.doctor.probe');
            } catch (Throwable) {
                $failed[] = 'cache';
            }
            try {
                Queue::size();
            } catch (Throwable) {
                $failed[] = 'queue';
            }
            if (config('scout.driver') === 'meilisearch') {
                try {
                    if (!app(Client::class)->isHealthy()) {
                        $failed[] = 'search';
                    }
                } catch (Throwable) {
                    $failed[] = 'search';
                }
            }
            if (config('scout.driver') === 'typesense') {
                try {
                    if ($this->callSilent('search:doctor', ['--json' => true]) !== 0) {
                        $failed[] = 'search';
                    }
                } catch (Throwable) {
                    $failed[] = 'search';
                }
            }
        }
        $report = ['providers' => Readiness::providers(), 'invalid' => $invalid, 'failed' => $failed, 'pending_migrations' => $pending];
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));
        } else {
            foreach ($report as $label => $value) {
                $this->line($label.' '.json_encode($value, JSON_THROW_ON_ERROR));
            }
        }

        return $invalid || $failed ? 1 : 0;
    }
}
