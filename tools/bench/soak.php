<?php

use App\Storage\DocumentStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$provider = config('database.default');
if (!$app->environment('testing') || !str_starts_with(basename(DB::connection()->getDatabaseName()), 'jikan_tests')) {
    throw new RuntimeException('Use a disposable jikan_tests database');
}

// Exercise the process limit without exhausting a shared database or host.
function openHandle(string $provider): mixed
{
    if ($provider === 'sqlite') {
        return @fopen(config('database.connections.sqlite.database'), 'rb');
    }
    $endpoint = $provider === 'pgsql' ? config('database.connections.pgsql.host').':'.config('database.connections.pgsql.port') : config('jikan.db_host').':'.config('jikan.db_port');

    return @stream_socket_client('tcp://'.$endpoint, $errno, $message, 2);
}
function probe(string $provider): void
{
    $limits = posix_getrlimit();
    $hard = $limits['hard openfiles'];
    if (!posix_setrlimit(POSIX_RLIMIT_NOFILE, 32, $hard)) {
        throw new RuntimeException('Cannot isolate connection limit');
    }
    $handles = [];
    try {
        while (count($handles) < 32 && ($handle = openHandle($provider)) !== false) {
            $handles[] = $handle;
        }
        if (!$handles || count($handles) === 32 || @fopen('/dev/null', 'r') !== false) {
            throw new RuntimeException('Did not reach the worker descriptor limit');
        }
    } finally {
        foreach ($handles as $handle) {
            fclose($handle);
        }
        if (!posix_setrlimit(POSIX_RLIMIT_NOFILE, $limits['soft openfiles'], $hard)) {
            throw new RuntimeException('Failed to restore worker limits');
        }
    }
    $handle = openHandle($provider);
    if (!$handle) {
        throw new RuntimeException('Failed to recover connection');
    }
    fclose($handle);
    DB::purge($provider);
    echo json_encode(['recovered_handles' => count($handles)], JSON_THROW_ON_ERROR).PHP_EOL;
}
function sample(int $ops): array
{
    preg_match('/VmRSS:\s+(\d+)/', file_get_contents('/proc/self/status'), $rss);

    return ['ops' => $ops, 'rss_kb' => (int) $rss[1], 'php_bytes' => memory_get_usage(true), 'handles' => count(scandir('/proc/self/fd')) - 2];
}

$seconds = max(5, min(1800, (int) ($argv[1] ?? 30)));
$family = 'soak_'.bin2hex(random_bytes(6));
probe($provider);
$store = app(DocumentStore::class);
$start = hrtime(true);
$next = 0;
$ops = 0;
$base = null;
try {
    do {
        $id = 1 + ($ops % 32);
        if ($ops < 32 || $ops % 11 === 0) {
            $store->upsert($family, 'mal_id', ['mal_id' => $id, 'timestamp' => 1, 'title' => "Fixture $id"]);
        }
        if (($store->find($family, 'mal_id', $id)['title'] ?? null) !== "Fixture $id") {
            throw new RuntimeException('Read after write failed');
        }
        $ops++;
        $elapsed = (hrtime(true) - $start) / 1e9;
        if ($elapsed >= $next || $elapsed >= $seconds) {
            gc_collect_cycles();
            $current = sample($ops);
            echo json_encode(['seconds' => round($elapsed, 2), 'store' => $provider] + $current, JSON_THROW_ON_ERROR).PHP_EOL;
            if ($elapsed >= min(30, $seconds / 4)) {
                $base ??= $current;
                foreach (['rss_kb' => 32768, 'php_bytes' => 33554432, 'handles' => 8] as $metric => $budget) {
                    if ($budget < $current[$metric] - $base[$metric]) {
                        throw new RuntimeException("Worker growth exceeded budget for $metric");
                    }
                }
            }
            $next += min(10, $seconds / 4);
        }
        usleep(2000);
    } while ($elapsed < $seconds);
    if ($ops < 32 || $store->count($family) !== 32) {
        throw new RuntimeException('Incomplete workload');
    }
} finally {
    $store->expire($family, 'timestamp', 2);
}
