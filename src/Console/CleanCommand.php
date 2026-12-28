<?php

declare(strict_types=1);

namespace FlipbookKit\Console;

use FlipbookKit\Processing\WorkFolder;
use FlipbookKit\Uploads\Uploads;
use Illuminate\Console\Command;

final class CleanCommand extends Command
{
    protected $signature = 'flipbook:clean';

    protected $description = 'Remove uploads that were given up, and temporary files of runs that were killed.';

    public function handle(Uploads $uploads): int
    {
        $this->line('Uploads removed: '.$uploads->clean().'. Temporary folders removed: '.WorkFolder::clean().'.');

        return self::SUCCESS;
    }
}
