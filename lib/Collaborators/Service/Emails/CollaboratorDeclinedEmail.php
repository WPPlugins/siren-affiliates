<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * Tells an applicant their application was declined. It is short and gives
 * no reason, since Siren stores none.
 *
 * It names the programs, distributors and groups they applied to, which
 * their record still holds. Its data is the collaborator's id and the
 * tenant claims of the org.
 *
 * @see \Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails Queues it.
 */
class CollaboratorDeclinedEmail extends ApplicationDecisionEmail
{
    public const KIND = 'collaborator_declined';

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        $this->sameOrgClaims($data);
        $collaborator = $this->collaborator($data);

        return $this->renderDecision(
            SignupEmailTemplates::DECLINED,
            'An Update On Your Application',
            $collaborator,
            fn(): array => ['collaborator' => $collaborator] + $this->heldMemberships($collaborator)
        );
    }
}
