<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Rest\Service\Traits\ReadsCollaboratorInvitation;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Services\CollaboratorInvitationAcceptance;
use Siren\Collaborators\Service\Services\CollaboratorInvitationTokens;
use Siren\Collaborators\Service\Services\InvitedCollaborators;
use Siren\Collaborators\Service\Services\InvalidCollaboratorInvitation;
use Siren\Validations\Core\IsText;

/**
 * POST /collaborators/invitations/accept: the invited person accepts.
 *
 * Public. The token in the body is the only authority, and names the one
 * address whose record is created or completed. The person may give their
 * full name and a nickname. Accepting adds them to what the invitation
 * names and sets its status ({@see CollaboratorInvitationAcceptance}).
 *
 * The answer carries the platform's next step into the portal: the account
 * setup link while no account holds the person, or the sign-in page.
 */
class AcceptCollaboratorInvitation implements Controller, HasMiddleware, HasValidations
{
    use WithEndpointBase;
    use ReadsCollaboratorInvitation;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        protected Response $response,
        protected CollaboratorInvitationTokens $tokens,
        protected SignupFormTenantBinding $tenantBinding,
        protected InvitedCollaborators $invited,
        protected CollaboratorInvitationAcceptance $acceptance,
        protected CollaboratorAccountLinks $links,
        protected LoggerStrategy $logger,
        protected FeatureFlags $flags
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->read = new \WeakMap();
    }

    protected function getEndpointTail(): string
    {
        return '/invitations/accept';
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
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'fullName' => (new ValidationSet())->addValidation(fn() => (new IsText(Collaborator::FULL_NAME_LENGTH))->nullable()),
            'nickname' => (new ValidationSet())->addValidation(fn() => (new IsText(Collaborator::NICKNAME_LENGTH))->nullable()),
        ];
    }

    public function getResponse(Request $request): Response
    {
        try {
            $collaborator = $this->acceptance->accept(
                $this->invitationOf($request),
                $request->getParam('fullName'),
                $request->getParam('nickname')
            );
        } catch (InvalidCollaboratorInvitation $e) {
            return $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when accepting the invitation.', 500);
        }

        return $this->response->setStatus(200)->setJson([
            'collaboratorId' => $collaborator->getId(),
            'status' => $collaborator->getStatus(),
        ] + $this->nextStep($collaborator));
    }

    /**
     * Where the person goes next. A link the platform can't build leaves the
     * acceptance standing and sends them nowhere.
     *
     * @return array{setupUrl: string|null, signInUrl: string|null}
     */
    protected function nextStep(Collaborator $collaborator): array
    {
        try {
            return ['setupUrl' => $this->links->setupUrl($collaborator), 'signInUrl' => $this->links->signInUrl()];
        } catch (\Throwable $e) {
            $this->logger->error('[collaborator-invitation] The next step after accepting could not be linked: ' . $e->getMessage());

            return ['setupUrl' => null, 'signInUrl' => null];
        }
    }
}
