<?php

namespace Tests\Feature;

use App\Enums\PricePlan;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\Program;
use App\Models\School;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Service\TermEnrollmentService;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Registrar, cashier, registrar: the enrollment fee is paid before the student is enrolled, the rest of the tuition also after that. And payments for other things. */
class PaymentTest extends TestCase
{
    private User $registrar;

    private User $cashier;

    private Program $program;

    private CourseClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 04:00:00');
        [$this->registrar, $this->cashier] = [User::factory()->admin('school_registrar')->create(), User::factory()->admin('school_cashier')->create()];
        $this->program = $this->program();
        $this->program->update(['enrollment_fee' => 3000]);
        $course = $this->course(User::factory()->teacher()->create());
        $course->programs()->attach($this->program);
        $this->class = $this->firstClass($course);
    }

    private function enrollment(string $status = 'pending', array $more = [], string $name = 'Ana'): TermEnrollment
    {
        $enrollment = TermEnrollment::create([
            'student_type' => 'new', 'term_id' => $this->term()->id, 'school_id' => $this->registrar->schoolIds()[0], 'program_id' => $this->program->id, 'year_level' => 1, 'status' => $status, 'step' => 5,
            'info' => TermEnrollmentService::info(['first_name' => $name, 'last_name' => 'Lopez', 'birth_date' => '2000-05-06', 'sex' => 'female', 'phone' => '+639771171913', 'address' => ['province' => 'Davao del Sur', 'city' => 'Davao City', 'barangay' => 'Buhangin'], 'guardian_name' => 'Secret Aunt']),
            'previous_school' => ['name' => 'Davao High', 'level' => 'Grade 12'], 'academic_status' => 'irregular', 'created_by' => $this->registrar->id, ...$more,
        ]);
        $enrollment->classes()->attach($this->class);

        return $enrollment;
    }

    /** Only what is on their form. */
    public function test_a_student_sees_their_own_enrollments(): void
    {
        $student = User::factory()->student()->create();
        $enrollment = $this->enrollment('approved', ['student_id' => $student->id, 'student_type' => 'old', 'enrollment_fee' => 3000, 'documents' => [['id' => 'x', 'title' => 'Secret paper', 'value' => 'documents/x.pdf']], 'return_note' => 'Secret note']);
        $this->pay($enrollment, ['amount' => 1000, 'receipt_number' => 'WRONG-1'])->assertSuccessful();
        $this->voidPayment($enrollment, 'WRONG-1')->assertOk();
        $this->pay($enrollment, ['amount' => 1000, 'receipt_number' => 'GOOD-1'])->assertSuccessful();
        $this->enrollment('pending', ['student_id' => $student->id, 'student_type' => 'old', 'term_id' => $this->term('Semester 2')->id]);
        $this->enrollment('approved', ['student_id' => User::factory()->student()->create()->id, 'student_type' => 'old'], 'Someone');

        $answer = $this->actingAs($student)->getJson('/api/own-enrollments')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $enrollment->uuid)
            ->assertJsonPath('data.0.student.student_number', $student->student->student_number)->assertJsonPath('data.0.info.address.barangay', 'Buhangin')->assertJsonPath('data.0.info.guardian_name', 'Secret Aunt')
            ->assertJsonPath('data.0.term', ['name' => $this->term()->name, 'starts_on' => $this->term()->starts_on->toDateString(), 'ends_on' => $this->term()->ends_on->toDateString()])
            ->assertJsonPath('data.0.classes.0.uuid', $this->class->uuid)->assertJsonPath('data.0.classes.0.teacher', $this->class->teacher->name)
            ->assertJsonPath('data.0.paid', 1000)->assertJsonPath('data.0.payments.*.receipt_number', ['GOOD-1']);
        foreach (['Secret paper', 'Secret note', 'WRONG-1', 'approved_by', 'max_students'] as $private) {
            $this->assertStringNotContainsString($private, $answer->content());
        }
        foreach ([$this->registrar, $this->cashier, User::factory()->teacher()->create(), User::factory()->create()] as $other) {
            $this->actingAs($other)->getJson('/api/own-enrollments')->assertForbidden();
        }
        $this->actingAs($student)->getJson("/api/term-enrollments/{$enrollment->uuid}")->assertForbidden();
    }

    private function act(User $user, TermEnrollment $enrollment, string $action, array $data = []): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/term-enrollments/{$enrollment->uuid}/{$action}", $data);
    }

    private function approved(string $name = 'Ana'): TermEnrollment
    {
        $enrollment = $this->enrollment(name: $name);
        $this->act($this->registrar, $enrollment, 'approve')->assertOk();

        return $enrollment;
    }

    /** @param  array<string, ?float>  $prices */
    private function price(array $prices, mixed $fee = 3000, ?int $exams = null, mixed $miscellaneous = null): void
    {
        $columns = collect($prices)->mapWithKeys(fn ($price, $plan) => [PricePlan::from($plan)->column() => $price]);
        $this->program->update(['enrollment_fee' => $fee, 'miscellaneous_fee' => $miscellaneous, 'exams_per_term' => $exams, ...$columns]);
    }

    private function choose(TermEnrollment $enrollment, ?string $plan): TestResponse
    {
        return $this->actingAs($this->cashier)->putJson("/api/payments/{$enrollment->uuid}/plan", ['price_plan' => $plan]);
    }

    private function voidPayment(TermEnrollment $enrollment, string $receipt): TestResponse
    {
        return $this->actingAs($this->cashier)->postJson("/api/payments/{$enrollment->uuid}/".Payment::firstWhere('receipt_number', $receipt)->uuid.'/void', ['reason' => 'Mistake']);
    }

    /** An enrolled student with an enrollment that is paid like this, in the first term. */
    private function enrolledWith(string $plan, array $more = []): array
    {
        $student = User::factory()->student()->create();
        $first = $this->enrollment('enrolled', ['student_id' => $student->id, 'student_type' => 'old', 'enrollment_fee' => 3000, 'price_plan' => $plan, 'price' => 40000, 'enrolled_at' => now(), ...$more]);

        return [$student, $first];
    }

    private function later(User $student, string $start, array $more = []): TermEnrollment
    {
        $term = $this->term("From {$start}", $start);
        $enrollment = $this->enrollment('pending', ['student_id' => $student->id, 'student_type' => 'old', 'term_id' => $term->id, ...$more]);
        $enrollment->classes()->sync($this->classOf($this->class->course, $this->class->teacher, term: $term));

        return $enrollment;
    }

    private function other(User $student, array $more = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->cashier)->postJson('/api/payments/others', ['student_uuid' => $student->uuid, 'description' => 'Uniform', 'amount' => 850.75, 'method' => 'cash', 'receipt_number' => 'U-1', 'paid_on' => '2026-07-01', ...$more]);
    }

    private function pay(TermEnrollment $enrollment, array $more = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->cashier)->postJson("/api/payments/{$enrollment->uuid}", ['description' => 'Enrollment fee', 'amount' => 3000, 'method' => 'cash', 'receipt_number' => 'OR-1', 'paid_on' => '2026-07-01', ...$more]);
    }

    public function test_the_registrar_approves_the_cashier_receives_and_the_registrar_enrolls(): void
    {
        $enrollment = $this->enrollment();
        $this->act($this->registrar, $enrollment, 'approve')->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.enrollment_fee', 3000)->assertJsonPath('data.paid', 0);
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertConflict()->assertSee('For payment');
        $this->assertSame(['Ana Lopez is approved and can pay now'], $this->cashier->notifications()->pluck('text')->all());

        $this->pay($enrollment, ['amount' => 1000.5])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.paid', 1000.5)->assertJsonPath('data.can_pay', true);
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertConflict();
        $this->assertSame(0, $this->registrar->notifications()->count());
        $this->pay($enrollment, ['amount' => 1999.5, 'receipt_number' => 'OR-2', 'method' => 'e_wallet', 'reference' => 'G-77'])->assertOk()
            ->assertJsonPath('data.status', 'paid')->assertJsonPath('data.paid', 3000)->assertJsonPath('data.can_pay', false)->assertJsonPath('data.payments.1.received_by', $this->cashier->name);
        $this->assertSame(['Ana Lopez has paid. You can enroll them now'], $this->registrar->notifications()->pluck('text')->all());
        $this->pay($enrollment, ['receipt_number' => 'OR-3'])->assertConflict()->assertSee('paid already');

        $this->actingAs($this->registrar)->getJson("/api/term-enrollments/{$enrollment->uuid}")->assertJsonPath('data.payments.1', [
            'uuid' => Payment::firstWhere('receipt_number', 'OR-2')->uuid, 'description' => 'Enrollment fee', 'method' => 'e_wallet', 'reference' => 'G-77', 'receipt_number' => 'OR-2', 'void_reason' => null, 'voided_at' => null,
            'amount' => 1999.5, 'paid_on' => '2026-07-01', 'received_by' => $this->cashier->name, 'voided_by' => null,
        ]);
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk()->assertJsonPath('data.status', 'enrolled')->assertJsonPath('data.paid', 3000);
        $this->assertSame(1, $this->class->students()->count());
    }

    public function test_a_program_without_an_amount_needs_a_payment_and_one_with_zero_none(): void
    {
        $this->program->update(['enrollment_fee' => null]);
        $enrollment = $this->approved();
        $this->assertSame('approved', $enrollment->fresh()->status->value);
        // The amount of an approved enrollment stays as it was.
        $this->program->update(['enrollment_fee' => 5000]);
        $this->pay($enrollment, ['amount' => 1])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.enrollment_fee', null);

        $this->program->update(['enrollment_fee' => 0]);
        $free = $this->enrollment(name: 'Bea');
        $this->act($this->registrar, $free, 'approve')->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame(1, $this->cashier->notifications()->count());
    }

    public function test_a_payment_is_checked(): void
    {
        $enrollment = $this->approved();
        $wrong = fn (array $data, string $field) => $this->pay($enrollment, $data)->assertUnprocessable()->assertOnlyJsonValidationErrors($field);
        foreach ([['amount' => 0], ['amount' => -5], ['amount' => 1.234], ['amount' => 1000001], ['amount' => null], ['amount' => 'x']] as $data) {
            $wrong($data, 'amount');
        }
        $wrong(['description' => ''], 'description');
        $wrong(['description' => str_repeat('x', 256)], 'description');
        $wrong(['price_plan' => 'monthly'], 'price_plan');
        $wrong(['method' => 'gold'], 'method');
        $wrong(['method' => 'bank_transfer'], 'reference');
        $wrong(['receipt_number' => ''], 'receipt_number');
        $wrong(['paid_on' => '2026-07-02'], 'paid_on');
        $this->assertSame(0, Payment::count());

        $this->pay($enrollment, ['amount' => 1])->assertOk();
        $wrong([], 'receipt_number');
        // Another school has its own receipts.
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $there = $this->enrollment('approved', ['school_id' => $far->id], 'Cara');
        $this->pay($there, by: User::factory()->admin('school_cashier')->inSchool($far)->create())->assertOk();
    }

    public function test_a_payment_can_be_voided_and_the_fee_of_an_enrolled_student_stays_paid(): void
    {
        $enrollment = $this->approved();
        $payment = $this->pay($enrollment)->json('data.payments.0.uuid');
        $void = fn (array $data = ['reason' => 'Wrong student'], ?string $uuid = null) => $this->actingAs($this->cashier)->postJson("/api/payments/{$enrollment->uuid}/".($uuid ?? $payment).'/void', $data);
        $void([])->assertJsonPath('errors.reason', ['Enter why this payment is voided.']);
        $void()->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.paid', 0)->assertJsonPath('data.paid_at', null)
            ->assertJsonPath('data.payments.0.void_reason', 'Wrong student')->assertJsonPath('data.payments.0.voided_by', $this->cashier->name);
        $void()->assertConflict();
        // Its receipt stays used.
        $this->pay($enrollment)->assertOnlyJsonValidationErrors('receipt_number');

        $second = $this->pay($enrollment, ['receipt_number' => 'OR-2'])->assertOk()->json('data.payments.1.uuid');
        $other = $this->pay($this->approved('Bea'), ['receipt_number' => 'OR-3'])->json('data.payments.0.uuid');
        $void(uuid: $other)->assertNotFound();
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk();
        $void(uuid: $second)->assertConflict()->assertJsonPath('message', "This student is enrolled, so the enrollment fee of ₱3,000.00 has to stay paid. This payment can't be voided.");
        $this->getJson("/api/payments/{$enrollment->uuid}")->assertJsonPath('data.can_void', false);
    }

    public function test_what_was_paid_stays_when_the_enrollment_is_returned(): void
    {
        $enrollment = $this->approved();
        $payment = $this->pay($enrollment)->json('data.payments.0.uuid');
        $this->act($this->registrar, $enrollment, 'return', ['note' => 'Wrong year'])->assertOk()->assertJsonPath('data.status', 'returned')->assertJsonPath('data.paid', 3000)->assertJsonPath('data.paid_at', null);
        $this->actingAs($this->registrar)->deleteJson("/api/term-enrollments/{$enrollment->uuid}")->assertConflict()->assertSee('payments');
        $this->pay($enrollment, ['receipt_number' => 'OR-2'])->assertConflict()->assertSee('correcting');
        $this->getJson("/api/payments/{$enrollment->uuid}")->assertOk()->assertJsonPath('data.can_pay', false);

        $enrollment->fresh()->update(['status' => 'pending']);
        $this->act($this->registrar, $enrollment, 'approve')->assertOk()->assertJsonPath('data.status', 'paid');
        $this->act($this->registrar, $enrollment, 'return', ['note' => 'Again'])->assertOk();
        $this->actingAs($this->cashier)->postJson("/api/payments/{$enrollment->uuid}/{$payment}/void", ['reason' => 'Money back'])->assertOk()->assertJsonPath('data.status', 'returned')->assertJsonPath('data.paid', 0);
    }

    public function test_the_cashier_only_sees_what_is_needed_to_receive_money(): void
    {
        $draft = $this->enrollment('draft', name: 'Dana');
        [$ana, $bea] = [$this->approved(), $this->approved('Bea')];
        $this->pay($bea);
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $this->enrollment('approved', ['school_id' => $far->id], 'Cara');

        $this->actingAs($this->cashier);
        $list = fn (string $query = '') => $this->getJson("/api/payments{$query}")->assertOk();
        $list()->assertJsonCount(2, 'data')->assertJsonPath('meta.counts', ['approved' => 1, 'paid' => 1, 'enrolled' => 0, 'balance' => 0, 'all' => 2]);
        $this->assertSame([['Ana Lopez', 0], ['Bea Lopez', 3000]], collect($list()->json('data'))->sortBy('name')->map(fn ($row) => [$row['name'], $row['paid']])->values()->all());
        $list('?status=approved')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ana Lopez')->assertJsonMissing(['name' => 'Bea Lopez']);
        $list('?search=bea')->assertJsonCount(1, 'data');
        $this->getJson('/api/payments?status=draft')->assertUnprocessable();
        $this->getJson("/api/payments/{$ana->uuid}")->assertOk()->assertDontSee('Secret Aunt')->assertDontSee('Buhangin')->assertDontSee('2000-05-06');
        $this->getJson("/api/payments/{$draft->uuid}")->assertNotFound();

        $this->getJson('/api/terms')->assertOk();
        $this->getJson('/api/schools')->assertOk()->assertJsonCount(1, 'data');
        foreach (['/api/term-enrollments', "/api/term-enrollments/{$ana->uuid}", '/api/users', '/api/admin/summary', '/api/enrollment/records?search=ana', '/api/programs', '/api/classes', '/api/places', '/api/admin/kpis'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        foreach (['approve', 'return', 'enroll'] as $action) {
            $this->act($this->cashier, $bea, $action, ['note' => 'x', 'email' => 'x@enj.example'])->assertForbidden();
        }
    }

    public function test_only_cashiers_and_admins_of_the_school_receive_money(): void
    {
        $enrollment = $this->approved();
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        foreach ([$this->registrar, User::factory()->teacher()->create(), User::factory()->student()->create(), User::factory()->admin('school_cashier')->inSchool($far)->create(), User::factory()->admin('school_admin')->inSchool($far)->create()] as $user) {
            $this->pay($enrollment, by: $user)->assertForbidden();
            $this->actingAs($user)->getJson("/api/payments/{$enrollment->uuid}")->assertForbidden();
        }
        $this->pay($enrollment, ['amount' => 1], User::factory()->admin('school_admin')->create())->assertOk();
        $this->pay($enrollment, ['amount' => 1, 'receipt_number' => 'OR-2'], User::factory()->admin()->create())->assertOk();
    }

    public function test_only_administrators_add_cashiers_and_they_log_in_with_a_user_id(): void
    {
        $school = School::firstWhere('code', 'ENJ');
        $data = ['role' => 'school_cashier', 'first_name' => 'Cora', 'last_name' => 'Cruz', 'email' => 'cora@enj.example', 'login_id' => 'cora', 'phone' => '0977 117 1913', 'position' => 'Cashier', 'school_uuids' => [$school->uuid]];
        foreach (['school_admin', 'school_registrar'] as $role) {
            $this->actingAs(User::factory()->admin($role)->create())->postJson('/api/users', $data)->assertJsonValidationErrors('role');
        }
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/users', [...$data, 'login_id' => null])->assertJsonValidationErrors('login_id');
        $this->postJson('/api/users', $data)->assertCreated()->assertJsonPath('data.role', 'school_cashier');
        $this->getJson('/api/users?role=school_cashier')->assertOk()->assertJsonCount(2, 'data');

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/admin/login', ['user_id' => $this->cashier->login_id, 'password' => 'Password-12345'])->assertOk()->assertJsonPath('data.role', 'school_cashier');
    }

    public function test_only_the_enrollment_fee_is_needed_to_be_enrolled(): void
    {
        $this->price(['term' => 12000, 'year' => 22000]);
        $enrollment = $this->approved();
        $this->actingAs($this->cashier)->getJson("/api/payments/{$enrollment->uuid}")->assertOk()
            ->assertJsonPath('data.prices', ['exam' => null, 'term' => 12000, 'year' => 22000, 'whole' => null])->assertJsonPath('data.exams_per_term', null)
            ->assertJsonPath('data.price_plan', null)->assertJsonPath('data.price', null)->assertJsonPath('data.left', null)->assertJsonPath('data.covered_by', null)
            ->assertJsonPath('data.can_pay', true)->assertJsonPath('data.can_change_plan', true);
        // The rest can't be received before it is known what the tuition is.
        $this->pay($enrollment, ['amount' => 3000.01])->assertUnprocessable()->assertJsonPath('errors', ['price_plan' => ['This is more than the enrollment fee. Choose how the tuition is paid.']]);
        $this->pay($enrollment, ['amount' => 1000])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->pay($enrollment, ['amount' => 2000.01, 'receipt_number' => 'OR-2'])->assertOnlyJsonValidationErrors('price_plan');
        $this->pay($enrollment, ['amount' => 2000, 'receipt_number' => 'OR-2'])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.can_pay', true)->assertJsonPath('data.left', null);
        $this->pay($enrollment, ['amount' => 1, 'receipt_number' => 'OR-3'])->assertOnlyJsonValidationErrors('price_plan');

        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk()->assertJsonPath('data.enrollment_fee', 3000)->assertJsonPath('data.left', null);
        // The tuition is paid later, and the registrar isn't told again.
        $this->pay($enrollment, ['amount' => 5000.25, 'price_plan' => 'term', 'description' => 'Tuition', 'receipt_number' => 'OR-3'])->assertOk()->assertJsonPath('data.status', 'enrolled')
            ->assertJsonPath('data.price_plan', 'term')->assertJsonPath('data.price', 12000)->assertJsonPath('data.paid', 8000.25)->assertJsonPath('data.left', 3999.75)->assertJsonPath('data.payments.2.description', 'Tuition');
        $this->assertSame(1, $this->registrar->notifications()->count());
        $this->actingAs($this->registrar)->getJson("/api/term-enrollments/{$enrollment->uuid}")->assertOk()->assertJsonPath('data.price_plan', 'term')->assertJsonPath('data.left', 3999.75);
    }

    public function test_more_than_the_fee_can_be_paid_with_a_plan_but_not_more_than_everything(): void
    {
        $this->price(['term' => 12000.1, 'whole' => 90000], 0.2);
        $enrollment = $this->approved();
        $this->pay($enrollment, ['amount' => 9500.1, 'price_plan' => 'term'])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.left', 2500);
        $this->assertSame(1, $this->registrar->notifications()->count());
        $this->pay($enrollment, ['amount' => 2500.01, 'receipt_number' => 'OR-2'])->assertUnprocessable()->assertJsonPath('errors', ['amount' => ['Only ₱2,500.00 is left to pay.']]);
        $this->pay($enrollment, ['amount' => 2500, 'receipt_number' => 'OR-2'])->assertOk()->assertJsonPath('data.left', 0)->assertJsonPath('data.can_pay', false)->assertJsonPath('data.can_change_plan', true);
        $this->pay($enrollment, ['amount' => 1, 'receipt_number' => 'OR-3'])->assertConflict()->assertSee('paid already');
        $this->assertSame(1, $this->registrar->notifications()->count());

        // A plan that is refused with a payment isn't saved either.
        $bea = $this->approved('Bea');
        $this->pay($bea, ['amount' => 20000, 'price_plan' => 'term', 'receipt_number' => 'OR-4'])->assertOnlyJsonValidationErrors('amount');
        $this->assertNull($bea->fresh()->price_plan);
    }

    public function test_each_plan_has_its_total(): void
    {
        $this->price(['exam' => 1500.35, 'term' => 5500, 'year' => 10000, 'whole' => 38000], 500, 3, 700.25);
        // Exams: 500 + 700.25 + 3 x 1500.35. The other prices have both fees in them.
        foreach (['exam' => [5701.3, 3], 'term' => [5500, null], 'year' => [10000, null], 'whole' => [38000, null]] as $plan => [$price, $exams]) {
            $enrollment = $this->approved(ucfirst($plan));
            $this->choose($enrollment, $plan)->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.price_plan', $plan)
                ->assertJsonPath('data.price', $price)->assertJsonPath('data.exams', $exams)->assertJsonPath('data.left', $price)
                ->assertJsonPath('data.enrollment_fee', 500)->assertJsonPath('data.miscellaneous_fee', 700.25)->assertJsonPath('data.prices.exam', 1500.35);
        }
        // What was agreed stays, also when the program changes later.
        $this->price(['exam' => 9999, 'whole' => null], 700, 8, 900);
        $exam = TermEnrollment::firstWhere('price_plan', 'exam');
        $this->choose($exam, 'exam')->assertOk()->assertJsonPath('data.price', 5701.3)->assertJsonPath('data.exams', 3)->assertJsonPath('data.enrollment_fee', 500)->assertJsonPath('data.miscellaneous_fee', 700.25);
        $this->choose($exam, 'whole')->assertUnprocessable()->assertOnlyJsonValidationErrors('price_plan');
        $this->choose($exam, null)->assertJsonPath('errors.price_plan', ['Choose how the tuition is paid.']);
        $this->choose($exam, 'monthly')->assertOnlyJsonValidationErrors('price_plan');
    }

    public function test_the_fees_are_copied_when_it_is_approved(): void
    {
        $this->price(['exam' => 1000, 'term' => 6000, 'year' => 9000], 3000, 4, 500.5);
        $enrollment = $this->enrollment();
        $this->assertNull($enrollment->fresh()->miscellaneous_fee);
        $this->act($this->registrar, $enrollment, 'approve')->assertOk()->assertJsonPath('data.enrollment_fee', 3000)->assertJsonPath('data.miscellaneous_fee', 500.5);

        // The program changes: the fees stay, what is chosen now has the price of now, and it is never less than the fees.
        $this->price(['exam' => 1100, 'term' => 2000, 'year' => 9500], 1000, 2, 100);
        $this->choose($enrollment, 'exam')->assertOk()->assertJsonPath('data.price', 5700.5)->assertJsonPath('data.exams', 2)->assertJsonPath('data.enrollment_fee', 3000)->assertJsonPath('data.miscellaneous_fee', 500.5);
        $this->choose($enrollment, 'year')->assertOk()->assertJsonPath('data.price', 9500);
        $this->choose($enrollment, 'term')->assertOk()->assertJsonPath('data.price', 3500.5)->assertJsonPath('data.left', 3500.5);
        $this->pay($enrollment, ['amount' => 3500.51])->assertJsonPath('errors', ['amount' => ['Only ₱3,500.50 is left to pay.']]);
        // Only the enrollment fee is needed to be enrolled, miscellaneous can wait.
        $this->pay($enrollment)->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.left', 500.5);
        $this->assertSame(1, TermEnrollment::withBalance()->count());
        $this->pay($enrollment, ['amount' => 500.5, 'receipt_number' => 'OR-2'])->assertOk()->assertJsonPath('data.left', 0)->assertJsonPath('data.can_pay', false);
        $this->assertSame(0, TermEnrollment::withBalance()->count());

        // Approved again after a correction, it has the fees of now.
        $this->act($this->registrar, $enrollment, 'return', ['note' => 'Wrong year'])->assertOk()->assertJsonPath('data.miscellaneous_fee', 500.5);
        $enrollment->fresh()->update(['status' => 'pending']);
        $this->act($this->registrar, $enrollment, 'approve')->assertOk()->assertJsonPath('data.enrollment_fee', 1000)->assertJsonPath('data.miscellaneous_fee', 100)->assertJsonPath('data.price', 2000)->assertJsonPath('data.left', 0);
    }

    public function test_miscellaneous_waits_until_a_plan_is_chosen(): void
    {
        $this->price(['exam' => 1000, 'term' => 6000], 3000, 4, 500);
        $enrollment = $this->approved();
        $this->pay($enrollment, ['amount' => 3500])->assertOnlyJsonValidationErrors('price_plan');
        $this->pay($enrollment, ['amount' => 7500.01, 'price_plan' => 'exam'])->assertJsonPath('errors', ['amount' => ['Only ₱7,500.00 is left to pay.']]);
        $this->pay($enrollment, ['amount' => 3500, 'price_plan' => 'exam'])->assertOk()->assertJsonPath('data.price', 7500)->assertJsonPath('data.left', 4000);
        // The semester costs less, but not less than what is paid.
        $this->choose($enrollment, 'term')->assertOk()->assertJsonPath('data.left', 2500);
    }

    public function test_the_only_price_is_set_at_once(): void
    {
        $this->price(['exam' => 2000], null, 4);
        $enrollment = $this->approved();
        $this->actingAs($this->cashier)->getJson("/api/payments/{$enrollment->uuid}")->assertJsonPath('data.price_plan', 'exam')->assertJsonPath('data.price', 8000)->assertJsonPath('data.exams', 4)
            ->assertJsonPath('data.enrollment_fee', null)->assertJsonPath('data.left', 8000)->assertJsonPath('data.can_change_plan', false);
        // Without a fixed fee any payment is enough to be enrolled.
        $this->pay($enrollment, ['amount' => 0.5])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.left', 7999.5);
        $this->pay($enrollment, ['amount' => 7999.51, 'receipt_number' => 'OR-2'])->assertOnlyJsonValidationErrors('amount');

        // Miscellaneous without an enrollment fee, and an enrollment fee without miscellaneous.
        $this->price(['exam' => 2000], null, 4, 250.75);
        $this->assertSame([null, '250.75', '8250.75'], array_values($this->approved('Bea')->fresh()->only(['enrollment_fee', 'miscellaneous_fee', 'price'])));
        $this->price(['exam' => 2000], 3000, 4);
        $this->assertSame(['3000.00', null, '11000.00'], array_values($this->approved('Cara')->fresh()->only(['enrollment_fee', 'miscellaneous_fee', 'price'])));
    }

    public function test_without_a_fixed_fee_any_amount_is_received_before_a_plan_is_chosen(): void
    {
        $this->price(['term' => 5000, 'year' => 9000], null);
        $enrollment = $this->approved();
        $this->pay($enrollment, ['amount' => 6000])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.left', null);
        $this->choose($enrollment, 'term')->assertUnprocessable()->assertJsonPath('errors.price_plan', ['₱6,000.00 is paid already, and this costs only ₱5,000.00. Choose another way to pay the tuition.']);
        $this->choose($enrollment, 'year')->assertOk()->assertJsonPath('data.left', 3000);
    }

    public function test_the_plan_can_change_while_it_is_not_below_what_is_paid(): void
    {
        $this->price(['term' => 8000, 'year' => 12000]);
        $enrollment = $this->approved();
        $this->choose($enrollment, 'year')->assertOk()->assertJsonPath('data.can_change_plan', true);
        $this->pay($enrollment, ['amount' => 8000])->assertOk();
        $this->choose($enrollment, 'term')->assertOk()->assertJsonPath('data.price', 8000)->assertJsonPath('data.left', 0)->assertJsonPath('data.can_pay', false);
        // Also together with a payment, when everything was paid with the plan before.
        $this->pay($enrollment, ['amount' => 1000, 'price_plan' => 'year', 'receipt_number' => 'OR-2'])->assertOk()->assertJsonPath('data.left', 3000)->assertJsonPath('data.can_change_plan', false);
        $this->choose($enrollment, 'term')->assertOnlyJsonValidationErrors('price_plan');

        // It stays after a correction, with the price of now.
        $this->act($this->registrar, $enrollment, 'return', ['note' => 'Wrong year'])->assertOk();
        $this->choose($enrollment, 'year')->assertConflict()->assertSee('correcting');
        $this->price(['year' => 12500]);
        $enrollment->fresh()->update(['status' => 'pending']);
        $this->choose($enrollment, 'year')->assertConflict();
        $this->act($this->registrar, $enrollment, 'approve')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.price_plan', 'year')->assertJsonPath('data.price', 12500)->assertJsonPath('data.left', 3500);

        foreach ([$this->registrar, User::factory()->student()->create()] as $user) {
            $this->actingAs($user)->putJson("/api/payments/{$enrollment->uuid}/plan", ['price_plan' => 'year'])->assertForbidden();
        }
    }

    public function test_the_whole_program_is_paid_once(): void
    {
        $this->price(['term' => 5000, 'whole' => 40000], miscellaneous: 500);
        [$student, $first] = $this->enrolledWith('whole');
        $third = $this->later($student, '2028-06-01');
        $this->act($this->registrar, $third, 'approve')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.enrollment_fee', 0)->assertJsonPath('data.miscellaneous_fee', 0)->assertJsonPath('data.price', null)
            ->assertJsonPath('data.covered_by', ['uuid' => $first->uuid, 'term' => '2026-2027']);
        $this->assertSame(0, $this->cashier->notifications()->count());
        $this->pay($third, ['price_plan' => 'term'])->assertConflict()->assertSee('earlier enrollment');
        $this->pay($third)->assertConflict();
        $this->getJson("/api/payments/{$third->uuid}")->assertOk()->assertJsonPath('data.can_pay', false)->assertJsonPath('data.can_change_plan', false)->assertJsonPath('data.left', null);

        // What is still open is paid at the first one, and its plan has to stay.
        $this->pay($first, ['amount' => 40000.01])->assertJsonPath('errors', ['amount' => ['Only ₱40,000.00 is left to pay.']]);
        $this->pay($first, ['amount' => 40000])->assertOk()->assertJsonPath('data.left', 0)->assertJsonPath('data.can_change_plan', false);
        $this->voidPayment($first, 'OR-1')->assertConflict();
        $this->choose($first, 'term')->assertUnprocessable()->assertJsonPath('errors.price_plan', ["Another semester is paid with this enrollment already, so this can't be changed anymore."]);
        // Once the other one goes back for correction, nothing is paid with it anymore.
        $this->act($this->registrar, $third, 'return', ['note' => 'Wrong year'])->assertOk()->assertJsonPath('data.covered_by', null);
        $this->assertFalse($first->fresh()->isCovering());
    }

    public function test_a_school_year_covers_only_the_semesters_in_it(): void
    {
        $this->price(['term' => 5000, 'year' => 9000]);
        [$student, $first] = $this->enrolledWith('year');
        $approve = fn (TermEnrollment $enrollment) => $this->act($this->registrar, $enrollment, 'approve')->assertOk();
        $approve($this->later($student, '2026-11-01'))->assertJsonPath('data.covered_by.uuid', $first->uuid)->assertJsonPath('data.status', 'paid');
        $approve($this->later($student, '2027-04-30'))->assertJsonPath('data.covered_by.uuid', $first->uuid);
        $approve($this->later($student, '2027-05-01'))->assertJsonPath('data.covered_by', null)->assertJsonPath('data.status', 'approved')->assertJsonPath('data.enrollment_fee', 3000);
        $approve($this->later($student, '2026-01-01'))->assertJsonPath('data.covered_by', null);

        // Not in another program, for someone else, with another plan, or before they were enrolled.
        $other = $this->program('BSCS');
        $this->class->course->programs()->attach($other);
        $approve($this->later($student, '2026-12-01', ['program_id' => $other->id]))->assertJsonPath('data.covered_by', null);
        $approve($this->later(User::factory()->student()->create(), '2026-11-01'))->assertJsonPath('data.covered_by', null);
        [$bea] = $this->enrolledWith('term');
        $approve($this->later($bea, '2026-11-01'))->assertJsonPath('data.covered_by', null);
        [$cara] = $this->enrolledWith('year', ['status' => 'paid']);
        $approve($this->later($cara, '2026-11-01'))->assertJsonPath('data.covered_by', null);
        $approve($this->enrollment(name: 'New'))->assertJsonPath('data.covered_by', null);
    }

    public function test_the_list_of_who_still_has_something_to_pay(): void
    {
        $this->price(['term' => 5000, 'whole' => 40000]);
        $names = function (string $query = '?status=balance') {
            $answer = $this->actingAs($this->cashier)->getJson("/api/payments{$query}")->assertOk();
            $this->assertSame($answer->json('meta.counts.balance'), count($answer->json('data')));

            return collect($answer->json('data'))->map(fn ($row) => explode(' ', $row['name'])[0])->sort()->values()->all();
        };
        $this->approved('Waiting');
        $this->pay($this->approved('Open'), ['receipt_number' => 'A'])->assertOk();
        $this->pay($this->approved('Partly'), ['receipt_number' => 'B', 'amount' => 4999.99, 'price_plan' => 'term'])->assertOk();
        $this->pay($this->approved('Done'), ['receipt_number' => 'C', 'amount' => 5000, 'price_plan' => 'term'])->assertOk();
        [$student] = $this->enrolledWith('whole');
        $covered = $this->later($student, '2027-06-01');
        $this->act($this->registrar, $covered, 'approve')->assertJsonPath('data.status', 'paid');
        $this->assertSame(['Ana', 'Open', 'Partly'], $names());
        $this->assertSame(['Partly'], $names('?status=balance&search=partly'));

        // A payment that was voided doesn't count.
        $this->voidPayment(TermEnrollment::where('info->first_name', 'Done')->firstOrFail(), 'C')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(['Ana', 'Open', 'Partly'], $names());
        $this->program->update(['price_per_term' => null, 'price_whole' => null]);
        // Without prices there is only what was agreed.
        $this->assertSame(['Ana', 'Partly'], $names());
    }

    public function test_after_enrolling_only_what_is_more_than_the_fee_can_be_voided(): void
    {
        $this->price(['term' => 5000]);
        $enrollment = $this->approved();
        $this->pay($enrollment, ['amount' => 2000]);
        $this->pay($enrollment, ['amount' => 1500, 'receipt_number' => 'OR-2']);
        $this->pay($enrollment, ['amount' => 1000, 'receipt_number' => 'OR-3'])->assertOk()->assertJsonPath('data.left', 500);
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk();
        $this->voidPayment($enrollment, 'OR-1')->assertConflict()->assertSee('has to stay paid');
        $this->voidPayment($enrollment, 'OR-2')->assertOk()->assertJsonPath('data.status', 'enrolled')->assertJsonPath('data.paid', 3000)->assertJsonPath('data.left', 2000)->assertJsonPath('data.can_void', false);
        $this->voidPayment($enrollment, 'OR-2')->assertConflict()->assertSee('voided already');
        $this->voidPayment($enrollment, 'OR-3')->assertConflict();
        $this->assertNotNull($enrollment->fresh()->paid_at);

        // Without a fixed fee one payment has to stay.
        $this->price(['term' => 5000], null);
        $bea = $this->approved('Bea');
        $this->pay($bea, ['amount' => 1, 'receipt_number' => 'OR-4']);
        $this->pay($bea, ['amount' => 1000, 'receipt_number' => 'OR-5']);
        $this->act($this->registrar, $bea, 'enroll', ['email' => 'bea@enj.example'])->assertOk();
        $this->voidPayment($bea, 'OR-5')->assertOk()->assertJsonPath('data.paid', 1);
        $this->voidPayment($bea, 'OR-4')->assertConflict()->assertSee('at least one payment has to stay');
    }

    public function test_a_program_without_prices_takes_nothing_after_the_fee(): void
    {
        $enrollment = $this->approved();
        $this->pay($enrollment, ['price_plan' => 'term'])->assertOnlyJsonValidationErrors('price_plan');
        $this->pay($enrollment, ['amount' => 900000])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.can_pay', false)->assertJsonPath('data.can_change_plan', false);
        $this->act($this->registrar, $enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk();
        $this->pay($enrollment, ['receipt_number' => 'OR-2'])->assertConflict()->assertSee('paid already');
    }

    public function test_a_student_pays_for_something_else(): void
    {
        $student = User::factory()->student()->create(['first_name' => 'Uma', 'last_name' => 'Reyes', 'is_active' => false]);
        $student->student->update(['student_number' => 'S-2026-0001']);
        $enrollment = $this->enrollment('approved', ['student_id' => $student->id, 'student_type' => 'old', 'enrollment_fee' => 3000]);
        $payment = $this->other($student)->assertCreated()->assertJsonPath('data.description', 'Uniform')->assertJsonPath('data.amount', 850.75)->assertJsonPath('data.received_by', $this->cashier->name)
            ->assertJsonPath('data.student', ['uuid' => $student->uuid, 'name' => 'Uma Reyes', 'student_number' => 'S-2026-0001'])->assertJsonPath('data.school.code', 'ENJ')->json('data.uuid');
        // It never counts for the enrollment, and can't be reached with it.
        $this->getJson("/api/payments/{$enrollment->uuid}")->assertOk()->assertJsonPath('data.paid', 0)->assertJsonCount(0, 'data.payments');
        $this->postJson("/api/payments/{$enrollment->uuid}/{$payment}/void", ['reason' => 'x'])->assertNotFound();

        foreach ([['description' => ''], ['amount' => 0], ['student_uuid' => null], ['student_uuid' => $this->registrar->uuid], ['paid_on' => '2026-07-02'], ['method' => 'check'], ['receipt_number' => null]] as $wrong) {
            $this->other($student, ['receipt_number' => 'U-9', ...$wrong])->assertOnlyJsonValidationErrors(array_key_first($wrong) === 'method' ? 'reference' : array_key_first($wrong));
        }

        $this->other($student, ['description' => 'School ID', 'receipt_number' => 'U-2'])->assertCreated();
        $list = fn (string $search) => array_column($this->getJson('/api/payments/others?search='.urlencode($search))->assertOk()->json('data'), 'description');
        $this->assertSame(['School ID', 'Uniform'], $list(''));
        $this->assertSame(['Uniform'], $list('uma uniform'));
        $this->assertSame(['School ID'], $list('U-2'));
        $this->assertSame(['School ID', 'Uniform'], $list('20260001'));
        $this->assertSame([], $list('certificate'));

        $void = fn (array $data = ['reason' => 'Money back']) => $this->postJson("/api/payments/others/{$payment}/void", $data);
        $void([])->assertJsonPath('errors.reason', ['Enter why this payment is voided.']);
        $void()->assertOk()->assertJsonPath('data.void_reason', 'Money back')->assertJsonPath('data.voided_by', $this->cashier->name);
        $void()->assertConflict();
    }

    public function test_a_receipt_is_used_once_in_a_school_whatever_it_is_for(): void
    {
        $student = User::factory()->student()->create();
        $enrollment = $this->approved();
        $this->pay($enrollment, ['amount' => 1])->assertOk();
        $this->other($student, ['receipt_number' => 'OR-1'])->assertUnprocessable()->assertJsonPath('errors', ['receipt_number' => ['This receipt number is used already. Check the receipt.']]);
        $this->other($student, ['receipt_number' => 'OR-2'])->assertCreated();
        $this->pay($enrollment, ['amount' => 1, 'receipt_number' => 'OR-2'])->assertOnlyJsonValidationErrors('receipt_number');
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $this->other(User::factory()->student()->inSchool($far)->create(), ['receipt_number' => 'OR-1'], User::factory()->admin()->create())->assertCreated()->assertJsonPath('data.school.code', 'FAR');
    }

    public function test_who_receives_other_payments(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        [$here, $there] = [User::factory()->student()->create(['first_name' => 'Here', 'last_name' => 'Aa']), User::factory()->student()->inSchool($far)->create(['first_name' => 'There', 'last_name' => 'Bb'])];
        $payment = $this->other($here)->assertCreated()->json('data.uuid');
        $this->other($there, ['receipt_number' => 'U-2'])->assertOnlyJsonValidationErrors('student_uuid');
        $this->getJson('/api/payments/students?search=')->assertOk()->assertJsonPath('data', [['uuid' => $here->uuid, 'name' => 'Here Aa', 'student_number' => $here->student->student_number, 'school' => School::firstWhere('code', 'ENJ')->only(['uuid', 'name', 'code'])]]);
        $this->getJson('/api/payments/students?search=there')->assertJsonCount(0, 'data');

        foreach (['school_cashier', 'school_admin'] as $role) {
            $this->actingAs(User::factory()->admin($role)->inSchool($far)->create());
            $this->getJson('/api/payments/others')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson('/api/payments/students')->assertJsonPath('data.*.name', ['There Bb']);
            $this->postJson("/api/payments/others/{$payment}/void", ['reason' => 'x'])->assertForbidden();
        }
        foreach ([$this->registrar, User::factory()->teacher()->create(), $here] as $user) {
            $this->other($here, ['receipt_number' => 'U-3'], $user)->assertForbidden();
            $this->getJson('/api/payments/others')->assertForbidden();
            $this->getJson('/api/payments/students')->assertForbidden();
            $this->postJson("/api/payments/others/{$payment}/void", ['reason' => 'x'])->assertForbidden();
        }

        $this->other($here, ['receipt_number' => 'U-4'], User::factory()->admin('school_admin')->create())->assertCreated();
        $this->other($there, by: User::factory()->admin()->create())->assertCreated();
        $this->getJson('/api/payments/others')->assertJsonCount(3, 'data');
        $this->getJson("/api/payments/others?school={$far->uuid}")->assertJsonPath('data.*.student.name', ['There Bb']);
        $this->getJson("/api/payments/students?school={$far->uuid}")->assertJsonPath('data.*.name', ['There Bb']);
        // One of an enrollment isn't voided here.
        $enrollment = $this->pay($this->approved(), ['amount' => 1])->json('data.payments.0.uuid');
        $this->actingAs($this->cashier)->postJson("/api/payments/others/{$enrollment}/void", ['reason' => 'x'])->assertNotFound();
    }
}
