<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * "Action Required: Collaborator Requested Access To New Programs", which
 * asks a program manager to approve a collaborator joining more programs.
 *
 * Its data is the collaborator's id, the ids of the programs they asked to
 * join, and the tenant claims of the org. The approval link is signed when
 * the email is sent and names the manager it goes to. A signup from a Siren
 * Cloud application form also names distributors and collaborator groups,
 * as `distributorIds` and `groupIds`. The link carries them and the email
 * lists them.
 *
 * @see \Siren\Programs\Service\Listeners\SubmitCollaboratorProgramChangeRequest Queues it.
 */
class ProgramChangeApprovalEmail extends SignupEmailComposer
{
    public const KIND = 'collaborator_program_change_approval';

    public function __construct(
        CollaboratorDatastore $collaborators,
        JwtService $jwt,
        CanRender $canRender,
        SignupEmailTemplates $templates,
        SignupEmailEnvelope $envelope,
        SignupFormTenantBinding $tenantBinding,
        protected ProgramDatastore $programs,
        protected EventStrategy $events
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
                    ->set('action', 'approve-collaborator-programs')
                    ->set('programs', Arr::pluck($programs, 'id'))
                    ->set('request', (string) ($data['request'] ?? '')),
                ['distributorIds' => $memberships['distributorIds'], 'groupIds' => $memberships['groupIds']]
            )
                ->setIssuer($recipient)
                ->build()
        );

        return $this->render(
            SignupEmailTemplates::APPROVE_CHANGES,
            'Action Required: Collaborator Requested Access To New Programs',
            $collaborator,
            [
                'token' => $token,
                'collaborator' => $collaborator,
                'newPrograms' => $programs,
                'distributors' => $memberships['distributors'],
                'groups' => $memberships['groups'],
            ]
        );
    }
}
