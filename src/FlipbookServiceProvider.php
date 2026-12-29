<?php

declare(strict_types=1);

namespace FlipbookKit;

use FlipbookKit\Articles\Relocator;
use FlipbookKit\Compression\Compressor;
use FlipbookKit\Compression\GhostscriptCompressor;
use FlipbookKit\Compression\NullCompressor;
use FlipbookKit\Console\CleanCommand;
use FlipbookKit\Console\DoctorCommand;
use FlipbookKit\Console\ProcessCommand;
use FlipbookKit\Console\TendCommand;
use FlipbookKit\Doctor\DeliveryCheck;
use FlipbookKit\Doctor\Doctor;
use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Http\Assets;
use FlipbookKit\Http\Embedding;
use FlipbookKit\Leads\Deliveries;
use FlipbookKit\Leads\PublicAddress;
use FlipbookKit\Limits\PageCounter;
use FlipbookKit\Limits\PdfInspector;
use FlipbookKit\Processing\CoverRenderer;
use FlipbookKit\Processing\FreePages;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\Steps;
use FlipbookKit\Processing\TaskLog;
use FlipbookKit\Statistics\Counter;
use FlipbookKit\Statistics\Recorder;
use FlipbookKit\Statistics\Totals;
use FlipbookKit\Storage\VersionFiles;
use FlipbookKit\Uploads\Uploads;
use FlipbookKit\View\Highlights;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\ServiceProvider;

final class FlipbookServiceProvider extends ServiceProvider
{
    private const MEGABYTE = 1024 * 1024;

    private int $workerNoted = 0;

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
            $this->text('poppler.pdftotext'), $this->number('poppler.timeout'), pdfinfo: $this->text('poppler.pdfinfo'),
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
        $this->app->bind(CoverRenderer::class, fn ($app) => new CoverRenderer(
            $this->text('ghostscript.binary') === '' ? null : $app->make(GhostscriptCompressor::class),
            $this->text('poppler.pdftoppm'),
        ));
        $this->app->bind(Processor::class, fn ($app) => new Processor(
            $app->make(Steps::class),
            $app->make(Bus::class),
            $app->make('events'),
            $app->make(ExceptionHandler::class),
            $app->make(VersionFiles::class),
            $app->make(Relocator::class),
            // Longer than any step: the main program, plus counting and copying.
            $this->number('ghostscript.timeout') + $this->number('poppler.timeout') + 600,
            $this->text('processing.mode') === 'queue',
            $this->text('processing.connection') ?: null,
            $this->text('processing.queue') ?: null,
        ));
        $this->app->bind(Uploads::class, fn ($app) => new Uploads(
            $app->make('filesystem'),
            $app->make(PdfInspector::class),
            $app->make(Processor::class),
            $this->text('uploads.disk'),
            $this->number('uploads.part_megabytes') * self::MEGABYTE,
            $this->number('uploads.keep_hours') * 3600,
            $this->number('limits.max_video_megabytes') * self::MEGABYTE,
        ));
        $this->app->bind(Assets::class, fn ($app) => new Assets($app->make('url'), $app->publicPath()));
        $this->app->bind(Embedding::class, static function ($app): Embedding {
            $domains = $app->make('config')->get('flipbook.embedding.domains') ?? [];

            return new Embedding($app, $app->make('translator'), array_values(array_filter(array_map(trim(...), is_array($domains) ? $domains : explode(',', (string) $domains)))));
        });
        foreach ([Counter::class, Totals::class] as $class) {
            $this->app->bind($class, static fn ($app) => new $class($app->make('db')->connection()));
        }
        $this->app->bind(Recorder::class, static fn ($app) => new Recorder($app->make('db')->connection(), $app->make(Counter::class)));
        $this->app->bind(FreePages::class, fn ($app) => new FreePages(
            $app->make('filesystem'), $this->text('ghostscript.binary') === '' ? null : $app->make(GhostscriptCompressor::class), $app->make('log'),
        ));
        $this->app->bind(PublicAddress::class, static fn ($app) => new PublicAddress((bool) $app->make('config')->get('flipbook.leads.private_webhooks')));
        $this->app->bind(Deliveries::class, static fn ($app) => new Deliveries(
            array_map($app->make(...), array_values((array) $app->make('config')->get('flipbook.leads.destinations'))),
        ));
        $this->app->bind(TaskLog::class, fn ($app) => new TaskLog($app->make('db')->connection()));
        $this->app->bind(Doctor::class, fn ($app) => new Doctor(
            $app->make('config'), $app->make('db')->connection(), $app->make('filesystem'), $app->make(TaskLog::class),
            $app->make(DeliveryCheck::class), $app->make(Assets::class),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'flipbook');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'flipbook');
        $this->callAfterResolving('blade.compiler', static fn ($blade) => $blade->component(Highlights::class, 'flipbook-highlights'));
        $this->loadRoutesFrom(__DIR__.'/../routes/flipbook.php');

        $this->app->make('events')->listen(Looping::class, $this->noteWorker(...));

        if ($this->app->runningInConsole()) {
            $this->commands([ProcessCommand::class, CleanCommand::class, TendCommand::class, DoctorCommand::class]);
            $this->callAfterResolving(Schedule::class, $this->schedule(...));
            $this->publishes([__DIR__.'/../config/flipbook.php' => $this->app->configPath('flipbook.php')], 'flipbook-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/flipbook')], 'flipbook-lang');
            $this->publishes([__DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/flipbook')], 'flipbook-views');
            // Laravel publishes "laravel-assets" again after every "composer update".
            $this->publishes(Assets::toPublish($this->app->publicPath()), ['flipbook-assets', 'laravel-assets']);
        }
    }

    private function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->app->make(Kernel::class)->call('flipbook:clean'))->name('flipbook:clean')->hourly();
        $commands = ['flipbook:tend' => TendCommand::class] + ($this->text('processing.mode') === 'cron' ? ['flipbook:process' => ProcessCommand::class] : []);
        foreach ($commands as $name => $command) {
            // In the background, so that the other tasks of the site need not wait.
            // That takes proc_open; without it the command runs inside the scheduler.
            function_exists('proc_open')
                ? $schedule->command($command)->everyMinute()->runInBackground()
                : $schedule->call(fn () => $this->app->make(Kernel::class)->call($name))->name($name)->everyMinute();
        }
    }

    /** Lets flipbook:doctor tell whether a queue worker is running. */
    private function noteWorker(Looping $event): void
    {
        $config = $this->app->make('config');
        $connection = $this->text('processing.connection') ?: $config->get('queue.default');
        $queue = $this->text('processing.queue') ?: $config->get("queue.connections.$connection.queue", 'default');
        if ($this->text('processing.mode') !== 'queue' || $event->connectionName !== $connection
            || ! in_array($queue, explode(',', $event->queue), true) || time() - $this->workerNoted < 60) {
            return;
        }
        $this->workerNoted = time();
        try {
            $this->app->make(TaskLog::class)->ran(TaskLog::WORKER);
        } catch (\Throwable) {
            // Not worth stopping the worker for: the tables may not exist yet.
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
