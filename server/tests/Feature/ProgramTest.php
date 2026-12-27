<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Program;
use App\Models\User;
use Tests\TestCase;

class ProgramTest extends TestCase
{
    public function test_super_admins_manage_programs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['name' => 'Cookery NC II', 'code' => 'COOK-NC2', 'level' => 'tech_voc', 'years' => 1];

        $uuid = $this->postJson('/api/programs', $data)->assertCreated()->assertJson(['data' => $data])->json('data.uuid');
        $this->postJson('/api/programs', $data)->assertJsonValidationErrors(['name', 'code']);
        $this->postJson('/api/programs', ['level' => 'nursery', 'code' => str_repeat('X', 21)])->assertJsonPath('errors.name.0', 'Enter the name.')->assertJsonValidationErrors(['code', 'level']);
        $this->postJson('/api/programs')->assertJsonPath('errors.code.0', 'Enter the short name.')->assertJsonPath('errors.level.0', 'Choose a type.')->assertJsonPath('errors.years.0', 'Enter how many years it takes.');
        foreach ([0, 7, 1.5, 'four'] as $years) {
            $this->postJson('/api/programs', [...$data, 'years' => $years])->assertJsonValidationErrors('years');
        }

        $this->putJson("/api/programs/{$uuid}", [...$data, 'name' => 'Cookery NC III'])->assertOk()->assertJsonPath('data.name', 'Cookery NC III')->assertJsonPath('data.code', 'COOK-NC2');
        Program::create(['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4]);
        $this->getJson('/api/programs')->assertJsonCount(2, 'data')->assertJsonPath('data.0.code', 'BSIT')->assertJsonPath('data.0.years', 4);

        // Never deleted, only made inactive. Those come last.
        $this->deleteJson("/api/programs/{$uuid}")->assertStatus(405);
        $this->putJson('/api/programs/'.Program::firstWhere('code', 'BSIT')->uuid, ['is_active' => false, 'description' => 'Computers.'])->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.years', 4);
        $this->getJson('/api/programs')->assertJsonCount(2, 'data')->assertJsonPath('data.1.code', 'BSIT')->assertJsonPath('data.1.description', 'Computers.')->assertJsonPath('data.1.courses_count', 0);
    }

    public function test_courses_belong_to_programs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$it, $cs, $old] = [$this->program(), $this->program('BSCS'), $this->program('OLD', false)];
        $data = ['code' => 'IT101', 'title' => 'Programming', 'description' => 'Your first programs.'];

        $this->postJson('/api/courses', $data)->assertJsonPath('errors.programs.0', 'Choose at least one program.');
        foreach ([[$old->uuid], ['nothing'], [$it->uuid, $it->uuid]] as $wrong) {
            $this->postJson('/api/courses', [...$data, 'programs' => $wrong])->assertJsonValidationErrors('programs.0');
        }
        $uuid = $this->postJson('/api/courses', [...$data, 'programs' => [$it->uuid, $cs->uuid]])->assertCreated()->json('data.uuid');
        $this->getJson("/api/programs/{$it->uuid}")->assertOk()->assertJsonPath('data.courses_count', 1)
            ->assertJsonPath('data.courses.0.description', 'Your first programs.')->assertJsonPath('data.courses.0.programs.*.code', ['BSCS', 'BSIT']);
        $this->getJson('/api/courses')->assertJsonPath('data.0.programs.1.code', 'BSIT');

        // Other changes leave the programs as they are, and one that became inactive can stay.
        $this->putJson("/api/courses/{$uuid}", ['is_active' => false])->assertOk();
        $it->update(['is_active' => false]);
        $this->putJson("/api/courses/{$uuid}", ['programs' => []])->assertJsonValidationErrors('programs');
        $this->putJson("/api/courses/{$uuid}", ['programs' => [$it->uuid]])->assertOk();
        $this->getJson("/api/programs/{$it->uuid}")->assertJsonCount(1, 'data.courses')->assertJsonPath('data.courses.0.is_active', false);
        $this->getJson("/api/programs/{$cs->uuid}")->assertJsonCount(0, 'data.courses');

