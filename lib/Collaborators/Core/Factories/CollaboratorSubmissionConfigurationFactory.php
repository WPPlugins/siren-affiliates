<?php

namespace Siren\Collaborators\Core\Factories;

class CollaboratorSubmissionConfigurationFactory
{
    /**
     * @param int[] $programIds The programs the sign-up asked to join.
     * @param bool $approveOnSignup Whether a collaborator who already exists joins those programs without review.
     * @param int|null $originPropertyId The Property of the connected site whose form took the sign-up, when Siren Cloud recorded it for one. Null for a sign-up taken where it was recorded.
     */
    public function __construct(
        public readonly array $programIds,
        public readonly bool $approveOnSignup,
        public readonly ?int $originPropertyId = null
    )
    {

    }
}
