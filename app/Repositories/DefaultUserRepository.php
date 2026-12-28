<?php

namespace App\Repositories;

use App\Contracts\UserRepository;
use App\Profile;
use App\Storage\DocumentStore;

final class DefaultUserRepository extends DatabaseRepository implements UserRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Profile::class), fn ($x, $y) => Profile::search($x, $y));
    }
}
