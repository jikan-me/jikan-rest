<?php

namespace Tests\Integration;

use App\Anime;
use App\Testing\SyntheticMongoDbTransaction;
use Tests\TestCase;

final class EngineParityTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testAnimeResponseLabel(): void
    {
        if (!in_array(config('scout.driver'), ['typesense', 'meilisearch'], true)) {
            $this->markTestSkipped('External engine job');
        }
        $q = 'contract'.bin2hex(random_bytes(5));
        $anime = Anime::factory()->createOne(['mal_id' => 88004, 'title' => $q, 'type' => 'TV Special', 'approved' => true]);
        $anime->searchable();
        $path = '/v4/anime?q='.$q;
        for ($i = 0; $i < 40; $i++) {
            if ($this->getJson($path)->assertOk()->json('data.0.mal_id') === 88004) {
                break;
            }
            usleep(250000);
        }
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.type', 'TV Special')
            ->assertJsonStructure(['pagination' => ['current_page', 'has_next_page']]);
    }

    public function testSharedFilters(): void
    {
        if (!in_array(config('scout.driver'), ['typesense', 'meilisearch'], true)) {
            $this->markTestSkipped('External engine job');
        }
        $q = 'parity'.bin2hex(random_bytes(5));
        foreach ([1, 2, 3] as $id) {
            Anime::factory()->createOne(['mal_id' => 88000 + $id, 'title' => $q, 'score' => 5 + $id, 'approved' => true, 'genres' => [['mal_id' => 1]], 'themes' => [['mal_id' => $id === 3 ? 3 : 2]], 'demographics' => [], 'explicit_genres' => []]);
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
        $this->getJson($path.'&genres=1,2&min_score=7')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mal_id', 88002);
        $this->getJson($path.'&genres_exclude=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mal_id', 88003);
    }
}
