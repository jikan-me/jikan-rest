<?php

namespace App\Repositories;

use App\Contracts\MagazineRepository;
use App\Magazine;
use App\Storage\DocumentStore;

final class DefaultMagazineRepository extends DatabaseRepository implements MagazineRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Magazine::class), fn ($x, $y) => Magazine::search($x, $y));
    }
}
