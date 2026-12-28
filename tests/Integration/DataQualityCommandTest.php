<?php

namespace Tests\Integration;

use App\Anime;
use App\Testing\SyntheticMongoDbTransaction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DataQualityCommandTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function test_empty_catalogue_is_clean(): void
    {
        $this->assertSame(0, Artisan::call('jikan:data-quality', ['--json' => true]));
        $this->assertSame([], json_decode(Artisan::output(), true));
    }

    public function test_duplicate_ids_are_reported(): void
    {
        Anime::factory()->createOne(['mal_id' => 70001]);
        Anime::factory()->createOne(['mal_id' => 70001]);

        $this->assertSame(1, Artisan::call('jikan:data-quality', ['--json' => true]));
        $checks = collect(json_decode(Artisan::output(), true))->pluck('check');

        $this->assertContains('duplicates:anime.mal_id', $checks);
    }

    public function test_duplicate_totals_detect_growth_past_the_sample_limit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'dq-count-');
        try {
            $options = ['--limit' => 1, '--json' => true];
            Anime::factory(2)->create(['mal_id' => 101]);
            $this->assertSame(0, Artisan::call('jikan:data-quality', $options + ['--write-baseline' => $path]));
            Anime::factory(2)->create(['mal_id' => 102]);
            $this->assertSame(1, Artisan::call('jikan:data-quality', $options + ['--baseline' => $path]));
            $check = collect(json_decode(Artisan::output(), true))->firstWhere('check', 'duplicates:anime.mal_id');
            $this->assertSame(2, $check['count']);
            $this->assertSame([101], $check['sample']);
        } finally {
            unlink($path);
        }
    }

    public function test_broken_references_are_reported(): void
    {
        Anime::factory()->createOne([
            'mal_id' => 70002,
            'genres' => [999999],
            'producers' => [999999],
        ]);

        $this->assertSame(1, Artisan::call('jikan:data-quality', ['--json' => true]));
        $checks = collect(json_decode(Artisan::output(), true))->pluck('check');

        $this->assertContains('broken_ref:anime.genres->genres_anime', $checks);
        $this->assertContains('broken_ref:anime.producers->producers', $checks);
    }

    public function test_explicit_genres_satisfy_genre_references(): void
    {
        DB::table('explicit_genres_anime')->insert(['mal_id' => 12]);
        Anime::factory()->createOne(['mal_id' => 70006, 'genres' => [12]]);

        Artisan::call('jikan:data-quality', ['--json' => true]);
        $checks = collect(json_decode(Artisan::output(), true))->pluck('check');

        $this->assertNotContains('broken_ref:anime.genres->genres_anime', $checks);
    }

    public function test_baseline_suppresses_known_counts(): void
    {
        Anime::factory()->createOne(['mal_id' => 70003]);
        Anime::factory()->createOne(['mal_id' => 70003]);

        $path = tempnam(sys_get_temp_dir(), 'dq-baseline-');
        $this->assertSame(0, Artisan::call('jikan:data-quality', ['--write-baseline' => $path]));

        $this->assertSame(0, Artisan::call('jikan:data-quality', [
            '--baseline' => $path,
            '--json' => true,
        ]));
        $this->assertSame([], json_decode(Artisan::output(), true));

        @unlink($path);
    }

    public function test_baseline_still_fails_when_counts_grow(): void
    {
        Anime::factory()->createOne(['mal_id' => 70004]);

        $path = tempnam(sys_get_temp_dir(), 'dq-baseline-');
        $this->assertSame(0, Artisan::call('jikan:data-quality', ['--write-baseline' => $path]));

        Anime::factory()->createOne(['mal_id' => 70005]);
        Anime::factory()->createOne(['mal_id' => 70005]);

        $this->assertSame(1, Artisan::call('jikan:data-quality', [
            '--baseline' => $path,
            '--json' => true,
        ]));

        @unlink($path);
    }

    public function test_alias_checks_are_opt_in_typed_and_read_only(): void
    {
        DB::table('anime')->insert([
            'mal_id' => 789, 'title' => 'CowboyBebop', 'title_english' => 'Correct', 'title_japanese' => '０',
            'titles' => [
                ['type' => 'Default', 'title' => 'Cowboy Bebop!'],
                ['type' => 'English', 'title' => 'Another'],
                ['type' => 'English', 'title' => 'CORRECT'],
                ['type' => 'Japanese', 'title' => '0'],
            ],
        ]);
        DB::table('manga')->insert([
            'mal_id' => 790, 'title' => 'Monster', 'title_english' => 'Zero',
            'titles' => [['type' => 'English', 'title' => 'Monster'], ['type' => 'Default', 'title' => 'Zero']],
        ]);
        $this->assertSame(0, Artisan::call('jikan:data-quality', ['--json' => true]));
        $this->assertSame(1, Artisan::call('jikan:data-quality', ['--aliases' => true, '--json' => true, '--limit' => 1]));
        $this->assertSame([['check' => 'alias_mismatch:manga.titles', 'count' => 2, 'sample' => [['source' => 790, 'field' => 'title_english']]]], json_decode(Artisan::output(), true));
        $this->assertSame('Zero', DB::table('manga')->where('mal_id', 790)->value('title_english'));
    }
}
