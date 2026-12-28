<?php

namespace Tests\Unit;

use App\Support\IndexerHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

final class IndexerHttpTest extends TestCase
{
    public function testTransientRetryAndTerminalMiss(): void
    {
        Sleep::fake();
        config(['jikan.index_retries' => 2]);
        Http::fakeSequence()->push([], 503)->push([], 200)->push([], 404);
        $client = app(IndexerHttp::class);
        $this->assertTrue($client->get('https://fixture.invalid/a', 5)->ok());
        $this->assertSame(404, $client->get('https://fixture.invalid/b', 5)->status());
        Http::assertSentCount(3);
    }

    public function testRateLimitPausesOtherJobsOnSameHost(): void
    {
        config(['jikan.index_retries' => 2]);
        Http::fakeSequence()->push([], 429, ['Retry-After' => '30'])->push([], 200);
        $client = app(IndexerHttp::class);
        $this->assertSame(429, $client->get('https://fixture.invalid/a', 5)->status());
        try {
            $client->get('https://fixture.invalid/b', 5);
            $this->fail('Expected cooldown');
        } catch (ConnectionException) {
            Http::assertSentCount(1);
        }
        $this->travel(31)->seconds();
        $this->assertTrue($client->get('https://fixture.invalid/b', 5)->ok());
    }
}
