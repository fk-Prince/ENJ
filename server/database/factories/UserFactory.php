<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Without a state, this makes a parent: a user with no row in personels or students.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'middle_name' => null,
            'last_name' => fake()->lastName(),
            'suffix' => null,
            'email' => fake()->unique()->safeEmail(),
            'login_id' => null,
            'password' => null,
        ];
    }

    public function student(string $level = 'tech_voc', ?int $year = null): static
    {
        return $this->afterCreating(fn (User $user) => $user->student()->create([
            'school_id' => self::school()->id, 'student_number' => fake()->unique()->numerify('S-########'), 'level' => $level, 'year_level' => $year,
        ]) && $user->load(['personel', 'student']));
    }

    public function teacher(): static
    {
        return $this->staff([]);
    }

    /** Everyone is in the same school, unless inSchool() says another one. */
    public static function school(): School
    {
        return School::firstOrCreate(['code' => 'ENJ'], ['name' => 'ENJ Test School']);
    }

    /** After student(), teacher() or admin('school_admin'). */
    public function inSchool(School $school): static
    {
        return $this->inSchools($school);
    }

    /** Only staff can be in several. */
    public function inSchools(School ...$schools): static
    {
        return $this->afterCreating(function (User $user) use ($schools) {
            $user->student?->update(['school_id' => $schools[0]->id]);
            $user->personel?->schools()->sync(array_column($schools, 'id'));
            $user->personel?->load('schools');
        });
    }

    /** A super admin, unless another role is given. */
    public function admin(string $role = 'super_admin'): static
    {
        return $this->staff(['role' => $role])->state(fn () => [
            'login_id' => fake()->unique()->bothify('admin-####'),
            'password' => static::$password ??= Hash::make('Password-12345'),
        ]);
    }

    private function staff(array $data): static
    {
        return $this->afterCreating(function (User $user) use ($data) {
            $personel = $user->personel()->create([...$data, 'employee_number' => fake()->unique()->numerify('E-########')]);
            $personel->schools()->sync(($data['role'] ?? null) === 'super_admin' ? [] : [self::school()->id]);
            $user->load(['personel', 'student']);
        });
    }
}
