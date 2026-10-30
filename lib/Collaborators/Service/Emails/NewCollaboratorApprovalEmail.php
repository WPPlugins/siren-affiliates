<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * "Action Required: New Collaborator", which asks a program manager to
 * approve someone who confirmed their application.
 *
 * Its data is the collaborator's id, the ids of the programs they applied
 * to, and the tenant claims of the org they applied to. The approval link is
 * signed when the email is sent and names the manager it goes to.
 *
 * A signup from a Siren Cloud application form also names distributors and
 * collaborator groups, as `distributorIds` and `groupIds`. The link carries
 * them, and the email lists them by name.
 *
 * On Siren Cloud it is the merchant's applied email to admins. A subject and
 * words the merchant saved take the place of Siren's subject and opening
 * ({@see ApplicationEmailCopy::text()}). Everything below them stays
 * Siren's: the line that a reply reaches the applicant, what they applied
 * to, and the approval link, which no merchant's words ever carry.
 *
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator Queues it.
 */
class NewCollaboratorApprovalEmail extends SignupEmailComposer
{
    public const KIND = 'collaborator_approval';

    public function __construct(
        CollaboratorDatastore $collaborators,
        JwtService $jwt,
        CanRender $canRender,
        SignupEmailTemplates $templates,
        SignupEmailEnvelope $envelope,
        SignupFormTenantBinding $tenantBinding,
        protected ProgramDatastore $programs,
        protected EventStrategy $events,
        protected ApplicationEmailCopy $copy
    ) {
        parent::__construct($collaborators, $jwt, $canRender, $templates, $envelope, $tenantBinding);
    }

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        $collaborator = $this->collaborator($data);

        /** @var Program[] $programs */
        $programs = $this->programs->findMultiple(Arr::cast((array) ($data['programIds'] ?? []), 'integer'));

        $memberships = $this->memberships($this->events, $data);

        $token = $this->jwt->encodeJwt(
            SignupMembershipClaims::onLink(
                $this->linkBuilder($data)
                    ->setSubject((string) $collaborator->getId())
                    ->set('action', 'approve-new-collaborator')
                    ->set('programs', Arr::pluck($programs, 'id')),
                ['distributorIds' => $memberships['distributorIds'], 'groupIds' => $memberships['groupIds']]
            )
                ->setIssuer($recipient)
                ->build()
        );

        $variables = [
            'token' => $token,
            'collaborator' => $collaborator,
            'programs' => $programs,
            'distributors' => $memberships['distributors'],
            'groups' => $memberships['groups'],
        ];
        $text = $this->copy->text(SignupEmailTemplates::APPROVE_NEW, $collaborator);

        if ($text === null) {
            return $this->render(SignupEmailTemplates::APPROVE_NEW, 'Action Required: New Collaborator', $collaborator, $variables);
        }

        $email = $this->render(SignupEmailTemplates::APPROVE_NEW, 'Action Required: New Collaborator', $collaborator, ['message' => $text->messageHtml] + $variables);

        return new ComposedEmail($text->subject, $email->body, $email->headers);
    }
}
