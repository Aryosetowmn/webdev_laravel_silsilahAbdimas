<?php

use App\Http\Controllers\ParentChildRelationController;
use App\Http\Controllers\SpouseController;
use App\Http\Controllers\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/users', fn () => User::query()
    ->where('is_family_member', true)
    ->orderBy('family_tree_id')
    ->get());
Route::post('/users', [UserController::class, 'store']);
Route::post('/users/no-tree', [UserController::class, 'storeWithoutTree']);
Route::post('/users/login', [UserController::class, 'login']);
Route::post('/users/add-child', [UserController::class, 'addChild']);
Route::post('/user/update/{id}', [UserController::class, 'updateProfile'])->whereNumber('id');
Route::get('/user/{id}', [UserController::class, 'getById'])->whereNumber('id');

// Endpoint baru memakai ID teknis. Alias lama tetap membaca NIT dari PDF.
Route::get('/family-tree/{identifier}', [UserController::class, 'getByTechnicalTree']);
Route::get('/users/tree/{identifier}', [UserController::class, 'getByNitTree']);
Route::get('/family/count/{identifier}', [UserController::class, 'countFamilyMembers']);

Route::get('/search', [UserController::class, 'searchByFamilyTreeIdOrName']);
Route::get('/user/find', [UserController::class, 'getSingleBySearch']);

// Endpoint canonical untuk pengembangan CRUD keluarga. Field struktural seperti
// family_tree_id, level, marriage_order, dan child_order tetap dihitung backend.
Route::get('/family-members', [UserController::class, 'index']);
Route::post('/family-members', [UserController::class, 'store']);
Route::post('/family-members/{parent_id}/children', [UserController::class, 'storeChildForMember'])
    ->whereNumber('parent_id');
Route::get('/family-members/{user_id}/marriages', [SpouseController::class, 'index'])
    ->whereNumber('user_id');
Route::get('/family-members/{id}', [UserController::class, 'getById'])->whereNumber('id');
Route::patch('/family-members/{id}', [UserController::class, 'updateProfile'])->whereNumber('id');
Route::delete('/family-members/{id}', [UserController::class, 'destroy'])->whereNumber('id');

Route::get('/users/{user_id}/marriages', [SpouseController::class, 'index'])->whereNumber('user_id');
Route::post('/marriages', [SpouseController::class, 'store']);
Route::get('/marriages/{id}', [SpouseController::class, 'show'])->whereNumber('id');
Route::patch('/marriages/{id}', [SpouseController::class, 'update'])->whereNumber('id');
Route::delete('/marriages/{id}', [SpouseController::class, 'destroy'])->whereNumber('id');

Route::get('/parent-child-relations/{id}', [ParentChildRelationController::class, 'show'])
    ->whereNumber('id');
Route::patch('/parent-child-relations/{id}', [ParentChildRelationController::class, 'update'])
    ->whereNumber('id');

// Alias payload lama; response tetap berupa objek marriage.
Route::post('/spouse', [SpouseController::class, 'store']);

Route::get('/export-users', [UserController::class, 'exportExcel']);
Route::put('/family/update-profile', [UserController::class, 'updateProfileWithCredential']);
Route::put('/family/update-children', [UserController::class, 'updateChildrenByFamilyTree']);
