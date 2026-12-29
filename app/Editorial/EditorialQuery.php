<?php

namespace App\Editorial;

use App\Storage\DocumentStore;
use Illuminate\Support\Facades\Log;
use MongoDB\BSON\Regex;

final class EditorialQuery
{
    public function __construct(private DocumentStore $store, private EditorialIndex $index) {}

    /** @param array<string,mixed> $params
     * @return array{data:list<array<string,mixed>>,pagination:array<string,mixed>} */
    public function listing(string $family, array $params): array
    {
        $page = (int) ($params['page'] ?? 1);
        $limit = (int) ($params['limit'] ?? 25);
        $sort = $params['order_by'] ?? ($family === 'articles' ? 'feed_order' : 'date');
        if ($sort === 'date') {
            $sort = 'timestamp';
        }
        $dir = $params['sort'] ?? ($sort === 'feed_order' ? 'asc' : 'desc');
        foreach (['start_date', 'end_date'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = strtotime($params[$key].' UTC') + ($key === 'end_date' ? 86399 : 0);
            }
        }
        $engine = null;
        if (isset($params['q'])) {
            try {
                $engine = $this->index->search($family, $params, $page, $limit, $sort, $dir);
            } catch (\Exception $e) {
                Log::warning('Editorial index unavailable', ['exception' => $e::class]);
            }
        }
        if ($engine !== null) {
            [$total,$ids] = $engine;
            $items = $this->ordered($family, $ids);
        } else {
            $query = $this->store->query($family);
            if (isset($params['tag'])) {
                $query->where('tags.mal_id', '=', $params['tag']);
            }
            if (isset($params['author'])) {
                $query->where('author_username', '=', $params['author']);
            }
            if (isset($params['start_date'])) {
                $query->where('timestamp', '>=', $params['start_date']);
            }
            if (isset($params['end_date'])) {
                $query->where('timestamp', '>', 0)->where('timestamp', '<=', $params['end_date']);
            }
            if (isset($params['q'])) {
                $text = $params['q'];
                if (config('database.default') === 'mongodb') {
                    $pattern = new Regex(preg_quote($text), 'i');
                    $query->where(function ($group) use ($pattern) {
                        $group->whereRaw(['$or' => [['title' => $pattern], ['excerpt' => $pattern]]]);
                    });
                } else {
                    $query->where(function ($group) use ($text) {
                        $group->where('title', 'like', "%$text%")->orWhere('excerpt', 'like', "%$text%");
                    });
                }
            }
            $total = $query->count();
            $query->orderBy($sort, $dir);
            if ($sort !== 'mal_id') {
                $query->orderBy('mal_id');
            }
            $items = [];
            foreach ($query->forPage($page, $limit)->get() as $row) {
                $items[] = EditorialCatalogue::present((array) $row);
            }
        }
        $last = max(1, (int) ceil($total / $limit));

        return ['data' => $items, 'pagination' => ['current_page' => $page, 'last_visible_page' => $last, 'has_next_page' => $page < $last, 'items' => ['count' => count($items), 'total' => $total, 'per_page' => $limit]]];
    }

    /** @param list<int> $ids
     * @return list<array<string,mixed>> */
    public function ordered(string $family, array $ids): array
    {
        $map = [];
        foreach ($this->store->findMany($family, 'mal_id', $ids) as $row) {
            $map[$row['mal_id']] = EditorialCatalogue::present($row);
        }
        $out = [];
        foreach (array_unique($ids) as $id) {
            if (isset($map[$id])) {
                $out[] = $map[$id];
            }
        }

        return $out;
    }

    /** @param list<string> $slugs
     * @return list<array<string,mixed>> */
    public function tags(string $family, array $slugs): array
    {
        $map = [];
        foreach (array_chunk($slugs, 400) as $batch) {
            foreach ($this->store->findMany($family === 'news' ? 'news_tags' : 'article_tags', 'slug', $batch) as $row) {
                $map[$row['slug']] = ['mal_id' => $row['slug']] + array_intersect_key($row, array_flip(['name', 'url', 'description', 'type']));
            }
        }

        return array_values(array_replace(array_fill_keys($slugs, []), $map));
    }
}
