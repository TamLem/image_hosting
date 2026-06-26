<?php

use App\Http\Controllers\Admin\ApiClientController as AdminApiClientController;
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
        Route::post('/assets/{asset}/retry', [AdminAssetController::class, 'retry'])->name('assets.retry');
        Route::post('/assets/{asset}/restore', [AdminAssetController::class, 'restore'])->name('assets.restore');
        Route::delete('/assets/{asset}', [AdminAssetController::class, 'destroy'])->name('assets.destroy');
        Route::get('/uploads/create', [AdminUploadController::class, 'create'])->name('uploads.create');
        Route::post('/uploads', [AdminUploadController::class, 'store'])->name('uploads.store');
        Route::get('/api-clients', [AdminApiClientController::class, 'index'])->name('api-clients.index');
        Route::get('/api-clients/create', [AdminApiClientController::class, 'create'])->name('api-clients.create');
        Route::post('/api-clients', [AdminApiClientController::class, 'store'])->name('api-clients.store');
        Route::patch('/api-clients/{apiClient}/rotate', [AdminApiClientController::class, 'rotate'])->name('api-clients.rotate');
        Route::patch('/api-clients/{apiClient}/enable', [AdminApiClientController::class, 'enable'])->name('api-clients.enable');
        Route::patch('/api-clients/{apiClient}/disable', [AdminApiClientController::class, 'disable'])->name('api-clients.disable');
        Route::delete('/api-clients/{apiClient}', [AdminApiClientController::class, 'destroy'])->name('api-clients.destroy');
        Route::patch('/variants/{variant}/retire', [AdminVariantController::class, 'retire'])->name('variants.retire');
        Route::patch('/variants/{variant}/restore', [AdminVariantController::class, 'restore'])->name('variants.restore');
        Route::resource('variants', AdminVariantController::class)
            ->except(['show']);
    });
