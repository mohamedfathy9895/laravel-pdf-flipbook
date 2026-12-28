<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

final readonly class PageText
{
    /** @param list<list<Word>> $lines in reading order */
    public function __construct(
        public int $number,
        public float $width,
        public float $height,
        public array $lines,
        public TextQuality $quality,
    ) {}

    public function text(): string
    {
        return implode("\n", array_map(
            static fn (array $line): string => implode(' ', array_map(static fn (Word $w): string => $w->text, $line)),
            $this->lines,
        ));
    }
}
