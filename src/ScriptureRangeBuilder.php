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
    private ?ScriptureRange $currentRange = null;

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
     * Add a range. With $toBook, the range runs from $book to $toBook: the rest of $book, every
     * book between and $toBook up to the end chapter, one range per book. Those books must
     * implement VerseNumberingInterface, and books between are resolved by position.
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
        
        // Determine chapter range
        if ($chapter instanceof ChapterRange) {
            $startChapter = $chapter->getStart();
            $endChapter = $chapter->getEnd();
        } else {
            $startChapter = $chapter;
            $endChapter = $chapterEnd ?? $chapter;
        }

        $endBook = $toBook === null ? $bookInterface : $this->resolveBook($toBook);

        if ($endBook->position() < $bookInterface->position()) {
            throw new InvalidArgumentException(sprintf(
                'A range cannot end in %s, which comes before %s.',
                $endBook->name(),
                $bookInterface->name()
            ));
        }

        $fromVerse = $this->resolveVerse($verse) ?? VerseNumbering::firstVerse($bookInterface, $startChapter);
        $toVerse = $this->resolveVerse($toVerse) ?? VerseNumbering::lastVerse($endBook, $endChapter);

        if ($endBook->position() === $bookInterface->position()) {
            return $this->addRange(new ScriptureRange($bookInterface, $startChapter, $endChapter, $fromVerse, $toVerse));
        }

        $this->addRange($this->toEndOfBook($bookInterface, $startChapter, $fromVerse));

        for ($position = $bookInterface->position() + 1; $position < $endBook->position(); $position++) {
            $this->addRange($this->toEndOfBook($this->resolveBook($position), 1, null));
        }

        return $this->addRange(new ScriptureRange(
            $endBook,
            1,
            $endChapter,
            VerseNumbering::firstVerse($endBook, 1),
            $toVerse
        ));
    }

    private function toEndOfBook(BookInterface $book, int $startChapter, ?int $fromVerse): ScriptureRange
    {
        if (!$book instanceof VerseNumberingInterface) {
            throw new InvalidArgumentException(sprintf(
                'A range across books needs %s to implement %s.',
                $book->name(),
                VerseNumberingInterface::class
            ));
        }

        $lastChapter = $book->chapterCount();

        return new ScriptureRange(
            $book,
            $startChapter,
            $lastChapter,
            $fromVerse ?? VerseNumbering::firstVerse($book, $startChapter),
            VerseNumbering::lastVerse($book, $lastChapter)
        );
    }

    private function addRange(ScriptureRange $range): self
    {
        $this->currentRange = $range;
        $this->collection->addRange($range);

        return $this;
    }

    public function without(
        mixed $book, 
        ChapterRange|int $chapter,
        ?int $chapterEnd = null,
        mixed $verse = null, 
        mixed $toVerse = null
    ): self {
        if ($this->currentRange === null) {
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
            $targetChapter = ($chapter instanceof ChapterRange) ? $endChapter : $endChapter;
            $toVerse = ($chapter instanceof ChapterRange) 
                ? VerseNumbering::lastVerse($bookInterface, $targetChapter)
                : $fromVerse; // For traditional syntax, default to single verse exclusion
        }

        // Verify exclusion is in same book as current range
        if ($bookInterface->name() !== $this->currentRange->book()->name()) {
            throw new InvalidArgumentException('Exclusion must be in the same book as the current range');
        }

        $this->currentRange->addExclusion($startChapter, $endChapter, $fromVerse, $toVerse);
        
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