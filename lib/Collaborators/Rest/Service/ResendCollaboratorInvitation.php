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
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Services\CollaboratorInvitationAllowance;
use Siren\Collaborators\Service\Services\CollaboratorInvitations;
use Siren\Collaborators\Service\Services\InvitedCollaborators;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;

/**
 * POST /collaborators/{id}/invitation/resend: sends an invited person their
 * invitation again, with a fresh link that works for 7 days.
 *
 * It names what the record holds now: its programs, distributors and
 * groups. It counts toward the organization's daily allowance like any
 * invitation, so on a free trial it is one of the day's 25
 * ({@see CollaboratorInvitationAllowance}), and a resend past the limit is
 * refused with the same answer the invite form gets.
 *
 * Only someone still invited can be sent one. Whoever may send invitations
 * may resend them. While the merchant's email is unconfirmed the route is
 * refused, as sending is
 * ({@see \Siren\Organizations\Service\Middleware\OutreachGateMiddleware}).
 */
class ResendCollaboratorInvitation implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        protected Response $response,
        CurrentContextResolverStrategy $contextResolver,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected LoggerStrategy $logger,
        protected CollaboratorInvitationSender $sender,
        protected CollaboratorInvitationAllowance $allowance,
        protected CollaboratorInvitations $invitations,
        protected InvitedCollaborators $invited,
        protected CollaboratorJoins $joins,
        protected FeatureFlags $flags
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolver;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}/invitation/resend';
    }

    public function getMethod(): string
    {
        return Method::Post;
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
        if (!$this->sender->isAvailable()) {
            return $this->response->setError('Invitations are not available on this site.', 409);
        }

        try {
            $invited = $this->invited->findInvited((int) $request->getParam('id'));

            if ($invited === null) {
                return $this->response->setError('Only someone who is still invited can be sent their invitation again.', 409);
            }

            $allowance = $this->allowance->check();

            if ($allowance->remaining < 1) {
                return $this->response->setStatus(429)->setJson([
                    'error' => [
                        'message' => $allowance->refusal(),
                        'code' => 'invitation_limit',
                        'context' => $allowance->context(),
                    ],
                    'remaining' => 0,
                ]);
            }

            $memberships = $this->joins->snapshot($invited->getId());
            $this->invitations->resend(
                $invited,
                $memberships === null ? [] : $memberships->programIds,
                $memberships === null ? [] : $memberships->distributorIds,
                $memberships === null ? [] : $memberships->groupIds
            );
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when sending the invitation again.', 500);
        }

        return $this->response->setStatus(202)->setJson([
            'queued' => 1,
            'remaining' => max(0, $allowance->remaining - 1),
        ]);
    }
}
