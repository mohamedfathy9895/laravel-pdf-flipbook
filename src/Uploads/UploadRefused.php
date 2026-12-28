<?php

declare(strict_types=1);

namespace FlipbookKit\Uploads;

use RuntimeException;

final class UploadRefused extends RuntimeException
{
    public function __construct(public readonly Refusal $reason)
    {
        parent::__construct('The upload was refused: '.$reason->value.'.');
    }

    /** A message for the publisher, in the language of the application. */
    public function userMessage(): string
    {
        return (string) __('flipbook::uploads.'.$this->reason->value);
    }
}
