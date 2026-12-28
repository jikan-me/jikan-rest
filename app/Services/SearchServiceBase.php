<?php

namespace App\Services;

use App\Contracts\Repository;
use App\JikanApiModel;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder;

abstract class SearchServiceBase implements SearchService
{
    /** @var Collection<array-key,mixed> */
    protected Collection $filterParameters;

    /** @param Repository<JikanApiModel> $repository */
    public function __construct(protected readonly Repository $repository) {}

    /** @param Collection<array-key,mixed> $requestParameters */
    public function setFilterParameters(Collection $requestParameters): SearchService
    {
        $this->filterParameters = $requestParameters;

        return $this;
    }

    /** @return Builder<JikanApiModel>|\Illuminate\Database\Eloquent\Builder<JikanApiModel> */
    public function query(): Builder|\Illuminate\Database\Eloquent\Builder
    {
        $builder = $this->repository->filter($this->filterParameters);
        if (!$builder instanceof Builder && !$builder instanceof \Illuminate\Database\Eloquent\Builder) {
            throw new \LogicException('Search requires an Eloquent or Scout builder');
        }

        return $builder;
    }
}
