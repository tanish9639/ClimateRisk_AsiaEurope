<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ClimateController;
use App\Http\Controllers\PredictionController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::view('/forgot-password', 'auth.forgot')->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', [ClimateController::class, 'dashboard'])->name('dashboard');
    Route::get('/map', [ClimateController::class, 'map'])->name('map');
    Route::get('/analysis', [ClimateController::class, 'analysis'])->name('analysis');
    Route::get('/predictions', [PredictionController::class, 'index'])->name('predictions');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('reports.store');
    Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
    Route::get('/api/v1/regions', [ClimateController::class, 'regions']);
    Route::get('/api/v1/observations/series', [ClimateController::class, 'observationSeries']);
    Route::get('/admin', [ClimateController::class, 'admin'])->middleware('role:admin')->name('admin');
    Route::get('/admin/password', [AdminController::class, 'editPassword'])->middleware('role:admin')->name('admin.password.edit');
    Route::post('/admin/password', [AdminController::class, 'updatePassword'])->middleware(['role:admin', 'throttle:5,1'])->name('admin.password.update');
    Route::post('/admin/datasets', [AdminController::class, 'storeDataset'])->middleware('role:admin')->name('admin.datasets.store');
    Route::delete('/admin/datasets/{dataset}', [AdminController::class, 'deleteDataset'])->middleware('role:admin')->name('admin.datasets.destroy');
    Route::patch('/admin/users/{user}/role', [AdminController::class, 'updateUserRole'])->middleware('role:admin')->name('admin.users.role');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
