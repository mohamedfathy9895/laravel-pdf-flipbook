<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Compression\Outcome;
use FlipbookKit\Events\ProcessingFailed;
use FlipbookKit\Events\PublicationProcessed;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\Claim;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\ProcessVersion;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Processing\ShareImage;
use FlipbookKit\Processing\Step;
use FlipbookKit\Processing\TaskLog;
use FlipbookKit\Tests\Support\PhotoPdf;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;

final class ProcessingTest extends ProcessingTestCase
{
    #[TestWith(['remote'])]
    #[TestWith(['books'])]
    public function test_cron_alone_takes_an_upload_to_ready_one_step_at_a_time(string $disk): void
    {
        config(['flipbook.compression.above_megabytes' => 0]);
        Event::fake([PublicationProcessed::class, ProcessingFailed::class]);
        $version = $this->upload(PhotoPdf::save($this->file()), $disk);
        $hash = md5((string) Storage::disk($disk)->get($version->original_path));

        // No time at all still allows one step per run.
        $progress = [];
        foreach (Step::cases() as $step) {
            self::assertSame($step, $version->refresh()->step);
            self::assertNull($version->publication()->first()->current_version_id);
            $this->artisan('flipbook:process', ['--max-time' => 0])->assertSuccessful();
            $progress[] = $version->refresh()->progress;
            self::assertNull($version->claim);
        }

        self::assertSame([5, 45, 85, 95, 100], $progress);
        self::assertSame(VersionStatus::Ready, $version->status);
        self::assertNull($version->step);
        self::assertSame(2, $version->page_count);
        self::assertSame('server', $version->text_source);
        self::assertSame(Outcome::Compressed, $version->compression);
        self::assertSame($version->id, $version->publication()->first()->current_version_id);
        $files = Storage::disk($disk);
        self::assertSame($version->web_bytes, $files->size($version->web_path));
        self::assertLessThan($version->original_bytes, $version->web_bytes);
        self::assertSame($hash, md5((string) $files->get($version->original_path)));
        [$width, $height, $type] = getimagesizefromstring((string) $files->get($version->cover_path));
        self::assertSame([$width, IMAGETYPE_JPEG], [$height, $type]);
        [$width, $height, $type] = getimagesizefromstring((string) $files->get($version->share_path));
        self::assertSame([ShareImage::WIDTH, ShareImage::HEIGHT, IMAGETYPE_JPEG], [$width, $height, $type]);
        Event::assertDispatchedTimes(PublicationProcessed::class, 1);
        Event::assertNotDispatched(ProcessingFailed::class);
        $this->assertNoWorkFoldersLeft();
    }

    public function test_one_cron_run_does_everything_when_there_is_time(): void
    {
        $versions = [$this->upload(), $this->upload(number: 2)];
        $this->artisan('flipbook:process')->assertSuccessful();

        foreach ($versions as $version) {
            self::assertSame(VersionStatus::Ready, $version->refresh()->status);
            self::assertSame(['one', 'two', 'three'], $version->pages()->pluck('text')->all());
            self::assertSame(Outcome::BelowThreshold, $version->compression);
            self::assertNull($version->web_path);
        }
        $this->artisan('flipbook:process')->assertSuccessful();
    }

    public function test_a_cron_run_leaves_while_another_is_working(): void
    {
        $version = $this->upload();
        $tasks = app(TaskLog::class);
        $key = $tasks->lock(TaskLog::CRON, 60);
        self::assertNotNull($key);

        $this->artisan('flipbook:process')->expectsOutput('Another run is still working.')->assertSuccessful();
        self::assertSame(VersionStatus::Pending, $version->refresh()->status);

        // A run that died gives the lock back after a while.
        $this->travel(61)->seconds();
        $this->artisan('flipbook:process')->assertSuccessful();
        self::assertSame(VersionStatus::Ready, $version->refresh()->status);

        // The run that comes back from the dead must not open a lock it lost.
        $other = $tasks->lock(TaskLog::CRON, 60);
        $tasks->unlock(TaskLog::CRON, $key);
        self::assertNull($tasks->lock(TaskLog::CRON, 60));
        $tasks->unlock(TaskLog::CRON, (string) $other);
        self::assertNotNull($tasks->lock(TaskLog::CRON, 60));
    }

