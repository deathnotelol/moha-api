<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\CategoryController;

// =====================
// Authentication Routes
// =====================
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api');

// Current User Info
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:api');

// =====================
// Public Routes
// Anyone can view 
// =====================
Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{id}', [PostController::class, 'show']);
Route::get('/menus', [MenuController::class, 'index']);


//Categories
Route::get('/categories', [CategoryController::class, 'index']);

// =====================
// Protected Routes
// =====================
Route::prefix('v1')->group(function () {
    // Categories - only Admin
    Route::middleware(['auth:api', 'role:admin,editor'])->group(function () {
        Route::apiResource('categories', CategoryController::class);
    });

    // Posts - only Admin or Editor can manage (create/update/delete)
    Route::middleware(['auth:api', 'role:admin,editor'])->group(function () {
        Route::apiResource('posts', PostController::class)->except(['index']);
    });
});

Route::middleware(['auth:api', 'role:admin'])->group(function () {
    Route::apiResource('menus', MenuController::class)->except(['index', 'show']);
    Route::post('menus/reorder', [MenuController::class, 'reorder']);
    Route::post('menus/bulk-update', [MenuController::class, 'bulkUpdate']);
});

// =====================
// Extra Role Testing
// =====================
Route::middleware(['auth:api', 'role:admin'])->get('/admin-only', function () {
    return response()->json(['message' => 'Welcome Admin!']);
});

Route::middleware(['auth:api', 'role:admin,editor'])->get('/editor-section', function () {
    return response()->json(['message' => 'Hello Editor or Admin!']);
});

Route::middleware(['auth:api'])->get('/user-section', function () {
    return response()->json(['message' => 'Any logged-in user can see this.']);
});
