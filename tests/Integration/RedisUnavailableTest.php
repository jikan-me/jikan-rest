<?php

namespace Tests\Integration;

use App\Exceptions\Handler;
use Illuminate\Http\Request;
use Predis\PredisException;
use Tests\TestCase;

final class RedisUnavailableTest extends TestCase
{
    public function test_unreachable_redis_renders_the_redis_error(): void
    {
        // Port 1 is never a Redis server, so opening the connection fails.
        config([
            'database.redis.default.host' => '127.0.0.1',
            'database.redis.default.port' => 1,
            'cache.default' => 'redis',
            'jikan.micro_caching_enabled' => true,
        ]);
        app()->forgetInstance('redis');

        try {
            app('redis')->ping();
            $this->fail('Redis must be unreachable in this test');
        } catch (PredisException $e) {
            // GithubReport pings Redis again while rendering; that must not escape either.
            $response = app(Handler::class)->render(Request::create('/v4/anime/1'), $e);
        }

        $this->assertSame(500, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame('ConnectionException', $payload['type']);
        $this->assertSame('Failed to communicate with the Redis server', $payload['message']);
    }
}
