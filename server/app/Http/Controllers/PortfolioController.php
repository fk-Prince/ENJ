<?php

namespace App\Http\Controllers;

use App\Guard\ProfileGuard;
use App\Http\Resources\PortfolioItemResource;
use App\Models\PortfolioItem;
use App\Models\User;
use App\Service\FileService;
use App\Service\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;

class PortfolioController extends Controller
{
    public function __construct(private PortfolioService $portfolioService) {}

    public function index(Request $request, User $user)
    {
        ProfileGuard::requirePart($request->user(), $user, 'show_portfolio');

        return PortfolioItemResource::collection($this->portfolioService->listItem($user));
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required_without:file_uuid', ...Arr::except(FileService::rules(), 0)],
            'file_uuid' => ['nullable', 'uuid'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $item = $this->portfolioService->add($request->user(), $request->file('file'), $request->input('file_uuid'), $request->input('note'));

        return (new PortfolioItemResource($item))->response()->setStatusCode(201);
    }

    public function update(Request $request, PortfolioItem $item): PortfolioItemResource
    {
        ProfileGuard::requireOwn($request->user(), $item);

        return new PortfolioItemResource($this->portfolioService->updateItem($item, $request->validate(['note' => ['present', 'nullable', 'string', 'max:500']])));
    }

    public function destroy(Request $request, PortfolioItem $item): Response
    {
        ProfileGuard::requireRemove($request->user(), $item);
        $this->portfolioService->removeItem($item);

        return response()->noContent();
    }
}
