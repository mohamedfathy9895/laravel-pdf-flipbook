<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

/** A word and its box on the page, in PDF points from the top left corner. */
final readonly class Word
{
    public function __construct(
        public string $text,
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
    ) {}

    public function middle(): float
    {
        return ($this->top + $this->bottom) / 2;
    }

    public function height(): float
    {
        return $this->bottom - $this->top;
    }

    public function hasArabic(): bool
    {
        return ArabicText::hasLetters($this->text);
    }
}
