<?php

namespace Siren\Collaborators\Core\Factories;

class CollaboratorSubmissionConfigurationFactory
{
    /**
     * @param int[] $programIds The programs the sign-up asked to join.
     * @param bool $approveOnSignup Whether a collaborator who already exists joins those programs without review.
     * @param int|null $originPropertyId The Property of the connected site whose form took the sign-up, when Siren Cloud recorded it for one. Null for a sign-up taken where it was recorded.
     * @param int[] $distributorIds The distributors the sign-up joins with the programs. Only Siren Cloud's application forms name any.
     * @param int[] $groupIds The collaborator groups the sign-up joins with the programs. Only Siren Cloud's application forms name any.
     * @param string|null $confirmationPage The page on the merchant's own site the confirmation email links to. Only Siren Cloud's application forms name one. Null links to the platform's own confirmation screen.
     * @param int|null $applicationId The application the sign-up recorded, which its links name ({@see \Siren\Collaborators\Core\Services\SignupMembershipClaims::APPLICATION}). Only Siren Cloud's application forms name one.
     */
    public function __construct(
        public readonly array $programIds,
        public readonly bool $approveOnSignup,
        public readonly ?int $originPropertyId = null,
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        public readonly ?string $confirmationPage = null,
        public readonly ?int $applicationId = null
    )
    {

    }
}
