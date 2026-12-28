<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait TemporaryFiles
{
    /** @var list<string> */
    private array $files = [];

    protected function file(): string
    {
        return $this->files[] = sys_get_temp_dir().'/flipbook-test-'.bin2hex(random_bytes(6)).'.pdf';
    }

    #[After]
    public function removeFiles(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
    }
}
