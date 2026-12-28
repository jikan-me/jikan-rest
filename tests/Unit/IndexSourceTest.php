<?php

namespace Tests\Unit;

use App\Console\Commands\Indexer\IndexSource;
use PHPUnit\Framework\TestCase;

final class IndexSourceTest extends TestCase
{
    public function testReadsLists(): void
    {
        $this->assertSame([42], IndexSource::read('data://text/plain,%5B42%5D'));
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(\JsonException::class);
        IndexSource::read('data://text/plain,broken');
    }

    public function testRejectsScalar(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        IndexSource::read('data://text/plain,null');
    }
}
