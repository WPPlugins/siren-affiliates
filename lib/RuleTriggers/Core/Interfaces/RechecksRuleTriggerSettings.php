<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;

/**
 * A trigger or argument extension that can test its settings against a
 * subject it gave earlier, without the event.
 *
 * A consumer that acts later, such as a delayed email, keeps the subject's
 * ids and not the event. When the rule's settings change before it acts, it
 * asks {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects::recheck()},
 * which hands each declarer only the settings it defines that changed.
 * Settings that didn't change matched when the subject was made, and a
 * happening's facts don't change, so they are never asked again.
 *
 * A declarer that doesn't implement this can't be rechecked, so a change to
 * any setting it defines stops the consumer from acting.
 */
interface RechecksRuleTriggerSettings
{
    /**
     * Whether the subject matches every one of the changed settings.
     *
     * The subject may be rebuilt from what a consumer stored, such as a
     * delayed email's moment, so it carries ids but no happening id, cause
     * or time. Its `args` are the rule's settings now, all of them, so a
     * changed setting that reads another (`minimumAmount` sums in
     * `currency`) can. Read anything else through {@see RuleTriggerFacts}.
     *
     * @param array<string, mixed> $changed The settings this declarer defines whose value changed, by key, each non-null.
     * @return bool|null True when it matches them all, false when one doesn't match, null when one can't be tested from a stored subject.
     * @throws DatastoreErrorException When a fact can't be read, so the caller tries again later.
     */
    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool;
}
