<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges\Tests;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\BookResolverInterface;
use BKuhl\ScriptureRanges\ScriptureRange;
use BKuhl\ScriptureRanges\ScriptureRangeBuilder;
use BKuhl\ScriptureRanges\Tests\Mocks\MockBook;
use BKuhl\ScriptureRanges\Tests\Mocks\MockNumberedBook;
use BKuhl\ScriptureRanges\Tests\Mocks\MockVerse;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PositionResolver implements BookResolverInterface
{
    public function resolve(mixed $book): BookInterface
    {
        return MockNumberedBook::at($book);
    }

    public function canResolve(mixed $book): bool
    {
        return is_int($book) && MockNumberedBook::exists($book);
    }
}

class VerseNumberingTest extends TestCase
{
    private function builder(): ScriptureRangeBuilder
    {
        return new ScriptureRangeBuilder([new PositionResolver()]);
    }

    public static function references(): array
    {
        return [
            'whole chapter that skips a verse' => [15, null, 15, null, 'Acts 15'],
            'whole chapters ending on one that skips a verse' => [13, null, 15, null, 'Acts 13-15'],
            'start of a chapter' => [15, 1, 15, 20, 'Acts 15:1-20'],
            'rest of a chapter that skips a verse' => [15, 40, 15, null, 'Acts 15:40-41'],
            'one verse' => [15, 3, 15, 3, 'Acts 15:3'],
            'whole chapters to mid-chapter' => [13, null, 15, 20, 'Acts 13-15:20'],
            'mid-chapter to the end of a later chapter' => [13, 5, 15, null, 'Acts 13:5-15:41'],
        ];
    }

    #[DataProvider('references')]
    public function testReferenceReadsAsWhatTheRangeCovers(int $startChapter, ?int $startVerse, int $endChapter, ?int $endVerse, string $expected): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::acts(), $startChapter, $endChapter, $startVerse, $endVerse)
            ->build();

        $this->assertSame($expected, $collection->reference());
        $this->assertSame($expected, $collection->getRanges()[0]->reference());
    }

    public function testAWholeChapterRunsToItsLastVerseNumber(): void
    {
        $range = $this->builder()->with(MockNumberedBook::acts(), 8)->build()->getRanges()[0];

        $this->assertSame(40, $range->endVerse());
        $this->assertTrue($range->contains(new MockVerse(40, 8, MockNumberedBook::acts())));
        $this->assertSame(['start' => ['book' => 44, 'chapter' => 8], 'end' => ['book' => 44, 'chapter' => 8]], $range->toArray());
        $this->assertSame(40, ScriptureRange::fromArray($range->toArray(), MockNumberedBook::acts())->endVerse());
    }

    public function testChaptersThatSkipAVerseCountAsFull(): void
    {
        $range = $this->builder()->with(MockNumberedBook::acts(), 7, 9)->build()->getRanges()[0];

        $this->assertTrue($range->hasConsecutiveChapters(3));
    }

    public function testCombiningKeepsTheLastVerseOfAChapterThatSkipsOne(): void
    {
        $acts = MockNumberedBook::acts();
        $combined = ScriptureRange::combine([
            new ScriptureRange($acts, 14, 15, 1, 41),
            new ScriptureRange($acts, 16, 16, 1, 20),
        ]);

        $this->assertSame([], $combined->exclusions());
        $this->assertTrue($combined->contains(new MockVerse(41, 15, $acts)));
    }

    public function testARangeAcrossBooksCoversTheBooksBetween(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 6, 2, toBook: MockNumberedBook::jonah())
            ->build();

        $this->assertSame(
            ['Daniel', 'Hosea', 'Joel', 'Amos', 'Obadiah', 'Jonah'],
            array_map(fn (ScriptureRange $range) => $range->book()->name(), $collection->getRanges())
        );
        $this->assertTrue($collection->contains(new MockVerse(1, 1, MockNumberedBook::at(28))));
        $this->assertFalse($collection->contains(new MockVerse(1, 3, MockNumberedBook::jonah())));
        $this->assertSame('Daniel 6-Jonah 2', $collection->reference());
    }

    public function testARangeAcrossBooksKeepsItsVerses(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 6, 2, verse: 3, toVerse: 5, toBook: MockNumberedBook::jonah())
            ->build();

        $this->assertSame('Daniel 6:3-Jonah 2:5', $collection->reference());
    }

    public function testSeparateRangesInDifferentBooksAreNotJoined(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 6)
            ->with(MockNumberedBook::jonah(), 1, 2)
            ->build();

        $this->assertSame('Daniel 6, Jonah 1-2', $collection->reference());
    }

    public function testARangeCannotEndInAnEarlierBook(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->with(MockNumberedBook::jonah(), 1, 4, toBook: MockNumberedBook::daniel());
    }

    public function testARangeAcrossBooksNeedsVerseNumbering(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->with(MockBook::matthew(), 28, 1, toBook: MockBook::mark());
    }
}
