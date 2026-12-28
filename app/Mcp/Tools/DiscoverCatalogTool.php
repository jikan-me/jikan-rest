<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\V4ApiClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('discover_catalog')]
#[Description('Browse the first page of rankings, seasonal releases, recommendations or genres. Choose a feed and request up to 25 cards.')]
#[IsReadOnly]
#[IsIdempotent]
final class DiscoverCatalogTool extends Tool
{
    private const FEEDS = ['top/anime', 'top/manga', 'top/people', 'top/characters', 'seasons/now', 'seasons/upcoming', 'recommendations/anime', 'recommendations/manga', 'genres/anime', 'genres/manga'];

    public function __construct(
        private readonly V4ApiClient $api,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $args = $request->validate([
            'feed' => ['required', 'string', 'in:'.implode(',', self::FEEDS)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:25'],
        ]);
        $result = $this->api->get('/v4/'.$args['feed'], []);
        $data = data_get($result['body'], 'data');
        if ($result['status'] !== 200 || !is_array($data)) {
            return Response::error(V4ApiClient::errorMessage($result, 'Discovery feed unavailable.'));
        }
        $items = [];
        foreach (array_slice($data, 0, $args['limit'] ?? 10) as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['entry']) && is_array($row['entry'])) {
                $items[] = ['entry' => array_map(self::card(...), array_values(array_filter(array_slice($row['entry'], 0, 2), 'is_array')))];
            } else {
                $items[] = self::card($row);
            }
        }

        return Response::structured(['count' => count($items), 'items' => $items]);
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function card(array $row): array
    {
        return array_intersect_key($row, array_flip(['mal_id', 'title', 'name', 'url', 'score', 'rank', 'favorites', 'type', 'count']));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['feed' => $schema->string()->enum(self::FEEDS)->required(), 'limit' => $schema->integer()->min(1)->max(25)->default(10)];
    }
}
