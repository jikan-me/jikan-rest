<?php

namespace App\Repositories;

use App\Contracts\ProducerRepository;
use App\Producers;
use App\Storage\DocumentStore;

final class DefaultProducerRepository extends DatabaseRepository implements ProducerRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Producers::class), fn ($x, $y) => Producers::search($x, $y));
    }
}
