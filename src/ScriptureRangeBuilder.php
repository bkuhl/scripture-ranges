<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\BookResolverInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;
use InvalidArgumentException;

class ScriptureRangeBuilder
{
    private array $bookResolvers = [];
    private RangeCollection $collection;
    /** @var list<ScriptureRange> The ranges from the last with(), one per book. */
    private array $currentRanges = [];

    public function __construct(array $bookResolvers = [])
    {
        $this->bookResolvers = $bookResolvers;
        $this->collection = new RangeCollection();
    }

    public function withResolvers(array $resolvers): self
    {
        $this->bookResolvers = $resolvers;
        return $this;
    }

    public function addResolver(BookResolverInterface $resolver): self
    {
        $this->bookResolvers[] = $resolver;
        return $this;
    }

    /**
     * Add a range. With $toBook, the range runs from $book to chapter $chapterEnd of $toBook, one
     * range per book. Every book involved must implement VerseNumberingInterface, and books between
     * are resolved by position.
     */
    public function with(
        mixed $book, 
        ChapterRange|int $chapter, 
        ?int $chapterEnd = null,
        mixed $verse = null, 
        mixed $toVerse = null,
        mixed $toBook = null
    ): self {
        $bookInterface = $this->resolveBook($book);
        $endBook = $toBook === null ? $bookInterface : $this->resolveBook($toBook);

        if ($endBook->position() !== $bookInterface->position()) {
            return $this->addRanges($this->acrossBooks($bookInterface, $endBook, $chapter, $chapterEnd, $verse, $toVerse));
        }

        // Determine chapter range
        if ($chapter instanceof ChapterRange) {
            $startChapter = $chapter->getStart();
            $endChapter = $chapter->getEnd();
        } else {
            $startChapter = $chapter;
            $endChapter = $chapterEnd ?? $chapter;
        }

        return $this->addRanges([new ScriptureRange(
            $bookInterface,
            $startChapter,
            $endChapter,
            $this->resolveVerse($verse) ?? VerseNumbering::firstVerse($bookInterface, $startChapter),
            $this->resolveVerse($toVerse) ?? VerseNumbering::lastVerse($bookInterface, $endChapter)
        )]);
    }

    /**
     * Every book is resolved and checked before any range is built, so a failure adds nothing.
     *
     * @return list<ScriptureRange>
     */
    private function acrossBooks(
        BookInterface $startBook,
        BookInterface $endBook,
        ChapterRange|int $chapter,
        ?int $chapterEnd,
        mixed $verse,
        mixed $toVerse
    ): array {
        if ($endBook->position() < $startBook->position()) {
            throw new InvalidArgumentException(sprintf(
                'A range cannot end in %s, which comes before %s.',
                $endBook->name(),
                $startBook->name()
            ));
        }

        if ($chapter instanceof ChapterRange || $chapterEnd === null) {
            throw new InvalidArgumentException(sprintf(
                'A range across books needs an int chapter and the chapterEnd it reaches in %s.',
                $endBook->name()
            ));
        }

        $books = [$startBook];
        for ($position = $startBook->position() + 1; $position < $endBook->position(); $position++) {
            $books[] = $this->resolveBookAt($position);
        }
        $books[] = $endBook;

        foreach ($books as $book) {
            $this->requireVerseNumbering($book);
        }

        $this->requireChapter($startBook, $chapter);
        $this->requireChapter($endBook, $chapterEnd);

        $lastIndex = count($books) - 1;
        $ranges = [];

        foreach ($books as $index => $book) {
            $startChapter = $index === 0 ? $chapter : 1;
            $endChapter = $index === $lastIndex ? $chapterEnd : $book->chapterCount();
            $fromVerse = $index === 0 ? $this->resolveVerse($verse) : null;
            $lastVerse = $index === $lastIndex ? $this->resolveVerse($toVerse) : null;

            $ranges[] = new ScriptureRange(
                $book,
                $startChapter,
                $endChapter,
                $fromVerse ?? VerseNumbering::firstVerse($book, $startChapter),
                $lastVerse ?? VerseNumbering::lastVerse($book, $endChapter)
            );
        }

        return $ranges;
    }

