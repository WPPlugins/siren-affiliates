<?php

namespace Siren\RuleTriggers\Core\Enums;

/**
 * The classes that raise each shared rule trigger's events, by trigger id,
 * as names. A trigger registers only on a build that ships one of them
 * ({@see \Siren\Core\Support\ShippedCode::has()}), so no edition offers a
 * trigger that can never fire there (Alex: "If the program triggers
 * it, it works").
 *
 * The names are strings and never imports, so this file loads where a
 * raiser was stripped. It lists no class of a Cloud-only module, since
 * shared code may not name one. A trigger whose only raiser is Cloud-only
 * has no entry and is registered by that module instead (`payout_setup`,
 * by lib/Notifications).
 *
 * `payout_setup` has no entry, since its only raiser ships in the notifications module.
 *
 * Contract: {@see of()} gives the raisers
 * tests/Build/RuleTriggerRaisersTest.php pins for each id, and an empty
 * list for an id it doesn't hold. That test checks every name against the
 * code: the class exists and its file builds one of the trigger's events.
 */
final class CoreRuleTriggerRaisers
{
    /** @var array<string, list<string>> */
    private const RAISERS = [
        CoreRuleTriggerIds::APPLIED => ['Siren\\Collaborators\\Service\\Listeners\\ValidateNewCollaborator'],
        CoreRuleTriggerIds::APPROVED => ['Siren\\Collaborators\\Core\\Services\\ApplicationDecisions'],
        CoreRuleTriggerIds::DECLINED => ['Siren\\Collaborators\\Core\\Services\\ApplicationDecisions'],
        CoreRuleTriggerIds::JOINED => ['Siren\\Collaborators\\Core\\Services\\CollaboratorJoins'],
        CoreRuleTriggerIds::REWARD_EARNED => ['Siren\\Obligations\\Core\\Services\\RewardEarnedAnnouncer'],
        CoreRuleTriggerIds::REWARD_APPROVED => ['Siren\\Conversions\\Core\\Services\\RewardApprovedAnnouncer'],
        CoreRuleTriggerIds::REWARD_REVERSED => ['Siren\\Obligations\\Core\\Listeners\\AnnounceRewardReversed'],
        CoreRuleTriggerIds::PAYOUT_SENT => ['Siren\\Fulfillments\\Core\\Services\\PayoutSentAnnouncer'],
        CoreRuleTriggerIds::REWARD_HELD => ['Siren\\Obligations\\Core\\Services\\RewardEarnedAnnouncer'],
        CoreRuleTriggerIds::PAYOUT_FAILED => ['Siren\\Fulfillments\\Core\\Services\\PayoutFailureAnnouncer'],
        CoreRuleTriggerIds::PAYOUT_WAITING => ['Siren\\Fulfillments\\Core\\Services\\PayoutWaitingRecorder'],
        CoreRuleTriggerIds::STORE_CONNECTION_BROKEN => ['Siren\\Reporting\\Service\\Services\\ConnectionHealthService'],
        SharedRuleTriggerIds::PURCHASE_RECORDED => ['Siren\\Conversions\\Engine\\Core\\Listeners\\RecordSale'],
        SharedRuleTriggerIds::PURCHASE_COMPLETED => [
            'Siren\\Transactions\\Core\\Services\\TransactionCompletionService',
            'Siren\\WordPress\\Extensions\\WooCommerce\\Services\\ApprovalTransformerService',
            'Siren\\WordPress\\Extensions\\NorthCommerce\\Transformers\\TransactionCompletedTransformer',
            'Siren\\WordPress\\Extensions\\LearnDash\\Services\\ApprovalTransformerService',
            'Siren\\WordPress\\Extensions\\EDD\\Transformers\\TransactionCompletedTransformer',
            'Siren\\WordPress\\Extensions\\LifterLMS\\Services\\ApprovalTransformerService',
        ],
        SharedRuleTriggerIds::FIRST_REWARD_EARNED => ['Siren\\Obligations\\Core\\Services\\RewardEarnedAnnouncer'],
        SharedRuleTriggerIds::MILESTONE_REACHED => ['Siren\\Obligations\\Core\\Services\\RewardEarnedAnnouncer'],
        SharedRuleTriggerIds::ENGAGEMENT => ['Siren\\Engagements\\Engine\\Core\\Listeners\\RegisterEngagementTriggerStrategies'],
    ];

    /**
     * @return list<string> Class names.
     */
    public static function of(string $triggerId): array
    {
        return self::RAISERS[$triggerId] ?? [];
    }
}
