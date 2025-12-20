<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SpouseController;
use Illuminate\Support\Facades\Storage;

Route::get('/users', function () {
    return \App\Models\User::all(); });
Route::post('/users', [UserController::class, 'store']);
Route::post('/users/no-tree', [UserController::class, 'storeWithoutTree']);

//EDIT PROFILE - HALAMAN 10
Route::post('/user/update/{id}', [UserController::class, 'updateProfile']);

//HALAMAN UNTUK LOGIN - HALAMAN 1
Route::post('/users/login', [UserController::class, 'login']);

//POST ADD CHILD AND SPOUSE - HALAMAN 9
Route::post('/spouse', [SpouseController::class, 'store']);
Route::post('/users/add-child', [UserController::class, 'addChild']);

//GET SEARCH PROFILE BY NIT AND NAME - HALAMAN 7, HALAMAN 8
Route::get('/search', [UserController::class, 'searchByFamilyTreeIdOrName']);
Route::get('/user/find', [UserController::class, 'getSingleBySearch']);

//GET DETAIL PROFILE BY ID - HALAMAN 5, HALAMAN 6
Route::get('/user/{id}', [UserController::class, 'getById']);

//GET FAMILY CREDENTIAL - HALAMAN 4, HALAMAN 5, HALAMAN 12
Route::get('/users/tree/{family_tree_id}', [UserController::class, 'getByTree']);

//GET FAMILY CREDENTIAL - HALAMAN 2, HALAMAN 3, 
Route::get('/family/count/{id}', [UserController::class, 'countFamilyMembers']);

//----------------------------------------------------------------------------

//TESTING
Route::get('/export-users', [UserController::class, 'exportExcel']);
Route::put('/family/update-profile', [UserController::class, 'updateProfileWithCredential']);
Route::put('/family/update-children', [UserController::class, 'updateChildrenByFamilyTree']);