<?php

declare(strict_types=1);

use FlipbookKit\Http\DashboardController;
use FlipbookKit\Http\FileController;
use FlipbookKit\Http\PageController;
use FlipbookKit\Http\PublicationController;
use FlipbookKit\Http\UploadController;
use FlipbookKit\Http\VersionController;
use Illuminate\Support\Facades\Route;

Route::middleware((array) config('flipbook.routes.middleware'))
    ->prefix((string) config('flipbook.routes.prefix'))
    ->name('flipbook.')
    ->where(['publication' => '[0-9]{1,18}', 'version' => '[0-9]{1,18}', 'number' => '[0-9]{1,9}', 'token' => '[0-9a-f]{40}'])
    ->group(function (): void {
        // For publishers. Each controller asks FlipbookKit\Http\Access.
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('new', [DashboardController::class, 'create'])->name('publish');
        Route::get('publications/{publication}/edit', [DashboardController::class, 'edit'])->name('publications.edit');
        Route::post('uploads', [UploadController::class, 'start'])->name('uploads.start');
        Route::get('uploads/{token}', [UploadController::class, 'status'])->name('uploads.status');
        Route::post('uploads/{token}/parts/{number}', [UploadController::class, 'part'])->name('uploads.part');
        Route::post('uploads/{token}/finish', [UploadController::class, 'finish'])->name('uploads.finish');
        Route::delete('uploads/{token}', [UploadController::class, 'cancel'])->name('uploads.cancel');

        Route::get('publications/{publication}', [PublicationController::class, 'show'])->name('publications.show');
        Route::patch('publications/{publication}', [PublicationController::class, 'update'])->name('publications.update');

        Route::get('versions/{version}/status', [VersionController::class, 'status'])->name('versions.status');
        Route::post('versions/{version}/retry', [VersionController::class, 'retry'])->name('versions.retry');
        Route::post('versions/{version}/skip', [VersionController::class, 'skip'])->name('versions.skip');
        Route::post('versions/{version}/page-count', [VersionController::class, 'pageCount'])->name('versions.page-count');
        Route::post('versions/{version}/pages/{number}', [VersionController::class, 'page'])->name('versions.page');
        Route::post('versions/{version}/cover', [VersionController::class, 'cover'])->name('versions.cover');

        // For readers.
        Route::get('versions/{version}/source', [FileController::class, 'source'])->name('source');
        Route::get('versions/{version}/pages/{number}/text', [FileController::class, 'text'])->name('text');
        Route::get('versions/{version}/files/{file}', [FileController::class, 'file'])->name('files');
        Route::get('check', [FileController::class, 'check'])->name('check');
    });

// The address that readers share. To change the page, see docs/reading.md.
Route::middleware((array) config('flipbook.routes.middleware'))
    ->prefix((string) config('flipbook.routes.reader', 'read'))
    ->name('flipbook.')
    ->group(function (): void {
        Route::get('{publication}', [PageController::class, 'read'])->name('read');
        Route::post('{publication}', [PageController::class, 'unlock'])->name('unlock');
    });
