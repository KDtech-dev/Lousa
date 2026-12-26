<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Teacher view. It contains the answer key and must never be returned by a public route. */
class AssessmentApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'assessmentId' => (string) $this->assessment_id,
            'code' => $this->code,
            'accessMode' => 'name',
            'allowedEmails' => [],
            'appRequired' => false,
            'startAt' => $this->starts_at->toISOString(),
            'endAt' => $this->ends_at->toISOString(),
            'durationMinutes' => $this->duration_minutes,
            'attemptMode' => $this->attempt_mode->value,
            'status' => $this->status->value,
            'createdAt' => $this->created_at?->toISOString(),
            'snapshot' => $this->snapshot,
        ];
    }
}
