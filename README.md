# Scripture Ranges

A PHP library for handling scripture ranges with exclusions and JSON serialization. Create complex scripture ranges with a clean, fluent API.

## Installation

```bash
composer require bkuhl/scripture-ranges
```

## Creating Ranges (Recommended)

Use the `ScriptureRangeBuilder` with multiple syntax options:

```php
use BKuhl\ScriptureRanges\ScriptureRangeBuilder;
use BKuhl\ScriptureRanges\ChapterRange;

$builder = new ScriptureRangeBuilder([$myBookResolver]);

// 1. Traditional parameter syntax
$collection = $builder
    ->with(BookEnum::JOHN, chapter: 3, verse: 1, toVerse: 36)
    ->without(BookEnum::JOHN, chapter: 3, verse: 16, toVerse: 17)
    ->build();

// 2. Chapter range syntax
$collection = $builder
    ->with(BookEnum::JOHN, chapter: 3, chapterEnd: 5)      // Multiple chapters
    ->with('Matthew', chapter: 5, verse: 1, toVerse: 48)   // Mixed with verse ranges
    ->build();

// 3. ChapterRange object syntax (cleanest for chapter ranges!)
$collection = $builder
    ->with(BookEnum::JOHN, ChapterRange::range(3, 5))      // Chapters 3-5
    ->with('Matthew', chapter: 5, verse: 1, toVerse: 48)   // Use traditional syntax for verses
    ->without(BookEnum::JOHN, chapter: 3, verse: 16)       // Use traditional syntax for single verses
    ->build();

// ChapterRange factory method:
ChapterRange::range(3, 5)             // Chapters 3-5 (full chapters)
```

## Verse Numbering

Some translations skip verse numbers (the CSB has no Acts 15:34, so Acts 15 has 40 verses and ends at
verse 41). A book that implements `VerseNumberingInterface` tells the library its real first and last
verse numbers, and which numbers exist, so whole chapters, references and combining use them instead of
assuming verses run `1..chapterVerseCount()`:

```php
use BKuhl\ScriptureRanges\Interfaces\BookInterface;
use BKuhl\ScriptureRanges\Interfaces\VerseNumberingInterface;

class Acts implements BookInterface, VerseNumberingInterface
{
    public function chapterCount(): int { return 28; }
    public function firstVerse(int $chapter): int { /* ... */ }
    public function lastVerse(int $chapter): int { /* 41 for chapter 15 */ }
    public function hasVerse(int $chapter, int $verse): bool { /* false for 15:34 */ }
    // ...
}

$builder->with($acts, chapter: 15)->build()->reference(); // "Acts 15", covering 15:1-41
```

Books without it are numbered `1..chapterVerseCount()`, as before.

## Ranges Across Books

Pass `toBook` to run a range into a later book. `chapter` is where it starts in the first book and
`chapterEnd` is where it ends in `toBook`. It is split into one range per book, and the books between
are resolved by position, so every book involved needs `VerseNumberingInterface` and your resolver
must resolve a book by its position. `without()` can then exclude verses from any of those books:

```php
$collection = $builder->with('Daniel', chapter: 6, chapterEnd: 2, toBook: 'Jonah')->build();
// Daniel 6-12, Hosea, Joel, Amos, Obadiah, Jonah 1-2
echo $collection->reference(); // "Daniel 6-Jonah 2"
```

## References

`reference()` names what a range covers:

| Range | Reference |
|---|---|
| A whole chapter | `Acts 15` |
| Whole chapters | `Acts 13-15` |
| Part of a chapter | `Acts 15:40-41` |
| Whole chapters, ending partway through one | `Acts 13-15:20` |
| Starting partway through a chapter | `Acts 13:5-15:41` |
| Across books | `Daniel 6-Jonah 2`, `Daniel 6:3-Jonah 2:5` |

Ranges that run from the end of one book into the start of the next are joined, in whatever order
they were added, when the earlier book implements `VerseNumberingInterface`. Otherwise books are
listed in the order they were added.

A collection's reference comes in two styles. Choose one on the builder or the collection; the
default is exhaustive.

**Exhaustive** shows every gap. Exclusions are left out, and when a book has several ranges they
are listed in parentheses, even ranges that meet. Only whole chapters that follow each other
collapse into one span. A range whose exclusions cover all of it is left out entirely.

```php
$builder->exhaustive()
    ->with('John', 3)
    ->without('John', 3, verse: 16, toVerse: 17)
    ->build()->reference();                     // "John (3:1-15, 3:18-36)"

$builder->exhaustive()
    ->with('Genesis', 1, verse: 1, toVerse: 10)
    ->with('Genesis', 1, verse: 11, toVerse: 31)
    ->build()->reference();                     // "Genesis (1:1-10, 1:11-31)"

$collection->exhaustive()->reference();         // "1 Samuel (16-24, 26-31)"
```

**Bookends** gives each book one span from its first verse to its last, ignoring gaps and
exclusions. It names a verse only where the span starts or ends partway through a chapter.

```php
$builder->bookends()
    ->with('Acts', 1, verse: 5, toVerse: 8)
    ->with('Acts', 1, verse: 10, toVerse: 13)
    ->build()->reference();                     // "Acts 1:5-13"

$builder->bookends()
    ->with('Acts', 2, 3)
    ->with('Acts', 5, verse: 1, toVerse: 3)
    ->build()->reference();                     // "Acts 2-5:3"

$collection->bookends()->reference();           // "1 Samuel 16-31"
```

`exhaustive()` and `bookends()` on a collection change its style and return it. To use a style for a
single call instead, pass it to `reference()`:

