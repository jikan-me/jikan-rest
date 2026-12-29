<?php

namespace App\Http\Controllers\V4DB;

use App\Editorial\EditorialCatalogue;
use App\Editorial\EditorialQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'editorial_tag', type: 'object', properties: [
    new OA\Property(property: 'mal_id', type: 'string'),
    new OA\Property(property: 'url', type: 'string'),
    new OA\Property(property: 'name', type: 'string'),
    new OA\Property(property: 'type', type: 'string'),
    new OA\Property(property: 'description', type: 'string')])]
#[OA\Schema(schema: 'editorial_news', type: 'object', properties: [
    new OA\Property(property: 'mal_id', type: 'integer'),
    new OA\Property(property: 'url', type: 'string'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'excerpt', type: 'string'),
    new OA\Property(property: 'date', type: 'string'),
    new OA\Property(property: 'author_username', type: 'string'),
    new OA\Property(property: 'author_url', type: 'string'),
    new OA\Property(property: 'images', type: 'object'),
    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag')),
    new OA\Property(property: 'comments', type: 'integer'),
    new OA\Property(property: 'forum_url', type: 'string')])]
#[OA\Schema(schema: 'editorial_news_detail', type: 'object', properties: [
    new OA\Property(property: 'mal_id', type: 'integer'),
    new OA\Property(property: 'url', type: 'string'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'excerpt', type: 'string'),
    new OA\Property(property: 'date', type: 'string'),
    new OA\Property(property: 'author_username', type: 'string'),
    new OA\Property(property: 'author_url', type: 'string'),
    new OA\Property(property: 'images', type: 'object'),
    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag')),
    new OA\Property(property: 'comments', type: 'integer'),
    new OA\Property(property: 'forum_url', type: 'string'),
    new OA\Property(property: 'related_entries', type: 'array', items: new OA\Items(type: 'object')),
    new OA\Property(property: 'related_news', type: 'array', items: new OA\Items(type: 'object'))])]
#[OA\Schema(schema: 'editorial_articles', type: 'object', properties: [
    new OA\Property(property: 'mal_id', type: 'integer'),
    new OA\Property(property: 'url', type: 'string'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'excerpt', type: 'string'),
    new OA\Property(property: 'date', type: 'string'),
    new OA\Property(property: 'author_username', type: 'string'),
    new OA\Property(property: 'author_url', type: 'string'),
    new OA\Property(property: 'images', type: 'object'),
    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag')),
    new OA\Property(property: 'views', type: 'integer')])]
#[OA\Schema(schema: 'editorial_articles_detail', type: 'object', properties: [
    new OA\Property(property: 'mal_id', type: 'integer'),
    new OA\Property(property: 'url', type: 'string'),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'excerpt', type: 'string'),
    new OA\Property(property: 'date', type: 'string'),
    new OA\Property(property: 'author_username', type: 'string'),
    new OA\Property(property: 'author_url', type: 'string'),
    new OA\Property(property: 'images', type: 'object'),
    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag')),
    new OA\Property(property: 'views', type: 'integer'),
    new OA\Property(property: 'related_entries', type: 'array', items: new OA\Items(type: 'object')),
    new OA\Property(property: 'related_articles', type: 'array', items: new OA\Items(type: 'object'))])]
final class EditorialController
{
    public function __construct(private EditorialCatalogue $catalogue, private EditorialQuery $query) {}

    #[OA\Get(path: '/news', operationId: 'getNews', summary: 'Browse locally indexed news', tags: ['news'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'tag', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 120)), new OA\Parameter(name: 'author', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 10000)), new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 25)), new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'order_by', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['date', 'mal_id', 'comments'])), new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc']))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/pagination'), new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_news'))])])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function news(Request $request): JsonResponse
    {
        return $this->listing($request, 'news');
    }

    #[OA\Get(path: '/news/tags', operationId: 'getNewsTags', summary: 'List news tags', tags: ['news'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag'))])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function newsTags(): JsonResponse
    {
        $feed = $this->catalogue->refresh('news', 'tags');

        return response()->json(['data' => $this->query->tags('news', $feed['ids'])]);
    }

