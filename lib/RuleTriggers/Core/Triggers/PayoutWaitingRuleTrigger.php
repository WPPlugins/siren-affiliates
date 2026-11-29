<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutStillWaitingOnCollaborator;
use Siren\Fulfillments\Core\Events\PayoutWaitingOnCollaborator;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::PAYOUT_WAITING} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class PayoutWaitingRuleTrigger implements RuleTrigger, ProvidesCollaborator
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    /** Whether the description promises the weekly reminder, which only Siren Cloud raises. */
    private bool $reminds = false;

    /**
     * The trigger as Siren Cloud registers it, with the weekly reminder
     * ({@see \Siren\Fulfillments\Core\Events\PayoutStillWaitingOnCollaborator}),
     * which only Siren Cloud raises.
     *
     * Contract: a trigger built with `new` says only that the payout waits,
     * "An automatic payout can't be sent because the collaborator has not
     * set up Stripe or PayPal, so it waits for them.". One built here keeps
     * the sentence about the week after, "If it still waits a week later, it
     * counts once more.". Both listen to the same two events, and both give
     * the same subjects and keys.
     *
     * It is a named constructor and no constructor parameter, because the
     * container builds triggers and can't supply a scalar.
     */
    public static function thatReminds(): self
    {
        $trigger = new self();
        $trigger->reminds = true;

        return $trigger;
    }

    public static function getId(): string
    {
        return CoreRuleTriggerIds::PAYOUT_WAITING;
    }

    public function getName(): string
    {
        return 'Payout waiting on setup';
    }

    public function getDescription(): string
    {
        $waits = 'An automatic payout can\'t be sent because the collaborator has not set up Stripe or PayPal, so it waits for them.';

        return $this->reminds ? $waits . ' If it still waits a week later, it counts once more.' : $waits;
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::PAYOUTS;
    }

    public function getTriggeringEvents(): array
    {
        return [PayoutWaitingOnCollaborator::class, PayoutStillWaitingOnCollaborator::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof PayoutWaitingOnCollaborator || $event instanceof PayoutStillWaitingOnCollaborator)) {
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
