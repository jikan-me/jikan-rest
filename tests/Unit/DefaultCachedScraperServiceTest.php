<?php

/** @noinspection PhpIllegalPsrClassPathInspection */

namespace Tests\Unit;

use App\Anime;
use App\Contracts\Repository;
use App\Profile;
use App\Services\DefaultCachedScraperService;
use App\Support\CacheOptions;
use App\Support\SourceCircuitBreaker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Jikan\Exception\BadResponseException;
use Jikan\MyAnimeList\MalClient;
use JMS\Serializer\SerializerInterface;
use Mockery;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Laravel\Eloquent\Builder;
use Tests\TestCase;

final class DefaultCachedScraperServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        // reset time pinning
        Carbon::setTestNow();
    }

    private function requestHash(): string
    {
        return sha1('asdf');
    }

    private function makeCtorArgMocks(int $repositoryWhereCallCount = 1): array
    {
        $queryBuilderMock = Mockery::mock(Builder::class)->makePartial();
        $repositoryMock = Mockery::mock(Repository::class);
        $repositoryMock->allows()->tableName()->andReturn('anime');
        $serializerMock = Mockery::mock(SerializerInterface::class);

        $repositoryMock
            ->allows()
            ->where('request_hash', $this->requestHash())
            ->atMost()
            ->times($repositoryWhereCallCount)
            ->andReturn($queryBuilderMock);

        return [
            $queryBuilderMock,
            $repositoryMock,
            $serializerMock,
        ];
    }

    public function testIfFindListReturnsNotExpiredItems()
    {
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);
        // the cached data in the database
        // this should be an array of arrays as builder->get() returns multiple items
        $dummyResults = collect([[
            'request_hash' => $testRequestHash,
            'modifiedAt' => new UTCDateTime($now->getTimestampMs()),
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ]]);
        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $queryBuilderMock->expects()->get()->once()->andReturn($dummyResults);

        $target = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);

        $result = $target->findList($testRequestHash, fn () => []);

        $this->assertEquals($dummyResults->first(), $result->toArray());
    }

    public function testIfFindListUpdatesCacheIfItemsExpired()
    {
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);

        // the cached data in the database
        // this should be an array of arrays as builder->get() returns multiple items
        $dummyResults = collect([[
            'request_hash' => $testRequestHash,
            'modifiedAt' => new UTCDateTime($now->copy()->subDays(2)->getTimestampMs()),
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ]]);

        // the data returned by the scraper
        $scraperData = [
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ];
        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks(3);
        $queryBuilderMock->expects()->update(Mockery::capture($updatedData))->once()->andReturn(1);
        $queryBuilderMock->shouldReceive('get')->twice()->andReturnUsing(
            fn () => $dummyResults,
            function () use (&$updatedData) {
                // builder->get() returns multiple items
                return collect([
                    $updatedData,
                ]);
            }
        );

        $serializerMock->allows([
            'toArray' => $scraperData,
        ]);

        $target = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $target->findList($testRequestHash, fn () => []);

        $this->assertEquals([
            'modifiedAt' => config('database.default') === 'mongodb' ? new UTCDateTime($now->getTimestampMs()) : $now->copy()->utc()->toISOString(),
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ], $result->toArray());
    }

    public function testIfFindListUpdatesCacheIfCacheIsEmpty()
    {
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);

        // the data returned by the scraper
        $scraperData = [
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ];

        // the cached data in the database
        // this should be an array of arrays as builder->get() returns multiple items
        $cacheData = collect([[
            'request_hash' => $testRequestHash,
            'modifiedAt' => config('database.default') === 'mongodb' ? new UTCDateTime($now->getTimestampMs()) : $now->copy()->utc()->toISOString(),
            'createdAt' => config('database.default') === 'mongodb' ? new UTCDateTime($now->getTimestampMs()) : $now->copy()->utc()->toISOString(),
            'results' => [
                ['dummy' => 'dummy1'],
                ['dummy' => 'dummy2'],
            ],
        ]]);

        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks(2);
        $repositoryMock->expects()->insert(Mockery::capture($insertedData))->once()->andReturn(true);
        // at first the cache is empty, then it gets "inserted" into
        // so, we change the return value of builder->get accordingly
        $queryBuilderMock->expects()->get()->twice()->andReturnUsing(fn () => collect(), function () use (&$insertedData) {
            return collect([
                $insertedData,
            ]);
        });

        $serializerMock->allows([
            'toArray' => $scraperData,
        ]);

        $target = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $target->findList($testRequestHash, fn () => []);

        $this->assertEquals($cacheData->first(), $result->toArray());
    }

    public function testIfFindReturnsNotExpiredItems()
    {
        $malId = 1;
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($now->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->getTimestampMs()),
        ]);
        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect([
            $mockModel,
        ]));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->find($malId, $testRequestHash);

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testIfFindScrapesNotFoundKey()
    {
        $malId = 1;
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($now->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->getTimestampMs()),
        ]);
        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        // nothing in db:
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect());
        // scrape returns data:
        $repositoryMock->expects()->scrape($malId)->andReturns(
            collect($mockModel->toArray())->except(['request_hash', 'modifiedAt', 'createdAt'])->toArray()
        );
        $repositoryMock->expects()->insert(Mockery::any())->andReturns(true);
        $repositoryMock->expects()->getByMalId($malId)->andReturns($mockModel);

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->find($malId, $testRequestHash);

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testUpstream404IsNegativeCachedAndReplayedWithSameException()
    {
        $malId = 987654321;
        Cache::forget('scrape:miss:anime:'.$malId);
        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->once()->andReturns(collect());
        // MAL 404 surfaces as a Jikan BadResponseException — scraped exactly once:
        $repositoryMock->expects()->scrape($malId)->once()
            ->andThrow(new BadResponseException('404 on MAL', 404));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        foreach ([1, 2] as $attempt) {
            try {
                $sut->find($malId, $this->requestHash());
                $this->fail("attempt {$attempt}: expected a 404 BadResponseException");
            } catch (BadResponseException $e) {
                $this->assertSame(404, $e->getCode(), "attempt {$attempt}");
            }
        }
        Cache::forget('scrape:miss:anime:'.$malId);
    }

    public function testIfFindUpdatesExpiredDbItem()
    {
        $malId = 1;
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($now->copy()->sub('3 days')->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->copy()->sub('3 days')->getTimestampMs()),
        ]);
        $now = Carbon::now();
        Carbon::setTestNow($now);

        $updatedMockModel = Anime::factory()->makeOne([
            ...$mockModel->toArray(),
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime(Carbon::now()->getTimestampMs()),
            'createdAt' => new UTCDateTime(Carbon::now()->getTimestampMs()),
        ]);

        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        // stale record in db
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect([
            $mockModel,
        ]));

        $repositoryMock->expects()->scrape($malId)->andReturns(
            collect($mockModel->toArray())->except(['request_hash', 'createdAt'])->toArray()
        );

        $repositoryMock->expects()->queryByMalId($malId)->andReturns($queryBuilderMock);
        $queryBuilderMock->expects()->update(Mockery::any())->andReturns($malId);
        $repositoryMock->expects()->getByMalId($malId)->andReturns($updatedMockModel);

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->find($malId, $testRequestHash);

        $this->assertEquals($updatedMockModel->toArray(), $result->toArray());
    }

    public function testIfFindServesExpiredDbItemOnUpstream405()
    {
        $malId = 1;
        $staleAt = Carbon::now()->sub('3 days');
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($staleAt->getTimestampMs()),
            'createdAt' => new UTCDateTime($staleAt->getTimestampMs()),
        ]);

        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect([$mockModel]));
        $repositoryMock->expects()->scrape($malId)->andThrow(new BadResponseException('405 on MAL', 405));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->find($malId, $this->requestHash());

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testIfFindRethrowsUpstream405WithoutDbItem()
    {
        $malId = 987654322;
        Cache::forget('scrape:miss:anime:'.$malId);
        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect());
        $repositoryMock->expects()->scrape($malId)->andThrow(new BadResponseException('405 on MAL', 405));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);

        $this->expectException(BadResponseException::class);
        $this->expectExceptionCode(405);
        $sut->find($malId, $this->requestHash());
    }

    public function testIfFindByKeyServesExpiredDbItemOnUpstream405()
    {
        $username = 'kompot';
        $staleAt = Carbon::now()->sub('3 days');
        $mockModel = Profile::factory()->makeOne([
            'username' => $username,
            'modifiedAt' => new UTCDateTime($staleAt->getTimestampMs()),
            'createdAt' => new UTCDateTime($staleAt->getTimestampMs()),
        ]);

        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->where('username', $username)->andReturns($queryBuilderMock);
        $queryBuilderMock->expects()->get()->andReturns(collect([$mockModel]));
        $repositoryMock->expects()->scrape($username)->andThrow(new BadResponseException('405 on MAL', 405));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->findByKey('username', $username, $this->requestHash());

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testIfFindByKeyReturnsNotExpiredItems()
    {
        $username = 'kompot';
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);
        $mockModel = Profile::factory()->makeOne([
            'username' => $username,
            'modifiedAt' => new UTCDateTime($now->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->getTimestampMs()),
        ]);
        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->where('username', $username)->andReturns($queryBuilderMock);
        $queryBuilderMock->expects()->get()->andReturns(collect([
            $mockModel,
        ]));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->findByKey('username', $username, $testRequestHash);

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testIfFindByKeyScrapesNotFoundKey()
    {
        $username = 'kompot';
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        Carbon::setTestNow($now);
        $mockModel = Profile::factory()->makeOne([
            'username' => $username,
            'modifiedAt' => new UTCDateTime($now->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->getTimestampMs()),
        ]);

        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->where('username', $username)->atMost()->times(2)->andReturns($queryBuilderMock);
        // nothing in db
        $queryBuilderMock->expects()->get()->andReturns(collect());
        // scrape returns data
        $repositoryMock->expects()->scrape($username)->andReturns(
            collect($mockModel->toArray())->except(['request_hash', 'modifiedAt', 'createdAt'])->toArray()
        );
        $repositoryMock->expects()->insert(Mockery::any())->andReturns(true);
        $queryBuilderMock->expects()->get()->andReturns(collect([
            $mockModel,
        ]));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->findByKey('username', $username, $testRequestHash);

        $this->assertEquals($mockModel->toArray(), $result->toArray());
    }

    public function testIfFindByKeyUpdatesCache()
    {
        $malId = 1;
        $username = 'kompot';
        $testRequestHash = $this->requestHash();
        $now = Carbon::createFromDate(2022, 1, 11, 'UTC')->addHours(8)->addMinutes(12);
        $mockModel = Profile::factory()->makeOne([
            'mal_id' => $malId,
            'username' => $username,
            'modifiedAt' => new UTCDateTime($now->copy()->sub('3 days')->getTimestampMs()),
            'createdAt' => new UTCDateTime($now->copy()->sub('3 days')->getTimestampMs()),
        ]);
        $now = Carbon::now();
        Carbon::setTestNow($now);
        $updatedMockModel = Profile::factory()->makeOne([
            ...$mockModel->toArray(),
            'location' => 'North Pole',
            'modifiedAt' => new UTCDateTime(Carbon::now()->getTimestampMs()),
            'createdAt' => new UTCDateTime(Carbon::now()->getTimestampMs()),
        ]);
        [$queryBuilderMock, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        // stale record in db
        $repositoryMock->expects()->where('username', $username)->atMost()->times(3)->andReturns($queryBuilderMock);
        $queryBuilderMock->expects()->get()->andReturns(collect([
            $mockModel,
        ]));
        $repositoryMock->expects()->scrape($username)->andReturns(
            collect($updatedMockModel->toArray())->except(['request_hash', 'modifiedAt', 'createdAt'])->toArray()
        );
        // mock out update
        $queryBuilderMock->expects()->update(Mockery::any())->andReturns($malId);
        // second call to ->get() should return the updated value
        $queryBuilderMock->expects()->get()->andReturns(collect([
            $updatedMockModel,
        ]));

        $sut = new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock);
        $result = $sut->findByKey('username', $username, $testRequestHash);

        $this->assertEquals($updatedMockModel->toArray(), $result->toArray());
    }

    public function testIfFindServesExpiredDbItemOnUpstream429()
    {
        config()->set('jikan.source_circuit_breaker.failure_threshold', 1);
        Cache::flush();
        $malId = 2;
        $staleAt = Carbon::now()->sub('3 days');
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($staleAt->getTimestampMs()),
            'createdAt' => new UTCDateTime($staleAt->getTimestampMs()),
        ]);

        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect([$mockModel]));
        $repositoryMock->expects()->scrape($malId)->andThrow(new BadResponseException('429 on MAL', 429));

        $result = (new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock))
            ->find($malId, $this->requestHash());

        $this->assertTrue($result->isFallback());
        $this->assertGreaterThan(0, $result->fallbackRetryAfter());
    }

    public function testIfBreakerOpenServesStaleWithoutScraping()
    {
        config()->set('jikan.source_circuit_breaker.failure_threshold', 1);
        Cache::flush();
        app(SourceCircuitBreaker::class)->recordFailure();

        $malId = 3;
        $staleAt = Carbon::now()->sub('3 days');
        $mockModel = Anime::factory()->makeOne([
            'mal_id' => $malId,
            'modifiedAt' => new UTCDateTime($staleAt->getTimestampMs()),
            'createdAt' => new UTCDateTime($staleAt->getTimestampMs()),
        ]);

        [, $repositoryMock, $serializerMock] = $this->makeCtorArgMocks();
        $repositoryMock->expects()->getAllByMalId($malId)->andReturns(collect([$mockModel]));
        $repositoryMock->expects()->scrape($malId)->never();

        $result = (new DefaultCachedScraperService($repositoryMock, new MalClient, $serializerMock))
            ->find($malId, $this->requestHash());

        $this->assertTrue($result->isFallback());
        $this->assertGreaterThan(0, $result->fallbackRetryAfter());
    }

    public function testActiveEntityDefersOneRefreshForTwoRequests(): void
    {
        config(['jikan.entity_swr' => 86400]);
        app(CacheOptions::class)->setTtl(100);
        $row = ['mal_id' => 42, 'modifiedAt' => new UTCDateTime(now()->subSeconds(75)->getTimestampMs()), 'airing' => true];
        [$builder,$repo,$serializer] = $this->makeCtorArgMocks();
        $repo->expects()->getAllByMalId(42)->twice()->andReturn(collect([$row]));
        $repo->expects()->scrape(42)->once()->andReturn($row);
        $repo->expects()->queryByMalId(42)->andReturn($builder);
        $builder->expects()->update(Mockery::any())->andReturn(1);
        $repo->expects()->getByMalId(42)->andReturn($row);
        $service = new DefaultCachedScraperService($repo, new MalClient, $serializer);
        foreach ([1, 2] as $i) {
            $this->assertTrue($service->find(42, 'hash')->isFallback());
        }
        app(DeferredCallbackCollection::class)->invoke();
    }

    public function testEntityInvalidationLeavesOtherTablesAlone(): void
    {
        [, $repo,$serializer] = $this->makeCtorArgMocks();
        foreach (['anime', 'manga'] as $name) {
            Cache::put("scrape:miss:$name:42", 1, 60);
        }
        (new DefaultCachedScraperService($repo, new MalClient, $serializer))->invalidateEntity(42);
        $this->assertFalse(Cache::has('scrape:miss:anime:42'));
        $this->assertTrue(Cache::has('scrape:miss:manga:42'));
        $this->assertTrue(Cache::has('scrape:miss:anime:42:dirty'));
    }
}
