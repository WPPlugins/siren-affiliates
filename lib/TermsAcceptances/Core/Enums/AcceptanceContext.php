<?php

namespace Siren\TermsAcceptances\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * The moment a person accepted Siren Cloud's legal pages.
 *
 * Sign-up, a team invite and a plan purchase accept both the Terms of Service
 * and the Privacy Policy. A collaborator invite accepts the Privacy Policy
 * only, because the agreement about a merchant's program is the merchant's,
 * not ours.
 */
class AcceptanceContext
{
    use Enum;

    /** A person created a new organization through self-serve sign-up. */
    public const Signup = 'signup';

    /** A person accepted an invite to join an organization's team. */
    public const TeamInvite = 'team_invite';

    /** A person accepted an invite to be an organization's collaborator. */
    public const CollaboratorInvite = 'collaborator_invite';

    /** A person bought a plan for an organization. */
    public const PlanPurchase = 'plan_purchase';

    /**
     * Whether a person accepting in this context accepts the Terms of Service
     * as well as the Privacy Policy.
     */
    public static function includesTerms(string $context): bool
    {
        return $context !== self::CollaboratorInvite;
    }
}
