<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use RuntimeException;

/** A failure with its own message in lang/<locale>/processing.php. */
final class StepFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, string $log)
    {
        parent::__construct($log);
    }
}
