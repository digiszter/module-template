<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use Psr\Clock\ClockInterface;

/**
 * An in-process adapter of example_notes.note_feed on synthetic data (provider example_notes.sample_feed): two fixed
 * notes of today, the same ids every time, so a second pull is all duplicates.
 */
final class SampleNoteFeed implements NoteFeed
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function notes(): array
    {
        $today = $this->clock->now()->setTime(7, 30);
        return [
            new FeedNote('sample-1', $today, 'Mintajegyzet a külső forrásból'),
            new FeedNote('sample-2', $today, 'Mintajegyzet a szülőknek', true),
        ];
    }
}
