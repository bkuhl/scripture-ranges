<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;

/**
 * Where a book's chapters start and end. Every chapter boundary in the library comes from here.
 *
 * @internal
 */
final class VerseNumbering
{
    public static function firstVerse(BookInterface $book, int $chapter): int
    {
        return $book instanceof VerseNumberingInterface ? $book->firstVerse($chapter) : 1;
    }

    public static function lastVerse(BookInterface $book, int $chapter): int
    {
        return $book instanceof VerseNumberingInterface ? $book->lastVerse($chapter) : $book->chapterVerseCount($chapter);
    }

    public static function startsChapter(BookInterface $book, int $chapter, int $verse): bool
    {
        return $verse === self::firstVerse($book, $chapter);
    }

    public static function endsChapter(BookInterface $book, int $chapter, int $verse): bool
    {
        return $verse === self::lastVerse($book, $chapter);
    }
}
