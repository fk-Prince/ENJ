<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Service\SecurityLogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Accounts for a list of students in a CSV file. */
class ImportTest extends TestCase
{
    private const TITLES = 'first_name,middle_name,last_name,suffix,email,program,year,group';

    private const ANA = 'Ana,Reyes,Lopez,,Ana@enj.example,Senior High,11,Grade 11 A';

    private function import(string $text, array $data = [], string $name = 'students.csv'): TestResponse
    {
        return $this->post('/api/students/import', ['check' => 0, ...$data, 'file' => UploadedFile::fake()->createWithContent($name, $text)], ['Accept' => 'application/json']);
    }

    public function test_a_list_is_checked_and_then_saved(): void
    {
        $old = User::factory()->student()->create(['first_name' => 'Ben']);
        $school = $old->student->school_id;
        $group = Group::create(['name' => 'Seniors', 'school_id' => $school]);
        $text = implode("\r\n", [self::TITLES, self::ANA, "Benjamin,,Cruz,,{$old->email},College,2,grade 11 a", '', ',,,,,,,', 'Cy,,Diaz,Jr.,cy@enj.example,tech-voc,,seniors', '']);
        $expected = ['rows' => 3, 'added' => 2, 'existing' => 1, 'new_groups' => ['Grade 11 A'], 'errors' => []];
        $this->mock(SecurityLogService::class)->shouldReceive('record')->once()->withArgs(fn (string $event, ?User $user = null, array $details = []) => $details['accounts'] === 2);

        $this->actingAs(User::factory()->admin('school_registrar')->create());
        $this->import($text, ['check' => 1])->assertOk()->assertExactJson(['saved' => false, ...$expected]);
        $this->assertSame([1, 1], [Student::count(), Group::count()]);
        $this->import($text)->assertOk()->assertExactJson(['saved' => true, ...$expected]);

        $ana = User::firstWhere('email', 'ana@enj.example');
        $this->assertSame(['Ana', 'Reyes', 'Grade 11', $school, null, null], [$ana->first_name, $ana->middle_name, $ana->detail(), $ana->student->school_id, $ana->login_id, $ana->password]);
        $this->assertSame([null, null], [User::firstWhere('email', 'cy@enj.example')->student->year_level, User::firstWhere('email', 'cy@enj.example')->middle_name]);
        // Everyone gets the next number.
        $this->assertSame([sprintf('ST-%03d-000001', $school), sprintf('ST-%03d-000002', $school)], [$ana->student->student_number, User::firstWhere('email', 'cy@enj.example')->student->student_number]);
        // Who had an account stays the same, and is only added to the group.
        $this->assertSame(['Ben', 'tech_voc'], [$old->fresh()->first_name, $old->fresh()->student->level->value]);
        $this->assertEqualsCanonicalizing([$ana->id, $old->id], Group::firstWhere('name', 'Grade 11 A')->members()->pluck('users.id')->all());
        $this->assertSame([1, $school], [$group->members()->count(), Group::firstWhere('name', 'Grade 11 A')->school_id]);
        $this->assertSame(['You are now in the group Grade 11 A'], $old->notifications()->pluck('text')->all());
        // They are found like any other account.
        $this->getJson('/api/users?search=ana lopez')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $ana->uuid);

