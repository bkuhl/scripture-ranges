<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;

class RangeCollection
{
    /**
     * @var ScriptureRange[]
     */
    private array $ranges = [];

    private ReferenceStyle $referenceStyle = ReferenceStyle::Exhaustive;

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
     * Ranges in a book are combined first, so Genesis 1-2 and Genesis 3-4 count as four. The count
     * carries from a book's last chapter into chapter 1 of the next book when the earlier book
     * implements VerseNumberingInterface, since only that says which chapter is last.
     *
     * @param int $minimumCount Minimum number of consecutive full chapters required
     * @return bool True if at least N consecutive full chapters are found across ranges
     */
    public function hasConsecutiveChapters(int $minimumCount): bool
    {
        if ($minimumCount <= 0 || empty($this->ranges)) {
            return false;
        }

        $byBook = array_values($this->groupByBook($this->ranges));
        usort($byBook, fn (array $a, array $b) => $a[0]->book()->position() <=> $b[0]->book()->position());

        $count = 0;
        $previous = null;
        foreach ($byBook as $bookRanges) {
            $combined = count($bookRanges) === 1 ? $bookRanges[0] : ScriptureRange::combine($bookRanges);
            $book = $combined->book();

            foreach ($combined->fullChapters() as $chapter) {
                $count = $previous !== null && $this->followsChapter($previous, $book, $chapter) ? $count + 1 : 1;
                if ($count >= $minimumCount) {
                    return true;
                }
                $previous = [$book, $chapter];
            }
        }

        return false;
    }

    /**
     * @param array{BookInterface, int} $previous
     */
    private function followsChapter(array $previous, BookInterface $book, int $chapter): bool
    {
        [$previousBook, $previousChapter] = $previous;

        if ($previousBook->name() === $book->name()) {
            return $chapter === $previousChapter + 1;
        }

        return $chapter === 1
            && $book->position() === $previousBook->position() + 1
            && $previousBook instanceof VerseNumberingInterface
            && $previousChapter === $previousBook->chapterCount();
    }

