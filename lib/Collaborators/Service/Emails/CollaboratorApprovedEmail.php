<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * Tells an applicant they were approved, whichever path approved them.
 *
 * It names the programs, distributors and groups they are in, and links the
 * account setup screen when the platform offers one for them, or the
 * sign-in page. The setup link is signed when the email is sent.
 *
 * Its data is the collaborator's id and the tenant claims of the org.
 *
 * @see \Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails Queues it.
 */
class CollaboratorApprovedEmail extends ApplicationDecisionEmail
{
    public const KIND = 'collaborator_approved';

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        $this->sameOrgClaims($data);
        $collaborator = $this->collaborator($data);

        return $this->renderDecision(
            SignupEmailTemplates::APPROVED,
            'Your Application Was Approved',
            $collaborator,
            fn(): array => ['collaborator' => $collaborator]
                + $this->heldMemberships($collaborator)
                + ['setupUrl' => $this->links->setupUrl($collaborator), 'signInUrl' => $this->links->signInUrl()],
            // The programs the approval gave and the application it decided,
            // kept with the job at queue time, so a membership or a decision
            // that changes since changes nothing.
            (is_array($data['programIds'] ?? null) ? ['programIds' => array_values(array_map('intval', $data['programIds']))] : [])
                + (is_numeric($data['applicationId'] ?? null) ? ['applicationId' => (int) $data['applicationId']] : [])
        );
    }
}
