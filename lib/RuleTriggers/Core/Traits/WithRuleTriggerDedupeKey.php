<?php

namespace Siren\RuleTriggers\Core\Traits;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;

/**
 * The dedupe key every core rule trigger shares, written once so the 13 can't
 * drift. It follows the formula in {@see \Siren\RuleTriggers\Core\Interfaces\RuleTrigger::getDedupeKey()}
 * exactly. None of the 13 overrides it.
 *
 * Four later triggers replace it with a key of their own, each for a reason
 * its docblock gives: the two purchase triggers leave the customer out,
 * first reward earned keys on the collaborator alone, and milestone reached
 * on the collaborator and the milestone.
 */
trait WithRuleTriggerDedupeKey
{
    /**
     * @param array<string, mixed> $args Left out of the key.
     * @throws \JsonException When the subject can't be encoded, so no key is made from nothing.
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string
    {
        $recordIds = $subject->recordIds;
        ksort($recordIds);

        return sha1(json_encode([
            $subject->triggerId,
            $event::class,
            $subject->collaboratorId,
            $subject->customerId,
            $subject->programIds,
            $subject->distributorIds,
            $subject->groupIds,
            $subject->propertyId,
            $subject->transactionId,
            $subject->opportunityId,
            $recordIds,
            $subject->happenedAt?->format(DATE_ATOM),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Drops the record types the event gave no ids for, so a subject names
     * only what the happening names.
     *
     * @param array<string, list<int|string>> $byType
     * @return array<string, list<int|string>>
     */
    protected function recordIdsOf(array $byType): array
    {
        return array_filter($byType, static fn(array $ids): bool => $ids !== []);
    }
}
