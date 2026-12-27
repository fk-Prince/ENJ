<?php

namespace App\Repository;

use App\Models\Todo;

/** @extends BaseRepository<Todo> */
class TodoRepository extends BaseRepository
{
    protected function model(): string
    {
        return Todo::class;
    }
}
