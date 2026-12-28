<?php

namespace App\Search;

use App\Club;
use App\JikanApiModel;
use App\Manga;
use Illuminate\Support\Collection;
use Jikan\Helper\Constants;
use Spatie\Enum\Enum;

final class FilterPlan
{
    public const FILTERS = ['genres', 'explicit_genres', 'demographics', 'themes', 'producers', 'licensors', 'studios', 'serializations', 'score', 'start_date', 'end_date', 'has_end_date', 'approved', 'sfw', 'status', 'type', 'category', 'access', 'rating', 'mal_id'];

    public const SORT = ['mal_id', 'title', 'name', 'rank', 'score', 'members', 'popularity', 'favorites', 'start_date', 'end_date', 'chapters', 'volumes', 'episodes', 'scored_by', 'member_favorites', 'count', 'created', 'established'];

    /** @var list<list<array{string,string,int|float|bool|string}>> */
    private array $groups = [];

    /** @param Collection<array-key,mixed> $parameters */
    public function __construct(JikanApiModel $model, Collection $parameters)
    {
        $genres = ['genres', 'explicit_genres', 'demographics', 'themes'];
        foreach ($model->getFilters($parameters) as $key => $value) {
            if ($value instanceof Enum) {
                $value = $value->label;
            }
            switch ($key) {
                case 'genres':
                case 'genres_exclude':
                    foreach (explode(',', (string) $value) as $id) {
                        $group = [];
                        foreach ($genres as $field) {
                            if ($key === 'genres_exclude') {
                                $this->groups[] = [[$field, '!=', (int) $id]];
                            } else {
                                $group[] = [$field, '=', (int) $id];
                            }
                        }
                        if ($group) {
                            $this->groups[] = $group;
                        }
                    }
                    break;
                case 'producer':case 'producers':case 'magazine':case 'magazines':
                    $group = [];
                    foreach (explode(',', (string) $value) as $id) {
                        foreach (str_starts_with($key, 'magazine') ? ['serializations'] : ['producers', 'licensors', 'studios'] as $field) {
                            $group[] = [$field, '=', (int) $id];
                        }
                    }
                    $this->groups[] = $group;
                    break;
                case 'min_score':case 'max_score':case 'score':
                    $this->groups[] = [['score', match ($key) {
                        'min_score' => '>=','max_score' => '<=',default => '='
                    }, (float) $value]];
                    break;
                case 'start_date':case 'end_date':
                    $time = $value->setTime(0, 0)->getTimestamp();
                    $this->groups[] = $key === 'start_date' ? [['start_date', '>=', $time]] : [['end_date', '<=', $time], ['has_end_date', '=', false]];
                    break;
                case 'sfw':if ($value) {
                    $this->groups[] = [['sfw', '=', true]];
                }break;
                case 'unapproved':if (!$value) {
                    $this->groups[] = [['approved', '=', true]];
                }break;
                case 'kids':$this->groups[] = [['demographics', $value ? '=' : '!=', $model instanceof Manga ? Constants::GENRE_MANGA_KIDS : Constants::GENRE_ANIME_KIDS]];
                    break;
                case 'category':case 'rating':case 'status':case 'type':
                    $this->groups[] = [[$key === 'type' && $model instanceof Club ? 'access' : $key, '=', (string) $value]];
            }
        }
    }

    public function compile(bool $meili): string
    {
        $groups = [];
        foreach ($this->groups as $group) {
            $terms = [];
            foreach ($group as [$field,$op,$value]) {
                if (is_string($value) && str_contains($value, chr(96))) {
                    throw new \InvalidArgumentException('Invalid filter value');
                }
                $literal = is_string($value) && !$meili ? chr(96).$value.chr(96) : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $terms[] = $meili ? "$field $op $literal" : "$field:$op$literal";
            }
            $groups[] = '('.implode($meili ? ' OR ' : ' || ', $terms).')';
        }

        return implode($meili ? ' AND ' : ' && ', $groups);
    }
}
