<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreApplicationRequest;
use App\Http\Resources\AssessmentApplicationResource;
use App\Models\AssessmentApplication;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ApplicationController extends Controller
{
    public function __construct(private readonly ApplicationService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('manage', AssessmentApplication::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'required', Rule::enum(ApplicationStatus::class)],
            'assessmentId' => ['sometimes', 'required', 'string', 'regex:/^\d{1,18}$/'],
        ], [
            'status.*' => 'Escolha uma situação válida.',
            'assessmentId.*' => 'Escolha uma avaliação válida.',
        ]);

        return AssessmentApplicationResource::collection(
            $request->user()->assessmentApplications()
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['assessmentId'] ?? null, fn ($query, $id) => $query->where('assessment_id', $id))
                ->latest()
                ->latest('id')
                ->get(),
        );
    }

    public function store(StoreApplicationRequest $request): JsonResponse
    {
        $application = $this->service->publish(
            $request->user(),
            $request->validated('assessmentId'),
            $request->startsAt(),
            $request->endsAt(),
            (int) $request->validated('durationMinutes'),
            $request->attemptMode(),
        );

        return (new AssessmentApplicationResource($application))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $application): AssessmentApplicationResource
    {
        return new AssessmentApplicationResource($this->ownedBy($request, $application));
    }

    public function close(Request $request, string $application): AssessmentApplicationResource
    {
        return new AssessmentApplicationResource($this->service->close($this->ownedBy($request, $application)));
    }

    private function ownedBy(Request $request, string $id): AssessmentApplication
    {
        $this->authorize('manage', AssessmentApplication::class);

        return $request->user()->assessmentApplications()->whereKey($id)->first()
            ?? throw new ApiException(404, 'APP_NOT_FOUND', 'A aplicação não foi encontrada.');
    }
}
