<?php

namespace Tests\Integration;

use App\Storage\DocumentStore;
use Tests\TestCase;

final class DocumentStoreTest extends TestCase
{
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
