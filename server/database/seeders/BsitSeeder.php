<?php

namespace Database\Seeders;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\File;
use App\Models\Lesson;
use App\Models\Personel;
use App\Models\Program;
use App\Models\School;
use App\Models\Term;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Repository\ClassRepository;
use App\Repository\CourseRepository;
use App\Repository\FileRepository;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SAMPLE sections BSIT 1A, 1B and 2A in Davao City: five students each, in the same five courses. Every class has one teacher, and the one of IT101 also teaches IT102 in 1A and 1B.
 * The last student of 1A only takes two courses. A section that is there already stays as it is.
 * Not run by "db:seed", only by: php artisan db:seed --class=BsitSeeder
 */
class BsitSeeder extends Seeder
{
    private const SECTIONS = [
        '1A' => [['Adrian', 'Bautista'], ['Bianca', 'Castro'], ['Christian', 'Domingo'], ['Danica', 'Espino'], ['Ethan', 'Fernandez']],
        '1B' => [['Francine', 'Gomez'], ['Gabriel', 'Hernandez'], ['Hannah', 'Ignacio'], ['Ivan', 'Jimenez'], ['Jasmine', 'Lopez']],
        '2A' => [['Kevin', 'Mercado'], ['Lara', 'Natividad'], ['Marvin', 'Ocampo'], ['Nicole', 'Pascual'], ['Oscar', 'Quinto']],
    ];

    /** Code, title, its teacher, cover, and three modules with the activity of each. */
    private const COURSES = [
        ['IT101', 'Introduction to Computing', ['Elena', 'Ramirez'], 'band-computer-lab-1200', ['History of Computers' => 'Computer timeline', 'Parts of a Computer' => 'Label the parts', 'Number Systems' => 'Binary worksheet']],
        ['IT102', 'Computer Programming 1', ['Miguel', 'Soriano'], 'hero-classroom-960', ['Algorithms and Flowcharts' => 'Flowchart of a daily task', 'Variables and Data Types' => 'Simple calculator', 'Conditions and Loops' => 'Grade checker']],
        ['MATH101', 'Mathematics in the Modern World', ['Teresa', 'Villareal'], 'course-math-800', ['Patterns in Nature' => 'Patterns around you', 'Problem Solving' => 'Problem set 1', 'Statistics' => 'Class survey']],
        ['ENG101', 'Purposive Communication', ['Ramon', 'Aguilar'], 'counter-notes-1600', ['Communication Process' => 'Reflection paper', 'Communication and Technology' => 'Formal email', 'Public Speaking' => 'Speech outline']],
        ['GE101', 'Understanding the Self', ['Lourdes', 'Panganiban'], 'course-media-800', ['Views of the Self' => 'Who am I', 'The Digital Self' => 'My online self', 'Managing Stress' => 'Weekly journal']],
    ];

    /** These classes are taught by the teacher of the first course. */
    private const ALSO_FIRST_TEACHER = ['IT102 1A', 'IT102 1B'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data is not for the live website.');
        }
        $new = array_filter(self::SECTIONS, fn (array $students) => User::where('email', self::email(...$students[0]))->doesntExist());
        if (! $new || (isset($new['1A']) && Course::whereIn('code', array_column(self::COURSES, 0))->exists())) {
            $this->command?->warn('These people or courses are there already, so nothing was added.');

            return;
        }

