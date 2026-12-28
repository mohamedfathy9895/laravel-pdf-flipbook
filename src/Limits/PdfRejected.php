<?php

declare(strict_types=1);

namespace FlipbookKit\Limits;

use RuntimeException;

final class PdfRejected extends RuntimeException
{
    /** @param array<string, int> $details values for the message, such as the limit */
    public function __construct(public readonly Rejection $reason, public readonly array $details = [])
    {
        parent::__construct('The PDF was refused: '.$reason->value.'.');
    }

    /** A message for the publisher, in the language of the application. */
    public function userMessage(): string
    {
        return (string) __('flipbook::rejections.'.$this->reason->value, $this->details);
    }
}
