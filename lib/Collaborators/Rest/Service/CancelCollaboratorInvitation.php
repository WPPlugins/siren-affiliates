<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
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
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Services\InvitedCollaborators;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;

/**
 * DELETE /collaborators/{id}/invitation: cancels an invitation.
 *
 * The invited person comes off the collaborator list, with the programs,
 * distributors and groups the invitation put them in. The link in their
 * email stops working, and an invitation still waiting to go is never
 * sent. Someone who already accepted is a collaborator, and this leaves
 * them alone.
 *
 * Whoever may send invitations may cancel them.
 */
class CancelCollaboratorInvitation implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        protected Response $response,
        CurrentContextResolverStrategy $contextResolver,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected LoggerStrategy $logger,
        protected InvitedCollaborators $invited,
        protected FeatureFlags $flags
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolver;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}/invitation';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Collaborator::class),
            // Off in production until the onboarding work ships, as sending is.
            new RequiresFeatureFlag($this->flags, FeatureFlag::ONBOARDING_WIZARD),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }

    public function getResponse(Request $request): Response
    {
        try {
            if (!$this->invited->cancel((int) $request->getParam('id'))) {
                return $this->response->setError('Only an invitation that has not been accepted can be cancelled.', 409);
            }
        } catch (CollaboratorDeletionRefusedException $e) {
            return $this->response->setError($e->getMessage(), 422);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when cancelling the invitation.', 500);
        }

        return $this->response->setStatus(204);
    }
}
