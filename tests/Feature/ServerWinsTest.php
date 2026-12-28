<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Processing\BrowserSupplied;
use FlipbookKit\Processing\Processor;

final class ServerWinsTest extends ProcessingTestCase
{
    public function test_the_browser_cannot_replace_what_the_server_makes(): void
    {
        $version = $this->upload();
        $browser = app(BrowserSupplied::class);
        for ($step = 0; $step <= 5; $step++) {
            self::assertSame([], $browser->wanted($version));
            self::assertFalse($browser->pageCount($version, 9));
            self::assertFalse($browser->page($version, 1, 1, 1, [['forged', 0, 0, 1, 1]]));
            app(Processor::class)->runNext($version);
        }

        self::assertSame(['one', 'two', 'three'], $version->pages()->pluck('text')->all());
    }

    public function test_the_server_replaces_text_from_the_browser_once_it_has_the_program(): void
    {
        $program = config('flipbook.poppler.pdftotext');
        config(['flipbook.poppler.pdftotext' => '']);
        $version = $this->upload();
        self::assertTrue(app(BrowserSupplied::class)->page($version, 1, 600, 800, [['from the browser', 0, 0, 1, 1]]));
        config(['flipbook.poppler.pdftotext' => $program]);
        $this->process($version);

        self::assertSame('server', $version->refresh()->text_source);
        self::assertSame(['one', 'two', 'three'], $version->pages()->pluck('text')->all());
    }
}
