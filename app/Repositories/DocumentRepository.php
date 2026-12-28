<?php

namespace App\Repositories;

use App\Storage\DocumentStore;

/**
 * Represents a table in the document database which doesn't have a model representation in the code base.
 */
final class DocumentRepository extends DatabaseRepository
{
    private string $tableName;

    public function __construct(string $tableName)
    {
        parent::__construct(fn () => app(DocumentStore::class)->query($tableName), fn ($x, $y) => throw new \Exception('Not supported'));
        $this->tableName = $tableName;
    }

    /**
     * @return array<string, mixed>
     */
    public function scrape(int|string $id): array
    {
        throw new \Exception('Not supported');
    }

    public function tableName(): string
    {
        return $this->tableName;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function insert(array $attributes): bool
    {
        // override the parent method, because these records are not search indexed
        return $this->queryable(true)->insert($attributes);
    }

    public function createEntity()
    {
        throw new \Exception('Not supported');
    }
}
