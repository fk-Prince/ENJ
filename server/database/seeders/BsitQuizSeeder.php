<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Lesson;
use App\Models\QuizQuestion;
use App\Repository\ActivityRepository;
use App\Service\QuizService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * SAMPLE quizzes and two more modules for the courses of BsitSeeder: a multiple choice quiz in the third module, and a matching quiz in the fourth.
 * A course that has a quiz already stays as it is. Run by BsitSeeder, or alone: php artisan db:seed --class=BsitQuizSeeder
 */
class BsitQuizSeeder extends Seeder
{
    /** For each course: the questions with their choices and which one is right, from 0, two modules with a text, and the matching quiz with two wrong answers. */
    private const COURSES = [
        'IT101' => [
            'questions' => [
                'Which part runs the instructions and does the calculations?' => [['Hard drive', 'CPU', 'Monitor', 'Keyboard'], 1],
                'Which memory loses its content when the power is off?' => [['SSD', 'ROM', 'RAM', 'USB drive'], 2],
                'What is binary 1010 in decimal?' => [['8', '10', '12', '20'], 1],
                'How many bits are in one byte?' => [['8', '4', '16', '10'], 0],
                'Which of these is an output device?' => [['Mouse', 'Scanner', 'Microphone', 'Printer'], 3],
            ],
            'modules' => [
                'Operating Systems and Software' => "When you turn on a computer, a small built-in program starts first and loads the operating system. The operating system manages the memory, the files and the devices, and it runs every other program.\n\nSystem software keeps the computer working. Application software helps you do a task, like writing a letter or editing a photo.\n\nTry it: open the settings of your computer or phone and write down which operating system and version it has.",
                'The Internet and Online Safety' => "The internet connects networks all over the world. A web browser asks a server for a page, and the server sends it back.\n\nKeep your accounts safe: use a long password that is different for each account, turn on two-step login, and don't open links from people you don't know.\n\nTry it: look at three of your accounts and check if two-step login is on.",
            ],
            'pairs' => ['Manages the hardware and runs the programs' => 'Operating system', 'Lets the computer work with one device, like a printer' => 'Driver', 'Is made for writing letters and reports' => 'Word processor', 'Finds and removes harmful programs' => 'Antivirus'],
            'extra' => ['Spreadsheet', 'Web browser'],
        ],
        'IT102' => [
            'questions' => [
                'Which flowchart symbol shows a decision?' => [['Rectangle', 'Oval', 'Diamond', 'Arrow'], 2],
                'Which data type fits the value 3.14?' => [['Integer', 'Floating point', 'Boolean', 'Character'], 1],
                'What do you call a loop that never stops?' => [['Infinite loop', 'Nested loop', 'Counting loop', 'Empty loop'], 0],
                'What is the remainder of 7 divided by 3?' => [['0', '2', '3', '1'], 3],
                'What can a Boolean hold?' => [['Any text', 'True or false', 'Any whole number', 'A list of names'], 1],
            ],
            'modules' => [
                'Functions' => "A function is a named group of steps. You write it once and call it as often as you need.\n\nA function can take values and can give one back. The names inside the function that receive the values are parameters. The values you send are arguments.\n\nTry it: write a function that takes the length and width of a room and returns its area.",
                'Arrays and Lists' => "An array keeps many values under one name. Each value has a place, called its index. In many languages the first index is 0.\n\nA loop can visit every value, for example to find the highest score of a class.\n\nTry it: store five scores in an array and print their average.",
            ],
            'pairs' => ['The value you send when you call a function' => 'Argument', 'The name inside the function that receives the value' => 'Parameter', 'What a function gives back' => 'Return value', 'The part of a program where a variable can be used' => 'Scope'],
            'extra' => ['Comment', 'Loop'],
        ],
        'MATH101' => [
            'questions' => [
                'What comes next in 1, 1, 2, 3, 5, 8?' => [['10', '11', '13', '16'], 2],
                'What is the mean of 4, 6 and 8?' => [['6', '5', '7', '18'], 0],
                'What is the median of 3, 9 and 5?' => [['3', '9', '17', '5'], 3],
                'What is the mode of 2, 3, 3 and 7?' => [['2', '3', '7', '15'], 1],
                "What is the first of Polya's four steps?" => [['Look back', 'Carry out the plan', 'Understand the problem', 'Devise a plan'], 2],
            ],
            'modules' => [
                'Logic' => "A proposition is a sentence that is either true or false, but not both. \"Davao is a city\" is one. \"Close the door\" is not.\n\nYou can join propositions with \"and\", \"or\" and \"if, then\", or turn one around with \"not\". A truth table shows when the result is true.\n\nTry it: make the truth table of \"p and q\".",
                'Simple and Compound Interest' => "Simple interest is counted only on the money you started with: I = P x r x t.\n\nCompound interest is also counted on the interest you already earned, so the money grows faster every year.\n\nTry it: find the simple interest of 10,000 pesos at 5% a year after 3 years.",
            ],
            'pairs' => ['p and q' => 'Conjunction', 'p or q' => 'Disjunction', 'If p, then q' => 'Conditional', 'Not p' => 'Negation'],
            'extra' => ['Biconditional', 'Tautology'],
        ],
        'ENG101' => [
            'questions' => [
                'Who puts the idea into words and sends the message?' => [['The receiver', 'The sender', 'The channel', 'The audience'], 1],
                'What is noise in communication?' => [['Anything that disturbs the message', 'The answer of the receiver', 'The topic of the message', 'The way it is sent'], 0],
                'Which of these is nonverbal communication?' => [['An email', 'A phone call', 'A speech', 'Eye contact'], 3],
                'What do you call the response of the receiver?' => [['Context', 'Channel', 'Feedback', 'Code'], 2],
                'Which greeting fits a formal email?' => [['Hey!', 'Dear Professor Cruz,', 'Yo prof', 'What\'s up?'], 1],
            ],
            'modules' => [
                'Writing a Report' => "A report gives facts to someone who has to decide something. Say why you wrote it, what you did, what you found and what should happen next.\n\nUse short sentences and headings, so a busy reader finds the important part quickly.\n\nTry it: read a news story and write a summary of three sentences.",
                'Communicating Across Cultures' => "The same word or gesture can mean something else to people from another place. Ask when you are not sure, and don't guess what someone meant.\n\nPlain words, patience and respect help more than perfect grammar.\n\nTry it: ask a classmate from another town about a custom you don't know, and write down what you learned.",
            ],
            'pairs' => ['Tells the whole report in a few sentences' => 'Summary', 'Says why the report was written' => 'Introduction', 'Shows what was found' => 'Findings', 'Says what should be done next' => 'Recommendation'],
            'extra' => ['Glossary', 'Title page'],
        ],
        'GE101' => [
            'questions' => [
                'Who wrote "I think, therefore I am"?' => [['Plato', 'John Locke', 'René Descartes', 'Sigmund Freud'], 2],
                'What did John Locke compare the mind at birth to?' => [['A blank slate', 'A mirror', 'A machine', 'An iceberg'], 0],
                'For Freud, which part balances our wishes with reality?' => [['The id', 'The superego', 'The shadow', 'The ego'], 3],
                'Who described the looking-glass self?' => [['Carl Rogers', 'Charles Horton Cooley', 'Socrates', 'Erik Erikson'], 1],
                'Which of these is part of your digital footprint?' => [['Your height', 'Your dreams', 'Your posts and comments', 'Your blood type'], 2],
            ],
            'modules' => [
                'Setting Goals' => "A clear goal is easier to reach than a wish. \"I want to do better\" is a wish. \"I will finish my worksheet by Friday\" is a goal.\n\nMake your goals SMART: specific, measurable, achievable, relevant and time-bound.\n\nTry it: write one goal for this month and check it against the five words.",
                'The Social Self' => "We learn who we are from family, friends, school and the community. You may act a little differently with each group, and that is normal.\n\nIt becomes a problem when you hide what is important to you just to fit in.\n\nTry it: list three groups you belong to, and one thing you learned from each.",
            ],
            'pairs' => ['It says exactly what you want to do' => 'Specific', 'You can count or check how far you are' => 'Measurable', 'You can really do it with what you have' => 'Achievable', 'It has a deadline' => 'Time-bound'],
            'extra' => ['Perfect', 'Secret'],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data is not for the live website.');
        }

        foreach (self::COURSES as $code => $content) {
            $course = Course::firstWhere('code', $code);
            if (! $course || $this->classes($course)->isEmpty() || $course->activities()->whereIn('type', ['matching', 'multiple_choice'])->exists()) {
                $this->command?->warn("{$code} has no sample class or has a quiz already, so it stays as it is.");

                continue;
            }
            DB::transaction(fn () => $this->fill($course, $content));
        }
    }

