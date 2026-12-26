<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\AttemptMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentApplication extends Model
{
    protected $fillable = [
        'assessment_id', 'snapshot', 'code', 'starts_at', 'ends_at', 'duration_minutes', 'attempt_mode', 'status',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
            'attempt_mode' => AttemptMode::class,
            'status' => ApplicationStatus::class,
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class, 'application_id');
    }

    /** @return 'scheduled'|'open'|'closed' */
    public function availability(): string
    {
        if ($this->status === ApplicationStatus::Closed || $this->ends_at->lessThanOrEqualTo(now())) {
            return 'closed';
        }

        return $this->starts_at->isFuture() ? 'scheduled' : 'open';
    }
}
