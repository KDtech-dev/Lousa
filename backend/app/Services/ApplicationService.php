<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\AssessmentStatus;
use App\Enums\AttemptMode;
use App\Enums\AttemptStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\AssessmentResource;
use App\Models\AssessmentApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    // No 0/O, 1/I/L: the code is read from a board and typed by hand.
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 8;

    public function publish(
        User $teacher,
        string $assessmentId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        int $durationMinutes,
        AttemptMode $attemptMode,
    ): AssessmentApplication {
        return DB::transaction(function () use (
            $teacher, $assessmentId, $startsAt, $endsAt, $durationMinutes, $attemptMode,
        ): AssessmentApplication {
            // The draft editor takes the same lock, so the copy never mixes two versions of the questions.
            $assessment = $teacher->assessments()->whereKey($assessmentId)->lockForUpdate()->first()
                ?? throw new ApiException(404, 'ASSESSMENT_NOT_FOUND', 'A avaliação não foi encontrada.');

            if ($assessment->status === AssessmentStatus::Archived) {
                throw new ApiException(
                    409,
                    'ASSESSMENT_ARCHIVED',
                    'Uma avaliação arquivada não pode receber novas aplicações.',
                );
            }

            $assessment->load('questions');

            if ($assessment->questions->isEmpty()) {
                throw ValidationException::withMessages([
                    'assessmentId' => 'Adicione questões à avaliação antes de publicar.',
                ]);
            }

            return $teacher->assessmentApplications()->create([
                'assessment_id' => $assessment->getKey(),
                'snapshot' => (new AssessmentResource($assessment))->response()->getData(true)['data'],
                'code' => $this->unusedCode(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $durationMinutes,
                'attempt_mode' => $attemptMode,
                'status' => ApplicationStatus::Published,
            ]);
        });
    }

    public function close(AssessmentApplication $application): AssessmentApplication
    {
        return DB::transaction(function () use ($application): AssessmentApplication {
            $locked = AssessmentApplication::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ApplicationStatus::Closed) {
                return $locked;
            }

            $now = CarbonImmutable::now();
            $locked->status = ApplicationStatus::Closed;
            $locked->closed_at = $now;
            $locked->save();

            $open = $locked->attempts()->where('status', AttemptStatus::InProgress);
            (clone $open)->where('deadline_at', '<=', $now)->update([
                'status' => AttemptStatus::Expired,
                'ended_at' => DB::raw('deadline_at'),
            ]);
            $open->update(['status' => AttemptStatus::Expired, 'ended_at' => $now]);

            return $locked;
        });
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    private function unusedCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (AssessmentApplication::query()->where('code', $code)->exists());

        return $code;
    }
}
