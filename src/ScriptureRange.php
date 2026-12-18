<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseInterface;

class ScriptureRange
{
    /**
     * @var array Array of exclusion ranges, each with startChapter, endChapter, startVerse, endVerse
     */
    private array $exclusions = [];

    public function __construct(
        private readonly BookInterface $book,
        private readonly int $startChapter,
        private readonly int $endChapter,
        private readonly int $startVerse,
        private readonly int $endVerse
    ) {
        if ($startChapter > $endChapter) {
            throw new \InvalidArgumentException('Start chapter cannot be greater than end chapter');
        }

        if ($startChapter === $endChapter && $startVerse > $endVerse) {
            throw new \InvalidArgumentException('Start verse cannot be greater than end verse in same chapter');
        }
    }

    public function contains(VerseInterface $verse): bool
    {
        // Check if verse is in the same book
        if ($verse->book()->name() !== $this->book->name()) {
            return false;
        }

        $chapter = $verse->chapterNumber();
        $verseNumber = $verse->number();

        // Check if verse is within the chapter range
        if ($chapter < $this->startChapter || $chapter > $this->endChapter) {
            return false;
        }

        // Check verse boundaries for start and end chapters
        if ($chapter === $this->startChapter && $verseNumber < $this->startVerse) {
            return false;
        }

        if ($chapter === $this->endChapter && $verseNumber > $this->endVerse) {
            return false;
        }

        // Check if verse is in any exclusion range
        foreach ($this->exclusions as $exclusion) {
            if ($this->isVerseInRange($chapter, $verseNumber, $exclusion)) {
                return false;
            }
        }

        return true;
    }

    public function addExclusion(int $startChapter, int $endChapter, int $startVerse, int $endVerse): void
    {
        // Validate exclusion range
        if ($startChapter > $endChapter) {
            throw new \InvalidArgumentException('Exclusion start chapter cannot be greater than end chapter');
        }

        if ($startChapter === $endChapter && $startVerse > $endVerse) {
            throw new \InvalidArgumentException('Exclusion start verse cannot be greater than end verse in same chapter');
        }

        // Check if exclusion is within this range
        if ($startChapter < $this->startChapter || $endChapter > $this->endChapter) {
            throw new \InvalidArgumentException('Exclusion must be within this range');
        }

        $this->exclusions[] = [
            'startChapter' => $startChapter,
            'endChapter' => $endChapter,
            'startVerse' => $startVerse,
            'endVerse' => $endVerse
        ];
    }

    /**
     * Add an exclusion without validation (used internally for combine operation)
     * @internal
     */
    public function addExclusionUnsafe(int $startChapter, int $endChapter, int $startVerse, int $endVerse): void
    {
        $this->exclusions[] = [
            'startChapter' => $startChapter,
            'endChapter' => $endChapter,
            'startVerse' => $startVerse,
            'endVerse' => $endVerse
        ];
    }

    public function removeExclusion(int $startChapter, int $endChapter, int $startVerse, int $endVerse): void
    {
        $this->exclusions = array_filter(
            $this->exclusions,
            fn($exclusion) => !(
                $exclusion['startChapter'] === $startChapter &&
                $exclusion['endChapter'] === $endChapter &&
                $exclusion['startVerse'] === $startVerse &&
                $exclusion['endVerse'] === $endVerse
            )
        );
    }

    public function exclusions(): array
    {
        return $this->exclusions;
    }

