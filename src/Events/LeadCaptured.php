<?php

declare(strict_types=1);

namespace FlipbookKit\Events;

use FlipbookKit\Models\Lead;

/** A reader sent the form of a publication. */
final class LeadCaptured
{
    public function __construct(public readonly Lead $lead) {}
}
