<?php

/** @noinspection PhpIllegalPsrClassPathInspection */

namespace Tests\Integration;

use App\Anime;
use App\Character;
use App\Manga;
use App\Person;
use App\Testing\ScoutFlush;
use App\Testing\SyntheticMongoDbTransaction;
use Tests\TestCase;

class SearchControllerTest extends TestCase
{
    use ScoutFlush;
    use SyntheticMongoDbTransaction;

    public function testMalformedBatchListsNeverReturnUnrequestedRecords(): void
    {
        Anime::factory()->createOne(['mal_id' => 42]);
        foreach (['anime', 'manga', 'characters'] as $resource) {
            foreach (['', ',,', '42,,43', '42,', '0', '99999999999999999999999999'] as $ids) {
                $this->getJson("/v4/{$resource}?ids={$ids}")->assertBadRequest();
            }
        }
    }

    public function testMalformedFieldSelectionsAreValidationErrors(): void
    {
        foreach (['fields[]=title', 'fields=,,,', 'fields=', 'fields=title,,mal_id'] as $query) {
            $this->getJson('/v4/anime?'.$query)->assertBadRequest();
        }
    }

    public function testAnimeSearch()
    {
        Anime::factory(3)->create();
        $this->get('/v4/anime?order_by=mal_id&sort=asc')
            ->assertStatus(200)
            ->assertJsonStructure([
                'pagination' => [
                    'last_visible_page',
                    'has_next_page',
                    'items' => [
                        'count',
                        'total',
                        'per_page',
                    ],
                ],
                'data' => [
                    [
                        'mal_id',
                        'url',
                        'images' => [
                            'jpg' => [
                                'image_url',
                                'small_image_url',
                                'large_image_url',
                            ],
                            'webp' => [
                                'image_url',
                                'small_image_url',
                                'large_image_url',
                            ],
                        ],
                        'trailer' => [
                            'youtube_id',
                            'url',
                            'embed_url',
                            'images' => [
                                'image_url',
                                'small_image_url',
                                'medium_image_url',
                                'large_image_url',
                                'maximum_image_url',
                            ],
                        ],
                        'title',
                        'title_english',
                        'title_japanese',
                        'title_synonyms',
                        'type',
                        'source',
                        'episodes',
                        'status',
                        'airing',
                        'aired' => [
                            'from',
                            'to',
                            'prop' => [
                                'from' => [
                                    'day',
                                    'month',
                                    'year',
                                ],
                                'to' => [
                                    'day',
                                    'month',
                                    'year',
                                ],
                            ],
                            'string',
                        ],
                        'duration',
                        'rating',
                        'score',
                        'scored_by',
                        'rank',
                        'popularity',
                        'members',
                        'favorites',
                        'synopsis',
                        'background',
                        'season',
                        'year',
                        'themes',
                        'broadcast' => [
                            'day',
                            'time',
                            'timezone',
                            'string',
                        ],
                        'producers' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                        'licensors' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                        'studios' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                        'genres' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                    ],
                ],
            ]);
    }

    public function testMangaSearch()
    {
        Manga::factory(3)->create();
        $this->get('/v4/manga?order_by=mal_id&sort=asc')
            ->assertStatus(200)
            ->assertJsonStructure([
                'pagination' => [
                    'last_visible_page',
                    'has_next_page',
                    'items' => [
                        'count',
                        'total',
                        'per_page',
                    ],
                ],
                'data' => [
                    [
                        'mal_id',
                        'url',
                        'images' => [
                            'jpg' => [
                                'image_url',
                                'small_image_url',
                                'large_image_url',
                            ],
                            'webp' => [
                                'image_url',
                                'small_image_url',
                                'large_image_url',
                            ],
                        ],
                        'title',
                        'title_english',
                        'title_japanese',
                        'title_synonyms',
                        'type',
                        'chapters',
                        'volumes',
                        'status',
                        'publishing',
                        'published' => [
                            'from',
                            'to',
                            'prop' => [
                                'from' => [
                                    'day',
                                    'month',
                                    'year',
                                ],
                                'to' => [
                                    'day',
                                    'month',
                                    'year',
                                ],
                            ],
                            'string',
                        ],
                        'score',
                        'scored_by',
                        'rank',
                        'popularity',
                        'members',
                        'favorites',
                        'synopsis',
                        'background',
                        'authors' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                        'serializations' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                        'genres' => [
                            [
                                'mal_id',
                                'type',
                                'name',
                                'url',
                            ],
                        ],
                    ],
                ],
            ]);
    }

    public function testPeopleSearch()
    {
        Person::factory(2)->create();
        Person::factory()->createOne([
            'name' => 'Sawano Kuma',
        ]);
        $this->get('/v4/people?q=Sawano')
            ->assertStatus(200)
            ->assertJsonStructure([
                'pagination' => [
                    'last_visible_page',
                    'has_next_page',
                    'items' => [
                        'count',
                        'total',
                        'per_page',
                    ],
                ],
                'data' => [
                    [
                        'mal_id',
                        'url',
                        'website_url',
                        'images' => [
                            'jpg' => [
                                'image_url',
                            ],
                        ],
                        'name',
                        'given_name',
                        'family_name',
                        'alternate_names',
                        'birthday',
                        'favorites',
                        'about',
                    ],
                ],
            ]);
    }

    public function testCharacterSearch()
    {
        Character::factory(2)->create();
        Character::factory()->createOne([
            'name' => 'Okabe',
        ]);
        $this->get('/v4/characters?q=Okabe')
            ->assertStatus(200)
            ->assertJsonStructure([
                'pagination' => [
                    'last_visible_page',
                    'has_next_page',
                    'items' => [
                        'count',
                        'total',
                        'per_page',
                    ],
                ],
                'data' => [
                    [
                        'mal_id',
                        'url',
                        'images' => [
                            'jpg' => [
                                'image_url',
                            ],
                            'webp' => [
                                'image_url',
                            ],
                        ],
                        'name',
                        'nicknames',
                        'favorites',
                        'about',
                    ],
                ],
            ]);
    }

    public function testCharacterSearchBatchAndFields(): void
    {
        $ids = [95001, 95002, 95003];
        foreach ($ids as $index => $id) {
            Character::factory()->createOne([
                'mal_id' => $id,
                'name' => 'Character '.$index,
            ]);
        }

        $response = $this->get('/v4/characters?ids=95003,95001&fields=mal_id,name')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('pagination');

        $data = $response->json('data');
        $this->assertSame([95003, 95001], array_column($data, 'mal_id'));
        foreach ($data as $item) {
            $this->assertSame(['mal_id', 'name'], array_keys($item));
        }
    }

    public function testPeopleSearchFields(): void
    {
        Person::factory(2)->create();

        $response = $this->get('/v4/people?fields=mal_id,name')
            ->assertStatus(200);

        foreach ($response->json('data') as $item) {
            $this->assertSame(['mal_id', 'name'], array_keys($item));
        }
    }
}
