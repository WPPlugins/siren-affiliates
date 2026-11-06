<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Rest\Service\Traits\ReadsCollaboratorInvitation;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Services\CollaboratorInvitationTokens;
use Siren\Collaborators\Service\Services\InvitedCollaborators;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * POST /collaborators/invitations/read: what an invitation link offers, for
 * the page where the person accepts.
 *
 * Public. The token in the body is the only authority. The answer names
 * the invited address, the programs the person joins, and the name and
 * nickname the merchant already gave them, so the form can start filled
 * in. It never names anyone else.
 */
class ReadCollaboratorInvitation implements Controller, HasMiddleware
{
    use WithEndpointBase;
    use ReadsCollaboratorInvitation;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        protected Response $response,
        protected CollaboratorInvitationTokens $tokens,
        protected SignupFormTenantBinding $tenantBinding,
        protected InvitedCollaborators $invited,
        protected ProgramDatastore $programs,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy $logger,
        protected FeatureFlags $flags
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->read = new \WeakMap();
    }

    protected function getEndpointTail(): string
    {
        return '/invitations/read';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->readInvitation(),
            // Off in production until the onboarding work ships.
            new RequiresFeatureFlag($this->flags, FeatureFlag::ONBOARDING_WIZARD),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $invitation = $this->invitationOf($request);

        try {
            $existing = $this->existing($invitation->email);
            $programs = $invitation->programIds === [] ? [] : $this->programs->findMultiple($invitation->programIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when reading the invitation.', 500);
        }

        return $this->response->setStatus(200)->setJson([
            'email' => $invitation->email,
            'fullName' => $existing === null ? '' : trim((string) $existing->getFullName()),
            'nickname' => $existing === null ? '' : trim((string) $existing->getNickname()),
            'programs' => array_values(array_filter(array_map(
                static fn($program): string => $program instanceof Program ? trim((string) $program->getName()) : '',
                $programs
            ))),
        ]);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function existing(string $email): ?Collaborator
    {
        try {
            return $this->collaborators->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }
}
