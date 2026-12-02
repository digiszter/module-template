<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Job\JobHandler;
use SchoolOs\ModuleApi\Settings\Settings;

/** The data lifecycle job: deletes the notes older than `retention_days` (it runs while the module is switched off too). */
final class NotesRetention implements JobHandler
{
    public function __construct(private readonly Notes $notes, private readonly Settings $settings)
    {
    }

    public function run(\DateTimeImmutable $now): ?string
    {
        $deleted = $this->notes->deleteOlderThan($now->modify('-'.$this->settings->integer('retention_days').' days'));
        return $deleted > 0 ? $deleted.' jegyzet törölve' : null;
    }
}
