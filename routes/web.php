<?php

use App\Http\Controllers\CorrespondenceAttachmentController;
use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/correspondence');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Same permission codes as the PHP app's routes.php. Literal paths before {correspondence}.
    Route::prefix('correspondence')->name('correspondence.')->group(function () {
        Route::get('/', [CorrespondenceController::class, 'index'])->middleware('can:correspondence.view')->name('index');
        Route::get('/create', [CorrespondenceController::class, 'create'])->middleware('can:correspondence.add')->name('create');
        Route::get('/next-number', [CorrespondenceController::class, 'nextNumber'])->middleware('can:correspondence.add')->name('next-number');
        Route::post('/', [CorrespondenceController::class, 'store'])->middleware('can:correspondence.add')->name('store');
        Route::get('/{correspondence}', [CorrespondenceController::class, 'show'])->middleware('can:correspondence.view')->name('show');
        Route::get('/{correspondence}/edit', [CorrespondenceController::class, 'edit'])->middleware('can:correspondence.edit')->name('edit');
        Route::put('/{correspondence}', [CorrespondenceController::class, 'update'])->middleware('can:correspondence.edit')->name('update');
        Route::delete('/{correspondence}', [CorrespondenceController::class, 'destroy'])->middleware('can:correspondence.delete')->name('destroy');
        Route::post('/{correspondence}/status', [CorrespondenceController::class, 'updateStatus'])->middleware('can:correspondence.edit')->name('status');
        Route::get('/{correspondence}/attachment/{attachment}', [CorrespondenceAttachmentController::class, 'show'])->middleware('can:correspondence.view')->name('attachment.show');
        Route::delete('/{correspondence}/attachment/{attachment}', [CorrespondenceAttachmentController::class, 'destroy'])->middleware('can:correspondence.edit')->name('attachment.destroy');
    });
});
