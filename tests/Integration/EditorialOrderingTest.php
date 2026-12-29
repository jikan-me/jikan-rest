<?php

namespace Tests\Integration;

use App\Anime;
use App\Manga;
use App\Testing\SyntheticMongoDbTransaction;
use Tests\TestCase;

final class EditorialOrderingTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testFinishedOnaOverlapsHistoricalSeason(): void
    {
        foreach ([[91, 'ONA', '2026-02-01'], [92, 'TV', '2026-02-01'], [93, 'ONA', '2025-12-31']] as [$id,$type,$to]) {
            Anime::factory()->create(['mal_id' => $id, 'type' => $type, 'premiered' => 'Fall 2025', 'airing' => false, 'aired' => ['from' => '2025-11-01T00:00:00+00:00', 'to' => $to.'T00:00:00+00:00', 'string' => 'Nov 2025'], 'approved' => true]);
        }
        $this->assertSame([91], $this->getJson('/v4/seasons/2026/winter?continuing=true&filter=ona')->assertOk()->json('data.*.mal_id'));
        $this->assertSame([], $this->getJson('/v4/seasons/2026/winter?filter=ona')->assertOk()->json('data.*.mal_id'));
    }

    public function testRankTiesAndNullsAcrossPages(): void
    {
        foreach (['anime' => Anime::class, 'manga' => Manga::class] as $path => $class) {
            foreach ([8 => null, 7 => 2, 6 => 2, 5 => 1] as $id => $rank) {
                $class::factory()->create(['mal_id' => $id, 'rank' => $rank, 'approved' => true]);
            }
            foreach (['asc' => [5, 6, 7, 8], 'desc' => [6, 7, 5, 8]] as $sort => $expected) {
                $ids = [];
                foreach ([1, 2] as $page) {
                    $r = $this->getJson("/v4/$path?order_by=rank&sort=$sort&limit=2&page=$page")->assertOk();
                    array_push($ids, ...$r->json('data.*.mal_id'));
                }
                self::assertSame($expected, $ids);
            }
        }
    }
}
