<?php

namespace App\Services;

use App\JikanApiModel;
use App\Storage\DocumentQuery;
use Illuminate\Database\Eloquent\Builder;
use MongoDB\Laravel\Query\Builder as MongoBuilder;

final class MongoSearchService extends SearchServiceBase
{
    public function search(string $searchTerms, ?string $orderByFields = null, bool $sortDirectionDescending = false): Builder
    {
        /**
         * @var MongoBuilder $query
         */
        $query = $this->query();

        if (config('database.default') !== 'mongodb') {
            $sql = $this->query();
            if (!$sql instanceof Builder || !($base = $sql->getQuery()) instanceof DocumentQuery) {
                throw new \LogicException('Expected SQL query');
            }
            $base->textSearch($searchTerms);
            if ($orderByFields !== null) {
                foreach (explode(',', $orderByFields) as $field) {
                    $sql->orderBy($field, $sortDirectionDescending ? 'desc' : 'asc');
                }
            }

            return $sql;
        }
        /** @noinspection PhpParamsInspection */
        $builder = $query->whereRaw([
            '$text' => [
                '$search' => $searchTerms,
            ],
        ], [
            'textMatchScore' => [
                '$meta' => 'textScore',
            ],
        ])->orderBy('textMatchScore', 'desc');

        if ($orderByFields !== null) {
            $order = explode(',', $orderByFields);
            foreach ($order as $o) {
                $builder = $builder->orderBy($o, $sortDirectionDescending ? 'desc' : 'asc');
            }
        }

        /** @var \MongoDB\Laravel\Eloquent\Builder<JikanApiModel> $builder */
        return $builder;
    }
}
