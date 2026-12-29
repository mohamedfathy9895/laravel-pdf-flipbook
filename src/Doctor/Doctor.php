<?php

declare(strict_types=1);

namespace FlipbookKit\Doctor;

use FlipbookKit\Http\Assets;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\ShareImage;
use FlipbookKit\Processing\TaskLog;
use FlipbookKit\Uploads\PartSize;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Symfony\Component\Process\Process;
use Throwable;

/** Looks at the server and says what is missing and how to fix it. */
final class Doctor
{
    private const MEGABYTE = 1024 * 1024;

    /** Cron and workers are thought to be stopped after this many seconds of silence. */
    private const SILENCE = 900;

    /** @param array<string, string> $ini PHP settings to use in place of the real ones */
    public function __construct(
        private readonly Repository $config,
        private readonly ConnectionInterface $database,
        private readonly Factory $disks,
        private readonly TaskLog $tasks,
        private readonly DeliveryCheck $delivery,
        private readonly Assets $assets,
        private readonly array $ini = [],
    ) {}

    /** @return iterable<Finding> */
    public function examine(): iterable
    {
        yield from $this->programs();
        yield $this->images();
        yield $this->uploads();
        yield $this->temporaryFolder();
        yield $this->scripts();
        $disk = $this->disk();
        yield $disk;
        if ($disk->level !== Level::Error) {
            yield from $this->delivery->examine();
        }
        $tables = $this->tables();
        yield $tables;
        yield $this->cache();
        if ($tables->level === Level::Ok) {
            yield $this->processing();
            yield $this->versions();
        }
    }

    /** @return iterable<Finding> */
    private function programs(): iterable
    {
        if (! function_exists('proc_open')) {
            yield new Finding('Programs', Level::Warning,
                'PHP may not start programs (proc_open is disabled). PDFs are not compressed, and the browser of the publisher makes the text and the cover.',
                'Ask your host to remove proc_open from disable_functions in php.ini.');

            return;
        }

        $without = 'PDFs are not compressed.';
        $version = $this->probe('ghostscript.binary', '--version', '~^(\d+\.\d+(?:\.\d+)?)~');
        yield match (true) {
            $version === '' => new Finding('Ghostscript', Level::Warning, "Turned off. $without", 'Set FLIPBOOK_GHOSTSCRIPT to use it.'),
            $version === null => new Finding('Ghostscript', Level::Warning, "Not found. $without",
                'Install Ghostscript (Debian and Ubuntu: apt install ghostscript), or set FLIPBOOK_GHOSTSCRIPT to its full path.'),
            version_compare($version, '9.50', '<') => new Finding('Ghostscript', Level::Warning, "Version $version is too old. $without", 'Install version 9.50 or later.'),
            default => new Finding('Ghostscript', Level::Ok, "Version $version."),
        };

        foreach ([
            'pdftotext' => 'The browser of the publisher reads the text, which is less exact for Arabic.',
            'pdfinfo' => 'Pages are counted by Ghostscript or by the browser.',
            'pdftoppm' => 'It is only needed for covers when there is no Ghostscript.',
        ] as $program => $without) {
            $version = $this->probe("poppler.$program", '-v', '~version (\d[\d.]*).*poppler~is');
            $variable = 'FLIPBOOK_'.strtoupper($program);
            yield match ($version) {
                '' => new Finding("Poppler $program", Level::Warning, "Turned off. $without", "Set $variable to use it."),
                null => new Finding("Poppler $program", Level::Warning, "Not found, or not from Poppler. $without",
                    "Install Poppler (Debian and Ubuntu: apt install poppler-utils), or set $variable to its full path."),
                default => new Finding("Poppler $program", Level::Ok, "Version $version."),
            };
        }
    }

    private function images(): Finding
    {
        return ShareImage::available()
            ? new Finding('Images', Level::Ok, 'GD can make images for shared links.')
            : new Finding('Images', Level::Warning, 'No image is made for shared links.', 'Install the GD extension of PHP, with JPEG support.');
    }

