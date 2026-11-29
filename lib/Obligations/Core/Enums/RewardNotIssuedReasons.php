<?php

namespace Siren\Obligations\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Why a conversion that was awarded got no reward.
 *
 * Each is a near miss: a collaborator's engagement matched a program and
 * earned a conversion, and the reward was then left out.
 *
 * @see \Siren\Obligations\Core\Events\RewardNotIssued
 */
class RewardNotIssuedReasons
{
    use Enum;

    /** The program is not active, such as paused or still a draft. */
    public const ProgramInactive = 'program_inactive';

    /** The collaborator earns nothing now, such as inactive, rejected or in the trash. */
    public const CollaboratorInactive = 'collaborator_inactive';

    /** The engagement behind the conversion is no longer active. */
    public const EngagementNotActive = 'engagement_not_active';

    /** The reward came to nothing, such as a share of a free first payment. */
    public const RewardOfNothing = 'reward_of_nothing';

    /** The program pays one engagement for a sale, and another engagement was chosen. */
    public const AnotherEngagementChosen = 'another_engagement_chosen';
}
