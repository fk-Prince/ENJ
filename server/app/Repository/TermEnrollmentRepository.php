<?php

namespace App\Repository;

use App\Models\TermEnrollment;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<TermEnrollment> */
class TermEnrollmentRepository extends BaseRepository
{
    protected function model(): string
    {
        return TermEnrollment::class;
    }

    /** For choosing them, see ClassRepository. */
    public function clearClasses(TermEnrollment $enrollment): void
    {
        $enrollment->classes()->detach();
        $enrollment->unsetRelation('classes');
    }

    /** @param  array<array{course_id: int, title: string, grade: string, units: float}>  $credits  All of them, the others are deleted. */
    public function saveCredits(TermEnrollment $enrollment, array $credits): void
    {
        $enrollment->credits()->delete();
        $enrollment->credits()->createMany($credits);
        $enrollment->unsetRelation('credits')->touch();
    }

    /** Until the transaction ends, others who check or add a new student wait. So two of them can't add the same person. */
    public function waitForOthers(): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('new students'))");
    }
}