    #[TestWith(['soon'])]
    #[TestWith(['-1'])]
    public function test_a_wrong_time_limit_is_refused(string $limit): void
    {
        $this->artisan('flipbook:process', ['--max-time' => $limit])->assertExitCode(2);
    }

    public function test_a_version_has_one_worker_at_a_time(): void
    {
        $version = $this->upload();
        self::assertNotNull(Claim::take($version, 60));

        $second = Version::query()->findOrFail($version->id);
        self::assertNull(Claim::take($second, 60));
        self::assertSame(RunResult::Busy, app(Processor::class)->runNext($second));
        self::assertNull(app(Processor::class)->nextWaiting());
    }

    public function test_a_long_step_keeps_its_claim(): void
    {
        $version = $this->upload();
        $claim = Claim::take($version, 60);
        $this->travel(50)->seconds();
        $claim->progress(20);
        $this->travel(50)->seconds();

        self::assertNull(app(Processor::class)->nextWaiting());
        self::assertSame(20, $version->fresh()->progress);
    }

    public function test_a_step_that_crashes_is_started_again_and_then_given_up(): void
    {
        $version = $this->upload();
        $processor = app(Processor::class);
        for ($i = 1; $i <= Processor::MAX_ATTEMPTS; $i++) {
            self::assertTrue($version->is($processor->nextWaiting()));
            self::assertNotNull(Claim::take($version, $processor->seconds));
            self::assertNull($processor->nextWaiting());
            $this->travel($processor->seconds + 1)->seconds();
        }

        self::assertSame(RunResult::Failed, $processor->runNext($version));
        self::assertSame('processing.interrupted', $version->refresh()->error_code);
        self::assertTrue($processor->retry($version));
        self::assertSame(RunResult::Finished, $this->process($version));
    }

    public function test_the_result_of_a_worker_that_lost_the_version_is_dropped(): void
    {
        $version = $this->upload();
        Page::saved(fn () => Version::query()->whereKey($version->id)->update(['claim' => 'someone else']));

        self::assertSame(RunResult::Busy, $this->process($version));
        $version->refresh();
        self::assertSame(['someone else', Step::Text, null], [$version->claim, $version->step, $version->text_source]);
        $this->assertNoWorkFoldersLeft();
    }

    public function test_a_publication_deleted_during_a_step_is_no_problem(): void
    {
        $version = $this->upload();
        app(Processor::class)->runNext($version);
        Page::saved(fn () => $version->publication()->first()?->delete());

        self::assertSame(RunResult::Busy, app(Processor::class)->runNext($version));
        self::assertSame(RunResult::Idle, app(Processor::class)->runNext($version));
        self::assertSame(0, Page::query()->count());
    }

    #[TestWith([Step::Check])]
    #[TestWith([Step::Text])]
    #[TestWith([Step::Compress])]
    #[TestWith([Step::Cover])]
    #[TestWith([Step::Share])]
    public function test_a_failure_at_any_step_is_explained_and_can_be_retried(Step $step): void
    {
        config(['flipbook.compression.above_megabytes' => 0]);
        Event::fake([PublicationProcessed::class, ProcessingFailed::class]);
        $version = $this->upload(PhotoPdf::save($this->file()));
        $broken = $this->break($step);

        self::assertSame(RunResult::Failed, $this->process($version));
        $version->refresh();
        self::assertSame([VersionStatus::Failed, $step, null], [$version->status, $version->step, $version->claim]);
        self::assertSame("processing.$step->value", $version->error_code);
        self::assertSame(__("flipbook::processing.$step->value"), $version->errorMessage());
        self::assertNotSame('', $version->error_log);
        self::assertNull($version->publication()->first()->current_version_id);
        self::assertNull(app(Processor::class)->nextWaiting(), 'a failure waits for the publisher');
        self::assertSame(RunResult::Idle, app(Processor::class)->runNext($version));
        Event::assertDispatchedTimes(ProcessingFailed::class, 1);
        $this->assertNoWorkFoldersLeft();

        $broken();
        self::assertTrue(app(Processor::class)->retry($version));
        self::assertFalse(app(Processor::class)->retry($version), 'a second click does nothing');
        self::assertSame([$step, null], [$version->refresh()->step, $version->errorMessage()]);
        self::assertSame(RunResult::Finished, $this->process($version));
        self::assertSame(2, $version->pages()->count());
        self::assertCount(4, Storage::disk('remote')->allFiles());
        self::assertSame($version->id, $version->publication()->first()->current_version_id);
    }