    private function resolveBookAt(int $position): BookInterface
    {
        $book = $this->resolveBook($position);

        if ($book->position() !== $position) {
            throw new InvalidArgumentException(sprintf(
                'Resolving book position %d gave %s, which is at position %d.',
                $position,
                $book->name(),
                $book->position()
            ));
        }

        return $book;
    }

    private function requireVerseNumbering(BookInterface $book): void
    {
        if (!$book instanceof VerseNumberingInterface) {
            throw new InvalidArgumentException(sprintf(
                'A range across books needs %s to implement %s.',
                $book->name(),
                VerseNumberingInterface::class
            ));
        }
    }

    private function requireChapter(BookInterface&VerseNumberingInterface $book, int $chapter): void
    {
        if ($chapter < 1 || $chapter > $book->chapterCount()) {
            throw new InvalidArgumentException(sprintf(
                '%s has no chapter %d; it has %d.',
                $book->name(),
                $chapter,
                $book->chapterCount()
            ));
        }
    }

    /**
     * @param list<ScriptureRange> $ranges
     */
    private function addRanges(array $ranges): self
    {
        $this->currentRanges = $ranges;

        foreach ($ranges as $range) {
            $this->collection->addRange($range);
        }

        return $this;
    }

    public function without(
        mixed $book, 
        ChapterRange|int $chapter,
        ?int $chapterEnd = null,
        mixed $verse = null, 
        mixed $toVerse = null
    ): self {
        if ($this->currentRanges === []) {
            throw new InvalidArgumentException('Cannot add exclusion without an active range. Call with() first.');
        }

        $bookInterface = $this->resolveBook($book);
        
        // Determine chapter range
        if ($chapter instanceof ChapterRange) {
            $startChapter = $chapter->getStart();
            $endChapter = $chapter->getEnd();
        } else {
            $startChapter = $chapter;
            $endChapter = $chapterEnd ?? $chapter;
        }
        
        // Resolve verse parameters
        $fromVerse = $this->resolveVerse($verse) ?? VerseNumbering::firstVerse($bookInterface, $startChapter);
        $resolvedToVerse = $this->resolveVerse($toVerse);
        
        // Determine ending verse based on context
        if ($resolvedToVerse !== null) {
            $toVerse = $resolvedToVerse;
        } else {
            // For exclusions, default to end of range or single verse
            $toVerse = ($chapter instanceof ChapterRange || $endChapter !== $startChapter)
                ? VerseNumbering::lastVerse($bookInterface, $endChapter)
                : $fromVerse; // For traditional syntax, default to single verse exclusion
        }

        foreach ($this->currentRanges as $range) {
            if ($range->book()->name() === $bookInterface->name()) {
                $range->addExclusion($startChapter, $endChapter, $fromVerse, $toVerse);

                return $this;
            }
        }

        throw new InvalidArgumentException('Exclusion must be in the same book as the current range');
    }

    /**
     * @see ReferenceStyle::Exhaustive
     */
    public function exhaustive(): self
    {
        $this->collection->exhaustive();

        return $this;
    }

    /**
     * @see ReferenceStyle::Bookends
     */
    public function bookends(): self
    {
        $this->collection->bookends();

        return $this;
    }

    public function build(): RangeCollection
    {
        return $this->collection;
    }

    private function resolveBook(mixed $book): BookInterface
    {
        if ($book instanceof BookInterface) {
            return $book;
        }

        foreach ($this->bookResolvers as $resolver) {
            if ($resolver->canResolve($book)) {
                return $resolver->resolve($book);
            }
        }

        throw new InvalidArgumentException(sprintf(
            'Unable to resolve book: %s. No registered resolver can handle this type.',
            is_object($book) ? get_class($book) : gettype($book)
        ));
    }

    private function resolveVerse(mixed $verse): ?int
    {
        if ($verse === null) {
            return null;
        }

        if (is_int($verse)) {
            return $verse;
        }

        if ($verse instanceof VerseInterface) {
            return $verse->number();
        }

        throw new InvalidArgumentException(sprintf(
            'Unable to resolve verse: %s. Expected int or VerseInterface.',
            is_object($verse) ? get_class($verse) : gettype($verse)
        ));
    }
}