<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Support;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\After;

trait TemporaryFiles
{
    /** @var list<string> */
    private array $files = [];

    /** @var list<string> */
    private array $folders = [];

    protected function folder(): string
    {
        mkdir($folder = sys_get_temp_dir().'/flipbook-test-'.bin2hex(random_bytes(6)));

        return $this->folders[] = $folder;
    }

    /** A stand-in program. */
    protected function script(string $body): string
    {
        file_put_contents($file = $this->file(), "#!/bin/sh\n$body\n");
        chmod($file, 0755);

        return $file;
    }

    protected function file(): string
    {
        return $this->files[] = sys_get_temp_dir().'/flipbook-test-'.bin2hex(random_bytes(6)).'.pdf';
    }

    #[After]
    public function removeFiles(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        foreach ($this->folders as $folder) {
            (new Filesystem)->deleteDirectory($folder);
        }
    }
}
