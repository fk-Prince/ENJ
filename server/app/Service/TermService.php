<?php

namespace App\Service;

use App\Models\Term;
use App\Models\TermEnrollment;
use App\Repository\TermRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TermService
{
    public function __construct(private TermRepository $termRepository, private ClassScheduleService $classScheduleService) {}

    public function listTerm(): Collection
    {
        return Term::withCount('classes')->newestFirst()->get();
    }

    public function createTerm(array $data): Term
    {
        return $this->termRepository->create($data)->loadCount('classes');
    }

    public function updateTerm(Term $term, array $data): Term
    {
        return DB::transaction(function () use ($term, $data) {
            $this->termRepository->update($term, $data);
            // Terms with a day in common share the rooms.
            if ($term->wasChanged(['starts_on', 'ends_on']) && $problem = $this->classScheduleService->roomProblem($term)) {
                throw ValidationException::withMessages([$term->wasChanged('ends_on') ? 'ends_on' : 'starts_on' => $problem]);
            }

            return $term->loadCount('classes');
        });
    }

    public function deleteTerm(Term $term): void
    {
        abort_if($term->classes()->exists() || $term->submissions()->exists() || $term->comments()->exists(), 422, 'This term has classes, submitted work or comments. Close it instead, so everything is kept.');
        // Results of a class that is gone still belong to the term.
        abort_if(TermEnrollment::where('term_id', $term->id)->exists() || DB::table('subject_results')->where('term_id', $term->id)->exists(), 422, 'This term has enrollments. Close it instead, so everything is kept.');
        abort_if(DB::table('grades')->where('term_id', $term->id)->exists(), 422, 'This term has grades. Close it instead, so everything is kept.');
        $this->termRepository->delete($term);
    }

    /** The chosen term, or else the current one. */
    public function openTerm(?string $uuid): Term
    {
        $term = $uuid ? Term::where('uuid', $uuid)->first() : Term::current();

        return match (true) {
            $term === null => throw ValidationException::withMessages(['term_uuid' => $uuid ? 'Choose a term.' : 'Add a term first.']),
            ! $term->is_open => throw ValidationException::withMessages(['term_uuid' => "{$term->name} is closed. Choose an open term."]),
            default => $term,
        };
    }
}
