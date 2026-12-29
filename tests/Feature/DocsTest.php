<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use Illuminate\Support\Facades\Route;

/** The documentation says what is there, and its links lead somewhere. */
final class DocsTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function test_every_link_leads_to_a_file_and_a_heading(): void
    {
        $wrong = [];
        $count = 0;
        foreach ($this->files() as $file) {
            preg_match_all('/\]\(([^)\s]+)\)/', $this->plain($file), $m);
            foreach ($m[1] as $link) {
                if (preg_match('/^(https?:|mailto:)/', $link) === 1) {
                    continue;
                }
                $count++;
                [$path, $heading] = explode('#', $link, 2) + [1 => null];
                $target = $path === '' ? $file : dirname($file)."/$path";
                // The tests may run in a copy without the viewer.
                if (str_contains($target, '/packages/') && ! is_dir(self::ROOT.'/packages')) {
                    continue;
                }
                if (! file_exists($target)) {
                    $wrong[] = basename($file).": $link";
                } elseif ($heading !== null && ! in_array($heading, $this->headings($target), true)) {
                    $wrong[] = basename($file).": $link has no such heading";
                }
            }
        }
        self::assertSame([], $wrong);
        self::assertGreaterThan(60, $count);
    }

    public function test_every_setting_is_described_and_exists(): void
    {
        preg_match_all("/env\('(FLIPBOOK_[A-Z_]+)'/", $this->read('config/flipbook.php'), $m);
        $known = array_unique($m[1]);
        $page = $this->read('docs/configuration.md');
        self::assertSame([], array_values(array_filter($known, static fn (string $name): bool => ! str_contains($page, "`$name`"))));
        foreach ($this->files() as $file) {
            preg_match_all('/\bFLIPBOOK_[A-Z_]+[A-Z]\b/', (string) file_get_contents($file), $m);
            self::assertSame([], array_values(array_diff($m[0], $known, ['FLIPBOOK_REQUIRE_TOOLS', 'FLIPBOOK_TEST_DB'])), basename($file));
        }
    }

    public function test_every_event_is_described(): void
    {
        $page = $this->read('docs/events.md');
        foreach (glob(self::ROOT.'/src/Events/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            self::assertSame(1, preg_match("/\| `$name` \| ([^|]+) \|/", $page, $m), $name);
            foreach ((new \ReflectionClass("FlipbookKit\\Events\\$name"))->getProperties() as $property) {
                self::assertStringContainsString("`\${$property->getName()}`", $m[1], $name);
            }
        }
    }

    public function test_every_address_is_described(): void
    {
        $page = $this->read('docs/http.md');
        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'flipbook.')) {
                continue;
            }
            $uri = $route->uri();
            $short = (string) preg_replace('~^flipbook/~', '', $uri);
            $last = basename($uri);
            // "a/{b}/text, words" describes the second one by its last part.
            $found = str_contains($page, " $short`") || str_contains($page, " $short?") || str_contains($page, " /$uri`") || str_contains($page, " /$uri?")
                || (str_contains($page, dirname($short).'/') && str_contains($page, "`$last`"));
            $found && str_contains($page, (string) $route->methods()[0]) ?: $missing[] = $route->methods()[0].' '.$uri;
        }
        self::assertSame([], $missing);
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_values(array_filter([...glob(self::ROOT.'/*.md') ?: [], ...glob(self::ROOT.'/docs/*.md') ?: [], ...glob(self::ROOT.'/docs/decisions/*.md') ?: [], ...glob(self::ROOT.'/.github/*.md') ?: []]));
    }

    /** Without its examples of code. */
    private function plain(string $file): string
    {
        return (string) preg_replace('/^```.*?^```/ms', '', (string) file_get_contents($file));
    }

    /** @return list<string> as GitHub makes them */
    private function headings(string $file): array
    {
        preg_match_all('/^#+ (.+)$/m', $this->plain($file), $m);

        return array_map(static fn (string $text): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($text))), $m[1]);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT."/$path");
    }
}
