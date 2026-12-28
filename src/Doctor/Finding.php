<?php

declare(strict_types=1);

namespace FlipbookKit\Doctor;

final readonly class Finding
{
    public function __construct(
        public string $subject,
        public Level $level,
        public string $message,
        public string $fix = '',
    ) {}
}
