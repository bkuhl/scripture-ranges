<?php

declare(strict_types=1);

namespace BKuhl\ScriptureRanges;

enum ReferenceStyle
{
    /**
     * Shows every gap: exclusions are left out, and a book with several ranges lists them in
     * parentheses. Only whole chapters that follow each other collapse. A range whose exclusions
     * cover all of it is left out entirely.
     *
     *   John 3 without 3:16-17           "John (3:1-15, 3:18-36)"
     *   Genesis 1:1-10 and 1:11-31       "Genesis (1:1-10, 1:11-31)"
     *   1 Samuel 16-24 and 26-31         "1 Samuel (16-24, 26-31)"
     */
    case Exhaustive;

    /**
     * One span per book from its first verse to its last, ignoring gaps and exclusions. It names a
     * verse only where the span starts or ends partway through a chapter.
     *
     *   Acts 1:5-8 and 1:10-13           "Acts 1:5-13"
     *   Acts 2-3 and 5:1-3               "Acts 2-5:3"
     *   1 Samuel 16-24 and 26-31         "1 Samuel 16-31"
     */
    case Bookends;
}