        DB::transaction(function () use ($new) {
            if (School::where('code', 'ENJ-DC')->doesntExist()) {
                $this->call(SchoolSeeder::class);
            }
            $school = School::where('code', 'ENJ-DC')->sole();
            $term = Term::current() ?? Term::create(['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31']);
            $program = Program::firstOrCreate(['code' => 'BSIT'], ['name' => 'BS Information Technology', 'level' => 'college', 'years' => 4]);
            foreach ($new as $section => $names) {
                $students = collect($names)->map(fn (array $name) => $this->person($school, $name, ['role' => 'student', 'level' => 'college', 'year_level' => (int) $section]));
                $groups = app(GroupRepository::class);
                $groups->addMembers($groups->create(['school_id' => $school->id, 'name' => "BSIT {$section}", 'description' => "{$program->name}, year {$section[0]}, section {$section[1]}"]), $students->pluck('id'));

                foreach (self::COURSES as $index => [$code, , $name, , $modules]) {
                    $course = Course::firstWhere('code', $code) ?? $this->course($program, $index);
                    $name = in_array("{$code} {$section}", self::ALSO_FIRST_TEACHER, true) ? self::COURSES[0][2] : $name;
                    $teacher = User::firstWhere('email', self::email(...$name)) ?? $this->person($school, $name, ['role' => 'teacher', 'position' => 'Instructor']);
                    $class = app(ClassRepository::class)->create(['course_id' => $course->id, 'term_id' => $term->id, 'school_id' => $school->id, 'code' => $section, 'teacher_id' => $teacher->id]);
                    $enrolled = $section === '1A' && $index >= 2 ? $students->slice(0, -1) : $students;
                    app(ClassRepository::class)->enroll($class, $enrolled->pluck('id'));
                    DB::table('enrollments')->where('class_id', $class->id)->update(['enrolled_at' => now()->subDays(22)]);
                    $this->modules($course, $class, $modules, $enrolled, $index);
                }
            }
            $this->call([BsitQuizSeeder::class, BsitGradeSeeder::class]);
        });
    }

    private function course(Program $program, int $index): Course
    {
        [$code, $title, , $cover] = self::COURSES[$index];
        app(ImageStorage::class)->put("covers/{$cover}.webp", file_get_contents(__DIR__."/covers/{$cover}.webp"));
        $course = app(CourseRepository::class)->create(['code' => $code, 'title' => $title, 'cover_path' => "covers/{$cover}.webp"]);
        $course->programs()->attach($program->id);

        return $course;
    }

    /**
     * The first module is graded, the second handed in by most, and the third still due.
     *
     * @param  array<string, string>  $modules
     * @param  Collection<int, User>  $students
     */
    private function modules(Course $course, CourseClass $class, array $modules, Collection $students, int $index): void
    {
        foreach (array_keys($modules) as $step => $title) {
            $given = now()->subDays([21, 10, 0][$step]);
            $lesson = Lesson::firstOrCreate(['course_id' => $course->id, 'position' => $step + 1], ['title' => $title]);
            $reading = $this->section($class, $lesson, ['type' => 'text', 'title' => 'Reading', 'max_score' => null, 'position' => 1, 'instructions' => "This module is about: {$title}.\n\nThis is a sample text. Use Edit to put the real one here."], $given);
            $activity = $this->section($class, $lesson, ['type' => 'activity', 'title' => $modules[$title], 'max_score' => 50, 'position' => 2, 'instructions' => 'Hand in one file.'], $given, $this->endOfDay([-14, -2, 2 + $index][$step] + array_search($class->code, array_keys(self::SECTIONS))));
            if ($step === 2) {
                continue;
            }

            $reading->finishers()->attach($students->pluck('id'), ['completed_at' => now()->subDays(3), 'term_id' => $class->term_id]);
            foreach ($students as $number => $student) {
                // In the second module one student after the other forgot something, and the last ones wait for a grade.
                if ($step === 1 && $number === $index) {
                    continue;
                }
                $isGraded = $step === 0 || $number < 2;
                $activity->submissions()->create([
                    'student_id' => $student->id, 'term_id' => $class->term_id, 'file_id' => $this->file($student, "{$activity->title}.txt")->id,
                    'submitted_at' => now()->subDays($step ? 3 : 15)->addMinutes($number * 20),
                    ...($isGraded ? ['score' => 50 - ($number * 3 + $index * 2) % 17, 'graded_at' => now()->subDays($step ? 1 : 12)] : []),
                ]);
            }
        }
    }

    /** All classes of a course share its sections, so it is only made for the first one. */
    private function section(CourseClass $class, Lesson $lesson, array $data, Carbon $given, ?Carbon $due = null): Activity
    {
        $section = Activity::firstWhere(['lesson_id' => $lesson->id, 'type' => $data['type']]) ?? Activity::forceCreate(['course_id' => $class->course_id, 'lesson_id' => $lesson->id, 'created_by' => self::author() ?? $class->teacher_id, ...$data]);
        app(ActivityRepository::class)->schedule($class, $section, ['given_at' => $given, 'due_at' => $due]);

        return $section;
    }

    /** @param  array{string, string}  $name */
    private function person(School $school, array $name, array $data): User
    {
        [$first, $last] = $name;

        return app(UserRepository::class)->create([
            'first_name' => $first, 'last_name' => $last, 'email' => self::email($first, $last), 'login_id' => Str::lower("{$first}.{$last}"),
            'password' => SampleSeeder::PASSWORD, 'school_id' => $school->id, 'school_ids' => [$school->id], ...$data,
        ]);
    }

    /** @return array<string> */
    public static function studentEmails(): array
    {
        return array_map(fn (array $name) => self::email(...$name), array_merge(...array_values(self::SECTIONS)));
    }

    /** @return array<string> */
    public static function courseCodes(): array
    {
        return array_column(self::COURSES, 0);
    }

    /** The sections are from the administrator, so every class has them and teachers only give them. */
    public static function author(): ?int
    {
        return Personel::where('role', UserRole::SuperAdmin)->orderBy('user_id')->value('user_id');
    }

    private static function email(string $first, string $last): string
    {
        return Str::lower("{$first}.{$last}@enj.example");
    }

    private function file(User $owner, string $name): File
    {
        $path = 'files/'.Str::uuid().'.txt';
        Storage::disk('local')->put($path, "Sample answers of {$owner->first_name}.\n");

        return app(FileRepository::class)->create(['uploaded_by' => $owner->id, 'name' => $name, 'path' => $path, 'mime_type' => 'text/plain', 'size_bytes' => Storage::disk('local')->size($path)]);
    }

    private function endOfDay(int $daysFromNow): Carbon
    {
        return now(config('elms.timezone'))->addDays($daysFromNow)->endOfDay();
    }
}
