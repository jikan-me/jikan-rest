<?php

namespace App;

use App\Filters\FilterQueryString;
use App\Storage\DocumentQuery;
use App\Storage\ProviderModel as Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Mongo-backed base model. Attributes are magic (from the collection);
 * documented below are the shared ones the app reads.
 *
 * @property bool|null $unguardFilters
 */
class JikanApiModel extends Model
{
    use FilterQueryString;

    protected function newBaseQueryBuilder()
    {
        if (config('database.default') === 'mongodb') {
            return parent::newBaseQueryBuilder();
        }

        return new DocumentQuery($this->getConnection());
    }

    /** @return Builder<static> */
    public function newEloquentBuilder($query)
    {
        /** @var Builder<static> $builder */
        $builder = $query instanceof DocumentQuery ? new Builder($query) : parent::newEloquentBuilder($query);

        return $builder;
    }

    /**
     * The list of parameters which can be used to filter the result-set from the database.
     * The available field names and "order_by" is allowed as values. If "order_by" is specified then the field name
     * from the  "order_by" query string parameter will be used to sort the results.
     *
     * @var string[]
     */
    protected array $filters = [];

    /**
     * Field => value pairs an item must not have to count as sfw; models with adult content override it.
     *
     * @return array<string, string|int>
     */
    public function sfwExclusions(): array
    {
        return [];
    }

    /**
     * Batch lookup support for the search endpoints: `?ids=1,2,3`.
     *
     * @param  mixed  $query
     */
    public function filterByIds($query, mixed $value): mixed
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $value))));

        return $query->whereIn('mal_id', $ids);
    }

    /** @param Builder<static> $query */
    public function scopeRandom(Builder $query, int $numberOfRandomItems = 1, bool $sfw = false, bool $unapproved = false): Collection
    {
        if (config('database.default') !== 'mongodb') {
            if ($sfw) {
                foreach ($this->sfwExclusions() as $key => $value) {
                    $query->where($key, '!=', $value);
                }
            }
            if ($unapproved) {
                $query->where('approved', false);
            }

            return $query->inRandomOrder()->limit($numberOfRandomItems)->get();
        }

        /** @var \MongoDB\Laravel\Eloquent\Builder<static> $query */
        return $query->raw(function (\MongoDB\Collection $collection) use ($numberOfRandomItems, $sfw, $unapproved) {
            $sfwFilter = array_map(fn ($excludedValue) => ['$ne' => $excludedValue], $this->sfwExclusions());

            $pipelineParams = [
                ['$sample' => ['size' => $numberOfRandomItems]],
            ];

            if ($sfw && $unapproved) {
                array_unshift($pipelineParams, [
                    '$match' => [
                        ...$sfwFilter,
                        'approved' => false,
                    ],
                ]);
            } elseif ($sfw) {
                array_unshift($pipelineParams, ['$match' => $sfwFilter]);
            } elseif ($unapproved) {
                array_unshift($pipelineParams, ['$match' => ['approved' => false]]);
            }

            return $collection->aggregate($pipelineParams);
        });
    }
}
