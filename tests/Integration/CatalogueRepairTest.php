<?php

namespace Tests\Integration;

use App\Storage\DocumentStore;
use App\Testing\SyntheticMongoDbTransaction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CatalogueRepairTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testRetryQueueRechecksStorageAndNeverDeletesOrphans(): void
    {
        Storage::fake('local');
        $db = app(DocumentStore::class);
        $db->upsert('anime', 'mal_id', ['mal_id' => 7, 'relations' => [['entry' => [['type' => 'anime', 'mal_id' => 2]]]]]);
        $path = Storage::disk('local')->path('ids.json');
        file_put_contents($path, '{"anime":[1,2]}');
        Http::fake(function ($request) use ($db) {
            if (str_ends_with($request->url(), '/2')) {
                $db->upsert('anime', 'mal_id', ['mal_id' => 2]);

                return Http::response([]);
            }

            return Http::response([], 500);
        });
        $args = ['manifest' => $path];
        $this->assertSame(1, Artisan::call('catalogue:repair', $args));
        $report = json_decode(Artisan::output(), true);
        $this->assertSame([2, 1, 1], [$report['missing'], $report['orphans'], $report['broken']]);
        Http::assertNothingSent();
        $args += ['--apply' => true, '--limit' => 1];
        Artisan::call('catalogue:repair', $args);
        Artisan::call('catalogue:repair', $args + ['--resume' => true]);
        $this->assertNotNull($db->find('anime', 'mal_id', 2));
        $this->assertNotNull($db->find('anime', 'mal_id', 7));
        Http::assertSentCount(2);
    }
}
