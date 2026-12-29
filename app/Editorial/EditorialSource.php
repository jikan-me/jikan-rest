<?php

namespace App\Editorial;

use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Article\ArticleRequest;
use Jikan\Request\Article\ArticlesByTagRequest;
use Jikan\Request\Article\ArticleTagsRequest;
use Jikan\Request\Article\PinnedArticlesRequest;
use Jikan\Request\Article\RecentArticleRequest;
use Jikan\Request\News\NewsByTagRequest;
use Jikan\Request\News\NewsRequest;
use Jikan\Request\News\NewsTagsRequest;
use Jikan\Request\News\RecentNewsRequest;

class EditorialSource
{
    /** @return array{rows:list<array<string,mixed>>,more:bool} */
    public function fetch(string $family, string $kind, int $number): array
    {
        /** @var MalClient $client */
        $client = app('JikanParser');
        $news = $family === 'news';
        if (preg_match('/^tag:([A-Za-z0-9_-]{1,100})$/D', $kind, $match)) {
            $result = $news ? $client->getNewsByTag(new NewsByTagRequest($match[1], $number)) : $client->getArticlesByTag(new ArticlesByTagRequest($match[1], $number));
        } else {
            $result = match ($kind) {
                'detail' => $news ? $client->getNews(new NewsRequest($number)) : $client->getArticle(new ArticleRequest($number)),
                'tags' => $news ? $client->getNewsTags(new NewsTagsRequest) : $client->getArticleTags(new ArticleTagsRequest),
                'pinned' => $client->getPinnedArticles(new PinnedArticlesRequest),
                'recent' => $news ? $client->getRecentNews(new RecentNewsRequest($number)) : $client->getRecentArticles(new RecentArticleRequest($number)),
                default => throw new \InvalidArgumentException('Unknown editorial operation')
            };
        }
        $items = is_array($result) ? $result : (method_exists($result, 'getResults') ? $result->getResults() : [$result]);
        $rows = [];
        foreach ($items as $item) {
            $rows[] = $this->metadata($item);
        }

        return ['rows' => $rows, 'more' => is_object($result) && method_exists($result, 'hasNextPage') && $result->hasNextPage()];
    }

    /** @return array<string,mixed> */
    public function metadata(object $item): array
    {
        $row = app('SerializerV4')->toArray($item);
        unset($row['content']);

        return $row;
    }
}
