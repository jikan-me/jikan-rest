<?php

use App\Storage\DocumentStore;
use Illuminate\Contracts\Console\Kernel;

$root = $argv[1] ?? dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing')) {
    throw new RuntimeException('Only run against isolated testing databases');
}
$store = app(DocumentStore::class);
$family = 'bench_'.bin2hex(random_bytes(6));
try {
    for ($i = 1; $i <= 128; $i++) {
        $store->upsert($family, 'mal_id', ['mal_id' => $i, 'title' => "Test $i", 'timestamp' => 1]);
    }
    $samples = [];
    for ($round = 0; $round < 6; $round++) {
        $times = [];
        $start = hrtime(true);
        for ($i = 0; $i < 400; $i++) {
            $t = hrtime(true);
            $id = 1 + (($i * 31) % 128);
            if (($store->find($family, 'mal_id', $id)['title'] ?? null) !== "Test $id") {
                throw new RuntimeException('Lookup mismatch');
            }
            $times[] = (hrtime(true) - $t) / 1e6;
        }
        $rate = 400e9 / (hrtime(true) - $start);
        sort($times);
        if ($round > 0) {
            $samples[] = ['p95_ms' => $times[379], 'reads_per_second' => $rate, 'peak_bytes' => memory_get_peak_usage(true)];
        }
    }
    echo json_encode(['store' => config('database.default'), 'samples' => $samples], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    $store->expire($family, 'timestamp', 2);
}
