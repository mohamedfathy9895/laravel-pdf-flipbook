<?php

declare(strict_types=1);

namespace FlipbookKit;

use FlipbookKit\Compression\Compressor;
use FlipbookKit\Compression\GhostscriptCompressor;
use FlipbookKit\Compression\NullCompressor;
use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Limits\PageCounter;
use FlipbookKit\Limits\PdfInspector;
use Illuminate\Support\ServiceProvider;

final class FlipbookServiceProvider extends ServiceProvider
{
    private const MEGABYTE = 1024 * 1024;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/flipbook.php', 'flipbook');

        $this->app->bind(GhostscriptCompressor::class, fn () => new GhostscriptCompressor(
            $this->text('ghostscript.binary'),
            $this->number('compression.above_megabytes') * self::MEGABYTE,
            $this->number('compression.dpi'),
            $this->number('compression.jpeg_quality'),
            $this->number('ghostscript.timeout'),
        ));
        $this->app->bind(Compressor::class, fn ($app) => $this->text('ghostscript.binary') === ''
            ? new NullCompressor
            : $app->make(GhostscriptCompressor::class));
        $this->app->bind(PopplerExtractor::class, fn () => new PopplerExtractor(
            $this->text('poppler.pdftotext'), $this->number('poppler.timeout'),
        ));
        $this->app->bind(PageCounter::class, fn ($app) => new PageCounter(
            $this->text('poppler.pdfinfo'),
            $this->text('ghostscript.binary') === '' ? null : $app->make(GhostscriptCompressor::class),
        ));
        $this->app->bind(PdfInspector::class, fn ($app) => new PdfInspector(
            $app->make(PageCounter::class),
            $this->number('limits.max_megabytes') * self::MEGABYTE,
            $this->number('limits.max_pages'),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'flipbook');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/flipbook.php' => $this->app->configPath('flipbook.php')], 'flipbook-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/flipbook')], 'flipbook-lang');
        }
    }

    private function text(string $key): string
    {
        return trim((string) $this->app->make('config')->get("flipbook.$key"));
    }

    private function number(string $key): int
    {
        return (int) $this->app->make('config')->get("flipbook.$key");
    }
}
