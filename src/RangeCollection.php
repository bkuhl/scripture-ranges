<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

use BKuhl\ScriptureRanges\Interfaces\VerseInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;

class RangeCollection
{
    /**
     * @var ScriptureRange[]
     */
    private array $ranges = [];

    public function __construct(
        private ?string $id = null,
        private ?string $name = null
    ) {
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): void
    {
        $this->id = $id;
    }

    public function addRange(ScriptureRange $range): void
    {
        $this->ranges[] = $range;
    }

    public function removeRange(ScriptureRange $range): void
    {
        $this->ranges = array_filter(
            $this->ranges,
            fn($r) => $r !== $range
        );
    }

    public function getRanges(): array
    {
        return $this->ranges;
    }

    public function contains(VerseInterface $verse): bool
    {
        foreach ($this->ranges as $range) {
            if ($range->contains($verse)) {
                return true;
            }
        }

        return false;
    }

    public function getRangesContaining(VerseInterface $verse): array
    {
        return array_filter(
            $this->ranges,
            fn($range) => $range->contains($verse)
        );
    }

    /**
     * Check if this collection has at least N consecutive full chapters across all ranges.
     * 
     * Checks for consecutive chapters within ranges and across ranges if they're in the same
     * book and the ranges are consecutive (e.g., Genesis 1-2 in one range, Genesis 3-4 in another).
     * 
     * @param int $minimumCount Minimum number of consecutive full chapters required
     * @return bool True if at least N consecutive full chapters are found across ranges
     */
    public function hasConsecutiveChapters(int $minimumCount): bool
    {
        if ($minimumCount <= 0 || empty($this->ranges)) {
            return false;
        }

        // Group ranges by book
        $rangesByBook = [];
        foreach ($this->ranges as $range) {
            $bookName = $range->book()->name();
            if (!isset($rangesByBook[$bookName])) {
                $rangesByBook[$bookName] = [];
            }
            $rangesByBook[$bookName][] = $range;
        }

        // Check each book's ranges for consecutive chapters
        foreach ($rangesByBook as $bookRanges) {
            if ($this->checkBookRangesForConsecutiveChapters($bookRanges, $minimumCount)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if ranges in the same book have consecutive chapters across them.
     * 
     * Uses ScriptureRangeCombiner to combine ranges first, then checks for consecutive chapters.
     * This approach is preferred because:
     * - It ensures correctness by properly handling overlapping ranges, gaps, and exclusions
     * - It reuses well-tested combination logic
     * - It's simpler than implementing custom multi-range chapter checking
     * - Performance is comparable since both approaches iterate through chapters
     */
    private function checkBookRangesForConsecutiveChapters(array $ranges, int $minimumCount): bool
    {
        if (count($ranges) === 1) {
            // Single range - use its own method
            return $ranges[0]->hasConsecutiveChapters($minimumCount);
        }

        // Combine all ranges into a single range, then check for consecutive chapters
        // The combiner properly handles overlaps, gaps, and exclusions
        $combined = ScriptureRange::combine($ranges);
        return $combined->hasConsecutiveChapters($minimumCount);
    }

    public function toArray(): array
    {
        $data = [
            'ranges' => array_map(fn($range) => $range->toArray(), $this->ranges)
        ];

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        if ($this->id !== null) {
            $data['id'] = $this->id;
        }

        return $data;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_PRETTY_PRINT);
    }

    public function reference(): string
    {
        if (empty($this->ranges)) {
            return '';
        }

        // Group ranges by book
        $bookRanges = [];
        foreach ($this->ranges as $range) {
            $bookName = $range->book()->name();
            if (!isset($bookRanges[$bookName])) {
                $bookRanges[$bookName] = [];
            }
            $bookRanges[$bookName][] = $range;
        }

        $references = [];
        $run = [];
        foreach ($bookRanges as $bookName => $ranges) {
            if (count($ranges) === 1 && $run !== [] && $this->continuesIntoNextBook(end($run), $ranges[0])) {
                $run[] = $ranges[0];
                continue;
            }

            if ($run !== []) {
                $references[] = $this->formatRun($run);
                $run = [];
            }

            if (count($ranges) === 1) {
                $run = [$ranges[0]];
                continue;
            }

            $references[] = $this->formatBookReference($bookName, $ranges);
        }

        if ($run !== []) {
            $references[] = $this->formatRun($run);
        }

        return implode(', ', $references);
    }

    /**
     * Whether $next starts the book after the one $previous runs to the end of, as a range built
     * across books is: Daniel 6-12, Hosea, ... Jonah 1-2.
     */
    private function continuesIntoNextBook(ScriptureRange $previous, ScriptureRange $next): bool
    {
        $book = $previous->book();

        return $book instanceof VerseNumberingInterface
            && $next->book()->position() === $book->position() + 1
            && $previous->endChapter() === $book->chapterCount()
            && VerseNumbering::endsChapter($book, $previous->endChapter(), $previous->endVerse())
            && $next->startChapter() === 1
            && VerseNumbering::startsChapter($next->book(), 1, $next->startVerse());
    }

    /**
     * @param ScriptureRange[] $run Ranges in consecutive books, each continuing the one before
     */
    private function formatRun(array $run): string
    {
        $first = $run[0];
        $last = end($run);

        if ($first === $last) {
            return $first->reference();
        }

        $startsChapter = VerseNumbering::startsChapter($first->book(), $first->startChapter(), $first->startVerse());
        $endsChapter = VerseNumbering::endsChapter($last->book(), $last->endChapter(), $last->endVerse());

        $start = $startsChapter ? (string) $first->startChapter() : $first->startChapter() . ':' . $first->startVerse();
        $end = $startsChapter && $endsChapter ? (string) $last->endChapter() : $last->endChapter() . ':' . $last->endVerse();

        return $first->book()->name() . ' ' . $start . '-' . $last->book()->name() . ' ' . $end;
    }

    private function formatBookReference(string $bookName, array $ranges): string
    {
        if (count($ranges) === 1) {
            return $ranges[0]->reference();
        }

        // Sort ranges by start chapter and verse
        usort($ranges, function ($a, $b) {
            if ($a->startChapter() !== $b->startChapter()) {
                return $a->startChapter() <=> $b->startChapter();
            }
            return $a->startVerse() <=> $b->startVerse();
        });

        // Group consecutive chapters
        $chapterGroups = $this->groupConsecutiveChapters($ranges);
        
        $parts = [];
        foreach ($chapterGroups as $group) {
            $parts[] = $this->formatChapterGroup($group);
        }

        return $bookName . ' (' . implode(', ', $parts) . ')';
    }

    private function groupConsecutiveChapters(array $ranges): array
    {
        $groups = [];
        $currentGroup = [];

        foreach ($ranges as $range) {
            if (empty($currentGroup)) {
                $currentGroup = [$range];
            } else {
                $lastRange = end($currentGroup);
                
                // Check if this range is consecutive with the last one
                if ($this->isConsecutive($lastRange, $range)) {
                    $currentGroup[] = $range;
                } else {
                    $groups[] = $currentGroup;
                    $currentGroup = [$range];
                }
            }
        }

        if (!empty($currentGroup)) {
            $groups[] = $currentGroup;
        }

        return $groups;
    }

    private function isConsecutive(ScriptureRange $range1, ScriptureRange $range2): bool
    {
        // Check if ranges are in the same book and consecutive
        if ($range1->book()->name() !== $range2->book()->name()) {
            return false;
        }

        // Range1 must run to the end of its chapter and range2 start the same or the next one
        if ($range1->endChapter() === $range2->startChapter() || $range1->endChapter() + 1 === $range2->startChapter()) {
            return VerseNumbering::endsChapter($range1->book(), $range1->endChapter(), $range1->endVerse())
                && VerseNumbering::startsChapter($range2->book(), $range2->startChapter(), $range2->startVerse());
        }

        return false;
    }

    private function formatChapterGroup(array $ranges): string
    {
        if (count($ranges) === 1) {
            return $this->formatSingleRange($ranges[0]);
        }

        $firstRange = $ranges[0];
        $lastRange = end($ranges);

        // Check if all ranges are full chapters
        $allFullChapters = true;
        foreach ($ranges as $range) {
            $isStartAtChapterStart = VerseNumbering::startsChapter($range->book(), $range->startChapter(), $range->startVerse());
            $isEndAtChapterEnd = VerseNumbering::endsChapter($range->book(), $range->endChapter(), $range->endVerse());
            if (!$isStartAtChapterStart || !$isEndAtChapterEnd) {
                $allFullChapters = false;
                break;
            }
        }

        if ($allFullChapters) {
            // All ranges are full chapters - use chapter range format
            return $firstRange->startChapter() . '-' . $lastRange->endChapter();
        } else {
            // Mixed ranges - format each range individually
            $parts = [];
            foreach ($ranges as $range) {
                $parts[] = $this->formatSingleRange($range);
            }
            return implode(', ', $parts);
        }
    }

    private function formatSingleRange(ScriptureRange $range): string
    {
        return $range->referenceWithinBook();
    }
}