    /**
     * @return list<self>
     */
    public function includedRanges(): array
    {
        $exclusions = $this->exclusions;
        usort($exclusions, fn (array $a, array $b) => [$a['startChapter'], $a['startVerse']] <=> [$b['startChapter'], $b['startVerse']]);

        $end = [$this->endChapter, $this->endVerse];
        $cursor = [$this->startChapter, $this->startVerse];
        $parts = [];

        foreach ($exclusions as $exclusion) {
            $exclusionStart = max([$exclusion['startChapter'], $exclusion['startVerse']], $cursor);
            $exclusionEnd = min([$exclusion['endChapter'], $exclusion['endVerse']], $end);

            if ($exclusionStart > $exclusionEnd) {
                continue;
            }

            // Excluding a number the translation skips (Acts 15:34) removes nothing, so it mustn't split the range.
            if (!VerseNumbering::exists($this->book, ...$exclusionStart)) {
                $exclusionStart = VerseNumbering::after($this->book, ...$exclusionStart);
            }
            if (!VerseNumbering::exists($this->book, ...$exclusionEnd)) {
                $exclusionEnd = VerseNumbering::before($this->book, ...$exclusionEnd);
            }

            if ($exclusionStart > $exclusionEnd) {
                continue;
            }

            if ($exclusionStart > $cursor) {
                $partEnd = min(VerseNumbering::before($this->book, ...$exclusionStart), $end);
                if ($partEnd >= $cursor) {
                    $parts[] = new self($this->book, $cursor[0], $partEnd[0], $cursor[1], $partEnd[1]);
                }
            }

            if ($exclusionEnd >= $end) {
                return $parts;
            }

            $cursor = VerseNumbering::after($this->book, ...$exclusionEnd);
        }

        if ($cursor <= $end) {
            $parts[] = new self($this->book, $cursor[0], $end[0], $cursor[1], $end[1]);
        }

        return $parts;
    }

    public function book(): BookInterface
    {
        return $this->book;
    }

    public function startChapter(): int
    {
        return $this->startChapter;
    }

    public function endChapter(): int
    {
        return $this->endChapter;
    }

    public function startVerse(): int
    {
        return $this->startVerse;
    }

    public function endVerse(): int
    {
        return $this->endVerse;
    }

    /**
     * Names the range's bounds and ignores its exclusions. RangeCollection::reference() can show them.
     */
    public function reference(): string
    {
        return $this->book->name() . ' ' . $this->referenceWithinBook();
    }

    public function referenceWithinBook(): string
    {
        $startsChapter = VerseNumbering::startsChapter($this->book, $this->startChapter, $this->startVerse);
        $endsChapter = VerseNumbering::endsChapter($this->book, $this->endChapter, $this->endVerse);

        if ($this->startChapter === $this->endChapter) {
            if ($startsChapter && $endsChapter) {
                return (string) $this->startChapter;
            }

            if ($this->startVerse === $this->endVerse) {
                return sprintf('%d:%d', $this->startChapter, $this->startVerse);
            }

            return sprintf('%d:%d-%d', $this->startChapter, $this->startVerse, $this->endVerse);
        }

        // After a start verse the end keeps its verse too: "13:5-15" would read as verses 5-15 of chapter 13.
        if (!$startsChapter) {
            return sprintf('%d:%d-%d:%d', $this->startChapter, $this->startVerse, $this->endChapter, $this->endVerse);
        }

        return $endsChapter
            ? sprintf('%d-%d', $this->startChapter, $this->endChapter)
            : sprintf('%d-%d:%d', $this->startChapter, $this->endChapter, $this->endVerse);
    }

    public function toArray(): array
    {
        $result = [
            'start' => [
                'book' => $this->book->position(),
                'chapter' => $this->startChapter
            ],
            'end' => [
                'book' => $this->book->position(),
                'chapter' => $this->endChapter
            ]
        ];

        if (!VerseNumbering::startsChapter($this->book, $this->startChapter, $this->startVerse)) {
            $result['start']['verse'] = $this->startVerse;
        }

        if (!VerseNumbering::endsChapter($this->book, $this->endChapter, $this->endVerse)) {
            $result['end']['verse'] = $this->endVerse;
        }

        // Only add exclusions if they exist
        if (!empty($this->exclusions)) {
            $result['exclude'] = [];
            foreach ($this->exclusions as $exclusion) {
                $exclusionData = [
                    'start' => [
                        'chapter' => $exclusion['startChapter']
                    ],
                    'end' => [
                        'chapter' => $exclusion['endChapter']
                    ]
                ];

                if (!VerseNumbering::startsChapter($this->book, $exclusion['startChapter'], $exclusion['startVerse'])) {
                    $exclusionData['start']['verse'] = $exclusion['startVerse'];
                }

                if (!VerseNumbering::endsChapter($this->book, $exclusion['endChapter'], $exclusion['endVerse'])) {
                    $exclusionData['end']['verse'] = $exclusion['endVerse'];
                }

                $result['exclude'][] = $exclusionData;
            }
        }

        return $result;
    }

