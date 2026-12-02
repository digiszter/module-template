<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Data\Database;
use SchoolOs\ModuleApi\Integration\InboundHandler;
use SchoolOs\ModuleApi\Integration\InboundMessage;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\InvalidInput;

/**
 * The one place the notes of example_notes.note_feed are taken, whichever form they came in (the HTTPS push or the
 * in-process adapter through {@see NoteFeedPull}): validated, kept with only what the module needs (the title, whether
 * it is for the parents, when it happened), committed with its external key, and a key seen before is a duplicate.
 */
final class NoteFeedInbox implements InboundHandler
{
    public function __construct(private readonly Database $db)
    {
    }

    public function receive(InboundMessage $message): Outcome
    {
        $title = $message->data['title'] ?? null;
        if (!is_string($title) || trim($title) === '' || mb_strlen($title) > 120) {
            throw new InvalidInput('A jegyzet címe 1–120 karakter.');
        }
        $forParents = $message->data['for_parents'] ?? false;
        if (!is_bool($forParents)) {
            throw new InvalidInput('A for_parents igaz vagy hamis.');
        }
        $table = $this->db->table('example_notes');
        $key = $message->id->key();
        // the unique key is the last word: the same note sent twice at once fails the second insert (the host makes
        // it transient), and its resend is a duplicate here
        return $this->db->transaction(function () use ($table, $key, $title, $forParents, $message): Outcome {
            if ($this->db->fetchOne("SELECT id FROM $table WHERE external_key = ?", [$key]) !== null) {
                return Outcome::duplicate($message->id);
            }
            $this->db->execute("INSERT INTO $table (title, for_parents, external_key, created_at) VALUES (?, ?, ?, ?)",
                [trim($title), $forParents ? 1 : 0, $key, $message->occurredAt->format('Y-m-d H:i:s')]);
            return Outcome::accepted($message->id);
        });
    }
}
