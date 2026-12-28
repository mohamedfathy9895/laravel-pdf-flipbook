<?php

declare(strict_types=1);

namespace FlipbookKit\Console;

use FlipbookKit\Doctor\Doctor;
use FlipbookKit\Doctor\Level;
use Illuminate\Console\Command;

final class DoctorCommand extends Command
{
    protected $signature = 'flipbook:doctor';

    protected $description = 'Check that this server has what the flipbook needs, and say how to fix what is missing.';

    public function handle(Doctor $doctor): int
    {
        $count = ['ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($doctor->examine() as $finding) {
            $count[$finding->level->value]++;
            $label = match ($finding->level) {
                Level::Ok => '<info>OK     </info>',
                Level::Warning => '<comment>WARNING</comment>',
                Level::Error => '<error>ERROR  </error>',
            };
            $this->line("$label {$finding->subject}: {$finding->message}");
            if ($finding->fix !== '') {
                $this->line("        Fix: {$finding->fix}");
            }
        }
        $this->newLine();
        $this->line("Errors: {$count['error']}. Warnings: {$count['warning']}.");

        return $count['error'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
