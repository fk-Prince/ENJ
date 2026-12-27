<?php

namespace App\Repository;

use Illuminate\Database\Eloquent\Model;

/**
 * Every create, update and delete goes through a repository. Reading is done in the services.
 *
 * @template TModel of Model
 */
abstract class BaseRepository
{
    /** @return class-string<TModel> */
    abstract protected function model(): string;

    /** @return TModel */
    public function create(array $data): Model
    {
        return $this->model()::query()->create($data);
    }

    /**
     * @param  TModel  $record
     * @return TModel
     */
    public function update(Model $record, array $data): Model
    {
        $record->update($data);

        return $record;
    }

    /** @param  TModel  $record */
    public function delete(Model $record): void
    {
        $record->delete();
    }
}
