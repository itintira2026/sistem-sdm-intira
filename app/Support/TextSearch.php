<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class TextSearch
{
    /** Columns are supplied by application code, never by the request. */
    public static function apply(Builder $query, string $value, array $columns): Builder
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($value)).'%';

        return $query->where(function ($query) use ($pattern, $columns) {
            foreach ($columns as $column) {
                $query->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}
