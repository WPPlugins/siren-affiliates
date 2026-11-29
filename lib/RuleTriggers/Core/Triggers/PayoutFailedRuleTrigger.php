<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutFailed;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::PAYOUT_FAILED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class PayoutFailedRuleTrigger implements RuleTrigger, ProvidesCollaborator
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::PAYOUT_FAILED;
    }

    public function getName(): string
    {
        return 'Payout failed';
    }

    public function getDescription(): string
    {
        return 'An automatic payout to a collaborator fails and is not sent. It waits until an admin fixes the cause and retries it.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::PAYOUTS;
    }

    public function getTriggeringEvents(): array
    {
        return [PayoutFailed::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof PayoutFailed)) {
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
