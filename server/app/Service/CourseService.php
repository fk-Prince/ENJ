<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\User;
use App\Repository\ClassRepository;
use App\Repository\CourseRepository;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseService
{
    public function __construct(private CourseRepository $courseRepository, private ClassRepository $classRepository, private ClassScheduleService $classScheduleService, private ImageStorage $imageStorage) {}

    /** @param  string|null  $status  "enrolled" or "completed", for students only */
    public function listCourse(User $user, ?string $status, ?string $search): LengthAwarePaginator
    {
        $isStudent = $user->hasRole(UserRole::Student);

        return Course::visibleTo($user)->with(['classes' => $this->classesFor($user)])
            ->when($search, fn ($query) => $query->where(fn ($either) => $either
                ->whereLike('title', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('classes', fn ($classes) => $classes->visibleTo($user)->whereHas('teacher', fn ($teacher) => $teacher->search($search)))))
            ->when($user->isAdmin(), fn ($query) => $query->with(['programs', 'prerequisites']))
            ->when($isStudent, fn ($query) => $query->withProgressOf($user))
            ->when($isStudent && $status, fn ($query) => $query->completedBy($user, $status === 'completed'))
            ->orderBy('title')
            ->paginate(100);
    }

    public function details(Course $course, User $user): Course
    {
        return Course::whereKey($course->id)->with(['classes' => $this->classesFor($user)])
            ->when(
                $user->hasRole(UserRole::Student),
                fn ($query) => $query->withProgressOf($user),
                fn ($query) => $query->with('lessons'),
            )
            ->when($user->isAdmin(), fn ($query) => $query->with('prerequisites'))
            ->firstOrFail();
    }

    /** The classes this person sees, with their teachers and times. */
    private function classesFor(User $user): Closure
    {
        return fn ($classes) => $classes->visibleTo($user)->with(['teacher', 'school', 'schedules'])
            ->unless($user->hasRole(UserRole::Student), fn ($query) => $query->withCount('students'));
    }

    public function enrolledAt(CourseClass $class, User $student): ?Carbon
    {
        $date = DB::table('enrollments')->where('class_id', $class->id)->where('student_id', $student->id)->value('enrolled_at');

        return $date ? Carbon::parse($date, 'UTC') : null;
    }

    /** Everything in the modules, with what this class gets of it. Students only see that, with what they did themselves. */
    public function activities(Course $course, ?CourseClass $class, User $user): Collection
    {
        // Work of students in other classes, or who left, doesn't count.
        $ofClass = fn ($work) => $work->where('submissions.term_id', $class?->term_id)->whereIn('student_id', fn ($enrolled) => $enrolled->from('enrollments')->select('student_id')->where('class_id', $class?->id));

        return $course->activities()->forClass($class)->with(['lesson', 'file', 'quizQuestions', 'quizChoices', 'creator'])
            ->when($user->hasRole(UserRole::Student), fn ($query) => $query->given()
                ->with(Activity::workOf($user, $class?->term_id))
                ->withExists([
                    'finishers as is_finished' => fn ($users) => $users->whereKey($user->id)->where('activity_completions.term_id', $class?->term_id),
                    'views as is_opened' => fn ($views) => $views->where('user_id', $user->id),
                ]), fn ($query) => $query
                ->withCount(['submissions' => $ofClass, 'submissions as graded_count' => fn ($work) => $ofClass($work)->whereNotNull('graded_at')])
                ->withExists(['submissions as is_answered', 'quizAttempts as is_started'])
                ->withAvg(['submissions as score_avg' => $ofClass], 'score'))
            ->get();
    }

    public function createCourse(array $data, ?UploadedFile $cover): Course
    {
        $prepared = $this->prepare($data, $cover);

        return DB::transaction(function () use ($data, $prepared) {
            $course = $this->courseRepository->create($prepared);
            $this->courseRepository->setPrograms($course, $data['programs']);
            $this->savePrerequisites($course, $data);

            return $course->load('prerequisites');
        });
    }

    public function updateCourse(Course $course, array $data, ?UploadedFile $cover): Course
    {
        $oldCover = $course->cover_path;
        $prepared = $this->prepare($data, $cover);
        DB::transaction(function () use ($course, $data, $prepared) {
            $this->courseRepository->update($course, $prepared);
            if ($course->wasChanged('units')) {
                $this->classScheduleService->updateEnds($course);
            }
            if (isset($data['programs'])) {
                $this->courseRepository->setPrograms($course, $data['programs']);
            }
            $this->savePrerequisites($course, $data);
        });

        if ($cover) {
            $this->imageStorage->delete($oldCover);
        }

        return $course->load('prerequisites');
    }

    public function deleteCourse(Course $course): void
    {
        $pictures = [$course->cover_path, ...$course->lessons()->pluck('cover_path')];
        DB::transaction(function () use ($course) {
            $this->classRepository->release($course->classes()->pluck('classes.id'));
            $this->courseRepository->delete($course);
        });
        array_map($this->imageStorage->delete(...), $pictures);
    }

    /** Left out: they stay as they are. */
    private function savePrerequisites(Course $course, array $data): void
    {
        if (! array_key_exists('prerequisite_uuids', $data)) {
            return;
        }
        // One at a time, so two admins can't make a circle together.
        DB::statement('lock table course_prerequisites in share row exclusive mode');
        $first = Course::whereIn('uuid', $data['prerequisite_uuids'] ?? [])->orderBy('title')->get();
        if ($circle = $first->first(fn (Course $one) => $this->needs($one, $course))) {
            throw ValidationException::withMessages(['prerequisite_uuids' => "{$circle->title} already needs {$course->title} first."]);
        }
        $this->courseRepository->setPrerequisites($course, $first->pluck('id'));
    }

    /** Whether a course needs the other one first, also through courses in between. */
    private function needs(Course $course, Course $other): bool
    {
        return DB::selectOne('with recursive needed(id) as (
            select prerequisite_id from course_prerequisites where course_id = ?
            union select course_prerequisites.prerequisite_id from course_prerequisites join needed on needed.id = course_prerequisites.course_id
        ) select exists (select 1 from needed where id = ?) as is_needed', [$course->id, $other->id])->is_needed;
    }

    private function prepare(array $data, ?UploadedFile $cover): array
    {
        if ($cover) {
            $data['cover_path'] = $this->imageStorage->save('covers', $cover->get(), $cover->extension());
        }

        return Arr::except($data, ['cover', 'programs', 'prerequisite_uuids']);
    }
}
