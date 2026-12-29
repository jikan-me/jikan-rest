<?php

namespace Tests\Integration;

use App\Editorial\EditorialSource;
use App\Storage\DocumentStore;
use App\Testing\SyntheticMongoDbTransaction;
use Illuminate\Support\Facades\Storage;
use Jikan\Parser\Article\ArticleTagsParser;
use Jikan\Parser\News\NewsTagsParser;
use Symfony\Component\DomCrawler\Crawler;
use Tests\TestCase;

final class EditorialIngestionTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public function testArchiveTagShapes(): void
    {
        $source = new EditorialSource;
        $n = new NewsTagsParser(new Crawler('<div class="content-left"><div class="pt16"><h2 class="news-tags-header">Anime</h2><table><tbody><tr><td class="tag-name"><span><a href="https://myanimelist.net/news/tag/new_anime">New Anime</a></span></td><td class="tag-description">News</td></tr></tbody></table></div></div>'));
        self::assertSame('new_anime', $source->metadata($n->getModel()[0])['mal_id']);
        $a = new ArticleTagsParser(new Crawler('<div class="news-tags-table"><div class="tag-list-col"><div class="tag-list"><a href="https://myanimelist.net/featured/tag/interview">Interview</a></div></div></div>'));
        self::assertSame('interview', $source->metadata($a->getModel()[0])['mal_id']);
    }

    public function testResumeAndPreserveDetail(): void
    {
        Storage::fake();
        $source = $this->mock(EditorialSource::class);
        $row = ['mal_id' => 7, 'title' => 'Hello', 'content' => 'private body'];
        $source->shouldReceive('fetch')->with('news', 'detail', 7)->once()->andReturn(['rows' => [$row + ['related_entries' => [['mal_id' => 3]]]], 'more' => false]);
        $source->shouldReceive('fetch')->with('news', 'recent', 1)->once()->andReturn(['rows' => [$row + ['excerpt' => 'Brief'], $row], 'more' => true]);
        $source->shouldReceive('fetch')->with('news', 'recent', 2)->once()->andThrow(new \RuntimeException('offline'));
        $source->shouldReceive('fetch')->with('news', 'recent', 2)->once()->andReturn(['rows' => [], 'more' => false]);
        $this->artisan('indexer:news --id=7')->assertSuccessful();
        $this->artisan('indexer:news --pages=2')->assertFailed();
        $this->artisan('indexer:news --resume')->assertSuccessful();
        $db = app(DocumentStore::class);
        self::assertSame(1, $db->count('news'));
        $record = $db->find('news', 'mal_id', 7);
        self::assertArrayNotHasKey('content', $record);
        self::assertSame(3, $record['related_entries'][0]['mal_id']);
        self::assertSame('Brief', $record['excerpt']);
        Storage::assertMissing('indexer/editorial-news.json');
    }
}
