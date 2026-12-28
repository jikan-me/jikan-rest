<?php

use App\Storage\ProviderModel;
use App\Storage\SqlModel;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Builder;
use Spatie\Enum\Laravel\Enum;

// Bind the Eloquent base once, before any catalogue model is autoloaded.
if (!class_exists(MongoDB\Laravel\Eloquent\Model::class)) {
    class_alias(SqlModel::class, ProviderModel::class);
}

// Custom app helpers. (Native framework helpers — config_path, rescue, app_path,
// cache, ... — were shimmed here during the Lumen days; Laravel provides them, so
// only the genuinely custom functions remain.)

if (!function_exists('max_results_per_page')) {
    function max_results_per_page(?int $fallbackLimit = null): int
    {
        return app()->make('jikan-config')->maxResultsPerPage($fallbackLimit);
    }
}

if (!function_exists('text_match_buckets')) {
    function text_match_buckets(): int
    {
        return app()->make('jikan-config')->textMatchBuckets();
    }
}

if (!function_exists('ensureEnumPrimitiveValue')) {
    function ensureEnumPrimitiveValue(int|string|bool|float|null|Enum $value): mixed
    {
        if ($value instanceof Enum) {
            return $value->value;
        }

        return $value;
    }
}

if (!function_exists('is_scout_query_builder')) {
    /**
     * @template TModel of Model|\MongoDB\Laravel\Eloquent\Model
     *
     * @param  Builder<TModel>|Illuminate\Database\Eloquent\Builder<TModel>  $builder
     *
     * @phpstan-assert-if-true Builder<TModel>  $builder
     *
     * @phpstan-assert-if-false Illuminate\Database\Eloquent\Builder<TModel>  $builder
     */
    function is_scout_query_builder(Builder|Illuminate\Database\Eloquent\Builder $builder): bool
    {
        return $builder instanceof Builder;
    }
}
