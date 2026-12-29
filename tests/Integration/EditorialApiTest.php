<?php

namespace Tests\Integration;

use App\Editorial\EditorialSource;
use App\Testing\SyntheticMongoDbTransaction;
use Tests\TestCase;

final class EditorialApiTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testEditorialRoutesHaveIndependentIdentitiesAndLocalFilters(): void
    {
        $source = $this->mock(EditorialSource::class);
        foreach (['news', 'articles'] as $family) {
            $tag = ['mal_id' => 'anime', 'name' => 'Anime', 'url' => 'https://myanimelist.net/news/tag/anime'];
            $record = ['mal_id' => 33, 'title' => "New $family", 'excerpt' => 'Robots', 'author_username' => 'alice', 'tags' => [$tag], 'date' => '2026-02-01T18:00:00+00:00', 'content' => 'hidden'];
            $other = ['mal_id' => 42, 'title' => 'Space', 'tags' => [], 'date' => '2026-01-01T00:00:00+00:00'];
            $source->shouldReceive('fetch')->once()->with($family, 'recent', 1)->andReturn(['rows' => [$record, $other], 'more' => true]);
            $source->shouldReceive('fetch')->once()->with($family, 'tags', 1)->andReturn(['rows' => [$tag, $tag], 'more' => false]);
            $source->shouldReceive('fetch')->once()->with($family, 'detail', 33)->andReturn(['rows' => [$record + ['related_entries' => [['mal_id' => 5]]]], 'more' => false]);
            $path = "/v4/$family";
            $this->getJson("$path?limit=1")->assertOk()->assertJsonPath('pagination.items.total', 2)->assertJsonPath('data.0.title', "New $family")->assertJsonMissingPath('data.0.content')->assertJsonMissingPath('data.0._id');
            $this->getJson("$path?limit=1&page=2")->assertOk()->assertJsonPath('data.0.mal_id', 42);
            $this->getJson("$path/tags")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mal_id', 'anime');
            $this->getJson("$path/tags/anime")->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("$path?q=robots&author=alice&start_date=2026-02-01&end_date=2026-02-01")->assertOk()->assertJsonPath('data.0.mal_id', 33);
            $this->getJson("$path/33")->assertOk()->assertJsonPath('data.related_entries.0.mal_id', 5)->assertJsonMissingPath('data.content');
            $this->getJson("$path/33?fields=title")->assertExactJson(['data' => ['title' => "New $family"]]);
        }
        $source->shouldReceive('fetch')->once()->with('articles', 'pinned', 1)->andReturn(['rows' => [$other, $record, $other], 'more' => false]);
        $this->getJson('/v4/articles/pinned')->assertOk()->assertJsonPath('data.*.mal_id', [42, 33]);
    }
}
