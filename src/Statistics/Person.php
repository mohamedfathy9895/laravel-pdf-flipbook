<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

/** Somebody who may be named in the statistics. */
final readonly class Person
{
    /**
     * @param  string  $key  the same for all visits of this person
     * @param  int|null  $lead  id of the form that they sent
     */
    public function __construct(public string $key, public string $name, public ?int $lead = null) {}
}
