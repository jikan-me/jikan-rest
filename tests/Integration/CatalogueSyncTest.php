<?php

namespace Tests\Integration;

use App\Storage\DocumentStore;
use App\Testing\SyntheticMongoDbTransaction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CatalogueSyncTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testDryRunAndPrioritizedRetry(): void
    {
        Storage::fake();
        $db = app(DocumentStore::class);
        $db->upsert('anime', 'mal_id', ['mal_id' => 1, 'modifiedAt' => now()->subDays(5)->toISOString()]);
        $db->upsert('anime', 'mal_id', ['mal_id' => 3, 'modifiedAt' => now()->toISOString()]);
        Storage::put('indexer/indexer_anime.failed', '[1]');
        Storage::put('manifest.json', '{"anime":[1,2,3,3],"manga":[4]}');
        $args = ['manifest' => Storage::path('manifest.json')];
        Http::fake(function ($request) use ($db) {
            $this->assertStringEndsWith('/v4/anime/1', $request->url());
            $db->upsert('anime', 'mal_id', ['mal_id' => 1, 'modifiedAt' => now()->toISOString()]);

            return Http::response(['data' => ['mal_id' => 1]]);
        });
        $this->assertSame(0, Artisan::call('catalogue:sync', $args));
        $report = json_decode(Artisan::output(), true);
        $this->assertSame(66.67, $report['anime']['coverage_pct']);
        $this->assertSame(33.33, $report['anime']['fresh_pct']);
        $this->assertSame(1, $report['manga']['missing']);
        Http::assertNothingSent();
        $this->assertSame(0, Artisan::call('catalogue:sync', $args + ['--apply' => true, '--limit' => 1]));
        Http::assertSentCount(1);
    }

    public function testDeferredRetryDoesNotConsumeTheOnlySlot(): void
    {
        Storage::fake();
        Storage::put('manifest.json', '{"anime":[8,7,6]}');
        Storage::put('indexer/indexer_anime.failed', '[7]');
        Cache::put('sync:defer:anime:7', true, 300);
        Http::fake(function ($request) {
            self::assertStringEndsWith('/v4/anime/6', $request->url());
            app(DocumentStore::class)->upsert('anime', 'mal_id', ['mal_id' => 6, 'modifiedAt' => now()->toISOString()]);

            return Http::response(['data' => ['mal_id' => 6]]);
        });
        $this->artisan('catalogue:sync', ['manifest' => Storage::path('manifest.json'), '--apply' => true, '--limit' => 1])->assertSuccessful();
        Http::assertSentCount(1);
    }
}
