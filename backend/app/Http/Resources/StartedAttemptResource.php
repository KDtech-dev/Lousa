<?php

namespace App\Http\Resources;

use App\Models\Attempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Attempt $resource */
class StartedAttemptResource extends JsonResource
{
    // Listed explicitly so a field added to the snapshot is not exposed to students by accident.
    private const PUBLIC_QUESTION_FIELDS = ['id', 'type', 'prompt', 'options', 'points'];

    public function __construct(Attempt $attempt, private readonly string $token)
    {
        parent::__construct($attempt);
    }

    public function toArray(Request $request): array
    {
        return [
            'attempt' => [
                'id' => (string) $this->resource->id,
                'name' => $this->resource->participant_name,
                'status' => $this->resource->status->value,
                'startedAt' => $this->resource->started_at->toISOString(),
                'deadlineAt' => $this->resource->deadline_at->toISOString(),
            ],
            'token' => $this->token,
            'questions' => array_map(
                static fn (array $question): array => array_intersect_key(
                    $question,
                    array_flip(self::PUBLIC_QUESTION_FIELDS),
                ),
                $this->resource->application->snapshot['questions'],
            ),
        ];
    }
}
