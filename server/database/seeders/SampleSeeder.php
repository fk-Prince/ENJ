<?php

namespace Database\Seeders;

use App\Contracts\ImageStorage;
use App\Enums\Shelf;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\File;
use App\Models\Friendship;
use App\Models\Lesson;
use App\Models\Program;
use App\Models\School;
use App\Models\Term;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Repository\ClassRepository;
use App\Repository\CourseRepository;
use App\Repository\FileRepository;
use App\Repository\QuizRepository;
use App\Repository\UserRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** SAMPLE people and courses. Not run by "db:seed", only by: php artisan db:seed --class=SampleSeeder */
class SampleSeeder extends Seeder
{
    /** For all sample people, with a User ID like juan.delacruz. It only works while developing. */
    public const PASSWORD = 'password';

    private const NO_SCORE = ['max_score' => null];

    /** The year of the class, when it isn't the first. */
    private const YEARS = ['research' => 12, 'oral' => 11, 'math' => 11, 'media' => 11];

    private const MODULES = [
        'css' => ['Occupational Health and Safety', 'Hand Tools and Test Instruments', 'Parts of a Computer', 'Assemble and Disassemble a Computer', 'Install an Operating System', 'Install Drivers and Applications', 'Network Cables and Connectors', 'Set Up a Local Network', 'Share Files and Printers', 'Set Up a Server', 'Maintain and Repair Computers'],
        'drafting' => ['Drafting Tools and Materials', 'Lettering and Line Types', 'Geometric Constructions', 'Orthographic Views', 'Dimensioning', 'Isometric Drawing', 'Floor Plans', 'Computer-aided Drafting'],
        'research' => ['Choosing a Research Topic', 'Research Questions and Hypotheses', 'Review of Related Literature', 'Methodology', 'Survey Questionnaires', 'Collecting Data', 'Analyzing Data', 'Presenting the Results'],
        'oral' => ['How Communication Works', 'Speech Styles and Speech Acts', 'Communication Strategies', 'Writing a Speech', 'Delivery and Stage Presence', 'Final Speech'],
        'electrical' => ['Electrical Safety', 'Tools and Wiring Materials', 'Reading Electrical Plans', 'Conduits and Raceways', 'Wire a Three-way Switch', 'Convenience Outlets', 'Lighting Fixtures', 'Panel Boards and Breakers', 'Grounding', 'Testing and Troubleshooting'],
        'cookery' => ['Kitchen Safety and Sanitation', 'Tools and Equipment', 'Knife Skills', 'Measuring and Converting', 'Appetizers', 'Salads and Dressings', 'Stocks and Sauces', 'Soups', 'Egg and Vegetable Dishes', 'Meat and Poultry', 'Fish and Seafood', 'Desserts and Plating'],
        'welding' => ['Welding Safety', 'Welding Machines and Electrodes', 'Fillet Welds', 'Striking and Holding an Arc', 'Beads on Flat Plate', 'Butt Joints', 'Lap and Tee Joints', 'Weld Defects', 'Inspection and Finishing'],
        'math' => ['Functions', 'Rational Functions', 'Inverse Functions', 'Exponential Functions', 'Logarithms', 'Systems of Equations', 'Simple and Compound Interest', 'Annuities', 'Stocks and Bonds', 'Logic'],
        'media' => ['What Media Literacy Is', 'The Evolution of Media', 'Types of Media', 'Sources of Information', 'Media and Information Languages', 'Copyright and Fair Use', 'Safety Online', 'Text and Visual Media', 'Making a Media Project'],
        'safety' => ['Safety at Work', 'Finding Hazards', 'Protective Equipment', 'Fire and First Aid'],
    ];

    /** Question and right answer. */
    private const MATCHING = [
        'Connects the computers in one local network' => 'Switch',
        'Sends data from one network to another' => 'Router',
        'Lets phones and laptops join the network without a cable' => 'Access point',
        'Joins two network cables together' => 'Coupler',
    ];

