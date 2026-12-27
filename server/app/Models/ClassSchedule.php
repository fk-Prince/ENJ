<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** When and where a class meets each week. */
class ClassSchedule extends Model
{
    private const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public $timestamps = false;

    /** Day: 1 is Monday, 6 is Saturday. Times are school time without a zone, like "08:00". The end follows from the units of the course, see ClassScheduleService. */
    protected $fillable = ['class_id', 'day', 'starts_at', 'ends_at', 'room_id'];

    protected $attributes = ['room_id' => null];

    protected $with = ['room:id,uuid,name'];

    protected $casts = ['day' => 'integer'];

    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'class_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** The database also keeps seconds. */
    protected function startsAt(): Attribute
    {
        return Attribute::get(fn (string $time) => substr($time, 0, 5));
    }

    protected function endsAt(): Attribute
    {
        return Attribute::get(fn (string $time) => substr($time, 0, 5));
    }

    /** As the website gets it. */
    public function time(): array
    {
        return [...$this->only(['day', 'starts_at', 'ends_at']), 'room' => $this->room?->name, 'room_uuid' => $this->room?->uuid];
    }

    public function dayName(): string
    {
        return self::DAYS[$this->day];
    }

    public function minutes(): int
    {
        return intdiv(strtotime($this->ends_at) - strtotime($this->starts_at), 60);
    }

    /** Right after each other is fine. */
    public function overlaps(self $other): bool
    {
        return $this->day === $other->day && $this->starts_at < $other->ends_at && $other->starts_at < $this->ends_at;
    }

    /** Like "9:00-10:00 AM" and "11:30 AM-1:00 PM". */
    public static function hours(string $from, string $to): string
    {
        [$start, $end] = [strtotime($from), strtotime($to)];

        return date(date('A', $start) === date('A', $end) ? 'g:i' : 'g:i A', $start).'-'.date('g:i A', $end);
    }
}
