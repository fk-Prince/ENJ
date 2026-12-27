<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** Gives a model a uuid that links and the API use, so the numeric id stays private. */
trait HasPublicId
{
    use HasUuids {
        resolveRouteBindingQuery as private resolveWholeId;
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** The website shows only the last 12 characters in its links. The whole uuid works too. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return ($field ?? 'uuid') === 'uuid' && is_string($value) && preg_match('/^[0-9a-f]{12}$/', $value)
            ? $query->whereRaw('right(uuid::text, 12) = ?', [$value])
            : $this->resolveWholeId($query, $value, $field);
    }
}
