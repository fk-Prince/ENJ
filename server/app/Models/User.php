<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentLevel;
use App\Enums\UserRole;
use App\Models\Builders\UserBuilder;
use App\Models\Concerns\HasPublicId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicId, RoutesNotifications;

    /** The ways to look people up are in there. */
    protected static string $builder = UserBuilder::class;

    protected $fillable = [
        'first_name', 'middle_name', 'last_name', 'suffix',
        'email', 'login_id', 'password', 'must_change_password', 'is_active', 'about',
    ];

    protected $hidden = ['password', 'remember_token', 'microsoft_id'];

    protected $attributes = ['is_active' => true, 'must_change_password' => false, 'photo_path' => null, 'about' => null, 'settings' => null, 'last_login_at' => null];

    // Needed to know what kind of user this is.
    protected $with = ['personel', 'student'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /** Staff have the role from the personels table. Without a staff or student row, it's a parent. */
    protected function role(): Attribute
    {
        return Attribute::get(fn () => $this->personel?->role ?? ($this->student ? UserRole::Student : UserRole::Parent))->withoutObjectCaching();
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name} {$this->suffix}"));
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)));
    }

    protected function loginId(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtolower(trim($value)));
    }

    /** Short line under a name, like "Grade 12" or "Teacher". */
    public function detail(): string
    {
        return match ($this->student?->level) {
            StudentLevel::SeniorHigh => "Grade {$this->student->year_level}",
            StudentLevel::College => "College, year {$this->student->year_level}",
            StudentLevel::TechVoc => 'Tech-voc trainee',
            null => $this->role->label(),
        };
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** A school admin or a super admin. */
    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    /** Admins and registrars: they work in the admin area. */
    public function isOffice(): bool
    {
        return in_array($this->role, UserRole::OFFICE, true);
    }

    /**
     * Staff can work at several branches, a student has one. Empty for super admins and parents.
     *
     * @return array<int>
     */
    public function schoolIds(): array
    {
        return $this->personel?->schools->modelKeys() ?? array_filter([$this->student?->school_id]);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function personel(): HasOne
    {
        return $this->hasOne(Personel::class);
    }

    /** Courses this student is or was enrolled in. */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'enrollments', 'student_id')->distinct();
    }

    /** Classes this student is in, also of earlier terms. */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(CourseClass::class, 'enrollments', 'student_id', 'class_id')->withPivot('enrolled_at');
    }

    /** Of a student, one for each term. */
    public function termEnrollments(): HasMany
    {
        return $this->hasMany(TermEnrollment::class, 'student_id');
    }

    /** The newest one that was finished. */
    public function lastEnrollment(): HasOne
    {
        return $this->hasOne(TermEnrollment::class, 'student_id')->ofMany(['enrolled_at' => 'max', 'id' => 'max'], fn (Builder $enrollment) => $enrollment->where('status', EnrollmentStatus::Enrolled));
    }

    public function taughtClasses(): HasMany
    {
        return $this->hasMany(CourseClass::class, 'teacher_id');
    }

    /** Courses in which this teacher has a class. */
    public function taughtCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'classes', 'teacher_id', 'course_id')->distinct();
    }

    /** Parents and guardians of this student. */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guardian_student', 'student_id', 'guardian_id')->withPivot('relationship');
    }

    /** Students this parent or guardian belongs to. */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guardian_student', 'guardian_id', 'student_id')->withPivot('relationship');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_members');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }

    public function locker(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'locker_items')->withPivot('added_at');
    }

    public function todos(): HasMany
    {
        return $this->hasMany(Todo::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