```php
use BKuhl\ScriptureRanges\ReferenceStyle;

$collection->reference(ReferenceStyle::Bookends);   // this call only
$collection->referenceStyle();                      // the collection's style
```

`hasConsecutiveChapters()` counts on from a book's last chapter into the next book's first when the
earlier book implements `VerseNumberingInterface`.

### Upgrading to 1.4

References now always say what a range covers, for every book, so stored or compared reference
strings can change:

| Range | Before 1.4 | 1.4 |
|---|---|---|
| Luke 1:1 to 1:10 | `Luke 1:10` | `Luke 1:1-10` |
| Genesis 1:5 to the end of the chapter | `Genesis 1:5` | `Genesis 1:5-31` |
| Acts 13:5 to the end of chapter 15 | `Acts 13:5-15` | `Acts 13:5-15:41` |
| Genesis 1:1-10 and Genesis 1:11-31 | `Genesis (1:10, 1:11-31)` | `Genesis (1:1-10, 1:11-31)` |
| Genesis 1 twice | `Genesis (1-1)` | `Genesis 1` |
| Genesis 1-2 and Genesis 2-3 | `Genesis (1-3)` | `Genesis 1-3` |
| Genesis 1, Genesis 1:5-25 and Genesis 2 | `Genesis (1, 1:5-25, 2)` | `Genesis (1-2)` |
| John 3 without 3:16-17 | `John 3` | `John (3:1-15, 3:18-36)` |

Ranges that overlap are merged, so no verse is listed twice. Ranges that only meet, like Genesis
1:1-10 and 1:11-31, are still listed apart. A collection's `reference()` also shows exclusions by
default (the John row). Use `bookends()` for a reference without them.

`without()` with a `chapterEnd` past `chapter` and no `toVerse` now excludes through the end of
`chapterEnd`, as `with()` does. Within one chapter it still excludes a single verse:

| Call | Before 1.4 | 1.4 |
|---|---|---|
| `without('Genesis', 2, 4)` | 2:1 through 4:1 | chapters 2-4 |
| `without('Genesis', 2, 4, verse: 5)` | 2:5 through 4:5 | 2:5 through the end of chapter 4 |
| `without('John', 3, 3, verse: 16)` | 3:16 | 3:16 (unchanged) |

`ScriptureRange::reference()` still names a single range's bounds and ignores its exclusions. Use a
collection's `reference()` to show them.

## Book Resolvers

To use flexible input types (strings, enums, integers), implement a `BookResolverInterface`:

```php
use BKuhl\ScriptureRanges\Interfaces\BookResolverInterface;

class MyBookResolver implements BookResolverInterface
{
    public function resolve(mixed $book): BookInterface
    {
        if (is_string($book)) {
            return $this->getBookFromString($book);
        }
        
        if ($book instanceof MyBookEnum) {
            return $this->getBookFromEnum($book);
        }
        
        throw new InvalidArgumentException('Unable to resolve book');
    }

    public function canResolve(mixed $book): bool
    {
        return is_string($book) || $book instanceof MyBookEnum;
    }
}

// Use with builder
$builder = new ScriptureRangeBuilder([$myResolver]);
```

## Working with Collections

```php
// Create a collection with ID and name
$collection = new RangeCollection('reading-plan-123', 'Daily Reading');

// Or create without metadata
$collection = new RangeCollection();

// Set or update name and ID
$collection->setName('Morning Reading');
$collection->setId('morning-plan-456');

// Get name and ID
echo $collection->getName(); // "Morning Reading"
echo $collection->getId();   // "morning-plan-456"

// Check if a verse is in any range
echo $collection->contains($verse); // true/false

// Get formatted reference
echo $collection->reference(); // "John 3:16-17, Matthew 5:1-12"

// JSON serialization includes name and ID
$json = $collection->toJson();
// {
//   "name": "Morning Reading",
//   "id": "morning-plan-456", 
//   "ranges": [...]
// }
```

## ChapterRange Quick Example

For working with chapter ranges, use the `ChapterRange` class:

```php
use BKuhl\ScriptureRanges\ChapterRange;

// Create a chapter range
$range = ChapterRange::range(3, 5);  // Chapters 3-5

// Get start and end chapters
$start = $range->getStart();  // 3
$end = $range->getEnd();      // 5

// Use with ScriptureRangeBuilder
$collection = $builder
    ->with($book, ChapterRange::range(1, 3))    // Full chapters 1-3
    ->with($book, chapter: 4, verse: 1, toVerse: 10)  // Specific verses
    ->build();
```

## Combining Ranges

Combine multiple ranges in the same book into a single range:

```php
use BKuhl\ScriptureRanges\ScriptureRange;

$range1 = new ScriptureRange($book, 1, 2, 1, 25);
$range2 = new ScriptureRange($book, 3, 4, 1, 24);

$combined = ScriptureRange::combine([$range1, $range2]);
// Result: Genesis 1-4 with gaps between ranges excluded
```

## Checking Consecutive Chapters

Check if ranges contain a minimum number of consecutive full chapters:

```php
// Check a single range
$range = new ScriptureRange($book, 1, 3, 1, 24);
$range->hasConsecutiveChapters(3); // true if chapters 1, 2, 3 are all full

// Check across multiple ranges in a collection
$collection = (new ScriptureRangeBuilder())
    ->with($book, chapter: 1, chapterEnd: 2)
    ->with($book, chapter: 3, chapterEnd: 4)
    ->build();

$collection->hasConsecutiveChapters(4); // true if chapters 1-4 are all full across ranges
```
