<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

/**
 * The port of the integration function example_notes.note_feed: an outside system's notes, vendor-neutral. An
 * in-process adapter implements it; an outside middleware pushes the same notes over HTTPS instead
 * ({@see NoteFeedInbox}).
 */
interface NoteFeed
{
    /** The function's id. */
    public const FUNCTION = 'example_notes.note_feed';

    /** The contract version: a change an adapter or a sender could break on is a new major. */
    public const VERSION = '1.0';

    /** The optional capability of a feed that marks notes meant for the parents. */
    public const FOR_PARENTS = 'for_parents';

    /** @return list<FeedNote> the notes the outside system has now */
    public function notes(): array;
}
