<?php

use App\Storage\DocumentStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = $argv[1];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing') || !str_starts_with(basename(DB::connection()->getDatabaseName()), 'jikan_tests')) {
    throw new RuntimeException('This drill requires an isolated test database');
}
$store = app(DocumentStore::class);
$family = 'upgrade_probe';
$fixture = ['mal_id' => 19, 'title' => '進撃の巨人', 'rating' => 8.25, 'genres' => [['mal_id' => 3]], 'timestamp' => 1];
if ($argv[2] === 'seed') {
    if ($store->count($family)) {
        throw new RuntimeException('Probe already exists');
    }
    $store->upsert($family, 'mal_id', $fixture);
    exit;
}
$row = $store->find($family, 'mal_id', 19);
foreach ($fixture as $key => $value) {
    if (($row[$key] ?? null) !== $value) {
        throw new RuntimeException('Upgrade changed stored data');
    }
}
$store->expire($family, 'timestamp', 2);
