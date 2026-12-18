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

    public static function exists(BookInterface $book, int $chapter, int $verse): bool
    {
        return $book instanceof VerseNumberingInterface
            ? $book->hasVerse($chapter, $verse)
            : $verse >= 1 && $verse <= $book->chapterVerseCount($chapter);
    }

    /**
     * @return array{int, int} The chapter and verse of the next verse that exists
     */
    public static function after(BookInterface $book, int $chapter, int $verse): array
    {
        do {
            $verse++;
        } while ($verse <= self::lastVerse($book, $chapter) && !self::exists($book, $chapter, $verse));

        if ($verse <= self::lastVerse($book, $chapter)) {
            return [$chapter, $verse];
        }

        // Past a numbered book's last chapter there is no verse to ask it about: return a point beyond it.
        return $book instanceof VerseNumberingInterface && $chapter >= $book->chapterCount()
            ? [$chapter + 1, 0]
            : [$chapter + 1, self::firstVerse($book, $chapter + 1)];
    }

    /**
     * @return array{int, int} The chapter and verse of the previous verse that exists
     */
    public static function before(BookInterface $book, int $chapter, int $verse): array
    {
        do {
            $verse--;
        } while ($verse >= self::firstVerse($book, $chapter) && !self::exists($book, $chapter, $verse));

        if ($verse >= self::firstVerse($book, $chapter)) {
            return [$chapter, $verse];
        }

        return $chapter <= 1 ? [0, 0] : [$chapter - 1, self::lastVerse($book, $chapter - 1)];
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
