<?php

namespace App\Editorial;

use App\Storage\DocumentStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\LazyCollection;
use Meilisearch\Client as Meili;
use Typesense\Client as Typesense;
use Typesense\Exceptions\ObjectAlreadyExists;

final class EditorialIndex
{
    private const SORT = ['timestamp', 'mal_id', 'views', 'comments', 'feed_order'];

    private const FILTER = ['tag_ids', 'author', 'timestamp'];

    private function name(string $family): string
    {
        return config('scout.prefix').'editorial_'.$family;
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    private function document(array $row): array
    {
        return ['id' => (string) $row['mal_id'], 'mal_id' => $row['mal_id'], 'timestamp' => $row['timestamp'] ?? 0, 'views' => (int) ($row['views'] ?? 0), 'comments' => (int) ($row['comments'] ?? 0), 'feed_order' => $row['feed_order'] ?? 2147483647, 'title' => $row['title'], 'excerpt' => $row['excerpt'] ?? '', 'author' => $row['author_username'] ?? '', 'tag_ids' => array_map('strval', array_column($row['tags'] ?? [], 'mal_id'))];
    }

    private function wait(int $task): void
    {
        if (app(Meili::class)->waitForTask($task, 30000)['status'] !== 'succeeded') {
            throw new \RuntimeException('Editorial indexing failed');
        }
    }

    public function sync(DocumentStore $store, string $family): void
    {
        $name = $this->name($family);
        $typesense = config('scout.driver') === 'typesense';
        if ($typesense) {
            $client = app(Typesense::class);
            $fields = [];
            foreach (['title', 'excerpt', 'tag_ids', 'author', ...self::SORT] as $key) {
                $fields[] = ['name' => $key, 'type' => in_array($key, self::SORT, true) ? 'int64' : ($key === 'tag_ids' ? 'string[]' : 'string'), 'facet' => in_array($key, self::FILTER, true)];
            }
            try {
                $client->getCollections()->create(['name' => $name, 'fields' => $fields]);
            } catch (ObjectAlreadyExists) {
            }
        } elseif (config('scout.driver') === 'meilisearch') {
            $this->wait(app(Meili::class)->index($name)->updateSettings(['filterableAttributes' => self::FILTER, 'sortableAttributes' => self::SORT, 'searchableAttributes' => ['title', 'excerpt']])['taskUid']);
        } else {
            return;
        }
        foreach (LazyCollection::make(static function () use ($store, $family) {
            foreach ($store->scan($family) as $document) {
                yield $document;
            }
        })->chunk(100) as $chunk) {
            $batch = [];
            foreach ($chunk as $row) {
                $batch[] = $this->document($row);
            }
            if ($typesense) {
                $results = app(Typesense::class)->getCollections()->{$name}->getDocuments()->import($batch, ['action' => 'upsert']);
                foreach ($results as $result) {
                    if (empty($result['success'])) {
                        throw new \RuntimeException('Editorial import failed');
                    }
                }
            } else {
                $this->wait(app(Meili::class)->index($name)->addDocuments($batch, 'id')['taskUid']);
            }
        }
        Cache::put($this->readyKey($family), true, 86400);
    }

    private function readyKey(string $family): string
    {
        return 'editorial:ready:'.config('scout.driver').':'.$this->name($family);
    }

    /** @param array<string,mixed> $params
     * @return array{int,list<int>}|null */
    public function search(string $family, array $params, int $page, int $limit, string $sort, string $dir): ?array
    {
        if (!Cache::get($this->readyKey($family))) {
            return null;
        }
        $name = $this->name($family);
        $ts = config('scout.driver') === 'typesense';
        $filters = [];
        foreach (['tag' => 'tag_ids', 'author' => 'author'] as $key => $field) {
            if (isset($params[$key])) {
                $v = $params[$key];
                if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $v)) {
                    return null;
                }
                $filters[] = $ts ? "$field:=$v" : "$field = \"$v\"";
            }
        }
        foreach (['start_date' => '>=', 'end_date' => '<='] as $key => $op) {
            if (isset($params[$key])) {
                $filters[] = 'timestamp'.($ts ? ':' : ' ').$op.$params[$key];
            }
        }
        if (isset($params['end_date'])) {
            $filters[] = $ts ? 'timestamp:>0' : 'timestamp > 0';
        }
        $order = ["$sort:$dir"];
        if ($sort !== 'mal_id') {
            $order[] = 'mal_id:asc';
        }
        if ($ts) {
            $options = ['q' => $params['q'], 'query_by' => 'title,excerpt', 'sort_by' => implode(',', $order), 'page' => $page, 'per_page' => $limit];
            if ($filters) {
                $options['filter_by'] = implode(' && ', $filters);
            }
            $r = app(Typesense::class)->getCollections()->{$name}->getDocuments()->search($options);

            return [(int) $r['found'], array_values(array_map(static fn ($h) => (int) $h['document']['mal_id'], $r['hits']))];
        }
        $r = app(Meili::class)->index($name)->search($params['q'], ['filter' => $filters, 'sort' => $order, 'page' => $page, 'hitsPerPage' => $limit]);

        return [(int) $r->getTotalHits(), array_map('intval', array_column($r->getHits(), 'mal_id'))];
    }
}
