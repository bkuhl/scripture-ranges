<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges\Tests;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\BookResolverInterface;
use BKuhl\ScriptureRanges\ChapterRange;
use BKuhl\ScriptureRanges\ReferenceStyle;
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

    public function testRangesInBooksThatDoNotMeetAreNotJoined(): void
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

    public function testARangeAcrossBooksNeedsVerseNumberingInTheEndBook(): void
    {
        $plainHosea = new class implements BookInterface {
            public function name(): string
            {
                return 'Hosea';
            }

            public function position(): int
            {
                return 28;
            }

            public function chapterVerseCount(int $chapter): int
            {
                return 20;
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Hosea');

        $this->builder()->with(MockNumberedBook::daniel(), 6, 1, toBook: $plainHosea);
    }

    public function testARangeAcrossBooksNeedsAnEndChapter(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->with(MockNumberedBook::daniel(), 6, toBook: MockNumberedBook::jonah());
    }

    public function testARangeAcrossBooksCannotTakeAChapterRange(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->with(MockNumberedBook::daniel(), ChapterRange::range(6, 12), 2, toBook: MockNumberedBook::jonah());
    }

    public function testARangeAcrossBooksCannotEndPastTheEndBook(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Jonah has no chapter 6');

        $this->builder()->with(MockNumberedBook::daniel(), 6, 6, toBook: MockNumberedBook::jonah());
    }

    public function testAFailedRangeAcrossBooksAddsNothing(): void
    {
        $builder = new ScriptureRangeBuilder();

        try {
            $builder->with(MockNumberedBook::daniel(), 6, 2, toBook: MockNumberedBook::jonah());
            $this->fail('Books between should not resolve without a resolver.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame([], $builder->build()->getRanges());
    }

    public function testBooksBetweenMustResolveToTheirPosition(): void
    {
        $resolver = new class implements BookResolverInterface {
            public function resolve(mixed $book): BookInterface
            {
                return MockNumberedBook::daniel();
            }

            public function canResolve(mixed $book): bool
            {
                return is_int($book);
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('position 28');

        (new ScriptureRangeBuilder([$resolver]))->with(MockNumberedBook::daniel(), 6, 2, toBook: MockNumberedBook::jonah());
    }

    public function testExclusionsCanBeInAnyBookOfARangeAcrossBooks(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 6, 2, toBook: MockNumberedBook::jonah())
            ->without(MockNumberedBook::daniel(), 7, verse: 3)
            ->without(MockNumberedBook::at(29), 2, verse: 4)
            ->build();

        $this->assertFalse($collection->contains(new MockVerse(3, 7, MockNumberedBook::daniel())));
        $this->assertFalse($collection->contains(new MockVerse(4, 2, MockNumberedBook::at(29))));
        $this->assertTrue($collection->contains(new MockVerse(4, 7, MockNumberedBook::daniel())));
    }

    public function testRangesSplitAtASkippedNumberStillMakeAFullChapter(): void
    {
        $acts = MockNumberedBook::acts();
        $collection = $this->builder()
            ->with($acts, 14)
            ->with($acts, 15, verse: 1, toVerse: 33)
            ->with($acts, 15, verse: 35, toVerse: 41)
            ->with($acts, 16)
            ->build();

        $this->assertSame([], ScriptureRange::combine($collection->getRanges())->exclusions());
        $this->assertTrue($collection->hasConsecutiveChapters(3));
    }

    public function testAnExcludedVerseInAChapterThatSkipsOneIsNotFull(): void
    {
        $range = $this->builder()
            ->with(MockNumberedBook::acts(), 14, 16)
            ->without(MockNumberedBook::acts(), 15, verse: 5)
            ->build()
            ->getRanges()[0];

        $this->assertFalse($range->hasConsecutiveChapters(2));
    }

    public function testRangesThatMeetAcrossBooksJoinInAnyOrder(): void
    {
        $daniel = MockNumberedBook::daniel();
        $hosea = MockNumberedBook::at(28);

        $this->assertSame('Daniel 12-Hosea 1', $this->builder()->with($daniel, 12)->with($hosea, 1)->build()->reference());
        $this->assertSame('Daniel 12-Hosea 1', $this->builder()->with($hosea, 1)->with($daniel, 12)->build()->reference());
        $this->assertSame(
            'Acts 1, Daniel 12-Hosea 1',
            $this->builder()->with(MockNumberedBook::acts(), 1)->with($hosea, 1)->with($daniel, 12)->build()->reference()
        );
    }

    public function testAnExhaustiveReferenceLeavesOutExcludedBooks(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 6, 2, toBook: MockNumberedBook::jonah())
            ->without(MockNumberedBook::at(30), ChapterRange::range(1, 9))
            ->build();

        $this->assertSame('Daniel 6-Joel 3, Obadiah 1-Jonah 2', $collection->reference());
        $this->assertSame('Daniel 6-Jonah 2', $collection->reference(ReferenceStyle::Bookends));
    }

    public function testExcludedVersesSplitAReference(): void
    {
        $acts = MockNumberedBook::acts();
        $collection = $this->builder()
            ->with($acts, 14, 16)
            ->without($acts, 15, verse: 30, toVerse: 33)
            ->without($acts, 16, verse: 1)
            ->build();

        $this->assertSame('Acts (14-15:29, 15:35-41, 16:2-20)', $collection->reference());
        $this->assertSame('Acts 14-16', $collection->reference(ReferenceStyle::Bookends));
    }

    public function testAFullyExcludedRangeHasNoReference(): void
    {
        $acts = MockNumberedBook::acts();
        $collection = $this->builder()->with($acts, 15)->without($acts, ChapterRange::range(15, 15))->build();

        $this->assertSame('', $collection->reference());
        $this->assertSame('Acts 15', $collection->reference(ReferenceStyle::Bookends));
    }

    public function testConsecutiveChaptersCarryIntoTheNextBook(): void
    {
        $this->assertTrue(
            $this->builder()->with(MockNumberedBook::daniel(), 12, 1, toBook: MockNumberedBook::at(28))->build()->hasConsecutiveChapters(2)
        );
        $this->assertTrue(
            $this->builder()->with(MockNumberedBook::at(31), 1, 1, toBook: MockNumberedBook::jonah())->build()->hasConsecutiveChapters(2)
        );
        $this->assertTrue(
            $this->builder()->with(MockNumberedBook::at(28), 1)->with(MockNumberedBook::daniel(), 11, 12)->build()->hasConsecutiveChapters(3)
        );
    }

    public function testConsecutiveChaptersStopAtAGapBetweenBooks(): void
    {
        $collection = $this->builder()
            ->with(MockNumberedBook::daniel(), 12)
            ->with(MockNumberedBook::at(28), 1, verse: 2, toVerse: 20)
            ->build();

        $this->assertFalse($collection->hasConsecutiveChapters(2));
        $this->assertFalse(
            $this->builder()->with(MockNumberedBook::daniel(), 11)->with(MockNumberedBook::at(28), 1)->build()->hasConsecutiveChapters(2)
        );
    }

    public function testBooksSharingAPositionAreKeptApart(): void
    {
        $genesis = new MockBook('Genesis', 'Gen', 0, 'OT', 50);
        $exodus = new MockBook('Exodus', 'Exod', 0, 'OT', 40);
        $collection = (new ScriptureRangeBuilder())->with($genesis, 1, 3)->with($exodus, 1)->build();

        $this->assertSame('Genesis 1-3, Exodus 1', $collection->reference());
        $this->assertTrue($collection->hasConsecutiveChapters(3));
    }

    public function testIncludedRangesStopAtTheRangeEnd(): void
    {
        $acts = MockNumberedBook::acts();
        $range = new ScriptureRange($acts, 8, 8, 30, 37);
        $range->addExclusion(8, 8, 36, 36);

        $this->assertSame(['8:30-35'], array_map(fn (ScriptureRange $part) => $part->referenceWithinBook(), $range->includedRanges()));

        $genesis = MockBook::genesis();
        $range = new ScriptureRange($genesis, 1, 1, 1, 40);
        $range->addExclusion(1, 1, 31, 31);

        $this->assertSame(['1:1-30'], array_map(fn (ScriptureRange $part) => $part->referenceWithinBook(), $range->includedRanges()));
    }

    public function testExcludingASkippedNumberRemovesNothing(): void
    {
        $acts = MockNumberedBook::acts();
        $range = new ScriptureRange($acts, 15, 15, 1, 41);
        $range->addExclusion(15, 15, 34, 34);

        $this->assertCount(1, $range->includedRanges());

        $collection = $this->builder()->with($acts, 15)->without($acts, 15, verse: 34)->build();
        $this->assertSame('Acts 15', $collection->reference());
    }

    public function testDuplicateRangesAreNamedOnce(): void
    {
        $acts = MockNumberedBook::acts();

        $this->assertSame('Acts 1', $this->builder()->with($acts, 1)->with($acts, 1)->build()->reference());
        $this->assertSame('Acts (1-2)', $this->builder()->with($acts, 1)->with($acts, 1)->with($acts, 2)->build()->reference());
    }

    public function testAnExhaustiveReferenceListsRangesThatMeet(): void
    {
        $acts = MockNumberedBook::acts();
        $collection = $this->builder()
            ->with($acts, 15, verse: 1, toVerse: 33)
            ->with($acts, 15, verse: 35, toVerse: 41)
            ->build();

        $this->assertSame('Acts (15:1-33, 15:35-41)', $collection->reference());
        $this->assertSame('Acts 15', $collection->reference(ReferenceStyle::Bookends));
    }

    public function testBookendsSpanEachBook(): void
    {
        $acts = MockNumberedBook::acts();
        $collection = $this->builder()
            ->with($acts, 2, 3)
            ->with($acts, 5, verse: 1, toVerse: 3)
            ->with(MockNumberedBook::daniel(), 1, verse: 5, toVerse: 8)
            ->with(MockNumberedBook::daniel(), 1, verse: 11, toVerse: 13)
            ->build();

        $this->assertSame('Acts (2-3, 5:1-3), Daniel (1:5-8, 1:11-13)', $collection->reference());
        $this->assertSame('Acts 2-5:3, Daniel 1:5-13', $collection->reference(ReferenceStyle::Bookends));
    }

    public function testExcludingChaptersRunsToTheEndOfTheLastOne(): void
    {
        $genesis = MockBook::genesis();
        $collection = (new ScriptureRangeBuilder())->with($genesis, 1, 5)->without($genesis, 2, 4)->build();

        $this->assertFalse($collection->contains(new MockVerse(2, 4, $genesis)));
        $this->assertTrue($collection->contains(new MockVerse(1, 5, $genesis)));
        $this->assertSame('Genesis (1, 5)', $collection->reference());
    }

    public function testExcludingAMissingVerseAtTheEndOfABookDoesNotLookPastIt(): void
    {
        $acts = MockNumberedBook::acts();

        $this->assertSame('Acts 28', $this->builder()->with($acts, 28)->without($acts, 28, verse: 25)->bookends()->build()->reference());
        $this->assertSame('Acts 28:1-19', $this->builder()->with($acts, 28, verse: 1, toVerse: 22)->without($acts, 28, verse: 20)->build()->reference());
        $this->assertSame('Acts 1:6-20', $this->builder()->with($acts, 1, verse: 0, toVerse: 20)->without($acts, 1, verse: 1, toVerse: 5)->build()->reference());
    }

    public function testOverlappingRangesAreNamedOnce(): void
    {
        $genesis = MockBook::genesis();

        $this->assertSame('Genesis 1-3', (new ScriptureRangeBuilder())->with($genesis, 1, 2)->with($genesis, 2, 3)->build()->reference());
        $this->assertSame(
            'Genesis 1',
            (new ScriptureRangeBuilder())->with($genesis, 1)->with($genesis, 1)->without($genesis, 1, verse: 5)->build()->reference()
        );
    }

    public function testExcludingFromAVerseAcrossChaptersRunsToTheEndOfTheLastOne(): void
    {
        $genesis = MockBook::genesis();
        $collection = (new ScriptureRangeBuilder())->with($genesis, 1, 5)->without($genesis, 2, 4, verse: 5)->build();

        $this->assertFalse($collection->contains(new MockVerse(6, 4, $genesis)));
        $this->assertTrue($collection->contains(new MockVerse(4, 2, $genesis)));
    }

    public function testExcludingFromAVerseInOneChapterExcludesOnlyThatVerse(): void
    {
        $john = MockBook::john();
        $collection = (new ScriptureRangeBuilder())->with($john, 3)->without($john, 3, 3, verse: 16)->build();

        $this->assertSame('John (3:1-15, 3:17-36)', $collection->reference());
    }

    public function testConsecutiveChaptersStopOnceThereAreEnough(): void
    {
        $unreadable = new class implements BookInterface {
            public function name(): string
            {
                return 'Unreadable';
            }

            public function position(): int
            {
                return 50;
            }

            public function chapterVerseCount(int $chapter): int
            {
                throw new \LogicException('Read after the answer was known');
            }
        };

        $collection = new \BKuhl\ScriptureRanges\RangeCollection();
        $collection->addRange(new ScriptureRange($unreadable, 1, 1, 1, 5));
        $collection->addRange(new ScriptureRange($unreadable, 2, 2, 1, 5));
        $collection->addRange(new ScriptureRange(MockNumberedBook::daniel(), 1, 2, 1, 20));

        $this->assertTrue($collection->hasConsecutiveChapters(2));
    }
}
