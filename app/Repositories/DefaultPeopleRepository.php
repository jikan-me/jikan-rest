<?php

namespace App\Repositories;

use App\Contracts\PeopleRepository;
use App\Person;
use App\Storage\DocumentStore;
use Illuminate\Contracts\Database\Query\Builder as EloquentBuilder;
use Laravel\Scout\Builder;
use Laravel\Scout\Builder as ScoutBuilder;

class DefaultPeopleRepository extends DatabaseRepository implements PeopleRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Person::class), fn ($x, $y) => Person::search($x, $y));
    }

    /**
     * @return EloquentBuilder|Builder<Person>
     */
    public function topPeople(): EloquentBuilder|ScoutBuilder
    {
        return $this->queryable()->whereNotNull('member_favorites')
            ->where('member_favorites', '>', 0)
            ->orderBy('member_favorites', 'desc');
    }
}
