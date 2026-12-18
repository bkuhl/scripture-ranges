<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges\Tests\Mocks;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;

/**
 * A book with real verse numbering: Acts 8 has no verse 37 (39 verses ending at 40) and Acts 15
 * no verse 34 (40 verses ending at 41). Other chapters are numbered 1-20.
 */
class MockNumberedBook implements BookInterface, VerseNumberingInterface
{
    private const BOOKS = [
        27 => ['Daniel', 12],
        28 => ['Hosea', 14],
        29 => ['Joel', 3],
        30 => ['Amos', 9],
        31 => ['Obadiah', 1],
        32 => ['Jonah', 4],
        44 => ['Acts', 28],
    ];

    private const MISSING = [
        'Acts' => [8 => [37, 40], 15 => [34, 41]],
    ];

    private function __construct(private readonly int $position)
    {
    }

    public static function at(int $position): self
    {
        return new self($position);
    }

    public static function acts(): self
    {
        return new self(44);
    }

    public static function daniel(): self
    {
        return new self(27);
    }

    public static function jonah(): self
    {
        return new self(32);
    }

    public static function exists(int $position): bool
    {
        return isset(self::BOOKS[$position]);
    }

    public function name(): string
    {
        return self::BOOKS[$this->position][0];
    }

    public function position(): int
    {
        return $this->position;
    }

    public function chapterCount(): int
    {
        return self::BOOKS[$this->position][1];
    }

    public function chapterVerseCount(int $chapter): int
    {
        return count($this->numbers($chapter));
    }

    public function firstVerse(int $chapter): int
    {
        return $this->numbers($chapter)[0];
    }

    public function lastVerse(int $chapter): int
    {
        $numbers = $this->numbers($chapter);

        return end($numbers);
    }

    public function hasVerse(int $chapter, int $verse): bool
    {
        return in_array($verse, $this->numbers($chapter), true);
    }

    /**
     * @return list<int>
     */
    private function numbers(int $chapter): array
    {
        if ($chapter < 1 || $chapter > $this->chapterCount()) {
            throw new \OutOfRangeException(sprintf('%s has no chapter %d', $this->name(), $chapter));
        }

        [$missing, $last] = self::MISSING[$this->name()][$chapter] ?? [null, 20];

        return array_values(array_diff(range(1, $last), [$missing]));
    }
}