    #[TestWith([Step::Text])]
    #[TestWith([Step::Compress])]
    #[TestWith([Step::Cover])]
    #[TestWith([Step::Share])]
    public function test_every_step_but_the_check_can_be_left_out(Step $step): void
    {
        config(['flipbook.compression.above_megabytes' => 0]);
        $version = $this->upload(PhotoPdf::save($this->file()));
        $this->break($step);
        self::assertSame(RunResult::Failed, $this->process($version));
        if ($step === Step::Text) {
            Page::query()->create(['version_id' => $version->id, 'number' => 1, 'width' => 1, 'height' => 1, 'quality' => 'good', 'text' => 'half', 'search' => 'half', 'lines' => []]);
        }

        self::assertTrue(app(Processor::class)->skip($version));
        self::assertSame(RunResult::Finished, $this->process($version));
        self::assertSame($step === Step::Text ? 0 : 2, $version->pages()->count());
        self::assertSame($step === Step::Compress, $version->web_path === null);
        self::assertSame($step === Step::Cover, $version->cover_path === null);
        self::assertSame($step === Step::Cover || $step === Step::Share, $version->share_path === null);
    }

    public function test_a_refused_pdf_says_why_and_cannot_be_forced(): void
    {
        config(['flipbook.limits.max_pages' => 2]);
        $version = $this->upload();

        self::assertSame(RunResult::Failed, $this->process($version));
        self::assertSame('The PDF has 3 pages. The limit on this site is 2.', $version->refresh()->errorMessage());
        self::assertFalse(app(Processor::class)->skip($version));
        app()->setLocale('ar');
        self::assertStringContainsString('3', (string) $version->errorMessage());
        self::assertMatchesRegularExpression('~\p{Arabic}~u', (string) $version->errorMessage());
    }

    public function test_a_missing_upload_is_reported(): void
    {
        $version = $this->upload();
        Storage::disk('remote')->delete($version->original_path);

        self::assertSame(RunResult::Failed, $this->process($version));
        self::assertSame('processing.missing', $version->refresh()->error_code);
    }

    public function test_a_failure_while_going_online_is_undone_and_can_be_retried(): void
    {
        $version = $this->upload();
        $fail = true;
        $version->publication()->first()::saving(function () use (&$fail): void {
            if ($fail) {
                throw new \RuntimeException('no');
            }
        });

        self::assertSame(RunResult::Failed, $this->process($version));
        $version->refresh();
        self::assertSame([VersionStatus::Failed, Step::Share, null], [$version->status, $version->step, $version->claim]);
        $fail = false;
        app(Processor::class)->retry($version);
        self::assertSame(RunResult::Finished, $this->process($version));
    }

    public function test_an_older_version_done_late_does_not_replace_a_newer_one(): void
    {
        $old = $this->upload();
        $new = $this->upload(publication: $old->publication, number: 2);
        $this->process($new);
        $this->process($old);

        self::assertSame(VersionStatus::Ready, $old->refresh()->status);
        self::assertSame($new->id, $old->publication()->first()->current_version_id);
    }

    public function test_a_listener_that_fails_does_not_stop_processing(): void
    {
        Event::listen(PublicationProcessed::class, fn () => throw new \RuntimeException('no'));

        self::assertSame(RunResult::Finished, $this->process($version = $this->upload()));
        self::assertSame(VersionStatus::Ready, $version->refresh()->status);
    }

    public function test_poppler_draws_the_cover_without_ghostscript(): void
    {
        config(['flipbook.ghostscript.binary' => '']);
        $version = $this->upload();

        self::assertSame(RunResult::Finished, $this->process($version));
        self::assertSame(Outcome::ToolMissing, $version->compression);
        [$width, $height] = getimagesizefromstring((string) Storage::disk('remote')->get($version->cover_path));
        self::assertSame([1500, 2000], [$width, $height]);
    }

