<?php

namespace App\Editorial;

use App\Storage\DocumentStore;
use App\Support\SourceCircuitBreaker;
use Illuminate\Support\Facades\Cache;
use Jikan\Exception\BadResponseException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class EditorialCatalogue
{
    private const FIELDS = ['mal_id', 'url', 'title', 'date', 'author_username', 'author_url', 'forum_url', 'images', 'comments', 'views', 'excerpt', 'tags', 'related_entries', 'related_articles', 'related_news'];

    public function __construct(private DocumentStore $store, private EditorialSource $source, private SourceCircuitBreaker $breaker) {}

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    public static function present(array $row, bool $detail = false): array
    {
        $result = array_intersect_key($row, array_flip(self::FIELDS));
        if (!$detail) {
            unset($result['related_entries'],$result['related_articles'],$result['related_news']);
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function refresh(string $family, string $kind = 'recent', int $number = 1, bool $force = false): array
    {
        $key = "$family:$kind:$number";
        $old = $kind === 'detail' ? $this->store->find($family, 'mal_id', $number) : $this->store->find('editorial_feeds', 'feed_key', $key);
        $last = $old['refreshed_at'] ?? 0;
        $ttl = match ($kind) {
            'tags' => 86400,
            'detail' => (($old['timestamp'] ?? 0) > time() - 604800 ? 21600 : 604800),
            default => $family === 'news' ? 900 : 3600
        };
        if (!$force && $last > time() - $ttl) {
            return $old ?? [];
        }
        $lock = Cache::lock("editorial:$key", 120);
        if ($this->breaker->isOpen() || Cache::has('editorial:cooldown') || !$lock->get()) {
            if (!$force && $old) {
                return $old;
            }
            throw new HttpException(503, 'Editorial source temporarily unavailable');
        }
        try {
            try {
                $data = $this->source->fetch($family, $kind, $number);
            } catch (Throwable $e) {
                if ($e instanceof BadResponseException && $e->getCode() === 404) {
                    throw new HttpException(404, 'Editorial resource not found', $e);
                }
                $this->breaker->recordFailure();
                if ($e->getCode() === 429) {
                    Cache::put('editorial:cooldown', true, 300);
                }
                if (!$force && $old) {
                    report($e);

                    return $old;
                }
                throw new HttpException(503, 'Unable to refresh editorial data', $e);
            }
            $this->breaker->recordSuccess();
            $ids = [];
            foreach ($data['rows'] as $position => $item) {
                $id = $item['mal_id'] ?? null;
                if ($kind === 'tags') {
                    if (!is_string($id) || $id === '') {
                        continue;
                    }
                    $tag = array_intersect_key($item, array_flip(['name', 'type', 'description', 'url']));
                    $tag['slug'] = $id;
                    $this->store->upsert($family === 'news' ? 'news_tags' : 'article_tags', 'slug', $tag);
                } else {
                    if (!is_int($id) || $id < 1 || empty($item['title']) || ($kind === 'detail' && $id !== $number)) {
                        throw new HttpException(502, 'Invalid editorial record');
                    }
                    $saved = $this->save($family, $kind, $item, $number, $position);
                    if ($kind === 'detail') {
                        return $saved;
                    }
                }
                $ids[$id] = true;
            }
            if (!$ids && ($number === 1 || $kind === 'detail')) {
                throw new HttpException(502, 'Empty editorial source');
            }
            $feed = ['feed_key' => $key, 'ids' => array_keys($ids), 'more' => $data['more'], 'refreshed_at' => time()];
            $this->store->upsert('editorial_feeds', 'feed_key', $feed);

            return $feed;
        } finally {
            $lock->release();
        }
    }

    /** @param array<string,mixed> $item
     * @return array<string,mixed> */
    private function save(string $family, string $kind, array $item, int $page, int $position): array
    {
        $id = $item['mal_id'];

        return Cache::lock("editorial:write:$family:$id", 30)->block(5, function () use ($family, $kind, $item, $page, $position, $id) {
            $row = $this->store->find($family, 'mal_id', $id) ?? [];
            unset($row['_id'],$row['id']);
            $patch = array_filter(self::present($item, true), static fn ($value) => $value !== null);
            // Tagged and recent listings often expose only a subset of the tags.
            $tags = array_column($row['tags'] ?? [], null, 'mal_id');
            foreach ($patch['tags'] ?? [] as $tag) {
                if (isset($tag['mal_id'])) {
                    $tags[$tag['mal_id']] = $tag;
                }
            }
            if (str_starts_with($kind, 'tag:')) {
                $slug = substr($kind, 4);
                $tags[$slug] ??= ['mal_id' => $slug];
            }
            $patch['tags'] = array_values($tags);
            $row = array_replace($row, $patch);
            if ($kind === 'detail') {
                $row['refreshed_at'] = time();
            }
            if ($kind === 'recent') {
                $row['feed_order'] = ($page - 1) * 1000 + $position;
            }
            $row['feed_order'] ??= 2147483647;
            $row['timestamp'] = isset($row['date']) ? strtotime($row['date']) ?: 0 : 0;
            $this->store->upsert($family, 'mal_id', $row);

            return $row;
        });
    }
}
