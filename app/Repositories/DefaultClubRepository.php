<?php

namespace App\Repositories;

use App\Club;
use App\Contracts\ClubRepository;
use App\Storage\DocumentStore;

final class DefaultClubRepository extends DatabaseRepository implements ClubRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Club::class), fn ($x, $y) => Club::search($x, $y));
    }
}
