<?php

namespace Tests\Integration;

use App\Anime;
use App\Editorial\EditorialIndex;
use App\Storage\DocumentStore;
use App\Testing\SyntheticMongoDbTransaction;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class EngineParityTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testSharedFilters(): void
    {
        if (!in_array(config('scout.driver'), ['typesense', 'meilisearch'], true)) {
            $this->markTestSkipped('External engine job');
        }
        $q = 'parity'.bin2hex(random_bytes(5));
        foreach ([1, 2, 3] as $id) {
            Anime::factory()->createOne(['mal_id' => 88000 + $id, 'title' => $q, 'score' => 5 + $id, 'rank' => $id === 1 ? null : 2, 'approved' => true, 'genres' => [['mal_id' => 1]], 'themes' => [['mal_id' => $id === 3 ? 3 : 2]], 'demographics' => [], 'explicit_genres' => []]);
        }
        Anime::whereIn('mal_id', [88001, 88002, 88003])->get()->searchable();
        $path = '/v4/anime?q='.$q;
        for ($i = 0; $i < 40; $i++) {
            if (count($this->getJson($path)->assertOk()->json('data')) === 3) {
                break;
            }
            usleep(250000);
        }
        $this->getJson($path)->assertJsonCount(3, 'data');
        foreach (['asc', 'desc'] as $sort) {
            $this->getJson($path.'&order_by=rank&sort='.$sort)->assertOk()->assertJsonPath('data.*.mal_id', [88002, 88003, 88001]);
        }
        $this->getJson($path.'&genres=1,2&min_score=7')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mal_id', 88002);
        $this->getJson($path.'&genres_exclude=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mal_id', 88003);
    }

    public function testGenerationSwitchAndRollback(): void
    {
        if (!in_array(config('scout.driver'), ['typesense', 'meilisearch'], true)) {
            $this->markTestSkipped('External engine job');
        }
        $model = new Anime;
        $original = $model->searchableAs();
        $row = Anime::factory()->createOne(['mal_id' => 88009, 'title' => 'RollbackFixture']);
        $row->searchable();
        try {
            $this->artisan('search:reconcile anime --apply --rebuild')->assertSuccessful();
            $this->assertNotSame($original, $model->searchableAs());
            $this->artisan('search:reconcile anime')->assertSuccessful();
            $this->artisan('search:reconcile anime --apply --rollback')->assertSuccessful();
            $this->assertSame($original, $model->searchableAs());
        } finally {
            File::delete($model->generationFile());
        }
    }

    public function testEditorialProviderFiltersAndHydration(): void
    {
        if (!in_array(config('scout.driver'), ['typesense', 'meilisearch'], true)) {
            $this->markTestSkipped('External engine job');
        }
        $store = app(DocumentStore::class);
        $index = app(EditorialIndex::class);
        $word = 'editorial'.bin2hex(random_bytes(4));
        foreach (['news', 'articles'] as $family) {
            foreach ([7, 1, 2] as $id) {
                $store->upsert($family, 'mal_id', ['mal_id' => $id, 'title' => $word, 'timestamp' => 1000, 'tags' => [['mal_id' => $id === 2 ? 'other' : 'anime']]]);
            }
            $index->sync($store, $family);
            self::assertSame([2, [1, 7]], $index->search($family, ['q' => $word, 'tag' => 'anime'], 1, 10, 'timestamp', 'desc'));
        }
    }
}
