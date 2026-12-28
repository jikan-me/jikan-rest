<?php

use App\Anime;
use App\Storage\DocumentStore;
use Illuminate\Contracts\Console\Kernel;
use MongoDB\Laravel\Connection;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing') || !in_array(config('database.default'), ['sqlite', 'pgsql'], true) || class_exists(Connection::class) || extension_loaded('mongodb')) {
    throw new RuntimeException('Expected a testing SQL-only installation');
}
$db = app(DocumentStore::class);
$id = random_int(100000000, 999999999);
if ($db->find('anime', 'mal_id', $id) !== null) {
    throw new RuntimeException('Fixture collision');
}
try {
    $db->upsert('anime', 'mal_id', ['mal_id' => $id, 'title' => 'SQL fixture', 'timestamp' => 1]);
    $model = Anime::where('mal_id', $id)->firstOrFail();
    if ($model->title !== 'SQL fixture' || $model->getConnection()->getDriverName() !== config('database.default')) {
        throw new RuntimeException('Unexpected SQL hydration');
    }
} finally {
    $db->query('anime')->where('mal_id', $id)->delete();
}
