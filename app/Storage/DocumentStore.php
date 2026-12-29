<?php

namespace App\Storage;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;

interface DocumentStore
{
    /** @param class-string<Model>|string $family */
    public function query(string $family): Builder;

    /** @return array<string,mixed>|null
     * @phpstan-impure */
    public function find(string $family, string $key, int|string $id): ?array;

    /** @param list<int|string> $ids
     * @return iterable<array<string,mixed>> */
    public function findMany(string $family, string $key, array $ids): iterable;

    /** @param array<string,mixed> $document */
    public function upsert(string $family, string $key, array $document): void;

    public function count(string $family): int;

    public function expire(string $family, string $field, int $before): void;

    /** @return iterable<array<string,mixed>> */
    public function scan(string $family, bool $freshnessOnly = false): iterable;
}
