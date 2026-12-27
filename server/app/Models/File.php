<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One uploaded file. Lockers, shelves, submissions, portfolios, messages and comments point to it, so it is stored only once. */
class File extends Model
{
    use HasPublicId;

    protected $fillable = ['uploaded_by', 'name', 'path', 'mime_type', 'size_bytes'];

    protected $casts = ['size_bytes' => 'integer', 'in_locker' => 'boolean'];

    public function shared(): HasOne
    {
        return $this->hasOne(SharedFile::class);
    }

    public function submission(): HasOne
    {
        return $this->hasOne(Submission::class);
    }

    /** Work a student submitted before their newest one. */
    public function submissionVersion(): HasOne
    {
        return $this->hasOne(SubmissionVersion::class);
    }

    /** Saved by a student to submit later. */
    public function submissionDraft(): HasOne
    {
        return $this->hasOne(SubmissionDraft::class);
    }

    /** The handout or activity it belongs to. */
    public function activity(): HasOne
    {
        return $this->hasOne(Activity::class);
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }

    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(Message::class, 'message_files');
    }

    public function comments(): BelongsToMany
    {
        return $this->belongsToMany(ActivityComment::class, 'comment_files', relatedPivotKey: 'comment_id');
    }

    /** People who keep this file in their locker. */
    public function keepers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'locker_items');
    }

    public function scopeUnused(Builder $query): void
    {
        $query->doesntHave('shared')->doesntHave('submission')->doesntHave('submissionVersion')->doesntHave('submissionDraft')
            ->doesntHave('activity')->doesntHave('keepers')->doesntHave('portfolioItems')->doesntHave('messages')->doesntHave('comments');
    }
}
