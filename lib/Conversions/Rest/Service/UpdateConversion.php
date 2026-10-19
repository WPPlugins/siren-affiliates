<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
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
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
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
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionUpdateService;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Conversions\Rest\Service\Services\ConversionFromRequestService;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * PUT endpoint for updating an existing conversion.
 *
 * Endpoint: PUT /conversions/{id}
 *
 * Request body:
 * - engagementId: Optional integer - ID of the associated engagement
 * - type: Optional string - Type of conversion
 * - status: Optional string - Status of conversion ('pending', 'approved', 'rejected', 'expired')
 * - transactionId: Optional integer - ID of associated transaction
 * - obligationId: Optional integer - ID of associated obligation
 *
 * Examples:
 * PUT /conversions/1
 * {
 *   "status": "approved"
 * }
 */
class UpdateConversion implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ConversionsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionFromRequestService $conversionFromRequestService;
    protected EventStrategy $event;
    protected EngagementDatastore $engagementDatastore;
    protected ConversionUpdateService $updateService;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected TransactionDatastore $transactions;
    protected ObligationDatastore $obligations;

    public function __construct(
        Response                                $response,
        ConversionsServiceConfigurationProvider $config,
        ConversionDatastore                     $datastore,
        ConversionAdapter                       $adapter,
        LoggerStrategy                          $logger,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        ConversionFromRequestService            $conversionFromRequestService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        EventStrategy                           $eventStrategy,
        EngagementDatastore                     $engagementDatastore,
        ConversionUpdateService                 $updateService,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        TransactionDatastore $transactions,
        ObligationDatastore $obligations
    ) {
        $this->references = $references;
        $this->transactions = $transactions;
        $this->obligations = $obligations;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->engagementDatastore = $engagementDatastore;
        $this->event = $eventStrategy;
        $this->conversionFromRequestService = $conversionFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->updateService = $updateService;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Applies the requested update and maps the outcome to an HTTP response.
     *
     * The interesting part of updating a conversion — that a status change can be
     * an obligation transition rather than a plain column write — is owned by
     * {@see ConversionUpdateService}. Before that, the singular PUT did a blind
     * column write, so `status: approved` never fired the ConversionApproved chain
     * and the obligation stayed a draft that never paid out. This controller now
     * just translates the request into that service call and turns failures into
     * status codes.
     */
    public function getResponse(Request $request): Response
    {
        try {
            $this->updateService->apply(
                (int) $request->getParam('id'),
                $this->buildAttributes($request)
            );

            $this->response->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'engagementId' => (new ValidationSet())
                ->addValidation(fn() => new InOrder(
                    new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER),
                    new IdsExist($this->engagementDatastore, $this->logger)
                )),
            'type' => (new ValidationSet())
                ->addValidation(fn() => new IsText(Conversion::TYPE_LENGTH, 1)),
            'status' => (new ValidationSet())
                ->addValidation(fn() => new IsOneOf(['pending', 'approved', 'rejected', 'expired'])),
            'transactionId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
            'obligationId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->conversionFromRequestService->getConversionAttributes($request);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Conversion::class),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Conversion::class, [
                'engagementId' => $this->engagementDatastore,
                'transactionId' => $this->transactions,
                'obligationId' => $this->obligations,
            ]),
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
            new OnSuccess(new EventInterceptor(fn() => new ConversionActionEvent(ActionTypes::Update, $request, $response), $this->event)), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
