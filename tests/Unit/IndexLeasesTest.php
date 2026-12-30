<?php

namespace Tests\Unit;

use App\Support\IndexLeases;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class IndexLeasesTest extends TestCase
{
    public function testContentionPulseAndRelease(): void
    {
        config(['jikan.index_workers' => 1]);
        $locks = new IndexLeases;
        $locks->run('a', 30, function ($beat) use ($locks) {
            $start = Cache::get('index:heartbeat:0');
            $this->travel(6)->seconds();
            $beat();
            $this->assertGreaterThan($start['last_seen'], Cache::get('index:heartbeat:0')['last_seen']);
            foreach (['a' => 'already leased', 'b' => 'slots are busy'] as $key => $message) {
                try {
                    $locks->run($key, 30, fn () => $this->fail('concurrent work'));
                    $this->fail('lease ignored');
                } catch (ConnectionException $e) {
                    $this->assertStringContainsString($message, $e->getMessage());
                }
            }
        });
        $this->assertFalse(Cache::has('index:heartbeat:0'));
        $this->assertSame(42, $locks->run('a', 30, fn () => 42));
    }

    public function testExpiredWorkerCanBeReplaced(): void
    {
        Cache::lock('index:job:'.hash('sha256', 'x'), 2)->get();
        Cache::lock('index:slot:0', 2)->get();
        $this->travel(3)->seconds();
        $this->assertTrue((new IndexLeases)->run('x', 30, fn () => true));
    }
}
