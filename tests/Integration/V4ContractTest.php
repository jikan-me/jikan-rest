<?php

namespace Tests\Integration;

use App\Anime;
use App\Enums\AnimeTypeEnum;
use App\Testing\SyntheticMongoDbTransaction;
use Tests\TestCase;

final class V4ContractTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function test_anime_labels_and_filters_follow_their_respective_contracts(): void
    {
        $schemas = json_decode((string) file_get_contents(base_path('storage/api-docs/api-docs.json')), true, flags: JSON_THROW_ON_ERROR)['components']['schemas'];
        $this->assertEqualsCanonicalizing([...AnimeTypeEnum::toValues(), ...AnimeTypeEnum::toLabels()], $schemas['anime_search_query_type']['enum']);
        foreach (['anime', 'anime_full'] as $resource) {
            $type = $schemas[$resource]['properties']['type'];
            $this->assertTrue($type['nullable']);
            $this->assertEqualsCanonicalizing(AnimeTypeEnum::toLabels(), $type['enum']);
        }

        foreach (['cm' => 'CM', 'pv' => 'PV', 'tv_special' => 'TV Special'] as $filter => $label) {
            Anime::factory()->createOne(['type' => $label, 'approved' => true]);
            foreach (['/v4/anime', '/v4/top/anime'] as $uri) {
                $this->getJson($uri.'?type='.rawurlencode($label))->assertOk()->assertJsonPath('data.0.type', $label);
            }
            $this->getJson('/v4/anime?type='.$filter)->assertOk()->assertJsonPath('data.0.type', $label)
                ->assertJsonStructure(['pagination' => ['current_page', 'has_next_page'], 'data' => [['mal_id', 'type']]]);
        }
        $this->getJson('/v4/anime?type=invalid')->assertStatus(400);
        $this->getJson('/v4/anime?type=cm&page=99')->assertOk()->assertJsonCount(0, 'data');
    }
}
