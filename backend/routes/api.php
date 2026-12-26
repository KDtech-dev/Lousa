<?php

use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AssessmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\ClassroomEnrollmentController;
use App\Http\Controllers\Api\PublicApplicationController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('throttle:public')->prefix('public/applications/{code}')->group(function (): void {
    Route::get('/', [PublicApplicationController::class, 'show']);
    Route::post('/attempts', [PublicApplicationController::class, 'start']);
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::apiResource('classrooms', ClassroomController::class)
        ->only(['index', 'store', 'show', 'update']);

    Route::get('/classrooms/{classroom}/students', [ClassroomEnrollmentController::class, 'index']);
    Route::post('/classrooms/{classroom}/enrollments', [ClassroomEnrollmentController::class, 'store']);
    Route::delete('/classrooms/{classroom}/enrollments/{enrollment}', [ClassroomEnrollmentController::class, 'destroy']);

    Route::get('/activities', [AssessmentController::class, 'index']);
    Route::post('/activities', [AssessmentController::class, 'store']);
    Route::get('/activities/{assessment}', [AssessmentController::class, 'show']);
    Route::put('/activities/{assessment}', [AssessmentController::class, 'update']);
    Route::patch('/activities/{assessment}/archive', [AssessmentController::class, 'archive']);

    Route::get('/applications', [ApplicationController::class, 'index']);
    Route::post('/applications', [ApplicationController::class, 'store']);
    Route::get('/applications/{application}', [ApplicationController::class, 'show'])->whereNumber('application');
    Route::patch('/applications/{application}/close', [ApplicationController::class, 'close'])
        ->whereNumber('application');
});
