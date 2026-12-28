<?php

declare(strict_types=1);

namespace FlipbookKit\Compression;

final readonly class Result
{
    public function __construct(
        public Outcome $outcome,
        public int $before,
        public int $after,
        public ?int $pages = null,
        public string $detail = '',
    ) {}

    public function compressed(): bool
    {
        return $this->outcome === Outcome::Compressed;
    }
}