    private function uploads(): Finding
    {
        if (! filter_var($this->ini('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            return new Finding('Uploads', Level::Error, 'PHP refuses all uploads.', 'Set file_uploads = On in php.ini.');
        }
        $limit = PartSize::phpLimit($this->ini);
        $size = round($limit / self::MEGABYTE, 1).' MB';
        if ($limit < self::MEGABYTE) {
            return new Finding('Uploads', Level::Error, "PHP accepts only $size at a time.", 'Set upload_max_filesize and post_max_size to 2M or more in php.ini.');
        }

        return new Finding('Uploads', Level::Ok, "PHP accepts $size at a time on the command line. Larger PDFs arrive in parts.");
    }

    private function temporaryFolder(): Finding
    {
        $folder = sys_get_temp_dir();
        if (! is_dir($folder) || ! is_writable($folder)) {
            return new Finding('Temporary folder', Level::Error, "$folder cannot be written.", 'Allow the PHP user to write there, or set sys_temp_dir in php.ini.');
        }

        return $this->space('Temporary folder', $folder) ?? new Finding('Temporary folder', Level::Ok, "$folder can be written.");
    }

    private function scripts(): Finding
    {
        $outdated = $this->assets->outdated();

        return $outdated === []
            ? new Finding('Scripts', Level::Ok, 'The scripts of the viewer are in the public folder.')
            : new Finding('Scripts', Level::Error, 'Missing or old in public/'.Assets::FOLDER.': '.implode(', ', $outdated).'. Publications cannot be read.', 'Run: '.Assets::COMMAND);
    }

    private function disk(): Finding
    {
        $name = trim((string) $this->config->get('flipbook.storage.disk'));
        $subject = "Disk \"$name\"";
        $path = trim((string) $this->config->get('flipbook.storage.folder'), '/').'/doctor-'.bin2hex(random_bytes(6)).'.txt';
        try {
            $disk = $this->disks->disk($name);
            $works = $disk->put($path, 'flipbook') !== false && $disk->get($path) === 'flipbook';
            $works = $disk->delete($path) !== false && $works;
            $reason = 'a test file could not be written, read and deleted';
        } catch (Throwable $e) {
            [$works, $reason] = [false, $e->getMessage()];
        }
        if (! $works) {
            return new Finding($subject, Level::Error, "Does not work: $reason.", 'Check this disk in config/filesystems.php and the rights of its folder, or choose another with FLIPBOOK_DISK.');
        }

        return ($disk instanceof LocalFilesystemAdapter ? $this->space($subject, $disk->path('')) : null)
            ?? new Finding($subject, Level::Ok, 'Files can be written, read and deleted.');
    }

    private function tables(): Finding
    {
        try {
            $schema = $this->database->getSchemaBuilder();
            $missing = array_filter(
                ['flipbook_publications', 'flipbook_versions', 'flipbook_pages', 'flipbook_tasks', 'flipbook_uploads', 'flipbook_upload_parts'],
                static fn (string $table): bool => ! $schema->hasTable($table),
            );
        } catch (Throwable $e) {
            return new Finding('Database', Level::Error, 'Cannot be reached: '.$e->getMessage(), 'Check the DB_ settings in .env.');
        }

        return $missing === []
            ? new Finding('Database', Level::Ok, 'All tables exist.')
            : new Finding('Database', Level::Error, 'Tables are missing: '.implode(', ', $missing).'.', 'Run: php artisan migrate');
    }

    /** SQLite lets one write at a time, and the cache of Laravel fails instead of waiting for its turn. */
    private function cache(): Finding
    {
        $store = 'cache.stores.'.$this->config->get('cache.default');
        $connection = $this->config->get("$store.connection") ?? $this->config->get('database.default');
        if ($this->config->get("$store.driver") === 'database' && $this->config->get("database.connections.$connection.driver") === 'sqlite') {
            return new Finding('Cache', Level::Warning, 'It is kept in SQLite. With several readers at once some requests fail, and statistics miss visits.', 'Set CACHE_STORE=file in .env.');
        }

        return new Finding('Cache', Level::Ok, 'It can take several readers at once.');
    }

    private function processing(): Finding
    {
        $mode = $this->config->get('flipbook.processing.mode');
        if ($mode === 'queue') {
            $connection = $this->config->get('flipbook.processing.connection') ?? $this->config->get('queue.default');
            $driver = $this->config->get("queue.connections.$connection.driver");
            if ($driver === null || $driver === 'null') {
                return new Finding('Processing', Level::Error, "The queue connection \"$connection\" does not work.", 'Set FLIPBOOK_QUEUE_CONNECTION to a connection from config/queue.php, or FLIPBOOK_PROCESSING=cron.');
            }
            if ($driver === 'sync') {
                return new Finding('Processing', Level::Warning, 'The "sync" queue makes the publisher wait until the PDF is processed.', 'Set FLIPBOOK_PROCESSING=cron, or use a queue with a worker.');
            }
            $queue = $this->config->get('flipbook.processing.queue');

            return $this->alive(TaskLog::WORKER, 'The queue worker', "Keep this running: php artisan queue:work $connection".($queue ? " --queue=$queue" : ''));
        }
        if ($mode !== 'cron') {
            return new Finding('Processing', Level::Error, 'FLIPBOOK_PROCESSING must be "cron" or "queue".', 'Set FLIPBOOK_PROCESSING=cron');
        }

        return $this->alive(TaskLog::CRON, 'Cron', 'Add this line to cron: * * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1');
    }

    private function alive(string $task, string $name, string $fix): Finding
    {
        $now = now()->getTimestamp();
        $last = $this->tasks->lastRun($task);
        // A worker is silent during a long step, but its claim shows it is there.
        $working = Version::query()->where('claimed_until', '>=', $now)->exists();
        if ($last !== null && ($now - $last <= self::SILENCE || $working)) {
            return new Finding('Processing', Level::Ok, "$name last ran ".$this->ago($now - $last).'.');
        }

        return new Finding('Processing', Level::Error,
            $last === null ? "$name has never run, so uploads are not processed." : "$name last ran ".$this->ago($now - $last).', so uploads are not processed.', $fix);
    }

    private function versions(): Finding
    {
        $failed = Version::query()->where('status', VersionStatus::Failed->value)->count();
        $waiting = Version::query()->whereIn('status', [VersionStatus::Pending->value, VersionStatus::Processing->value])->count();
        $message = "Waiting or in progress: $waiting. Failed: $failed.";

        return $failed > 0
            ? new Finding('Uploads so far', Level::Warning, $message, 'The error_code and error_log columns of flipbook_versions say why.')
            : new Finding('Uploads so far', Level::Ok, $message);
    }

    /** Null when there is room for the original, a copy and the compressed file. */
    private function space(string $subject, string $folder): ?Finding
    {
        $needed = 3 * (int) $this->config->get('flipbook.limits.max_megabytes');
        $free = @disk_free_space($folder);
        if ($free === false || $free >= $needed * self::MEGABYTE) {
            return null;
        }

        return new Finding($subject, Level::Warning, 'Only '.(int) ($free / self::MEGABYTE).' MB free.', "Free at least $needed MB, or lower FLIPBOOK_MAX_MEGABYTES.");
    }

    /** @return string|null version, "" when turned off, null when the program does not work */
    private function probe(string $setting, string $option, string $pattern): ?string
    {
        $binary = trim((string) $this->config->get("flipbook.$setting"));
        if ($binary === '') {
            return '';
        }
        try {
            $process = new Process([$binary, $option], timeout: 15);
            $process->run();
        } catch (Throwable) {
            return null;
        }

        return preg_match($pattern, trim($process->getOutput()."\n".$process->getErrorOutput()), $m) ? $m[1] : null;
    }

    private function ago(int $seconds): string
    {
        return match (true) {
            $seconds < 120 => max(0, $seconds).' seconds ago',
            $seconds < 7200 => intdiv($seconds, 60).' minutes ago',
            default => intdiv($seconds, 3600).' hours ago',
        };
    }

    private function ini(string $setting): string
    {
        return $this->ini[$setting] ?? (string) ini_get($setting);
    }
}
