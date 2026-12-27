<?php

namespace App\Service;

use App\Models\Todo;
use App\Models\User;
use App\Repository\TodoRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TodoService
{
    private const LIMIT = 200;

    public function __construct(private TodoRepository $todoRepository) {}

    public function listTodo(User $user): Collection
    {
        return $user->todos()->orderBy('id')->get();
    }

    /** Someone else's task gives a 404, as if it doesn't exist. */
    public function getTodo(User $user, string $uuid): Todo
    {
        abort_unless(Str::isUuid($uuid), 404);

        return $user->todos()->where('uuid', $uuid)->firstOrFail();
    }

    public function createTodo(User $user, string $text): Todo
    {
        abort_if($user->todos()->count() >= self::LIMIT, 422, 'Your to-do list is full. Remove some tasks first.');

        return $this->todoRepository->create(['user_id' => $user->id, 'text' => $text]);
    }

    public function updateTodo(Todo $todo, array $data): Todo
    {
        if (array_key_exists('done', $data)) {
            $data['done_at'] = $data['done'] ? ($todo->done_at ?? now()) : null;
            unset($data['done']);
        }

        return $this->todoRepository->update($todo, $data);
    }

    public function deleteTodo(Todo $todo): void
    {
        $this->todoRepository->delete($todo);
    }
}