    public static function fromArray(array $data, BookInterface $book): self
    {
        $startVerse = $data['start']['verse'] ?? VerseNumbering::firstVerse($book, $data['start']['chapter']);
        $endVerse = $data['end']['verse'] ?? VerseNumbering::lastVerse($book, $data['end']['chapter']);

        $range = new self(
            $book,
            $data['start']['chapter'],
            $data['end']['chapter'],
            $startVerse,
            $endVerse
        );

        // Add exclusions if they exist
        if (isset($data['exclude'])) {
            foreach ($data['exclude'] as $exclusionData) {
                $exclusionStartVerse = $exclusionData['start']['verse'] ?? VerseNumbering::firstVerse($book, $exclusionData['start']['chapter']);
                $exclusionEndVerse = $exclusionData['end']['verse'] ?? VerseNumbering::lastVerse($book, $exclusionData['end']['chapter']);
                
                $range->addExclusion(
                    $exclusionData['start']['chapter'],
                    $exclusionData['end']['chapter'],
                    $exclusionStartVerse,
                    $exclusionEndVerse
                );
            }
        }

        return $range;
    }

    /**
     * Combine multiple ranges into a single range.
     * 
     * All ranges must be in the same book. The resulting range covers the union of all ranges.
     * A verse is included in the combined range if it's included in at least one of the source ranges.
     * 
     * @param ScriptureRange[] $ranges Array of ranges to combine (must all be same book)
     * @return self A new combined range
     * @throws \InvalidArgumentException If ranges are empty or not all same book
     */
    public static function combine(array $ranges): self
    {
        $combiner = new ScriptureRangeCombiner();
        return $combiner->combine($ranges);
    }

    /**
     * Check if a verse is included in a range (considering boundaries and exclusions)
     */
    private function isVerseIncludedInRange(int $chapter, int $verse, self $range): bool
    {
        // Check if verse is within range boundaries
        if ($chapter < $range->startChapter() || $chapter > $range->endChapter()) {
            return false;
        }

        if ($chapter === $range->startChapter() && $verse < $range->startVerse()) {
            return false;
        }

        if ($chapter === $range->endChapter() && $verse > $range->endVerse()) {
            return false;
        }

        // Check if verse is in any exclusion of this range
        foreach ($range->exclusions() as $exclusion) {
            if ($this->isVerseInRange($chapter, $verse, $exclusion)) {
                return false;
            }
        }

        return true;
    }


    /**
     * Check if a verse is within a given range
     */
    private function isVerseInRange(int $chapter, int $verse, array $range): bool
    {
        // Check if verse is within the chapter range
        if ($chapter < $range['startChapter'] || $chapter > $range['endChapter']) {
            return false;
        }

        // Check verse boundaries for start and end chapters
        if ($chapter === $range['startChapter'] && $verse < $range['startVerse']) {
            return false;
        }

        if ($chapter === $range['endChapter'] && $verse > $range['endVerse']) {
            return false;
        }

        return true;
    }

    /**
     * Check if this range has at least N consecutive full chapters.
     * 
     * A chapter is considered "full" if every verse from its first to its last is included in
     * the range (accounting for exclusions).
     * 
     * @param int $minimumCount Minimum number of consecutive full chapters required
     * @return bool True if at least N consecutive full chapters are found
     */
    public function hasConsecutiveChapters(int $minimumCount): bool
    {
        return $this->chapterValidator()->hasConsecutiveChapters($minimumCount);
    }

    /**
     * @return \Generator<int, int>
     */
    public function fullChapters(): \Generator
    {
        return $this->chapterValidator()->fullChapters();
    }

    private function chapterValidator(): ConsecutiveChapterValidator
    {
        return new ConsecutiveChapterValidator(
            $this->book,
            $this->startChapter,
            $this->endChapter,
            $this->startVerse,
            $this->endVerse,
            $this->exclusions
        );
    }

} 