    public function test_with_a_queue_each_step_is_a_job(): void
    {
        config(['flipbook.processing.mode' => 'queue', 'flipbook.processing.connection' => 'sync']);
        $version = $this->upload();
        app(Processor::class)->submit($version);

        self::assertSame(VersionStatus::Ready, $version->refresh()->status);
    }

    public function test_jobs_go_to_the_chosen_queue_and_may_run_long_enough(): void
    {
        Queue::fake();
        $version = $this->upload();
        app(Processor::class)->submit($version);
        Queue::assertNothingPushed();

        config(['flipbook.processing.mode' => 'queue', 'flipbook.processing.queue' => 'books', 'flipbook.ghostscript.timeout' => 1000]);
        app(Processor::class)->submit($version);
        Queue::assertPushedOn('books', ProcessVersion::class, fn (ProcessVersion $job) => $job->timeout > 1000 && $job->versionId === $version->id);
    }

    public function test_a_job_waits_while_the_version_is_busy_and_ignores_a_deleted_one(): void
    {
        $version = $this->upload();
        Claim::take($version, 60);
        $job = (new ProcessVersion($version->id, 60))->withFakeQueueInteractions();
        $job->handle(app(Processor::class));
        $job->assertReleased(120);

        $version->publication->delete();
        $job = (new ProcessVersion($version->id, 60))->withFakeQueueInteractions();
        $job->handle(app(Processor::class));
        $job->assertNotReleased();
    }

    public function test_the_command_is_scheduled_only_for_cron(): void
    {
        $scheduled = function (string $mode): int {
            config(['flipbook.processing.mode' => $mode]);
            app()->forgetInstance(Schedule::class);

            return count(array_filter(app(Schedule::class)->events(), fn ($event) => str_contains((string) $event->command, 'flipbook:process')));
        };

        self::assertSame([1, 0], [$scheduled('cron'), $scheduled('queue')]);
    }

    public function test_a_queue_worker_is_noticed_when_it_serves_our_queue(): void
    {
        config(['flipbook.processing.mode' => 'queue', 'flipbook.processing.connection' => 'database', 'flipbook.processing.queue' => 'books']);
        $tasks = app(TaskLog::class);
        event(new Looping('database', 'default,mail'));
        event(new Looping('redis', 'books'));
        self::assertNull($tasks->lastRun(TaskLog::WORKER));

        event(new Looping('database', 'mail,books'));
        self::assertNotNull($tasks->lastRun(TaskLog::WORKER));
    }

    public function test_every_failure_has_a_message_in_each_language(): void
    {
        $codes = array_merge(array_column(Step::cases(), 'value'), ['missing', 'interrupted', 'finish']);
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            foreach ($codes as $code) {
                $message = (new Version)->forceFill(['error_code' => "processing.$code"])->errorMessage();
                self::assertStringNotContainsString('flipbook::', (string) $message);
                self::assertSame($locale === 'ar', preg_match('~\p{Arabic}~u', (string) $message) === 1);
            }
        }
        self::assertStringNotContainsString('error_log', Artisan::output().json_encode((new Version)->forceFill(['error_log' => 'secret path'])));
    }

    /** @return callable(): void repairs it again */
    private function break(Step $step): callable
    {
        $settings = match ($step) {
            // Passes for a program, but fails when used. pdftotext says so itself.
            Step::Text => ['flipbook.poppler.pdftotext' => $this->script('[ "$1" = -v ] && echo poppler && exit 0; exit 3')],
            default => [],
        };
        $old = array_map(fn (string $key) => config($key), array_combine(array_keys($settings), array_keys($settings)));
        config($settings);
        $this->remote->refuse = match ($step) {
            Step::Compress => 'web.pdf', Step::Cover => 'cover.jpg', Step::Share => 'share.jpg', default => '',
        };
        $this->remote->unreadable = $step === Step::Check;

        return function () use ($old): void {
            config($old);
            $this->remote->refuse = '';
            $this->remote->unreadable = false;
        };
    }
}
