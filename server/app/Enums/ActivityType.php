<?php

namespace App\Enums;

/** What a part of a module is. */
enum ActivityType: string
{
    case Handout = 'handout';
    case Text = 'text';
    case Activity = 'activity';
    case Laboratory = 'laboratory';
    case Task = 'task';
    case Matching = 'matching';
    case MultipleChoice = 'multiple_choice';

    public function label(): string
    {
        return match ($this) {
            self::Handout => 'Handout',
            self::Text => 'Plain text',
            self::Activity => 'Activity',
            self::Laboratory => 'Laboratory exercise',
            self::Task => 'Task performance',
            self::Matching => 'Matching quiz',
            self::MultipleChoice => 'Multiple choice quiz',
        };
    }

    /** Students always hand these in. A plain text may have a score too, a handout never has one. */
    public function needsScore(): bool
    {
        return $this->isQuiz() || $this->allowsMoreSubmissions();
    }

    /** The teacher decides how many times students can submit it. */
    public function allowsMoreSubmissions(): bool
    {
        return in_array($this, [self::Activity, self::Laboratory, self::Task], true);
    }

    /** Answered on the page and graded right away, instead of handing in a file. */
    public function isQuiz(): bool
    {
        return in_array($this, [self::Matching, self::MultipleChoice], true);
    }
}
