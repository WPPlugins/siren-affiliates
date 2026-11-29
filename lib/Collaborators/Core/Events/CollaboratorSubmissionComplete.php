<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorSubmissionComplete implements Event
{
    /** The source of a signup through Siren's own form or a Siren Cloud application form. */
    public const SIREN_FORM = 'siren_rest_api';

    /** The source of a signup that accepts an invitation, which no form sent. */
    public const INVITATION = 'collaborator_invitation';

    /**
     * @param bool $created Whether the signup created the collaborator. False for someone who already existed.
     * @param list<int> $joinedProgramIds The programs the signup added them to that they were not in before, when it added them at once.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly CollaboratorSubmissionConfigurationFactory $submissionBuilder,
        public readonly string $source,
        public readonly bool $created = true,
        public readonly array $joinedProgramIds = []
    ) {
    }

    /**
     * Whether the signup's programs, distributors and groups are added as
     * it is recorded.
     *
     * They are, for a new applicant, who waits unconfirmed or pending until
     * approved, and for a signup through another form, which has no
     * confirmation step. A collaborator who already exists and signs up
     * through Siren's own form confirms the request first, and then a
     * manager approves it unless the form approves existing collaborators,
     * so their additions wait for that approval.
     */
    public function joinsAtSignup(): bool
    {
        return $this->created || $this->source !== self::SIREN_FORM;
    }

    public static function getId(): string
    {
        return 'collaborator_submission_complete';
    }
}
