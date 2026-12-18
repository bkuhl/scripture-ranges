<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges\Interfaces;

/**
 * Implemented by a book whose verse numbers aren't simply 1 to chapterVerseCount(). Some
 * translations skip numbers (the CSB has no Acts 8:37, so its 39 verses end at 40), and a count
 * used as the last verse silently drops scripture. Books without it are numbered 1 to
 * chapterVerseCount(). Required to build a range across books.
 */
interface VerseNumberingInterface
{
    public function chapterCount(): int;

    public function firstVerse(int $chapter): int;

    public function lastVerse(int $chapter): int;

    public function hasVerse(int $chapter, int $verse): bool;
}
