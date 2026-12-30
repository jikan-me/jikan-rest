<?php

/** @noinspection PhpIllegalPsrClassPathInspection */

namespace Tests\Integration;

use App\Console\Commands\Indexer\Checkpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IncrementalIndexerTest extends TestCase
{
    public function testFailedOptionRetriesEveryRecordedFailure(): void
    {
        Storage::fake();
        Http::fake(['*' => Http::response([], 503)]);
        Storage::put('indexer/incremental/anime_failed.json', json_encode([101, 102, 103]));

        $this->artisan('indexer:incremental', ['mediaType' => ['anime'], '--failed' => true, '--delay' => 1])
            ->expectsOutputToContain('3 anime entries available')
            ->expectsOutputToContain('Indexing/Updating 3/3')
            ->assertExitCode(0);
    }

    public function testResumeAndFailedCannotBeCombined(): void
    {
        $this->artisan('indexer:incremental', ['mediaType' => ['anime'], '--failed' => true, '--resume' => true])
            ->expectsOutputToContain('cannot be used together')
            ->assertExitCode(1);
    }

    public function testDelayOptionPausesBetweenRequests(): void
    {
        Storage::fake();
        Http::fake(['*' => Http::response([], 503)]);
        Storage::put('indexer/incremental/anime_failed.json', json_encode([101, 102, 103]));

        $start = microtime(true);
        $this->artisan('indexer:incremental', ['mediaType' => ['anime'], '--failed' => true, '--delay' => 1])
            ->assertExitCode(0);

        // three ids, one second between them (none after the last)
        $this->assertGreaterThanOrEqual(1.9, microtime(true) - $start);
    }

    public function testEmptyRetriesNeverFetch(): void
    {
        Storage::fake();
        Http::preventStrayRequests();
        $this->artisan('indexer:incremental anime --failed')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function testRetriesPreserveOtherFailuresAndPendingRun(): void
    {
        Storage::fake();
        $base = 'indexer/incremental/anime';
        Storage::put($base.'_failed.json', '[4,5,6]');
        Storage::put($base.'.json.tmp', 'pending');
        Storage::put($base.'_resume.save', '1');
        Http::fakeSequence()->push(['data' => ['mal_id' => 4]])->push([], 404)->push(['data' => ['mal_id' => 3]]);
        $this->artisan('indexer:incremental anime --failed --delay=1')->assertSuccessful();
        $this->assertSame('[6]', Storage::get($base.'_failed.json'));
        $this->assertSame('pending', Storage::get($base.'.json.tmp'));
        $this->assertSame('1', Storage::get($base.'_resume.save'));
    }

    public function testResumeUsesPendingSnapshotAndNextPosition(): void
    {
        Storage::fake();
        $base = 'indexer/incremental/anime';
        Storage::put($base.'.json', '{"sfw":[1,2],"nsfw":[]}');
        $raw = '{"sfw":[2,3],"nsfw":[4]}';
        Storage::put($base.'.json.tmp', $raw);
        Storage::put($base.'_resume.save', '1');
        Storage::put($base.'_failed.json', '[3]');
        Http::fake(['*/anime/4' => Http::response([], 503)]);
        $this->artisan('indexer:incremental anime --resume')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertSame('[3,4]', Storage::get($base.'_failed.json'));
        $this->assertSame($raw, Storage::get($base.'.json'));
        Storage::assertMissing($base.'_resume.save');
    }

    public function testNormalRunRecoversInsteadOfReplacingPendingSnapshot(): void
    {
        Storage::fake();
        Http::preventStrayRequests();
        Http::fake(['*/anime/9' => Http::response([], 404)]);
        Storage::put('indexer/incremental/anime.json.tmp', '{"sfw":[8,9],"nsfw":[]}');
        Storage::put('indexer/incremental/anime_resume.save', '1');
        $this->artisan('indexer:incremental anime')->assertSuccessful();
        Http::assertSentCount(1);
        Storage::assertMissing('indexer/incremental/anime.json.tmp');
    }

    public function testShardLocksExcludeDuplicateAndAggregateWriters(): void
    {
        Storage::fake();
        $first = new Checkpoint('harvest', 0);
        $second = new Checkpoint('harvest', 1);
        foreach ([0, null] as $id) {
            try {
                new Checkpoint('harvest', $id);
                self::fail('Conflicting writer acquired lock');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('Cannot lock checkpoint', $e->getMessage());
            }
        }
        unset($first,$second);
        $merge = new Checkpoint('harvest');
        Storage::assertExists('indexer/locks/harvest.lock');
    }
}
