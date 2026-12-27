<?php

namespace App\Http\Requests;

use App\Guard\ClassGuard;
use App\Http\Requests\Concerns\PlansForClass;
use App\Models\Activity;
use App\Models\CourseClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** For giving a section to a class. The section itself stays the same for everyone. */
class ScheduleActivityRequest extends FormRequest
{
    use PlansForClass;

    /** The teacher of the class and admins. */
    public function authorize(): bool
    {
        abort_unless($this->activity()->course_id === $this->courseClass()->course_id, 404);

        return ClassGuard::canManage($this->user(), $this->courseClass());
    }

    public function rules(): array
    {
        return $this->planRules();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkPlan($validator, $this->courseClass(), $this->activity(), $this->activity()->max_score !== null)];
    }

    private function courseClass(): CourseClass
    {
        return $this->route('class');
    }

    private function activity(): Activity
    {
        return $this->route('activity');
    }
}
