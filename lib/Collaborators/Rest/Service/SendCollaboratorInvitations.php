<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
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
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Services\CollaboratorInvitationAllowance;
use Siren\Collaborators\Service\Services\CollaboratorInvitations;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;

/**
 * POST /collaborators/invitations: invites people by email.
 *
 * The merchant names only addresses, plus the programs, distributors and
 * groups each person joins and the status they get when they accept:
 * active by default, or pending for review. Each person gets an invitation
 * email with a link to a page where they fill in their own name.
 *
 * Every address is checked for form before anything is queued, since hard
 * bounces count toward a pause on the organization's mail. The same address
 * twice is invited once, and someone who already has a live invitation gets
 * no second one. The answer names them. The merchant may write their own
 * words for the email, as plain text of
 * {@see CollaboratorInvitation::MAX_MESSAGE_LENGTH} characters at most. One
 * request names at most {@see CollaboratorInvitationAllowance::LIMIT}
 * people, and a bigger one is refused whole with a pointer to importing a
 * list. There is no daily limit, so an organization sends as many requests
 * as it likes.
 *
 * While the merchant's email is unconfirmed this route is refused
 * ({@see \Siren\Organizations\Service\Middleware\OutreachGateMiddleware}), so
 * the app asks for the code before anything is queued.
 */
class SendCollaboratorInvitations implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    /** The most addresses one request may name. */
    public const MAX_ADDRESSES = CollaboratorInvitationAllowance::LIMIT;

    /**
     * The most addresses a request may carry before it is read, a guard on
     * its size. Past {@see MAX_ADDRESSES} the answer explains the limit.
     */
    protected const MAX_LISTED = 1000;

    /** Why a request with too many people is refused. */
    public const TOO_MANY = 'You can invite up to %d people at a time. For more people at once, import a list.';

    /** The lists a request may name only on a plan with the capability. */
    protected const PLAN_GATED_LISTS = [
        'distributorIds' => Capabilities::Distributors,
        'groupIds' => Capabilities::CollaboratorGroups,
    ];

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        protected Response $response,
        CurrentContextResolverStrategy $contextResolver,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected LoggerStrategy $logger,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected ReferencedRecordsMiddlewareFactory $references,
        protected ProgramDatastore $programs,
        protected PlanGate $plan,
        protected CollaboratorInvitationSender $sender,
        protected CollaboratorInvitationAllowance $allowance,
        protected CollaboratorInvitations $invitations,
        protected FeatureFlags $flags
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolver;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    protected function getEndpointTail(): string
    {
        return '/invitations';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Collaborator::class),
            // Off in production until the onboarding work ships.
            new RequiresFeatureFlag($this->flags, FeatureFlag::ONBOARDING_WIZARD),
            // A list the plan leaves out is refused before it is checked.
            new CallbackMiddleware(function (Request $request): void {
                foreach (self::PLAN_GATED_LISTS as $param => $capability) {
                    if ((array) ($request->getParam($param) ?? []) !== []) {
                        $this->plan->middlewareFor($capability)->process($request);
                    }
                }
            }),
            new ValidationMiddleware($this),
            // Every program this request names must exist in the caller's scope.
            $this->references->forSubject('collaborator-invitation', [
                'programIds' => $this->programs,
            ]),
        ];
    }

    public function getValidations(): array
    {
        return [
            'emails' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsListOf(
                static fn($member): array => is_string($member) && IsEmailAddress::check(trim($member))
                    ? []
                    : [['field' => '', 'message' => 'is not a valid email address']],
                self::MAX_LISTED,
                1
            )),
            'programIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'distributorIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'groupIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'statusOnAccept' => (new ValidationSet())->addValidation(fn() => (new IsOneOf(CollaboratorInvitation::statuses()))),
            'message' => (new ValidationSet())->addValidation(fn() => (new IsText(CollaboratorInvitation::MAX_MESSAGE_LENGTH))->nullable()),
        ];
    }

    public function getResponse(Request $request): Response
    {
        if (!$this->sender->isAvailable()) {
            return $this->response->setError('Invitations are not available on this site.', 409);
        }

        $invitations = $this->invitationsFrom($request);
        $limit = $this->allowance->remaining();

        if (count($invitations) > $limit) {
            return $this->response->setStatus(422)->setJson([
                'error' => [
                    'message' => sprintf(self::TOO_MANY, $limit),
                    'code' => 'too_many_addresses',
                ],
                'limit' => $limit,
            ]);
        }

        try {
            $alreadyInvited = $this->invitations->alreadyInvited(array_map(
                static fn(CollaboratorInvitation $invitation): string => $invitation->email,
                $invitations
            ));
            $invitations = array_values(array_filter(
                $invitations,
                static fn(CollaboratorInvitation $invitation): bool => !in_array($invitation->email, $alreadyInvited, true)
            ));
            $result = $this->invitations->queue($invitations);
        } catch (DatastoreErrorException|TaskDispatchFailedException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when sending the invitations.', 500);
        }

        return $this->response->setStatus(202)->setJson([
            'queued' => $result,
            'alreadyInvited' => $alreadyInvited,
        ]);
    }

    /**
     * One invitation per address, the same address once.
     *
     * @return list<CollaboratorInvitation>
     */
    protected function invitationsFrom(Request $request): array
    {
        $status = (string) ($request->getParam('statusOnAccept') ?? CollaboratorInvitation::ACTIVATE);
        $byAddress = [];

        foreach ((array) $request->getParam('emails') as $email) {
            $email = trim((string) $email);
            $byAddress[strtolower($email)] ??= CollaboratorInvitation::fromArray([
                'email' => $email,
                'programIds' => $request->getParam('programIds') ?? [],
                'distributorIds' => $request->getParam('distributorIds') ?? [],
                'groupIds' => $request->getParam('groupIds') ?? [],
                'statusOnAccept' => $status,
                'message' => $request->getParam('message'),
            ]);
        }

        return array_values($byAddress);
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