        $this->import($text, ['check' => 1])->assertExactJson(['saved' => false, 'rows' => 3, 'added' => 0, 'existing' => 3, 'new_groups' => [], 'errors' => []]);
    }

    public function test_files_as_excel_and_google_sheets_save_them(): void
    {
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $titles = 'Student Number;LAST_NAME;First name;Email;Birthday;PROGRAM; Year ';

        $this->import(mb_convert_encoding("{$titles}\r\nS-1;Peña;Niña;nina@enj.example;1 May;College;2\r\n", 'Windows-1252', 'UTF-8'))->assertJsonPath('saved', true);
        $this->import("\u{FEFF}{$titles}\nS-2;\"Dela Cruz; Jr.\";José;jose@enj.example;;COLLEGE;1", name: 'list.TXT')->assertJsonPath('saved', true);
        // It never becomes a formula here, so it is kept as it is written.
        $this->import(self::TITLES."\n=1+1,@b,+c,-d,x@enj.example,tech voc,,=G")->assertJsonPath('saved', true)->assertJsonPath('new_groups', ['=G']);

        $this->assertSame(['Niña Peña', 'José Dela Cruz; Jr.', '=1+1 +c -d'], Student::orderBy('user_id')->pluck('user_id')->map(fn (int $id) => User::find($id)->name)->all());
    }

    public function test_every_problem_is_listed_and_nothing_is_saved(): void
    {
        $registrar = User::factory()->admin('school_registrar')->create();
        $stranger = User::factory()->student()->inSchool(School::create(['name' => 'Far School', 'code' => 'FAR']))->create();
        $rows = [
            self::ANA,
            ',,,,nobody,Kinder,,',
            "\"Two\nlines\",,Diaz,,cy@enj.example,Senior High,10,",
            'Di,,Diaz,,di@enj.example,College,,',
            'Ed,,Diaz,,ANA@enj.example,tech_voc,,',
            "Flo,,Diaz,,{$registrar->email},tech_voc,,",
            "Gil,,Diaz,,{$stranger->email},tech_voc,,",
            'Hal,,Diaz,Junior the 2nd,hal@enj.example,tech_voc,,',
        ];

        $answer = $this->actingAs($registrar)->import(self::TITLES."\n".implode("\n", $rows))->assertOk()->assertJsonPath('saved', false)->json('errors');
        $this->assertSame([
            [3, 'Enter the first name.'], [3, 'Enter the last name.'], [3, 'The email address is not right. It should look like juan@example.com.'], [3, 'Enter the program: Senior High, College or Tech-voc.'],
            [4, 'Enter the year: 11 or 12 for Senior High.'],
            [6, 'Enter the year: 1 to 5 for College.'],
            [7, 'This email address is on line 2 too.'],
            [8, 'This email address is already used by someone else.'],
            [9, 'This email address is already used by someone else.'],
            [10, 'The suffix is too long. Use at most 10 characters.'],
        ], array_map(array_values(...), $answer));
        $this->assertSame([1, 0], [Student::count(), Group::count()]);
    }

    public function test_files_that_are_not_a_list_are_refused(): void
    {
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $student = fn (int $number) => "A,,B,,s{$number}@enj.example,tech-voc,,";
        $many = fn (int $count) => self::TITLES."\n".implode("\n", array_map($student, range(1, $count)));

        $message = fn (string $text, string $name = 'a.csv') => $this->import($text, name: $name)->assertJsonValidationErrors('file')->json('errors.file.0');
        $this->assertStringContainsString('Missing: email, program.', $message("first_name,last_name\nAna,Lopez"));
        $this->assertStringContainsString('no students', $message(self::TITLES."\n,,\n"));
        $this->assertStringContainsString('Missing: first_name', $message(''));
        $this->assertStringContainsString('save it as CSV', $message("PK\x03\x04\0\0", 'a.xlsx'));
        $this->assertStringContainsString('save it as CSV', $message("PK\x03\x04\0\0"));
        $this->assertStringContainsString('more than 1000', $message($many(1001)));
        $this->assertStringContainsString('2 MB', $message(str_repeat('a', 2_200_000)));
        $this->postJson('/api/students/import')->assertJsonValidationErrors(['file', 'check']);
        $this->assertSame(0, Student::count());

        $this->import($many(1000))->assertJsonPath('saved', true);
        $this->assertSame(1000, Student::count());
    }

    public function test_the_students_go_to_the_right_school(): void
    {
        $registrar = User::factory()->admin('school_registrar')->create();
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $text = self::TITLES."\n".self::ANA;
        // Another school may have a group with the same name.
        $other = Group::create(['name' => 'Grade 11 A', 'school_id' => $registrar->schoolIds()[0]]);

        $this->actingAs(User::factory()->admin()->create())->import($text)->assertJsonValidationErrors('school_uuid');
        $this->import($text, ['school_uuid' => $far->uuid])->assertJsonPath('saved', true)->assertJsonPath('new_groups', ['Grade 11 A']);
        // Every school has its own counter.
        $this->assertSame(sprintf('ST-%03d-000001', $far->id), Student::sole()->student_number);
        $this->assertSame([$far->id, 0, 1], [Student::sole()->school_id, $other->members()->count(), $far->groups()->count()]);

        // Others only add to their own school, whatever they send.
        $this->actingAs($registrar)->import(str_replace('Ana@', 'ben@', $text), ['school_uuid' => $far->uuid])->assertJsonPath('saved', true);
        $this->assertSame([1, 1], [$far->students()->count(), $other->members()->count()]);
    }
}
