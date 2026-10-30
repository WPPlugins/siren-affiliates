<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * The email that asks someone who signed up through Siren's own form to
 * confirm: "Validate New Account" for a new applicant, "Validate Updates To
 * Your Account" for a collaborator joining more programs.
 *
 * Its data is the collaborator's id and the link's claims from the
 * submission (the action, the programs, the status to give a new applicant,
 * the org), without their times. The link is signed when the email is sent,
 * so it works for a day from then.
 *
 * @see \Siren\Collaborators\Service\Listeners\CompleteCollaboratorSubmission Queues it.
 */
class CollaboratorConfirmationEmail extends SignupEmailComposer
{
    public const KIND = 'collaborator_confirmation';

    /** The claims a link carries that the job signs fresh each try. */
    public const TIMED_CLAIMS = ['exp', 'nbf', 'iat'];

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        $collaborator = $this->collaborator($data);
        $claims = is_array($data['claims'] ?? null) ? $data['claims'] : [];
        $builder = $this->linkBuilder($data);

        foreach ($claims as $claim => $value) {
            if (!in_array($claim, self::TIMED_CLAIMS, true)) {
                $builder->set((string) $claim, $value);
            }
        }

        $payload = $builder->setSubject((string) $collaborator->getId())->build();
        $jwt = $this->jwt->encodeJwt($payload);
        $variables = ['payload' => $payload, 'jwt' => $jwt, 'collaborator' => $collaborator];

        if (($payload['action'] ?? null) === 'add-collaborator-to-programs') {
            return $this->render(
                SignupEmailTemplates::VALIDATE_EXISTING,
                'Action Required: Validate Updates To Your Account',
                $collaborator,
                $variables
            );
        }

        return $this->render(
            SignupEmailTemplates::VALIDATE_NEW,
            'Action Required: Validate New Account',
            $collaborator,
            $variables
        );
    }
}
