<?php

namespace App\Services;

use App\Enums\AttemptMode;
use App\Enums\AttemptStatus;
use App\Exceptions\ApiException;
use App\Models\AssessmentApplication;
use App\Models\Attempt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AttemptService
{
    /**
     * Starts an attempt, or continues the open one that the browser's token belongs to.
     *
     * A repeated name is accepted on purpose: rejecting it would let someone keep a classmate out.
     *
     * @return array{0: Attempt, 1: string} the attempt and its token
     */
    public function start(AssessmentApplication $application, string $name, ?string $previousToken): array
    {
        return DB::transaction(function () use ($application, $name, $previousToken): array {
            // Closing takes an exclusive lock, so no attempt can start behind a finished close.
            $application = AssessmentApplication::query()
                ->whereKey($application->getKey())
                ->sharedLock()
                ->firstOrFail();

            $this->ensureOpen($application);

            $now = CarbonImmutable::now()->startOfSecond();
            $previous = $previousToken === null ? null : $application->attempts()
                ->where('token_hash', self::hashToken($previousToken))
                ->first();

            if ($previous?->status === AttemptStatus::InProgress && $previous->deadline_at->greaterThan($now)) {
                return [$previous->setRelation('application', $application), $previousToken];
            }

            if ($previous && $application->attempt_mode === AttemptMode::Single) {
                throw new ApiException(409, 'ATTEMPT_LIMIT', 'Esta atividade permite uma única tentativa.');
            }

            if ($previous?->status === AttemptStatus::InProgress) {
                $previous->update(['status' => AttemptStatus::Expired, 'ended_at' => $previous->deadline_at]);
            }

            $token = bin2hex(random_bytes(32));
            $attempt = $application->attempts()->create([
                'participant_name' => $name,
                'token_hash' => self::hashToken($token),
                'started_at' => $now,
                'deadline_at' => $now->addMinutes($application->duration_minutes)->min($application->ends_at),
                'status' => AttemptStatus::InProgress,
            ]);

            return [$attempt->setRelation('application', $application), $token];
        });
    }

    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function ensureOpen(AssessmentApplication $application): void
    {
        match ($application->availability()) {
            'scheduled' => throw new ApiException(409, 'APP_NOT_OPEN', 'Esta atividade ainda não está aberta.'),
            'closed' => throw new ApiException(409, 'APP_CLOSED', 'Esta atividade foi encerrada.'),
            'open' => null,
        };
    }
}
