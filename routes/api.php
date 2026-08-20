<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FamilyMemberController;
use App\Http\Controllers\FamilyTreeController;
use App\Http\Controllers\MarriageController;
use App\Http\Controllers\ParentChildRelationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/users/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

Route::middleware(['auth.jwt', 'core.family.member'])->group(function () {
    Route::post('/users/logout', [AuthController::class, 'logout']);

    Route::middleware('abilities:profile:self')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::match(['patch', 'post'], '/profile', [ProfileController::class, 'update']);
    });

    Route::middleware('abilities:family:read')->group(function () {
        Route::get('/family-tree', [FamilyTreeController::class, 'show']);
        Route::get('/family/count', [FamilyTreeController::class, 'count']);

        Route::get('/family-members', [FamilyMemberController::class, 'index']);
        Route::get('/family-members/{id}', [FamilyMemberController::class, 'show'])
            ->whereNumber('id');
        Route::get('/family-members/{memberId}/marriages', [MarriageController::class, 'index'])
            ->whereNumber('memberId');

        Route::get('/marriages/{id}', [MarriageController::class, 'show'])
            ->whereNumber('id');
        Route::get('/parent-child-relations/{id}', [ParentChildRelationController::class, 'show'])
            ->whereNumber('id');

        Route::get('/export-users', [FamilyMemberController::class, 'export']);
    });

    Route::middleware('abilities:family:manage')->group(function () {
        Route::post('/family-members/{parentId}/children', [FamilyMemberController::class, 'storeChild'])
            ->whereNumber('parentId');
        Route::patch('/family-members/{id}', [FamilyMemberController::class, 'update'])
            ->whereNumber('id');
        Route::delete('/family-members/{id}', [FamilyMemberController::class, 'destroy'])
            ->whereNumber('id');

        Route::post('/family-members/{memberId}/marriages', [MarriageController::class, 'store'])
            ->whereNumber('memberId');
        Route::match(['put', 'patch'], '/marriages/{id}', [MarriageController::class, 'update'])
            ->whereNumber('id');
        Route::delete('/marriages/{id}', [MarriageController::class, 'destroy'])
            ->whereNumber('id');

        Route::patch('/parent-child-relations/{id}', [ParentChildRelationController::class, 'update'])
            ->whereNumber('id');
    });
});
