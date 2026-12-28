<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Extraction\PageText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Extraction\Word;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;

final class DatabaseTest extends TestCase
{
    public function test_the_intended_database_is_in_use(): void
    {
        self::assertSame(getenv('FLIPBOOK_TEST_DB') ?: 'sqlite', DB::connection()->getDriverName());
    }

    public function test_the_tables_can_be_removed_and_made_again(): void
    {
        $files = glob(__DIR__.'/../../database/migrations/*.php') ?: [];
        $migrations = array_map(static fn (string $file): object => require $file, $files);
        $tables = ['flipbook_publications', 'flipbook_versions', 'flipbook_pages', 'flipbook_tasks', 'flipbook_uploads', 'flipbook_upload_parts'];

        foreach (array_reverse($migrations) as $migration) {
            $migration->down();
        }
        foreach ($tables as $table) {
            self::assertFalse(Schema::hasTable($table));
        }
        foreach ($migrations as $migration) {
            $migration->up();
        }
        foreach ($tables as $table) {
            self::assertTrue(Schema::hasTable($table));
        }
    }

    public function test_a_new_version_waits_for_processing(): void
    {
        $version = $this->version()->fresh();

        self::assertSame(VersionStatus::Pending, $version->status);
        self::assertSame(6_000_000_000, $version->original_bytes);
        self::assertNull($version->page_count);
        self::assertTrue($version->publication->is(Publication::query()->first()));
    }

    #[TestWith(['Spring Issue', 'spring-issue'])]
    #[TestWith(['العدد السابع', 'العدد-السابع'])]
    #[TestWith(['!!!', 'publication'])]
    public function test_slugs_are_readable_and_never_repeat(string $title, string $slug): void
    {
        self::assertSame($slug, Publication::create(['title' => $title])->fresh()->slug);
        self::assertSame("$slug-2", Publication::create(['title' => $title])->slug);
        self::assertSame("$slug-3", Publication::create(['title' => $title])->slug);
    }

    public function test_very_long_titles_still_get_a_slug(): void
    {
        foreach ([1, 2] as $_) {
            self::assertLessThanOrEqual(255, mb_strlen(Publication::create(['title' => str_repeat('مجلة ', 50)])->slug));
        }
    }

    public function test_a_version_number_is_used_once_per_publication(): void
    {
        $version = $this->version();

        $this->expectException(UniqueConstraintViolationException::class);
        $version->publication->versions()->create($version->only('number', 'disk', 'original_path', 'original_bytes'));
    }

    public function test_page_text_and_word_positions_survive_storage(): void
    {
        $lines = [[new Word('الملك', 130.0, 90.25, 158.8, 102.5), new Word('👑"\\', 115.0, 90.0, 122.2, 102.0)], [new Word('Page 1', 0.0, 1.0, 2.0, 3.0)]];
        Page::store($this->version(), new PageText(1, 595.276, 841.89, $lines, TextQuality::Good));
        $page = Page::query()->sole();

        self::assertSame("الملك 👑\"\\\nPage 1", $page->text);
        self::assertEquals($lines, $page->words());
        self::assertSame(TextQuality::Good, $page->quality);
        self::assertSame([595.276, 841.89], [$page->width, $page->height]);
    }

    public function test_characters_a_database_refuses_are_replaced(): void
    {
        $page = Page::store($this->version(), new PageText(1, 1, 1, [[new Word("a\0b", 0, 0, 1, 1)]], TextQuality::Unreadable))->fresh();

        self::assertSame("a\u{FFFD}b", $page->text);
        self::assertSame("a\u{FFFD}b", $page->words()[0][0]->text);
    }

    public function test_storing_a_page_again_replaces_it(): void
    {
        $version = $this->version();
        foreach (['first', 'second'] as $text) {
            Page::store($version, new PageText(1, 1, 1, [[new Word($text, 0, 0, 1, 1)]], TextQuality::Good));
        }

        self::assertSame(['second'], $version->pages()->pluck('text')->all());
    }

    public function test_a_page_may_hold_a_great_deal_of_text(): void
    {
        $text = str_repeat('كلمة ', 60_000);
        $page = Page::store($this->version(), new PageText(1, 1, 1, [[new Word($text, 0, 0, 1, 1)]], TextQuality::Good))->fresh();

        self::assertSame($text, $page->text);
    }

    public function test_deleting_a_publication_deletes_its_versions_and_pages(): void
    {
        $version = $this->version();
        Page::store($version, new PageText(1, 1, 1, [], TextQuality::None));
        $version->publication->delete();

        self::assertSame([0, 0], [Version::query()->count(), Page::query()->count()]);
    }

    private function version(): Version
    {
        return Publication::create(['title' => 'Test'])->versions()->create([
            'number' => 1, 'disk' => 'local', 'original_path' => 'a.pdf', 'original_bytes' => 6_000_000_000,
        ]);
    }
}
