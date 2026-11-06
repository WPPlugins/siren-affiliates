<?php

namespace Siren\Obligations\Rest\Service;

use Siren\Validations\Core\IsStoredAmount;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Validations\Core\IsKnownCurrency;
use Siren\Validations\Core\InOrder;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Adapters\ObligationAdapter;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Rest\Service\Providers\ObligationsServiceConfigurationProvider;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Obligations\Rest\Service\Services\ObligationFromRequestService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for creating a new obligation.
 *
 * Endpoint: POST /obligations
 *
 * Request body:
 * - collaboratorId: Required integer - ID of the associated collaborator
 * - status: Required string - Status of obligation, one of {@see \Siren\Obligations\Core\Enums\ObligationStatuses}
 * - awardType: Required string - Type of award
 * - value: Required integer - Value of the obligation
 * - payoutId: Optional integer - ID of associated payout
 *
 * Examples:
 * POST /obligations
 * {
 *   "collaboratorId": 1,
 *   "status": "approved",
 *   "awardType": "commission",
 *   "value": 100
 * }
 */
class CreateNewObligation implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    protected CurrencyProviderService $currencies;

    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ObligationsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ObligationFromRequestService $obligationFromRequestService;
    protected EventStrategy $event;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected PayoutDatastore $payouts;

    public function __construct(
        Response                                $response,
        ObligationsServiceConfigurationProvider $config,
        ObligationDatastore                     $datastore,
        ObligationAdapter                       $adapter,
        LoggerStrategy                          $logger,
        ObligationFromRequestService            $obligationFromRequestService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        EventStrategy                           $eventStrategy,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CollaboratorDatastore                   $collaboratorDatastore,
        CollaboratorAliasesDatastore            $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        PayoutDatastore $payouts,
        CurrencyProviderService $currencies,
        ?CouponCodeHolder $couponHolders = null
    ) {
        $this->references = $references;
        $this->payouts = $payouts;
        $this->currencies = $currencies;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->event = $eventStrategy;
        $this->obligationFromRequestService = $obligationFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'collaboratorId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new InOrder(
                    new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER),
                    new IdsExist($this->collaboratorDatastore, $this->logger)
                )),
            'status' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf(ObligationStatuses::writable())),
            'awardType' => (new ValidationSet())->setRequired()
                // The award type is the currency the obligation is owed in.
                ->addValidation(fn() => new IsKnownCurrency($this->currencies)),
            // A stored amount in the award currency. A negative value is
            // allowed, for an obligation entered to take back an earlier one,
            // but it is bounded by that currency's limit.
            'value' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsStoredAmount(
                    $this->currencies,
                    fn(Request $request) => is_string($request->getParam('awardType')) ? $request->getParam('awardType') : null,
                    0,
                    true
                )),
            'payoutId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->obligationFromRequestService->getObligationAttributes($request);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase();
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Obligation::class),
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Obligation::class, [
                'collaboratorId' => $this->collaboratorDatastore,
                'payoutId' => $this->payouts,
            ], ['collaboratorId']),
            // Someone only invited is not owed anything yet.
            new \Siren\Collaborators\Service\Middlewares\RefuseInvitedCollaborator($this->collaboratorDatastore),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new ObligationActionEvent(ActionTypes::Create, $request, $response), $this->event)), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
