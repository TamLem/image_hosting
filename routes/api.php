<?php

use App\Http\Controllers\UploadContentController;
use App\Http\Controllers\UploadIntentController;
use App\Http\Middleware\AuthenticateServiceRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticateServiceRequest::class)->group(function (): void {
    Route::post('/media/uploads', [UploadIntentController::class, 'store'])
        ->name('media.uploads.store');
});

Route::put('/media/uploads/{asset}/content', UploadContentController::class)
    ->name('media.uploads.content');
