<?php

namespace Siren\Collaborators\Core\Models;

use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;

/**
 * What recording one sign-up did.
 */
final class CollaboratorSubmissionResult
{
    /**
     * @param Collaborator $collaborator The collaborator the sign-up names, new or existing.
     * @param bool $created Whether the sign-up created the collaborator.
     * @param string $statusOnSignup The status the form gives a new collaborator, once they confirm where the form asks them to.
     * @param CollaboratorSubmissionConfigurationFactory $submission The programs the sign-up asked for, and whether an existing collaborator joins them without review, as recorded.
     * @param int[] $enrolledProgramIds The programs the collaborator joined.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly bool $created,
        public readonly string $statusOnSignup,
        public readonly CollaboratorSubmissionConfigurationFactory $submission,
        public readonly array $enrolledProgramIds
    ) {
    }
}
