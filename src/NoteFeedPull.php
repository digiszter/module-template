<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Integration\Adapters;
use SchoolOs\ModuleApi\Integration\AdapterUnavailable;
use SchoolOs\ModuleApi\Integration\ExternalId;
use SchoolOs\ModuleApi\Integration\InboundMessage;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Job\JobHandler;

/**
 * The scheduled pull of example_notes.note_feed's default instance through its in-process adapter, into the same
 * handler as the HTTPS push. Without a usable adapter (none bound, switched off, incompatible, held) only this job
 * does nothing: the rest of the module works on.
 */
final class NoteFeedPull implements JobHandler
{
    public function __construct(private readonly Adapters $adapters, private readonly NoteFeedInbox $inbox)
    {
    }

    public function run(\DateTimeImmutable $now): ?string
    {
        try {
            $feed = $this->adapters->adapter(NoteFeed::FUNCTION, NoteFeed::class);
            $notes = $feed->notes();
        } catch (AdapterUnavailable $e) {
            // an unbound or switched-off feed is no fault; the others the job log names
            return in_array($e->reason, [AdapterUnavailable::UNBOUND, AdapterUnavailable::DISABLED], true) ? null : 'Jegyzetforrás nem elérhető: '.$e->reason;
        } catch (OutboundFailure $e) {
            return 'Jegyzetforrás nem válaszolt: '.$e->outcome->kind;
        }
        $counts = [];
        foreach ($notes as $note) {
            $outcome = $this->inbox->receive(new InboundMessage(new ExternalId(Adapters::DEFAULT, $note->id), $note->occurredAt, $note->data()));
            $counts[$outcome->kind] = ($counts[$outcome->kind] ?? 0) + 1;
        }
        return isset($counts['accepted']) ? $counts['accepted'].' új jegyzet a külső forrásból' : null;
    }
}