    #[OA\Get(path: '/news/tags/{tag}', operationId: 'getNewsByTag', summary: 'Browse news by tag', tags: ['news'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'tag', in: 'path', required: true, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 120)), new OA\Parameter(name: 'author', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 10000)), new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 25)), new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'order_by', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['date', 'mal_id', 'comments'])), new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc']))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/pagination'), new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_news'))])])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function newsByTag(Request $request, string $tag): JsonResponse
    {
        return $this->listing($request, 'news', $tag);
    }

    #[OA\Get(path: '/news/{id}', operationId: 'getNewsDetail', summary: 'Get news metadata by MAL ID', tags: ['news'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/editorial_news_detail')])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function newsDetail(int $id): JsonResponse
    {
        return response()->json(['data' => EditorialCatalogue::present($this->catalogue->refresh('news', 'detail', $id), true)]);
    }

    #[OA\Get(path: '/articles', operationId: 'getArticles', summary: 'Browse locally indexed articles', tags: ['articles'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'tag', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 120)), new OA\Parameter(name: 'author', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 10000)), new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 25)), new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'order_by', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['date', 'mal_id', 'views'])), new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc']))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/pagination'), new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_articles'))])])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function articles(Request $request): JsonResponse
    {
        return $this->listing($request, 'articles');
    }

    #[OA\Get(path: '/articles/tags', operationId: 'getArticlesTags', summary: 'List articles tags', tags: ['articles'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_tag'))])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function articlesTags(): JsonResponse
    {
        $feed = $this->catalogue->refresh('articles', 'tags');

        return response()->json(['data' => $this->query->tags('articles', $feed['ids'])]);
    }

    #[OA\Get(path: '/articles/tags/{tag}', operationId: 'getArticlesByTag', summary: 'Browse articles by tag', tags: ['articles'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'tag', in: 'path', required: true, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 120)), new OA\Parameter(name: 'author', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 10000)), new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 25)), new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'order_by', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['date', 'mal_id', 'views'])), new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc']))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/pagination'), new OA\Schema(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_articles'))])])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function articlesByTag(Request $request, string $tag): JsonResponse
    {
        return $this->listing($request, 'articles', $tag);
    }

    #[OA\Get(path: '/articles/pinned', operationId: 'getArticlesPinned', summary: 'Pinned featured articles', tags: ['articles'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/editorial_articles'))])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function articlesPinned(): JsonResponse
    {
        $feed = $this->catalogue->refresh('articles', 'pinned');

        return response()->json(['data' => $this->query->ordered('articles', $feed['ids'])]);
    }

    #[OA\Get(path: '/articles/{id}', operationId: 'getArticlesDetail', summary: 'Get articles metadata by MAL ID', tags: ['articles'], description: 'Metadata only. Search, filtering and totals cover locally ingested records. Use the original URL to read the full publication.', parameters: [new OA\Parameter(name: 'fields', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))], responses: [
        new OA\Response(response: 200, description: 'Editorial metadata', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/editorial_articles_detail')])),
        new OA\Response(response: 400, description: 'Invalid request'),
        new OA\Response(response: 404, description: 'Resource missing'),
        new OA\Response(response: 503, description: 'Source unavailable and no cached record'),
    ])]
    public function articlesDetail(int $id): JsonResponse
    {
        return response()->json(['data' => EditorialCatalogue::present($this->catalogue->refresh('articles', 'detail', $id), true)]);
    }

    private function listing(Request $request, string $family, ?string $tag = null): JsonResponse
    {
        $rules = ['q' => 'sometimes|required|string|max:120', 'tag' => 'sometimes|required|string|max:100', 'author' => 'sometimes|required|string|max:100',
            'page' => 'sometimes|integer|min:1|max:10000', 'limit' => 'sometimes|integer|min:1|max:25',
            'order_by' => ['sometimes', Rule::in(['date', 'mal_id', $family === 'news' ? 'comments' : 'views'])], 'sort' => 'sometimes|in:asc,desc',
            'start_date' => 'sometimes|date_format:Y-m-d', 'end_date' => 'sometimes|date_format:Y-m-d'.($request->has('start_date') ? '|after_or_equal:start_date' : '')];
        $params = $request->validate($rules);
        if ($tag !== null) {
            $params['tag'] = $tag;
        }
        $this->catalogue->refresh($family);

        return response()->json($this->query->listing($family, $params))->header('X-Jikan-Coverage', 'local-catalogue');
    }
}
