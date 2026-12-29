<?php

namespace App\Services;

use App\Contracts\Repository;
use App\JikanApiModel;
use App\Search\FilterPlan;
use Laravel\Scout\Builder;

final class SearchEngineSearchService extends SearchServiceBase
{
    public function __construct(
        private readonly ScoutSearchService $scoutSearchService,
        Repository $repository
    ) {
        parent::__construct($repository);
    }

    /** @return Builder<JikanApiModel> */
    public function search(string $searchTerms, ?string $orderByFields = null, bool $sortDirectionDescending = false): Builder
    {
        $builder = $this->scoutSearchService->search($searchTerms, $orderByFields, $sortDirectionDescending);
        $engine = config('scout.driver');
        if (!in_array($engine, ['meilisearch', 'typesense'], true) || !$builder->model instanceof JikanApiModel) {
            return $builder->filter($this->filterParameters);
        }
        $meili = $engine === 'meilisearch';
        $plan = new FilterPlan($builder->model, $this->filterParameters);
        $filter = $plan->compile($meili);
        if ($filter !== '') {
            $builder->options([$meili ? 'filter' : 'filter_by' => $filter]);
        }
        if ($meili && $orderByFields) {
            foreach (explode(',', $orderByFields) as $field) {
                if (in_array($field, FilterPlan::SORT, true)) {
                    $builder->orderBy($field, $sortDirectionDescending ? 'desc' : 'asc');
                }
            }
        }

        if ($meili && $orderByFields && $orderByFields !== 'mal_id') {
            $builder->orderBy('mal_id');
        }

        return $builder;
    }
}
