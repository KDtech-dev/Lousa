<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attempt extends Model
{
    use MassPrunable;

    public const RETENTION_YEARS = 1;

    protected $fillable = ['participant_name', 'token_hash', 'started_at', 'deadline_at', 'ended_at', 'status'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'status' => AttemptStatus::class,
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(AssessmentApplication::class, 'application_id');
    }

    /** Student data is kept for one year after the application ended or was closed. */
    public function prunable(): Builder
    {
        $limit = now()->subYears(self::RETENTION_YEARS);

        return static::query()->whereIn('application_id', AssessmentApplication::query()
            ->select('id')
            ->where('ends_at', '<=', $limit)
            ->orWhere('closed_at', '<=', $limit));
    }
}
