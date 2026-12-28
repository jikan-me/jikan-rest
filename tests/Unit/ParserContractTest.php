<?php

namespace Tests\Unit;

use Jikan\Parser\Anime\AnimeParser;
use Jikan\Parser\Manga\MangaParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

final class ParserContractTest extends TestCase
{
    public static function pages(): array
    {
        return [['anime', 1, 'Cowboy Bebop', 'p'], ['manga', 2, 'Berserk', 'span']];
    }

    #[DataProvider('pages')]
    public function testArchivedAndOptionalLivePage(string $family, int $id, string $title, string $tag): void
    {
        $fixture = file_get_contents(__DIR__.'/../Fixtures/parser/'.$family.'.html');
        $this->assertSame([$id, $title, 'Fixture &amp; text'], $this->readPage($family, $fixture, $tag));
        if (getenv('JIKAN_LIVE_CANARY') !== '1') {
            return;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 15, 'follow_location' => 0, 'user_agent' => 'Jikan parser health check']]);
        $url = (new Crawler($fixture))->filter('meta[property="og:url"]')->attr('content');
        $this->assertStringStartsWith('https://myanimelist.net/'.$family.'/'.$id.'/', $url);
        $html = @file_get_contents($url, false, $ctx);
        $this->assertIsString($html, "$family upstream unavailable. Check response status before treating this as parser drift.");
        [$actualId,$actualTitle,$synopsis] = $this->readPage($family, $html, $tag);
        $this->assertSame($id, $actualId);
        $this->assertNotEmpty(trim($actualTitle));
        $this->assertNotEmpty($synopsis);
    }

    private function readPage(string $family, string $html, string $tag): array
    {
        $nodes = new Crawler($html);
        foreach (['meta[property="og:title"]', 'meta[property="og:url"]', $tag.'[itemprop="description"]'] as $selector) {
            $this->assertCount(1, $nodes->filter($selector), "$family structure changed at $selector");
        }
        if ($family === 'anime') {
            $parser = new AnimeParser($nodes);

            return [$parser->getId(), $parser->getTitle(), $parser->getSynopsis()];
        }
        $parser = new MangaParser($nodes);

        return [$parser->getMangaId(), $parser->getMangaTitle(), $parser->getMangaSynopsis()];
    }
}