    /** Only classes with sample students, so real ones never get anything of this. */
    private function classes(Course $course): Collection
    {
        return $course->classes()->open()->whereHas('students', fn ($student) => $student->whereIn('users.email', BsitSeeder::studentEmails()))->orderBy('classes.id')->get();
    }

    private function fill(Course $course, array $content): void
    {
        $classes = $this->classes($course);
        $quizzes = app(QuizService::class);

        $third = $course->lessons()->where('position', '<=', 3)->reorder('position', 'desc')->firstOrFail();
        $choice = $this->section($course, $classes, $third, ['type' => 'multiple_choice', 'title' => 'Quiz 1', 'instructions' => 'Choose the best answer.', 'max_score' => count($content['questions'])], 4);
        $quizzes->save($choice, ['questions' => array_map(fn (string $question, array $choices) => ['question' => $question, 'choices' => $choices[0], 'right' => $choices[1]], array_keys($content['questions']), $content['questions'])]);

        $position = (int) $course->lessons()->max('position');
        foreach ($content['modules'] as $title => $text) {
            $lesson = Lesson::create(['course_id' => $course->id, 'position' => ++$position, 'title' => $title]);
            $this->section($course, $classes, $lesson, ['type' => 'text', 'title' => 'Reading', 'instructions' => $text, 'max_score' => null]);
            if ($title === array_key_first($content['modules'])) {
                $matching = $this->section($course, $classes, $lesson, ['type' => 'matching', 'title' => 'Quiz 2', 'instructions' => 'Put the right answer beside each one. Two answers are left over.', 'max_score' => count($content['pairs'])], 9);
                $quizzes->save($matching, [
                    'questions' => array_map(fn (string $question, string $answer) => ['question' => $question, 'answer' => $answer], array_keys($content['pairs']), $content['pairs']),
                    'extra_answers' => $content['extra'],
                ]);
            }
        }

        // Two students of each class took the first quiz: one has everything right, the other two mistakes.
        $right = array_column($content['questions'], 1);
        foreach ($classes as $class) {
            foreach ($class->students()->whereIn('users.email', BsitSeeder::studentEmails())->orderBy('users.id')->limit(2)->get() as $number => $student) {
                $answers = $choice->quizQuestions()->get()->mapWithKeys(fn (QuizQuestion $question, int $index) => [
                    $question->uuid => $number && $index < 2 ? ($right[$index] + 1) % 4 : $right[$index],
                ]);
                $quizzes->submit($choice, $class, $student, $answers->all());
            }
        }
    }

    /**
     * At the end of a module, and given to every class. Each class has another due date.
     *
     * @param  iterable<CourseClass>  $classes
     */
    private function section(Course $course, iterable $classes, Lesson $lesson, array $data, ?int $days = null): Activity
    {
        $section = Activity::forceCreate([
            'course_id' => $course->id, 'lesson_id' => $lesson->id, 'created_by' => BsitSeeder::author() ?? $classes[0]->teacher_id,
            'position' => (int) $course->activities()->where('lesson_id', $lesson->id)->max('position') + 1, ...$data,
        ]);
        foreach ($classes as $index => $class) {
            app(ActivityRepository::class)->schedule($class, $section, ['given_at' => now(), 'due_at' => $days === null ? null : $this->endOfDay($days + $index)]);
        }

        return $section;
    }

    private function endOfDay(int $daysFromNow): Carbon
    {
        return now(config('elms.timezone'))->addDays($daysFromNow)->endOfDay();
    }
}
