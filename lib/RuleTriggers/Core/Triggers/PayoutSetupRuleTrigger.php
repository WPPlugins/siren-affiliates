<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutSetupNeeded;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::PAYOUT_SETUP} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class PayoutSetupRuleTrigger implements RuleTrigger, ProvidesCollaborator
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::PAYOUT_SETUP;
    }

    public function getName(): string
    {
        return 'Payout setup needed';
    }

    public function getDescription(): string
    {
        return 'A collaborator can earn in a currency you pay out automatically, and has not set up the Stripe or PayPal account it pays to. It happens once per collaborator and payout method.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::PAYOUTS;
    }

    public function getTriggeringEvents(): array
    {
        return [PayoutSetupNeeded::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof PayoutSetupNeeded)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->getCollaboratorId(),
                recordIds: $this->recordIdsOf([RuleTriggerSubject::RECORD_PAYOUT_METHOD => $event->getMethodIds()])
            ),
        ];
    }
}
