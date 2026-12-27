<?php

namespace Tests;

use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Program;
use App\Models\Term;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Repository\ClassRepository;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        // Keeps test log ins out of the real security log.
        config(['logging.channels.security' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
        // As if the request comes from the website.
        $this->withHeader('Referer', 'http://localhost:3000/');
    }

    /** Everything a new school needs. */
    protected function schoolData(string $code = 'NEAR', array $more = []): array
    {
        return [
            'name' => "{$code} School", 'code' => $code, 'status' => 'active', 'levels' => ['senior_high', 'college'],
            'province' => 'Davao del Sur', 'city' => 'Davao City', 'barangay' => 'Buhangin', 'phone' => '0977 117 1913', ...$more,
        ];
    }

    protected function disk(string $name): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk($name);
    }

    /** Switching to another user is like using another browser. */
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        $this->flushSession();

        return parent::actingAs($user, $guard);
    }

    /**
     * A course with one class.
     *
     * @param  array<User>  $students
     */
    protected function course(User $teacher, array $students = [], string $title = 'Welding'): Course
    {
        $course = Course::create(['code' => fake()->unique()->bothify('C-####'), 'title' => $title]);
        $this->classOf($course, $teacher, $students);

        return $course;
    }

    /** The newest open term, unless another name is given. */
    protected function term(string $name = '2026-2027', string $start = '2026-06-01', bool $isOpen = true): Term
    {
        return Term::firstOrCreate(['name' => $name], ['starts_on' => $start, 'ends_on' => date('Y-m-d', strtotime("{$start} +11 months")), 'is_open' => $isOpen]);
    }

    /** @param  array<User>  $students */
    protected function classOf(Course $course, User $teacher, array $students = [], ?Term $term = null): CourseClass
    {
        $class = $course->classes()->create([
            'code' => fake()->unique()->numerify('K-####'), 'teacher_id' => $teacher->id,
            'term_id' => ($term ?? $this->term())->id, 'school_id' => $teacher->schoolIds()[0] ?? UserFactory::school()->id,
        ])->load('term');
        app(ClassRepository::class)->enroll($class, collect($students)->pluck('id'));

        return $class;
    }

    protected function firstClass(Course $course): CourseClass
    {
        return CourseClass::where('course_id', $course->id)->orderBy('id')->firstOrFail();
    }

    /**
     * Added by the teacher of the first class of the course, and given to that class unless given_at is null.
     * It goes in the first module, which is made when there is none.
     */
    protected function activity(Course $course, array $data): Activity
    {
        $class = $this->firstClass($course);
        $module = $course->lessons()->first() ?? $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $given = ['given_at', 'due_at', 'allow_late'];
        $activity = Activity::forceCreate(['course_id' => $course->id, 'lesson_id' => $module->id, 'created_by' => $class->teacher_id, ...Arr::except($data, $given)]);
        app(ActivityRepository::class)->schedule($class, $activity, ['given_at' => now(), ...Arr::only($data, $given)]);

        return Activity::forClass($class)->whereKey($activity->id)->firstOrFail();
    }

    protected function program(string $code = 'BSIT', bool $isActive = true): Program
    {
        return Program::create(['name' => "Program {$code}", 'code' => $code, 'level' => 'college', 'years' => 4, 'is_active' => $isActive]);
    }
}
