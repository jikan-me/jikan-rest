<?php

namespace App\Repositories;

use App\Anime;
use App\Contracts\AnimeRepository;
use App\Enums\AnimeScheduleFilterEnum;
use App\Enums\AnimeStatusEnum;
use App\Enums\AnimeTypeEnum;
use App\Storage\DocumentStore;
use Illuminate\Contracts\Database\Query\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Laravel\Scout\Builder;
use Laravel\Scout\Builder as ScoutBuilder;
use MongoDB\BSON\UTCDateTime;

final class DefaultAnimeRepository extends DatabaseRepository implements AnimeRepository
{
    public function __construct()
    {
        parent::__construct(fn () => app(DocumentStore::class)->query(Anime::class), fn ($x, $y) => Anime::search($x, $y));
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function getTopAiringItems(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->orderByScore()
            ->where('airing', true);
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function getTopUpcomingItems(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->orderByPopularity()
            ->where('status', AnimeStatusEnum::upcoming()->label);
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function exceptItemsWithAdultRating(): EloquentBuilder|ScoutBuilder
    {
        $builder = $this->queryable();

        $this->excludeNsfwItems($builder);

        return $builder;
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function excludeNsfwItems($builder): EloquentBuilder|ScoutBuilder
    {
        return $builder->exceptItemsWithAdultRating();
    }

    /**
     * @return Collection<int, Anime>|EloquentBuilder|Builder<Anime>
     */
    public function excludeUnapprovedItems($builder): Collection|EloquentBuilder|ScoutBuilder
    {
        return $builder
            ->where('approved', true);
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function excludeKidsItems($builder): EloquentBuilder|ScoutBuilder
    {
        return $builder->exceptKidsItems();
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function orderByPopularity(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->queryable()
            ->orderBy('members', 'desc');
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function orderByFavoriteCount(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->queryable()
            ->orderBy('favorites', 'desc');
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function orderByRank(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->queryable()
            ->whereNotNull('rank')
            ->where('rank', '>', 0)
            ->orderBy('rank');
    }

    public function getCurrentlyAiring(
        ?AnimeScheduleFilterEnum $filter = null
    ): EloquentBuilder {
        /*
         * all have status as currently airing
         * all have premiered, but they're not necessarily the current season or year
         * all have aired date, but they're not necessarily the current date/season
         */
        $queryable = $this->queryable(true)
            ->orderBy('members')
            ->where('type', AnimeTypeEnum::tv()->label)
            ->where('status', AnimeStatusEnum::airing()->label);

        if (!is_null($filter)) {
            if ($filter->isWeekDay()) {
                $queryable = $queryable->where('broadcast', 'like', "{$filter->label}%");
            } else {
                $queryable = $queryable->where('broadcast', $filter->label);
            }
        }

        return $queryable;
    }

    public function getItemsBySeason(
        Carbon $from,
        Carbon $to,
        ?AnimeTypeEnum $type = null,
        ?string $premiered = null,
        bool $includeContinuingItems = false
    ): EloquentBuilder {
        $queryable = $this->queryable(true);

        if (config('database.default') !== 'mongodb') {
            $end = (clone $to)->modify('last day of this month')->toAtomString();
            if ($type) {
                $queryable->where('type', $type->label);
            }

            return $queryable->where(function ($group) use ($from, $end, $premiered, $includeContinuingItems) {
                $group->where(function ($q) use ($from, $end, $premiered) {
                    $q->where('aired.from', '>=', $from->toAtomString())->where('aired.from', '<=', $end)->where('aired.string', '!=', "{$from->year} to ?");
                    if ($premiered !== null) {
                        $q->whereNull('premiered');
                    }
                });
                if ($premiered !== null) {
                    $group->orWhere('premiered', $premiered);
                    if ($includeContinuingItems) {
                        $group->orWhere(function ($q) use ($from) {
                            $q->where('airing', true)->where('aired.from', '<=', $from->toAtomString())->where(function ($dates) use ($from) {
                                $dates->where('aired.to', '>=', $from->toAtomString())->orWhere(function ($open) use ($from) {
                                    $open->whereNull('aired.to')->where(function ($episodes) use ($from) {
                                        $episodes->whereNull('episodes')->orWhere(function ($long) use ($from) {
                                            $long->where('episodes', '>=', 14)->where('aired.from', '>=', $from->copy()->startOfMonth()->subMonths(3)->toAtomString())->where('aired.from', '<', $from->copy()->startOfMonth()->toAtomString());
                                        });
                                    });
                                });
                            });
                        });
                    }
                }
            });
        }
        $airedFilter = ['aired.from' => [
            '$gte' => $from->toAtomString(),
            '$lte' => (clone $to)->modify('last day of this month')->toAtomString(),
        ]];

        $finalFilter = [];

        // if the premiered parameter for the filter is not null, look for those items which have a premiered attribute set,
        // and equals to the parameter value, OR look for those items which doesn't have premiered attribute set,
        // they don't have a garbled aired string and their aired.from date is within the from-to parameters range.
        // Additionally, we want to include all those items which are carry overs from previous seasons,
        // if the includeContinuingItems argument is set to true.
        if ($premiered !== null) {
            $finalFilter['$or'] = [
                ['premiered' => $premiered],
                [
                    'premiered' => null,
                    'aired.string' => [
                        '$nin' => ["{$from->year} to ?"],
                    ],
                    ...$airedFilter,
                ],
            ];
            if ($includeContinuingItems) {
                // these conditions will include "continuing" items from previous seasons
                // long running shows
                $finalFilter['$or'][] = [
                    'aired.from' => ['$lte' => $from->toAtomString()],
                    'aired.to' => null,
                    'episodes' => null,
                    'airing' => true,
                ];
                // We want to include those which are currently airing, and  their aired.to is past the date of the
                // current season start.
                $finalFilter['$or'][] = [
                    'aired.from' => ['$lte' => $from->toAtomString()],
                    'aired.to' => ['$gte' => $from->toAtomString()],
                    'airing' => true,
                ];
                // In many cases MAL doesn't show the date until an airing show is going to be aired. So we need to get
                // clever here.
                // We want to include those shows which have started in previous season only (not before) and it's going
                // to continue in the current season.
                $finalFilter['$or'][] = [
                    // note: this expression only works with mongodb version 5.0.0 or higher
                    '$expr' => [
                        '$and' => [
                            [
                                '$lte' => [
                                    [
                                        '$dateDiff' => [
                                            'startDate' => [
                                                '$dateFromString' => [
                                                    'dateString' => '$aired.from',
                                                ],
                                            ],
                                            'endDate' => new UTCDateTime($from),
                                            'unit' => 'month',
                                        ],
                                    ],
                                    3, // there are 3 months in a season, so anything that started in 3 months or less will be included
                                ],
                            ],
                            [
                                '$gt' => [
                                    [
                                        '$dateDiff' => [
                                            'startDate' => [
                                                '$dateFromString' => [
                                                    'dateString' => '$aired.from',
                                                ],
                                            ],
                                            'endDate' => new UTCDateTime($from),
                                            'unit' => 'month',
                                        ],
                                    ],
                                    0,
                                ],
                            ],
                        ],
                    ],
                    'aired.to' => null,
                    'episodes' => ['$gte' => 14],
                    'airing' => true,
                ];
            }
        } else {
            $finalFilter = array_merge($finalFilter, $airedFilter);
            $finalFilter['aired.string'] = [
                '$nin' => ["{$from->year} to ?"],
            ];
        }

        if (!is_null($type)) {
            $finalFilter['type'] = $type->label;
        }

        $queryable = $queryable->whereRaw($finalFilter);

        return $queryable->orderBy('members', 'desc');
    }

    public function getUpcomingSeasonItems(
        ?AnimeTypeEnum $type = null
    ): EloquentBuilder {
        $queryable = $this->queryable(true)->where('status', AnimeStatusEnum::upcoming()->label);

        if (!is_null($type)) {
            $queryable = $queryable->where('type', $type->label);
        }

        return $queryable->orderBy('members', 'desc');
    }

    /**
     * @return EloquentBuilder|Builder<Anime>
     */
    public function orderByScore(): EloquentBuilder|ScoutBuilder
    {
        return $this
            ->queryable()
            ->orderBy('score', 'desc');
    }
}
