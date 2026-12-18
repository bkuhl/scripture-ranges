<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges\Tests;

use BKuhl\ScriptureRanges\ReferenceStyle;
use BKuhl\ScriptureRanges\ScriptureRangeBuilder;
use BKuhl\ScriptureRanges\Tests\Mocks\MockBook;
use BKuhl\ScriptureRanges\Tests\Mocks\MockNumberedBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReferenceStyleTest extends TestCase
{
    /**
     * The examples documented on ReferenceStyle, RangeCollection and ScriptureRangeBuilder.
     */
    public static function examples(): array
    {
        $john = fn (ScriptureRangeBuilder $builder) => $builder
            ->with(MockBook::john(), 3)
            ->without(MockBook::john(), 3, verse: 16, toVerse: 17);
        $genesis = fn (ScriptureRangeBuilder $builder) => $builder
            ->with(MockBook::genesis(), 1, verse: 1, toVerse: 10)
            ->with(MockBook::genesis(), 1, verse: 11, toVerse: 31);
        $samuel = fn (ScriptureRangeBuilder $builder) => $builder
            ->with(MockBook::samuel(), 16, 24)
            ->with(MockBook::samuel(), 26, 31);
        $actsVerses = fn (ScriptureRangeBuilder $builder) => $builder
            ->with(MockNumberedBook::acts(), 1, verse: 5, toVerse: 8)
            ->with(MockNumberedBook::acts(), 1, verse: 10, toVerse: 13);
        $actsChapters = fn (ScriptureRangeBuilder $builder) => $builder
            ->with(MockNumberedBook::acts(), 2, 3)
            ->with(MockNumberedBook::acts(), 5, verse: 1, toVerse: 3);

        return [
            'exhaustive: exclusion' => [ReferenceStyle::Exhaustive, $john, 'John (3:1-15, 3:18-36)'],
            'exhaustive: ranges that meet' => [ReferenceStyle::Exhaustive, $genesis, 'Genesis (1:1-10, 1:11-31)'],
            'exhaustive: whole chapters' => [ReferenceStyle::Exhaustive, $samuel, '1 Samuel (16-24, 26-31)'],
            'bookends: verses' => [ReferenceStyle::Bookends, $actsVerses, 'Acts 1:5-13'],
            'bookends: ending partway' => [ReferenceStyle::Bookends, $actsChapters, 'Acts 2-5:3'],
            'bookends: whole chapters' => [ReferenceStyle::Bookends, $samuel, '1 Samuel 16-31'],
        ];
    }

    #[DataProvider('examples')]
    public function testTheBuilderSetsTheStyle(ReferenceStyle $style, callable $ranges, string $expected): void
    {
        $builder = new ScriptureRangeBuilder();
        $style === ReferenceStyle::Bookends ? $builder->bookends() : $builder->exhaustive();

        $this->assertSame($expected, $ranges($builder)->build()->reference());
    }

    #[DataProvider('examples')]
    public function testTheCollectionTogglesTheStyle(ReferenceStyle $style, callable $ranges, string $expected): void
    {
        $collection = $ranges(new ScriptureRangeBuilder())->build();
        $style === ReferenceStyle::Bookends ? $collection->bookends() : $collection->exhaustive();

        $this->assertSame($style, $collection->referenceStyle());
        $this->assertSame($expected, $collection->reference());
        $this->assertSame($expected, $collection->reference($style));
    }

    public function testExhaustiveIsTheDefault(): void
    {
        $collection = (new ScriptureRangeBuilder())->with(MockBook::samuel(), 16, 24)->with(MockBook::samuel(), 26, 31)->build();

        $this->assertSame(ReferenceStyle::Exhaustive, $collection->referenceStyle());
        $this->assertSame('1 Samuel (16-24, 26-31)', $collection->reference());
    }

    public function testAStyleArgumentOverridesTheCollectionsStyle(): void
    {
        $collection = (new ScriptureRangeBuilder())
            ->bookends()
            ->with(MockBook::samuel(), 16, 24)
            ->with(MockBook::samuel(), 26, 31)
            ->build();

        $this->assertSame('1 Samuel (16-24, 26-31)', $collection->reference(ReferenceStyle::Exhaustive));
        $this->assertSame('1 Samuel 16-31', $collection->reference());
        $this->assertSame('1 Samuel (16-24, 26-31)', $collection->exhaustive()->reference());
    }
}
