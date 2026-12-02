<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

/** One note of an outside note feed, as the port gives it (the typed value of the function example_notes.note_feed). */
final readonly class FeedNote
{
    public function __construct(
        public string $id,
        public \DateTimeImmutable $occurredAt,
        public string $title,
        public bool $forParents = false,
    ) {
    }

    /**
     * The message's data in the function's schema (the HTTPS form's `data`).
     *
     * @return array{title:string,for_parents:bool}
     */
    public function data(): array
    {
        return ['title' => $this->title, 'for_parents' => $this->forParents];
    }
}
