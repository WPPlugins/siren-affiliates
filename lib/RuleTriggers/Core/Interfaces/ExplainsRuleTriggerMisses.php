<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Models\RuleTriggerMiss;

/**
 * A setting extension that can say why a happening didn't fit its settings,
 * such as which answer test an application failed and what the answer was.
 *
 * {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects::whyNot()}
 * asks it. A consumer asks only after the settings matched nothing, and
 * uses the answer for its own log in its own words.
 */
interface ExplainsRuleTriggerMisses
{
    /**
     * Why the happening doesn't fit the extension's settings, or null when
     * it fits them or the extension has nothing to say.
     *
     * @param array<string, mixed> $args The rule's stored settings.
     * @throws DatastoreErrorException When a record the answer needs can't be read.
     */
    public function whyNot(Event $event, array $args): ?RuleTriggerMiss;
}
