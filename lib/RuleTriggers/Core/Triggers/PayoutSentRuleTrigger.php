<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutSent;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::PAYOUT_SENT} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class PayoutSentRuleTrigger implements RuleTrigger, ProvidesCollaborator
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::PAYOUT_SENT;
    }

    public function getName(): string
    {
        return 'Payout sent';
    }

    public function getDescription(): string
    {
        return 'A payout is sent to a collaborator.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::PAYOUTS;
    }

    public function getTriggeringEvents(): array
    {
        return [PayoutSent::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof PayoutSent)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->getCollaboratorId(),
                recordIds: [RuleTriggerSubject::RECORD_PAYOUT => [$event->getPayoutId()]]
            ),
        ];
    }
}
