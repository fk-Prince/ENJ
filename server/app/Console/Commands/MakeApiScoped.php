<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Same command as in the Capstone project, adapted to this one: the service reads,
 * and the repository only creates, updates and deletes.
 */
class MakeApiScoped extends Command
{
    protected $signature = 'make:api-scoped
                            {name : The base name of the files (e.g. Quiz, Group)}
                            {--force : Overwrite existing files}';

    protected $description = 'Create an API stack (Controller, Service, Repository, Resource)';

    protected const CONTROLLER_STUB = <<<'STUB'
    <?php

    namespace App\Http\Controllers;

    use App\Enums\UserRole;
    use App\Guard\AuthGuard;
    use App\Http\Resources\DummyResource;
    use App\Service\DummyService;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use Illuminate\Http\Response;

    class DummyController extends Controller
    {
        public function __construct(private DummyService $dummyService) {}

        public function index(Request $request)
        {
            return DummyResource::collection($this->dummyService->listDummy($request->user()));
        }

        public function show(Request $request, string $uuid): DummyResource
        {
            return new DummyResource($this->dummyService->getDummy($request->user(), $uuid));
        }

        public function store(Request $request): JsonResponse
        {
            AuthGuard::requireRole($request->user(), UserRole::ADMINS);
            $dummy = $this->dummyService->createDummy($request->user(), $request->validate($this->rules('required')));

            return (new DummyResource($dummy))->response()->setStatusCode(201);
        }

        public function update(Request $request, string $uuid): DummyResource
        {
            AuthGuard::requireRole($request->user(), UserRole::ADMINS);

            return new DummyResource($this->dummyService->updateDummy($request->user(), $uuid, $request->validate($this->rules('sometimes'))));
        }

        public function destroy(Request $request, string $uuid): Response
        {
            AuthGuard::requireRole($request->user(), UserRole::ADMINS);
            $this->dummyService->deleteDummy($request->user(), $uuid);

            return response()->noContent();
        }

        /** Only fields listed here are saved. */
        private function rules(string $required): array
        {
            return [
                // 'title' => [$required, 'string', 'max:150'],
            ];
        }
    }

    STUB;

    protected const SERVICE_STUB = <<<'STUB'
    <?php

    namespace App\Service;

    use App\Enums\UserRole;
    use App\Models\Dummy;
    use App\Models\User;
    use App\Repository\DummyRepository;
    use Illuminate\Contracts\Pagination\LengthAwarePaginator;
    use Illuminate\Database\Eloquent\Builder;
    use Illuminate\Support\Str;

    class DummyService
    {
        public function __construct(private DummyRepository $dummyRepository) {}

        public function listDummy(User $actor, int $perPage = 15): LengthAwarePaginator
        {
            return $this->visibleTo($actor)->latest('id')->paginate($perPage);
        }

        public function getDummy(User $actor, string $uuid): Dummy
        {
            abort_unless(Str::isUuid($uuid), 404);

            return $this->visibleTo($actor)->where('uuid', $uuid)->firstOrFail();
        }

        public function createDummy(User $actor, array $payload): Dummy
        {
            return $this->dummyRepository->create($payload);
        }

        public function updateDummy(User $actor, string $uuid, array $payload): Dummy
        {
            return $this->dummyRepository->update($this->getDummy($actor, $uuid), $payload);
        }

        public function deleteDummy(User $actor, string $uuid): void
        {
            $this->dummyRepository->delete($this->getDummy($actor, $uuid));
        }

        /** The records this user may see and change. Nobody but admins, until you decide who. */
        private function visibleTo(User $actor): Builder
        {
            return Dummy::query()->when(! $actor->isAdmin(), fn (Builder $query) => $query->whereRaw('1 = 0'));
        }
    }

    STUB;

    protected const REPOSITORY_STUB = <<<'STUB'
    <?php

    namespace App\Repository;

    use App\Models\Dummy;

    /**
     * Create, update and delete come from BaseRepository. Add other writes here.
     *
     * @extends BaseRepository<Dummy>
     */
    class DummyRepository extends BaseRepository
    {
        protected function model(): string
        {
            return Dummy::class;
        }
    }

    STUB;

    protected const RESOURCE_STUB = <<<'STUB'
    <?php

    namespace App\Http\Resources;

    use Illuminate\Http\Request;
    use Illuminate\Http\Resources\Json\JsonResource;

    class DummyResource extends JsonResource
    {
        public function toArray(Request $request): array
        {
            return [
                'uuid' => $this->uuid,
            ];
        }
    }

    STUB;

    public function handle(Filesystem $files): int
    {
        $name = Str::studly($this->argument('name'));

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $this->error('Use a simple name, like Quiz.');

            return self::FAILURE;
        }

        if (! class_exists("App\\Models\\{$name}")
            && $this->confirm("Model [{$name}] does not exist. Do you want to create it with migration?", true)) {
            $this->call('make:model', ['name' => $name, '-m' => true]);
        }

        $this->write($files, "Repository/{$name}Repository.php", self::REPOSITORY_STUB, $name);
        $this->write($files, "Http/Resources/{$name}Resource.php", self::RESOURCE_STUB, $name);
        $this->write($files, "Service/{$name}Service.php", self::SERVICE_STUB, $name);
        $this->write($files, "Http/Controllers/{$name}Controller.php", self::CONTROLLER_STUB, $name);

        $this->info('Now add the route, inside the group in routes/api.php that fits who may use it:');
        $this->line("Route::apiResource('".Str::kebab(Str::plural($name))."', {$name}Controller::class);");

        return self::SUCCESS;
    }

    private function write(Filesystem $files, string $path, string $stub, string $name): void
    {
        $target = app_path($path);

        if ($files->exists($target) && ! $this->option('force')) {
            $this->warn("Skipped, already exists: app/{$path}");

            return;
        }

        $files->ensureDirectoryExists(dirname($target));
        $files->put($target, str_replace(['dummy', 'Dummy'], [lcfirst($name), $name], $stub));
        $this->info("Created: app/{$path}");
    }
}