        // School admins choose from the list too. Others don't see the programs of a course.
        $this->actingAs(User::factory()->admin('school_admin')->create())->getJson('/api/programs')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/courses')->assertJsonPath('data.0.programs.0.code', 'BSIT');
    }

    public function test_nobody_else_manages_programs(): void
    {
        $program = Program::create(['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4]);
        $this->getJson('/api/programs')->assertUnauthorized();
        foreach ([User::factory()->admin('school_admin'), User::factory()->admin('school_registrar'), User::factory()->teacher(), User::factory()->student()] as $someone) {
            $user = $someone->create();
            $this->actingAs($user)->getJson('/api/programs')->assertStatus($user->isOffice() ? 200 : 403);
            $this->getJson("/api/programs/{$program->uuid}")->assertForbidden();
            $this->postJson('/api/programs', ['name' => 'X'])->assertForbidden();
            $this->putJson("/api/programs/{$program->uuid}", ['name' => 'X'])->assertForbidden();
        }
    }

    public function test_a_new_program_can_come_with_courses(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4];
        $english = Course::create(['code' => 'ENG101', 'title' => 'English']);
        $gone = Course::create(['code' => 'OLD', 'title' => 'Typing', 'is_active' => false]);
        $save = fn (array $courses) => $this->postJson('/api/programs', [...$data, 'courses' => $courses]);

        $save([[], ['code' => 'ENG101', 'title' => 'Again'], ['uuid' => $gone->uuid]])->assertStatus(422)->assertJsonPath('errors', [
            'courses.2.uuid' => ['This course is inactive or gone. Remove it.'],
            'courses.0.code' => ['Enter the course code.'],
            'courses.1.code' => ['This course code is already used.'],
            'courses.0.title' => ['Enter the course title.'],
        ]);
        $save([['code' => 'IT101', 'title' => 'A'], ['code' => 'it101', 'title' => 'B']])->assertStatus(422)->assertJsonFragment(['courses.1.code' => ['This code is in the list twice.']]);
        $save([['uuid' => $english->uuid], ['uuid' => $english->uuid]])->assertStatus(422);
        $this->assertDatabaseCount('programs', 0)->assertDatabaseCount('courses', 2);

        $uuid = $save([['uuid' => $english->uuid], ['code' => 'IT101', 'title' => 'Programming 1']])->assertCreated()->json('data.uuid');
        $this->getJson("/api/programs/{$uuid}")->assertJsonPath('data.courses.*.code', ['ENG101', 'IT101'])->assertJsonPath('data.courses.1.is_active', true);
        // Only when it is added.
        $this->putJson("/api/programs/{$uuid}", ['courses' => []])->assertOk();
        $this->getJson("/api/programs/{$uuid}")->assertJsonCount(2, 'data.courses');
    }

    public function test_programs_have_a_most_units_and_new_courses_their_units(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4];
        foreach ([0, 61, 20.5, 'many', ''] as $units) {
            $this->postJson('/api/programs', [...$data, 'max_units' => $units])->assertJsonValidationErrors('max_units');
        }
        $save = fn (mixed $units) => $this->postJson('/api/programs', [...$data, 'courses' => [['code' => 'IT101', 'title' => 'A'], ['code' => 'IT102', 'title' => 'B', 'units' => $units], ['code' => 'IT103', 'title' => 'C', 'units' => null]]]);
        $save(1.2)->assertJsonPath('errors', ['courses.1.units' => ['Use whole or half units, like 3 or 1.5.']]);
        $save(12)->assertJsonValidationErrors('courses.1.units');

        $uuid = $save(1.5)->assertCreated()->assertJsonPath('data.max_units', 24)->json('data.uuid');
        $this->getJson("/api/programs/{$uuid}")->assertJsonPath('data.courses.*.units', [3, 1.5, 3])->assertJsonPath('data.courses.0.prerequisites', []);
        $this->putJson("/api/programs/{$uuid}", ['max_units' => 27])->assertOk()->assertJsonPath('data.max_units', 27);
        $this->putJson("/api/programs/{$uuid}", ['years' => 5])->assertOk();
        $this->getJson('/api/programs')->assertJsonPath('data.0.max_units', 27);
    }

    public function test_a_program_has_an_enrollment_fee_and_prices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4];
        $none = ['exam' => null, 'term' => null, 'year' => null, 'whole' => null];
        $this->postJson('/api/programs', [...$data, 'name' => 'Free', 'code' => 'FREE'])->assertCreated()->assertJsonPath('data.enrollment_fee', null)->assertJsonPath('data.prices', $none)->assertJsonPath('data.exams_per_term', null);
        $uuid = $this->postJson('/api/programs', [...$data, 'enrollment_fee' => 2500.5, 'prices' => ['exam' => 1500.25, 'term' => 5500, 'year' => null, 'whole' => 9999999], 'exams_per_term' => 4])->assertCreated()
            ->assertJsonPath('data.enrollment_fee', 2500.5)->assertJsonPath('data.prices', ['exam' => 1500.25, 'term' => 5500, 'year' => null, 'whole' => 9999999])->assertJsonPath('data.exams_per_term', 4)->json('data.uuid');

        $save = fn (array $data) => $this->putJson("/api/programs/{$uuid}", $data);
        foreach ([-1, 1.234, 'x', 1000001] as $amount) {
            $save(['enrollment_fee' => $amount])->assertOnlyJsonValidationErrors('enrollment_fee');
        }
        foreach (['exam', 'term', 'year', 'whole'] as $plan) {
            foreach ([0, -1, 1.234, 'x', 10000000] as $amount) {
                $save(['prices' => [$plan => $amount]])->assertOnlyJsonValidationErrors("prices.{$plan}");
            }
        }
        $save(['prices' => ['month' => 5]])->assertOnlyJsonValidationErrors('prices');
        foreach ([0, 9, 1.5, 'x'] as $exams) {
            $save(['exams_per_term' => $exams])->assertOnlyJsonValidationErrors('exams_per_term');
        }

        $save(['enrollment_fee' => 0])->assertOk()->assertJsonPath('data.enrollment_fee', 0)->assertJsonPath('data.prices.term', 5500)->assertJsonPath('data.exams_per_term', 4);
        $save(['enrollment_fee' => null, 'prices' => ['term' => null]])->assertOk()->assertJsonPath('data.enrollment_fee', null)->assertJsonPath('data.prices', ['exam' => 1500.25, 'term' => null, 'year' => null, 'whole' => 9999999]);
        $this->getJson('/api/programs')->assertJsonPath('data.0.prices.exam', 1500.25);

        foreach ([-1, 1.234, 'x', 1000001] as $amount) {
            $save(['miscellaneous_fee' => $amount])->assertOnlyJsonValidationErrors('miscellaneous_fee');
        }
        $save(['miscellaneous_fee' => 500.25])->assertOk()->assertJsonPath('data.miscellaneous_fee', 500.25)->assertJsonPath('data.enrollment_fee', null);
        $save(['years' => 4])->assertOk()->assertJsonPath('data.miscellaneous_fee', 500.25);
        $save(['miscellaneous_fee' => 0])->assertOk()->assertJsonPath('data.miscellaneous_fee', 0);
        $save(['miscellaneous_fee' => null])->assertOk()->assertJsonPath('data.miscellaneous_fee', null);

        // The number of exams belongs to the price of one.
        $save(['exams_per_term' => null])->assertJsonPath('errors', ['exams_per_term' => ['Enter how many exams or quarters a semester has.']]);
        $save(['prices' => ['exam' => null], 'exams_per_term' => 4])->assertOk()->assertJsonPath('data.exams_per_term', null);
        $save(['exams_per_term' => 4])->assertOk()->assertJsonPath('data.exams_per_term', null);
        $save(['prices' => ['exam' => 1000]])->assertOnlyJsonValidationErrors('exams_per_term');
        $save(['prices' => ['exam' => 1000], 'exams_per_term' => 2])->assertOk()->assertJsonPath('data.exams_per_term', 2);
        $save(['prices' => ['exam' => 1100]])->assertOk()->assertJsonPath('data.prices.exam', 1100)->assertJsonPath('data.exams_per_term', 2);
    }

    public function test_the_tuition_is_not_less_than_the_fees_in_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4, 'enrollment_fee' => 3000, 'miscellaneous_fee' => 500];
        $both = 'The tuition includes the enrollment fee and miscellaneous, so enter at least ₱3,500.00.';
        $this->postJson('/api/programs', [...$data, 'prices' => ['exam' => 1, 'term' => 3499.99, 'year' => 3500, 'whole' => 100], 'exams_per_term' => 4])->assertUnprocessable()
            ->assertJsonPath('errors', ['prices.term' => [$both], 'prices.whole' => [$both]]);
        $this->assertDatabaseCount('programs', 0);
        // One exam can cost less, the fees come with it.
        $uuid = $this->postJson('/api/programs', [...$data, 'prices' => ['exam' => 1, 'term' => 3500], 'exams_per_term' => 4])->assertCreated()->assertJsonPath('data.miscellaneous_fee', 500)->json('data.uuid');

        // Checked with what is saved already.
        $save = fn (array $data) => $this->putJson("/api/programs/{$uuid}", $data);
        $save(['prices' => ['year' => 3000]])->assertUnprocessable()->assertJsonPath('errors', ['prices.year' => [$both]]);
        $save(['miscellaneous_fee' => 500.01])->assertJsonPath('errors', ['prices.term' => ['The tuition includes the enrollment fee and miscellaneous, so enter at least ₱3,500.01.']]);
        $save(['enrollment_fee' => 4000, 'miscellaneous_fee' => null])->assertJsonPath('errors', ['prices.term' => ['The tuition includes the enrollment fee, so enter at least ₱4,000.00.']]);
        $save(['enrollment_fee' => 0, 'miscellaneous_fee' => 3600])->assertJsonPath('errors', ['prices.term' => ['The tuition includes miscellaneous, so enter at least ₱3,600.00.']]);
        $this->getJson("/api/programs/{$uuid}")->assertJsonPath('data.enrollment_fee', 3000)->assertJsonPath('data.miscellaneous_fee', 500)->assertJsonPath('data.prices.term', 3500);
        $save(['miscellaneous_fee' => 600, 'prices' => ['term' => 3600]])->assertOk()->assertJsonPath('data.prices.term', 3600);
        $save(['enrollment_fee' => 9000, 'prices' => ['term' => null]])->assertOk()->assertJsonPath('data.prices.term', null);
        $save(['prices' => ['term' => 100], 'enrollment_fee' => null, 'miscellaneous_fee' => null])->assertOk();
        // A program from before this rule can still be turned off.
        Program::firstWhere('uuid', $uuid)->update(['enrollment_fee' => 3000]);
        $save(['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $save(['enrollment_fee' => 3000])->assertOnlyJsonValidationErrors('prices.term');
    }
}
