<?php

namespace Siren\Notes\Core\Support;

/**
 * The blueprint keys of the near-miss notes: the notes that say a match was
 * dropped, such as a program that lost in a group, a sale after the
 * attribution window, a visit through an inactive program or a conversion
 * with no reward.
 *
 * The engine writes these notes and keeps their words
 * ({@see \Siren\Notes\Engine\Service\Listeners\RegisterNearMissNoteBlueprints}).
 * Readers that only show them, such as the chart on a record screen, ask this
 * list so they do not depend on the engine. A test keeps the list equal to the
 * engine's own, so a new near-miss note cannot be left out.
 */
final class NearMissKeys
{
    /** The blueprint key the program group writes when one program beat another. */
    public const GROUP = 'program_group_conversion_triggered';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            // A sale that was recorded and earned nothing.
            'sale_earned_nothing_engagement_used',
            'sale_earned_nothing_engagement_ended',
            'sale_earned_nothing_left_out_by_rule',
            'sale_earned_nothing_not_awarded',
            // Engagements that ended because a conversion came after the attribution window.
            'engagements_expired_by_conversion',
            // A link or coupon matched, and a record it names was not active.
            'engagement_not_triggered_program_inactive',
            'engagement_not_triggered_collaborator_inactive',
            'engagement_not_triggered_opportunity_inactive',
            // A conversion that was awarded and got no reward.
            'reward_not_issued_program_inactive',
            'reward_not_issued_collaborator_inactive',
            'reward_not_issued_engagement_not_active',
            'reward_not_issued_reward_of_nothing',
            'reward_not_issued_another_engagement_chosen',
            // A program that lost to another in a program group.
            self::GROUP,
        ];
    }
}
