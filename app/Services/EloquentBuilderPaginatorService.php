<?php

namespace App\Services;

use App\Concerns\ResolvesPaginatorParams;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Builder;

final class EloquentBuilderPaginatorService implements QueryBuilderPaginatorService
{
    use ResolvesPaginatorParams;

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<covariant Model>|Builder<covariant Model>  $builder
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, mixed>
     */
    public function paginate(\Illuminate\Database\Eloquent\Builder|Builder $builder, ?int $limit = null, ?int $page = null): LengthAwarePaginator
    {
        ['limit' => $limit, 'page' => $page] = $this->getPaginatorParams($limit, $page);

        // Mongo orders null before numbers. Page across two disjoint indexed ranges.
        if ($builder instanceof \Illuminate\Database\Eloquent\Builder && config('database.default') === 'mongodb' && isset($builder->getQuery()->orders['rank'])) {
            $ranked = (clone $builder)->whereNotNull('rank');
            $missing = (clone $builder)->whereNull('rank');
            $count = $ranked->count();
            $total = $count + $missing->count();
            $offset = ($page - 1) * $limit;
            $rows = collect();
            if ($offset < $count) {
                $rows = $ranked->skip($offset)->take($limit)->get()->toBase();
            }
            if ($rows->count() < $limit && $offset < $total) {
                $rows = $rows->concat($missing->skip(max(0, $offset - $count))->take($limit - $rows->count())->get());
            }

            return new \Illuminate\Pagination\LengthAwarePaginator($rows, $total, $limit, $page, ['path' => request()->url()]);
        }

        return $builder->paginate($limit, ['*'], null, $page);
    }
}
