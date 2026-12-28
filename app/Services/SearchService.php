<?php

namespace App\Services;

use App\JikanApiModel;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder;

interface SearchService
{
    /** @return Builder<JikanApiModel>|\Illuminate\Database\Eloquent\Builder<JikanApiModel> */
    public function search(string $searchTerms, ?string $orderByFields = null, bool $sortDirectionDescending = false): Builder|\Illuminate\Database\Eloquent\Builder;

    /** @param Collection<array-key,mixed> $requestParameters */
    public function setFilterParameters(Collection $requestParameters): self;

    /** @return Builder<JikanApiModel>|\Illuminate\Database\Eloquent\Builder<JikanApiModel> */
    public function query(): Builder|\Illuminate\Database\Eloquent\Builder;
}