    /** Question, its choices, and which one is right, from 0. */
    private const MULTIPLE_CHOICE = [
        'Which connector is on the end of a network cable?' => [['RJ11', 'RJ45', 'HDMI', 'USB'], 1],
        'Which tool puts the connector on the cable?' => [['Multimeter', 'Soldering iron', 'Crimping tool', 'Cable tester'], 2],
        'Which of these is a private IP address?' => [['192.168.1.10', '8.8.8.8', '172.200.1.1', '256.1.1.1'], 0],
        'Which command shows the IP address in Windows?' => [['ping', 'format', 'mkdir', 'ipconfig'], 3],
    ];

    private School $school;

    private Term $term;

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, Course> */
    private array $courses = [];

    /** @var array<string, CourseClass> The first class of each course. */
    private array $classes = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data is not for the live website. Use "php artisan admin:create" there.');
        }
        // People and courses that are there already stay as they are.
        if (User::where('email', 'marco.santos@enj.example')->exists()) {
            $this->command?->warn('The sample data is there already, so nothing was added.');

            return;
        }

        $this->callOnce(AdminSeeder::class);
        $this->people['admin'] = User::where('login_id', 'admin')->sole();
        // The first ones that are there, so nobody gets a second school or term by running this.
        $this->school = School::orderBy('id')->first() ?? School::create(['name' => 'ENJ Universal Skills Development Institute', 'code' => 'ENJ USDI']);
        $this->term = Term::current() ?? Term::create(['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31']);

        DB::transaction(function () {
            $this->people();
            $this->courses();
            $this->programs();
            $this->files();
            $this->quizzes();
            $this->firstModules();
            $this->secondClass();
            $this->homePage();
        });
    }

    private function people(): void
    {
        $users = app(UserRepository::class);
        $add = function (string $key, string $first, string $last, array $data) use ($users) {
            $this->people[$key] = $users->create([
                'first_name' => $first, 'last_name' => $last,
                'email' => Str::slug("{$first} {$last}", '.').'@enj.example',
                'school_id' => $this->school->id, 'school_ids' => [$this->school->id],
                'login_id' => Str::slug($first, '').'.'.Str::slug($last, ''), 'password' => self::PASSWORD, ...$data,
            ]);
        };

        foreach (['santos' => ['Marco', 'Santos'], 'garcia' => ['Rosa', 'Garcia'], 'reyes' => ['Liza', 'Reyes'], 'cruz' => ['Andres', 'Cruz'], 'villanueva' => ['Jose', 'Villanueva'], 'lim' => ['Carmen', 'Lim'], 'torres' => ['Paolo', 'Torres'], 'bautista' => ['Nina', 'Bautista']] as $key => [$first, $last]) {
            $add($key, $first, $last, ['role' => 'teacher']);
        }

        foreach (['juan' => ['Juan', 'Dela Cruz', 'tech_voc', null], 'bea' => ['Bea', 'Mendoza', 'tech_voc', null], 'carlo' => ['Carlo', 'Ramos', 'tech_voc', null], 'diana' => ['Diana', 'Flores', 'senior_high', 12], 'enzo' => ['Enzo', 'Navarro', 'senior_high', 12], 'faith' => ['Faith', 'Aquino', 'tech_voc', null]] as $key => [$first, $last, $level, $year]) {
            $add($key, $first, $last, ['role' => 'student', 'level' => $level, 'year_level' => $year]);
        }

        $add('maria', 'Maria', 'Dela Cruz', ['role' => 'parent']);
        $add('registrar', 'Grace', 'Molina', ['role' => 'school_registrar']);
        $add('office', 'Ramon', 'Castillo', ['role' => 'school_admin']);
        $users->addGuardian($this->people['juan'], $this->people['maria']->id, 'mother');

        foreach (['bea', 'carlo', 'diana', 'enzo'] as $friend) {
            Friendship::create(['requester_id' => $this->people['juan']->id, 'addressee_id' => $this->people[$friend]->id, 'accepted_at' => now()]);
        }
        Friendship::create(['requester_id' => $this->people['faith']->id, 'addressee_id' => $this->people['juan']->id]);
    }

    private function courses(): void
    {
        // code, title, teacher, cover, modules done by Juan, activity in the next module, due in days, classmates. Their modules are in MODULES.
        $courses = [
            'css' => ['CSS-NC2', 'Computer Systems Servicing NC II', 'santos', 'band-computer-lab-1200', 7, 'Quiz 4: IP addressing', 0, ['bea', 'carlo']],
            'drafting' => ['TD-NC2', 'Technical Drafting NC II', 'garcia', 'hero-techvoc-960', 3, 'Orthographic drawing, plate 6', 1, ['bea', 'faith']],
            'research' => ['PR-2', 'Practical Research 2', 'reyes', 'counter-notes-1600', 3, 'Methodology draft', 3, ['diana']],
            'oral' => ['ORALCOM', 'Oral Communication', 'cruz', 'hero-classroom-960', 5, 'Speech outline', 3, ['diana', 'enzo']],
            'electrical' => ['EIM-NC2', 'Electrical Installation NC II', 'villanueva', 'course-electrical-800', 4, 'Wiring diagram', 5, []],
            'cookery' => ['COOK-NC2', 'Cookery NC II', 'lim', 'course-cookery-800', 6, 'Knife skills video', 9, []],
            'welding' => ['SMAW-NC1', 'Shielded Metal Arc Welding NC I', 'torres', 'course-welding-800', 2, null, 0, []],
            'math' => ['GENMATH', 'General Mathematics', 'bautista', 'course-math-800', 5, 'Problem set 3', 6, []],
            'media' => ['MIL', 'Media and Information Literacy', 'reyes', 'course-media-800', 9, null, 0, []],
            'safety' => ['BOSH', 'Basic Occupational Safety', 'santos', 'course-safety-800', 4, null, 0, []],
        ];
        $repository = app(CourseRepository::class);
        $classes = app(ClassRepository::class);

        foreach ($courses as $key => [$code, $title, $teacher, $cover, $done, $activity, $days, $classmates]) {
            app(ImageStorage::class)->put("covers/{$cover}.webp", file_get_contents(__DIR__."/covers/{$cover}.webp"));
            $course = $this->courses[$key] = $repository->create([
                'code' => $code, 'title' => $title, 'cover_path' => "covers/{$cover}.webp",
            ]);
            $class = $this->classes[$key] = $classes->create(['course_id' => $course->id, 'term_id' => $this->term->id, 'school_id' => $this->school->id, 'code' => (self::YEARS[$key] ?? 1).'A', 'teacher_id' => $this->people[$teacher]->id]);
            $classes->enroll($class, collect(['juan', ...$classmates])->map(fn ($name) => $this->people[$name]->id));

            foreach (self::MODULES[$key] as $index => $module) {
                $position = $index + 1;
                $lesson = Lesson::create(['course_id' => $course->id, 'position' => $position, 'title' => $module]);
                $reading = $this->section($key, $lesson->title, [...self::NO_SCORE, 'type' => 'text', 'title' => 'Reading', 'instructions' => "This module is about: {$module}.\n\nRead it before class and write down the words that are new to you. Your teacher shows the steps in class, then you try them yourself.\n\nThis is a sample text. Use Edit to put the real one here."]);
                if ($position <= $done) {
                    $reading->finishers()->attach($this->people['juan']->id, ['completed_at' => now(), 'term_id' => $this->term->id]);
                }
            }

            if ($activity) {
                $this->section($key, self::MODULES[$key][$done], ['title' => $activity, 'position' => 3], $this->endOfDay($days));
            }
        }

        $this->section('css', 'Set Up a Local Network', ['title' => 'Cable Crimping Video', 'position' => 5], $this->endOfDay(8));
    }

    private function programs(): void
    {
        foreach ([
            'CSS-NC2' => 'Computer Systems Servicing NC II',
            'COOK-NC2' => 'Cookery NC II',
            'EIM-NC2' => 'Electrical Installation NC II',
            'SMAW-NC1' => 'Shielded Metal Arc Welding NC I',
            'TD-NC2' => 'Technical Drafting NC II',
        ] as $code => $name) {
            $program = Program::firstOrCreate(['code' => $code], ['name' => $name, 'level' => 'tech_voc', 'years' => 1]);
            $program->courses()->syncWithoutDetaching(Course::whereIn('code', [$code, 'BOSH'])->pluck('id'));
        }
    }

    private function files(): void
    {
        $files = app(FileRepository::class);
        $juan = $this->people['juan'];

        $files->addToLocker($this->file($juan, 'Network cable color codes.txt', "T568B, pins 1 to 8:\nwhite-orange, orange, white-green, blue, white-blue, green, white-brown, brown\n"), $juan);
        $files->addToLocker($this->file($juan, 'Survey questions.txt', "1. How many hours do you study each week?\n2. Where do you usually study?\n"), $juan);

        $files->share($this->file($this->people['admin'], 'Student handbook.txt', "Sample handbook. Replace this with the real one.\n"), Shelf::School, null);
        $files->share($this->file($this->people['admin'], 'Lab safety rules.txt', "Turn off the power before you open a computer.\nNo food or drinks in the lab.\n"), Shelf::School, $this->courses['safety']->id);
        $files->share($this->file($this->people['santos'], 'Subnetting practice sheet.txt', "How many usable hosts are in 192.168.1.0/26?\n"), Shelf::Catalog, $this->courses['css']->id);
        $files->share($this->file($this->people['garcia'], 'Drafting line types.txt', "Object line: thick and solid.\nHidden line: short dashes.\nCenter line: long and short dashes.\n"), Shelf::Catalog, $this->courses['drafting']->id);

        $handout = $this->file($this->people['santos'], 'Local network handout.pdf', $this->pdf('Sample handout: set up a local network'));
        $this->section('css', 'Set Up a Local Network', [...self::NO_SCORE, 'type' => 'handout', 'title' => 'Handout 1', 'file_id' => $handout->id, 'position' => 2])
            ->finishers()->attach($juan->id, ['completed_at' => now(), 'term_id' => $this->term->id]);
        $activity = $this->section('css', 'Set Up a Local Network', ['type' => 'laboratory', 'title' => 'Lab Report 3', 'instructions' => "Set up two computers and share a folder.\nYou may also practice here: https://www.netacad.com", 'position' => 4], $this->endOfDay(-4));
        $activity->submissions()->create([
            'student_id' => $juan->id, 'term_id' => $this->term->id, 'file_id' => $this->file($juan, 'Lab report 3.txt', "Sample lab report.\n")->id,
            'submitted_at' => now()->subDays(4), 'score' => 92, 'feedback' => 'Good work.', 'graded_at' => now()->subDays(2),
        ]);
    }

    /** One of each kind. Nobody has answered them yet. */
    private function quizzes(): void
    {
        $quizzes = app(QuizRepository::class);
        $matching = $this->section('css', 'Set Up a Local Network', ['type' => 'matching', 'title' => 'Network devices', 'instructions' => 'Put the right device beside what it does.', 'max_score' => 4, 'position' => 6], $this->endOfDay(4));
        $quizzes->replace($matching, array_map(fn (string $question, string $answer) => ['text' => $question, 'choices' => [['text' => $answer, 'is_correct' => true]]], array_keys(self::MATCHING), self::MATCHING), ['Printer', 'Monitor']);

        $choice = $this->section('css', 'Set Up a Local Network', ['type' => 'multiple_choice', 'title' => 'Cables and addresses', 'instructions' => 'Choose the best answer.', 'max_score' => 4, 'position' => 7], $this->endOfDay(6));
        $quizzes->replace($choice, array_map(fn (string $question, array $choices) => [
            'text' => $question,
            'choices' => array_map(fn (string $text, int $index) => ['text' => $text, 'is_correct' => $index === $choices[1]], $choices[0], array_keys($choices[0])),
        ], array_keys(self::MULTIPLE_CHOICE), self::MULTIPLE_CHOICE));
    }

    /** A handout and a graded activity in the first module of the other courses. */
    private function firstModules(): void
    {
        foreach (Arr::except($this->courses, 'css') as $key => $course) {
            $teacher = User::findOrFail($this->classes[$key]->teacher_id);
            $module = self::MODULES[$key][0];
            $handout = $this->file($teacher, "{$module}.pdf", $this->pdf("Sample handout: {$module}"));
            $this->section($key, $module, [...self::NO_SCORE, 'type' => 'handout', 'title' => 'Handout 1', 'file_id' => $handout->id, 'position' => 2])
                ->finishers()->attach($this->people['juan']->id, ['completed_at' => now(), 'term_id' => $this->term->id]);
            $activity = $this->section($key, $module, ['type' => 'activity', 'title' => 'Activity 1', 'instructions' => 'Answer the questions in the handout and hand in one file.', 'max_score' => 50, 'position' => 3], $this->endOfDay(-7));

            foreach ($this->classes[$key]->students()->orderBy('users.id')->get() as $index => $student) {
                $activity->submissions()->create([
                    'student_id' => $student->id, 'term_id' => $this->term->id, 'file_id' => $this->file($student, 'Activity 1.txt', "Sample answers.\n")->id,
                    'submitted_at' => now()->subDays(8), 'score' => 46 - 4 * $index, 'graded_at' => now()->subDays(6),
                ]);
            }
        }
    }

    /** The same course again with another teacher. It gets the same sections, but not all of them, and on other days. */
    private function secondClass(): void
    {
        $classes = app(ClassRepository::class);
        $class = $classes->create(['course_id' => $this->courses['css']->id, 'term_id' => $this->term->id, 'school_id' => $this->school->id, 'code' => '1B', 'teacher_id' => $this->people['garcia']->id]);
        $classes->enroll($class, collect([$this->people['faith']->id]));

        $sections = $this->courses['css']->activities()->get();
        foreach ($sections->whereIn('title', ['Reading', 'Handout 1']) as $section) {
            $this->give($class, $section);
        }
        $this->give($class, $sections->firstWhere('title', 'Lab Report 3'), $this->endOfDay(2));
        $this->give($class, $sections->firstWhere('title', 'Quiz 4: IP Addressing'), $this->endOfDay(5));
    }

    /** Adds a section to a module and gives it to the first class of the course. */
    private function section(string $course, string $module, array $data, ?Carbon $due = null): Activity
    {
        $section = Activity::forceCreate([
            'course_id' => $this->courses[$course]->id, 'lesson_id' => $this->courses[$course]->lessons()->where('title', $module)->value('id'),
            'created_by' => $this->classes[$course]->teacher_id, ...$data,
        ]);
        $this->give($this->classes[$course], $section, $due);

        return $section;
    }

    private function give(CourseClass $class, Activity $section, ?Carbon $due = null): void
    {
        app(ActivityRepository::class)->schedule($class, $section, ['given_at' => now(), 'due_at' => $due]);
    }

    private function homePage(): void
    {
        foreach ([
            ['Bring your school ID to the lab', 'You need your school ID to borrow tools and sit at a computer station.'],
            ['Practical assessment schedule', 'Your trainer will post the time slots for each batch in your course page.'],
        ] as [$title, $body]) {
            Announcement::create(['author_id' => $this->people['admin']->id, 'title' => $title, 'body' => $body, 'published_at' => now()]);
        }

        $juan = $this->people['juan'];
        $juan->todos()->createMany([['text' => 'Review for the IP addressing quiz'], ['text' => 'Finish plate 6']]);
        $juan->notifications()->createMany([
            ['text' => 'New module in Technical Drafting NC II', 'sender_id' => $this->people['admin']->id],
            ['text' => 'Graded: Lab Report 3', 'sender_id' => User::firstWhere('first_name', 'Marco')->id],
        ]);
    }

    private function file(User $owner, string $name, string $text): File
    {
        $path = 'files/'.Str::uuid().'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk('local')->put($path, $text);

        return app(FileRepository::class)->create([
            'uploaded_by' => $owner->id, 'name' => $name, 'path' => $path, 'mime_type' => str_ends_with($name, '.pdf') ? 'application/pdf' : 'text/plain', 'size_bytes' => strlen($text),
        ]);
    }

    /** A small PDF of one page with one line of text. */
    private function pdf(string $text): string
    {
        $page = "BT /F1 24 Tf 60 720 Td ({$text}) Tj ET";
        $pdf = "%PDF-1.4\n";
        $starts = [];
        foreach ([
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($page)." >>\nstream\n{$page}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ] as $index => $object) {
            $starts[] = sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        return $pdf."xref\n0 6\n0000000000 65535 f \n".implode('', $starts)."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    private function endOfDay(int $daysFromNow): Carbon
    {
        return now(config('elms.timezone'))->addDays($daysFromNow)->endOfDay();
    }
}
