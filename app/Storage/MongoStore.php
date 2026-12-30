<?php

namespace App\Storage;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;

final class MongoStore implements DocumentStore
{
    public function query(string $family): Builder
    {
        return is_subclass_of($family, Model::class) ? $family::query() : DB::connection('mongodb')->table($family);
    }

    private function collection(string $family): Collection
    {
        /** @var Connection $db */
        $db = DB::connection('mongodb');

        return $db->getDatabase()->selectCollection($family, ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]);
    }

    public function find(string $family, string $key, int|string $id): ?array
    {
        $row = $this->collection($family)->findOne([$key => $id]);

        return $row === null ? null : (array) $row;
    }

    public function findMany(string $family, string $key, array $ids): iterable
    {
        foreach ($this->collection($family)->find([$key => ['$in' => $ids]]) as $row) {
            yield (array) $row;
        }
    }

    public function upsert(string $family, string $key, array $document): void
    {
        $id = $document[$key] ?? throw new \InvalidArgumentException('Missing document key');
        unset($document['_id']);
        $this->collection($family)->updateOne([$key => $id], ['$set' => $document], ['upsert' => true]);
    }

    public function count(string $family): int
    {
        return $this->collection($family)->countDocuments();
    }

    public function expire(string $family, string $field, int $before): void
    {
        $this->collection($family)->deleteMany([$field => ['$lt' => $before]]);
    }

    public function scan(string $family, bool $freshnessOnly = false): iterable
    {
        $options = ['sort' => ['_id' => 1], 'batchSize' => 250];
        if ($freshnessOnly) {
            $options['projection'] = ['_id' => 0, 'mal_id' => 1, 'modifiedAt' => 1, 'updated_at' => 1];
        }
        foreach ($this->collection($family)->find([], $options) as $row) {
            yield (array) $row;
        }
    }
}
