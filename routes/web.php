<?php

use App\Http\Controllers\Admin\AssetController as AdminAssetController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\UploadController as AdminUploadController;
use App\Http\Controllers\Admin\VariantController as AdminVariantController;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnsureAdminAuthenticated;
use Illuminate\Support\Facades\Route;

Route::get('/', [HealthController::class, 'index'])->name('service.index');
Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

Route::get('/admin/login', [AdminAuthController::class, 'create'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'store'])->name('admin.login.store');
Route::post('/admin/logout', [AdminAuthController::class, 'destroy'])->name('admin.logout');

Route::middleware(EnsureAdminAuthenticated::class)
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/assets', [AdminAssetController::class, 'index'])->name('assets.index');
        Route::get('/assets/{asset}', [AdminAssetController::class, 'show'])->name('assets.show');
        Route::delete('/assets/{asset}', [AdminAssetController::class, 'destroy'])->name('assets.destroy');
        Route::get('/uploads/create', [AdminUploadController::class, 'create'])->name('uploads.create');
        Route::post('/uploads', [AdminUploadController::class, 'store'])->name('uploads.store');
        Route::resource('variants', AdminVariantController::class)
            ->except(['show', 'destroy']);
    });
