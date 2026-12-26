<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** What anyone holding the code may see before starting: no questions, answers or names. */
class PublicApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $questions = $this->snapshot['questions'];

        return [
            'code' => $this->code,
            'title' => $this->snapshot['title'],
            'subject' => $this->snapshot['subject'],
            'description' => $this->snapshot['description'],
            'instructions' => $this->snapshot['instructions'],
            'questionCount' => count($questions),
            'totalPoints' => round(array_sum(array_column($questions, 'points')), 2),
            'startAt' => $this->starts_at->toISOString(),
            'endAt' => $this->ends_at->toISOString(),
            'durationMinutes' => $this->duration_minutes,
            'accessMode' => 'name',
            'attemptMode' => $this->attempt_mode->value,
            'state' => $this->availability(),
            'serverTime' => now()->toISOString(),
        ];
    }
}
