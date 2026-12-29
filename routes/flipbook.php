<?php

declare(strict_types=1);

use FlipbookKit\Http\ArticleController;
use FlipbookKit\Http\DashboardController;
use FlipbookKit\Http\FileController;
use FlipbookKit\Http\HotspotController;
use FlipbookKit\Http\LeadController;
use FlipbookKit\Http\NotFramed;
use FlipbookKit\Http\OembedController;
use FlipbookKit\Http\PageController;
use FlipbookKit\Http\PublicationController;
use FlipbookKit\Http\ShortLinkController;
use FlipbookKit\Http\SitemapController;
use FlipbookKit\Http\StatisticsController;
use FlipbookKit\Http\TextController;
use FlipbookKit\Http\UploadController;
use FlipbookKit\Http\VersionController;
use FlipbookKit\Http\WholePage;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware([...(array) config('flipbook.routes.middleware'), NotFramed::class, WholePage::class])
    ->prefix((string) config('flipbook.routes.prefix'))
    ->name('flipbook.')
    ->where(['publication' => '[0-9]{1,18}', 'version' => '[0-9]{1,18}', 'article' => '[0-9]{1,18}', 'video' => '[0-9]{1,18}', 'lead' => '[0-9]{1,18}', 'number' => '[0-9]{1,9}', 'token' => '[0-9a-f]{40}'])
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
        Route::delete('publications/{publication}', [PublicationController::class, 'destroy'])->name('publications.destroy');
        Route::get('publications/{publication}/articles', [DashboardController::class, 'articles'])->name('publications.articles');
        Route::get('publications/{publication}/articles.json', [ArticleController::class, 'index'])->name('articles.index');
        Route::get('publications/{publication}/pdf', [DashboardController::class, 'versions'])->name('publications.versions');
        Route::get('publications/{publication}/share', [DashboardController::class, 'share'])->name('publications.share');
        Route::post('publications/{publication}/articles', [ArticleController::class, 'store'])->name('articles.store');
        Route::patch('articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
        Route::delete('articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');
        Route::post('articles/{article}/image', [ArticleController::class, 'picture'])->name('articles.picture');

        Route::get('publications/{publication}/videos', [DashboardController::class, 'videos'])->name('publications.videos');
        Route::post('publications/{publication}/videos', [HotspotController::class, 'store'])->name('videos.store');
        Route::patch('videos/{video}', [HotspotController::class, 'update'])->name('videos.update');
        Route::delete('videos/{video}', [HotspotController::class, 'destroy'])->name('videos.destroy');

        Route::get('publications/{publication}/statistics', [StatisticsController::class, 'show'])->name('publications.statistics');
        Route::get('publications/{publication}/statistics.csv', [StatisticsController::class, 'export'])->name('statistics.export');
        Route::post('publications/{publication}/statistics/forget', [StatisticsController::class, 'forget'])->name('statistics.forget');

        Route::get('publications/{publication}/leads', [LeadController::class, 'index'])->name('publications.leads');
        Route::post('publications/{publication}/form', [LeadController::class, 'update'])->name('leads.form');
        Route::get('publications/{publication}/leads.csv', [LeadController::class, 'export'])->name('leads.export');
        Route::post('publications/{publication}/leads/retry', [LeadController::class, 'retry'])->name('leads.retry');
        Route::post('leads/{lead}/delete', [LeadController::class, 'destroy'])->name('leads.destroy');

        Route::get('versions/{version}/status', [VersionController::class, 'status'])->name('versions.status');
        Route::post('versions/{version}/retry', [VersionController::class, 'retry'])->name('versions.retry');
        Route::post('versions/{version}/skip', [VersionController::class, 'skip'])->name('versions.skip');
        Route::post('versions/{version}/online', [VersionController::class, 'online'])->name('versions.online');
        Route::delete('versions/{version}', [VersionController::class, 'destroy'])->name('versions.destroy');
        Route::post('versions/{version}/page-count', [VersionController::class, 'pageCount'])->name('versions.page-count');
        Route::post('versions/{version}/pages/{number}', [VersionController::class, 'page'])->name('versions.page');
        Route::post('versions/{version}/cover', [VersionController::class, 'cover'])->name('versions.cover');

        // For readers.
        Route::get('versions/{version}/source', [FileController::class, 'source'])->name('source');
        Route::get('versions/{version}/pages/{number}/text', [TextController::class, 'text'])->name('text');
        Route::get('versions/{version}/pages/{number}/words', [TextController::class, 'words'])->name('words');
        Route::get('versions/{version}/pages/{number}/reading', [TextController::class, 'reading'])->name('reading');
        // The limits are for each reader in a minute.
        Route::get('versions/{version}/search', [TextController::class, 'search'])->middleware('throttle:300,1,flipbook-search')->name('search');
        Route::get('versions/{version}/files/{file}', [FileController::class, 'file'])->name('files');
        Route::get('videos/{video}/file', [HotspotController::class, 'file'])->name('videos.file');
        Route::get('articles/{article}/{file}', [ArticleController::class, 'file'])->name('articles.file');
        // These four change nothing for anybody who is signed in, and embedded readers have no session that could prove it.
        Route::withoutMiddleware([PreventRequestForgery::class, VerifyCsrfToken::class])->group(function (): void {
            Route::post('publications/{publication}/links', [ShortLinkController::class, 'create'])->middleware('throttle:60,1,flipbook-links')->name('links.create');
            Route::post('publications/{publication}/quotes', [TextController::class, 'quote'])->middleware('throttle:60,1,flipbook-quotes')->name('quotes.create');
            Route::post('publications/{publication}/leads', [LeadController::class, 'create'])->middleware('throttle:10,1,flipbook-leads')->name('leads.create');
            Route::post('versions/{version}/visits', [StatisticsController::class, 'report'])->middleware('throttle:120,1,flipbook-visits')->name('visits');
        });
        Route::get('check', [FileController::class, 'check'])->name('check');
    });

// The address that readers share. To change the page, see docs/reading.md.
Route::middleware([...(array) config('flipbook.routes.middleware'), WholePage::class])
    ->prefix((string) config('flipbook.routes.reader', 'read'))
    ->name('flipbook.')
    ->group(function (): void {
        // No name of a publication has a dot.
        Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
        Route::get('{publication}/cover.jpg', [PageController::class, 'cover'])->name('cover');
        Route::get('oembed.json', OembedController::class)->name('oembed');
        Route::get('{publication}', [PageController::class, 'read'])->name('read');
        Route::post('{publication}', [PageController::class, 'unlock'])->name('unlock');
        Route::get('{publication}/{article}', [PageController::class, 'read'])->name('article');
        Route::post('{publication}/{article}', [PageController::class, 'unlock'])->name('article.unlock');
    });

// Short addresses, which lead to those above.
Route::middleware((array) config('flipbook.routes.middleware'))
    ->get(config('flipbook.routes.short', 's').'/{code}', [ShortLinkController::class, 'follow'])
    ->where('code', '[0-9A-Za-z]{1,16}')->name('flipbook.short');
