<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StartAttemptRequest;
use App\Http\Resources\PublicApplicationResource;
use App\Http\Resources\StartedAttemptResource;
use App\Models\AssessmentApplication;
use App\Services\ApplicationService;
use App\Services\AttemptService;
use Illuminate\Http\JsonResponse;

class PublicApplicationController extends Controller
{
    public function show(string $code): PublicApplicationResource
    {
        return new PublicApplicationResource($this->findByCode($code));
    }

    public function start(StartAttemptRequest $request, AttemptService $service, string $code): JsonResponse
    {
        [$attempt, $token] = $service->start(
            $this->findByCode($code),
            $request->validated('name'),
            $request->bearerToken(),
        );

        return (new StartedAttemptResource($attempt, $token))
            ->response()
            ->setStatusCode($attempt->wasRecentlyCreated ? 201 : 200);
    }

    private function findByCode(string $code): AssessmentApplication
    {
        return AssessmentApplication::query()->where('code', ApplicationService::normalizeCode($code))->first()
            ?? throw new ApiException(
                404,
                'APP_NOT_FOUND',
                'Esse código não corresponde a uma atividade. Confira o código informado.',
            );
    }
}