    /**
     * @param ScriptureRange[] $ranges
     * @return array<string, list<ScriptureRange>> Ranges by book name, books in the order first added
     */
    private function groupByBook(array $ranges): array
    {
        $byBook = [];
        foreach ($ranges as $range) {
            $byBook[$range->book()->name()][] = $range;
        }

        return $byBook;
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

    /**
     * @see ReferenceStyle::Exhaustive
     */
    public function exhaustive(): self
    {
        return $this->setReferenceStyle(ReferenceStyle::Exhaustive);
    }

    /**
     * @see ReferenceStyle::Bookends
     */
    public function bookends(): self
    {
        return $this->setReferenceStyle(ReferenceStyle::Bookends);
    }

    public function setReferenceStyle(ReferenceStyle $style): self
    {
        $this->referenceStyle = $style;

        return $this;
    }

    public function referenceStyle(): ReferenceStyle
    {
        return $this->referenceStyle;
    }

    /**
     * Books are listed in the order they were added. Ranges that run from the end of one book into
     * the start of the next are joined ("Daniel 6-Jonah 2") whatever order they were added in.
     *
     * @param ReferenceStyle|null $style Overrides the collection's style for this call
     */
    public function reference(?ReferenceStyle $style = null): string
    {
        $byBook = ($style ?? $this->referenceStyle) === ReferenceStyle::Bookends
            ? array_map(fn (array $bookRanges) => [$this->span($bookRanges)], $this->groupByBook($this->ranges))
            : array_map(
                fn (array $bookRanges) => $this->withoutOverlaps($bookRanges),
                $this->groupByBook(array_merge(...array_map(fn (ScriptureRange $range) => $range->includedRanges(), array_values($this->ranges))))
            );

        // Books are found by position to join them, so a position shared by two books (a placeholder) joins neither.
        $positionCounts = array_count_values(array_map(fn (array $bookRanges) => $bookRanges[0]->book()->position(), $byBook));
        $onlyRangeByPosition = [];
        foreach ($byBook as $bookRanges) {
            $position = $bookRanges[0]->book()->position();
            if (count($bookRanges) === 1 && $positionCounts[$position] === 1) {
                $onlyRangeByPosition[$position] = $bookRanges[0];
            }
        }

        $references = [];
        $written = [];
        foreach ($byBook as $bookName => $bookRanges) {
            if (isset($written[$bookName])) {
                continue;
            }

            $position = $bookRanges[0]->book()->position();
            if (!isset($onlyRangeByPosition[$position]) || $onlyRangeByPosition[$position] !== $bookRanges[0]) {
                $references[] = $this->formatBookReference($bookName, $bookRanges);
                continue;
            }

            $run = $this->runThrough($onlyRangeByPosition, $position);
            foreach ($run as $range) {
                $written[$range->book()->name()] = true;
            }

            $references[] = $this->formatRun($run);
        }

        return implode(', ', $references);
    }

    /**
     * @param array<int, ScriptureRange> $onlyRangeByPosition Books with a single range, by position
     * @return list<ScriptureRange> The run of books joined to the one at $position
     */
    private function runThrough(array $onlyRangeByPosition, int $position): array
    {
        while (isset($onlyRangeByPosition[$position - 1])
            && $this->continuesIntoNextBook($onlyRangeByPosition[$position - 1], $onlyRangeByPosition[$position])) {
            $position--;
        }

        $run = [$onlyRangeByPosition[$position]];
        while (isset($onlyRangeByPosition[$position + 1])
            && $this->continuesIntoNextBook($onlyRangeByPosition[$position], $onlyRangeByPosition[$position + 1])) {
            $run[] = $onlyRangeByPosition[++$position];
        }

        return $run;
    }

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

    /**
     * @param list<ScriptureRange> $ranges
     */
    private function span(array $ranges): ScriptureRange
    {
        $start = min(array_map(fn (ScriptureRange $range) => [$range->startChapter(), $range->startVerse()], $ranges));
        $end = max(array_map(fn (ScriptureRange $range) => [$range->endChapter(), $range->endVerse()], $ranges));

        return new ScriptureRange($ranges[0]->book(), $start[0], $end[0], $start[1], $end[1]);
    }

    /**
     * Ranges that share a verse become one, so no verse is listed twice. Ranges that only meet stay
     * apart, which is what makes Exhaustive show where each one starts.
     *
     * @param list<ScriptureRange> $ranges
     * @return list<ScriptureRange>
     */
    private function withoutOverlaps(array $ranges): array
    {
        usort($ranges, fn (ScriptureRange $a, ScriptureRange $b) => [$a->startChapter(), $a->startVerse()] <=> [$b->startChapter(), $b->startVerse()]);

        $merged = [];
        foreach ($ranges as $range) {
            $last = end($merged);
            if ($last === false || [$range->startChapter(), $range->startVerse()] > [$last->endChapter(), $last->endVerse()]) {
                $merged[] = $range;
                continue;
            }

            if ([$range->endChapter(), $range->endVerse()] > [$last->endChapter(), $last->endVerse()]) {
                $merged[array_key_last($merged)] = new ScriptureRange(
                    $last->book(),
                    $last->startChapter(),
                    $range->endChapter(),
                    $last->startVerse(),
                    $range->endVerse()
                );
            }
        }

        return $merged;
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
        return $range1->book()->name() === $range2->book()->name()
            && $range2->startChapter() === $range1->endChapter() + 1
            && VerseNumbering::endsChapter($range1->book(), $range1->endChapter(), $range1->endVerse())
            && VerseNumbering::startsChapter($range2->book(), $range2->startChapter(), $range2->startVerse());
    }

    private function formatChapterGroup(array $ranges): string
    {
        if (count($ranges) === 1) {
            return $this->formatSingleRange($ranges[0]);
        }

        // isConsecutive() only joins a range ending its chapter to one starting the next, so when
        // every range is whole chapters the group is one unbroken run of chapters.
        foreach ($ranges as $range) {
            if (!VerseNumbering::startsChapter($range->book(), $range->startChapter(), $range->startVerse())
                || !VerseNumbering::endsChapter($range->book(), $range->endChapter(), $range->endVerse())) {
                return implode(', ', array_map(fn (ScriptureRange $range) => $this->formatSingleRange($range), $ranges));
            }
        }

        return $ranges[0]->startChapter() . '-' . end($ranges)->endChapter();
    }

    private function formatSingleRange(ScriptureRange $range): string
    {
        return $range->referenceWithinBook();
    }
}
