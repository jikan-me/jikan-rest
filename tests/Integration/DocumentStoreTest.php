<?php

namespace Tests\Integration;

use App\Storage\DocumentStore;
use MongoDB\BSON\UTCDateTime;
use Tests\TestCase;

final class DocumentStoreTest extends TestCase
{
    public function testBatchPreservesIdentityAndDateFormat(): void
    {
        $store = app(DocumentStore::class);
        $id = 9321167;
        $store->query('people')->where('mal_id', $id)->delete();
        try {
            $store->upsert('people', 'mal_id', ['mal_id' => $id, 'name' => 'Parity', 'images' => [], 'modifiedAt' => new UTCDateTime(1740000000123)]);
            $person = $this->getJson('/v4/people?ids='.$id)->assertOk()->json('data.0');
            $this->assertSame($id, $person['mal_id']);
            $this->assertNotEmpty($person['id']);
            $this->assertSame('2025-02-19T21:20:00.123000Z', $person['modifiedAt']);
        } finally {
            $store->query('people')->where('mal_id', $id)->delete();
        }
    }

    public function testIdentityBatchAndExpiry(): void
    {
        $store = app(DocumentStore::class);
        $family = 'jikan_storage_fixture';
        $store->query($family)->delete();
        foreach ([1, 2, 1] as $id) {
            $store->upsert($family, 'mal_id', ['mal_id' => $id, 'title' => '雪', 'timestamp' => $id, 'data' => [null, 1.5, false]]);
        }
        $this->assertSame(2, $store->count($family));
        $this->assertSame([null, 1.5, false], $store->find($family, 'mal_id', 1)['data']);
        $this->assertCount(2, iterator_to_array($store->findMany($family, 'mal_id', [1, 2])));
        $store->expire($family, 'timestamp', 2);
        $this->assertNull($store->find($family, 'mal_id', 1));
        $store->query($family)->delete();
    }
}
