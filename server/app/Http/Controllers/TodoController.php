<?php

namespace App\Http\Controllers;

use App\Http\Resources\TodoResource;
use App\Service\TodoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TodoController extends Controller
{
    public function __construct(private TodoService $todoService) {}

    public function index(Request $request)
    {
        return TodoResource::collection($this->todoService->listTodo($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(['text' => ['required', 'string', 'max:120']]);

        return (new TodoResource($this->todoService->createTodo($request->user(), $input['text'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $todo): TodoResource
    {
        $input = $request->validate(['text' => ['sometimes', 'string', 'max:120'], 'done' => ['sometimes', 'boolean']]);

        return new TodoResource($this->todoService->updateTodo($this->todoService->getTodo($request->user(), $todo), $input));
    }

    public function destroy(Request $request, string $todo): Response
    {
        $this->todoService->deleteTodo($this->todoService->getTodo($request->user(), $todo));

        return response()->noContent();
    }
}
