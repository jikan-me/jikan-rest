<?php

namespace Tests\Integration;

use App\Anime;
use App\Character;
use App\Club;
use App\Manga;
use App\Person;
use App\Producers;
use App\Testing\SyntheticMongoDbTransaction;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StorageContractTest extends TestCase
{
    use SyntheticMongoDbTransaction;

    public static function resources(): array
    {
        return [['anime', Anime::class], ['manga', Manga::class], ['characters', Character::class], ['people', Person::class], ['clubs', Club::class], ['producers', Producers::class]];
    }

    #[DataProvider('resources')]
    public function testPageAndBatchContract(string $family, string $model): void
    {
        foreach ([3, 1, 2] as $id) {
            $model::factory()->createOne(['mal_id' => $id, 'approved' => true]);
        }
        $spec = json_decode(file_get_contents(base_path('storage/api-docs/api-docs.json')), true, 512, JSON_THROW_ON_ERROR);
        $schema = $spec['paths']['/'.$family]['get']['responses']['200']['content']['application/json']['schema'];
        foreach ([1 => [1, 2], 2 => [3]] as $page => $ids) {
            $body = $this->getJson("/v4/$family?limit=2&page=$page&fields=mal_id")->assertOk()->json();
            $this->assertSame($ids, array_column($body['data'], 'mal_id'));
            $this->assertSame(2, $body['pagination']['last_visible_page']);
            $this->assertSame($page === 1, $body['pagination']['has_next_page']);
            if (isset($body['pagination']['items'])) {
                $this->assertSame($page, $body['pagination']['current_page']);
                $this->assertSame(3, $body['pagination']['items']['total']);
                $this->assertSame(count($ids), $body['pagination']['items']['count']);
            }
            $this->checkSchema($spec, $schema, $body);
        }
        $this->getJson("/v4/$family?ids=3,1&fields=mal_id")->assertOk()->assertJsonPath('data', [['mal_id' => 3], ['mal_id' => 1]]);
        $this->getJson("/v4/$family?ids=1,,2")->assertBadRequest();
    }

    private function checkSchema(array $spec, array $schema, mixed $value): void
    {
        if (isset($schema['$ref'])) {
            $this->checkSchema($spec, $spec['components']['schemas'][basename($schema['$ref'])], $value);

            return;
        }
        foreach ($schema['allOf'] ?? [] as $part) {
            $this->checkSchema($spec, $part, $value);
        }
        if ($value === null && ($schema['nullable'] ?? false)) {
            return;
        }
        if (!isset($schema['type'])) {
            return;
        }
        switch ($schema['type']) {
            case 'array':
                $this->assertIsList($value);
                foreach ($value as $child) {
                    $this->checkSchema($spec, $schema['items'], $child);
                }
                break;
            case 'object':
                $this->assertIsArray($value);
                foreach ($schema['required'] ?? [] as $field) {
                    $this->assertArrayHasKey($field, $value);
                }
                foreach (array_intersect_key($schema['properties'] ?? [], $value) as $name => $child) {
                    $this->checkSchema($spec, $child, $value[$name]);
                }
                break;
            case 'integer':$this->assertIsInt($value);
                break;
            case 'boolean':$this->assertIsBool($value);
                break;
            case 'string':$this->assertIsString($value);
                break;
            case 'number':$this->assertTrue(is_float($value) || is_int($value));
                break;
            default:$this->fail('Unsupported schema type');
        }
    }
}
