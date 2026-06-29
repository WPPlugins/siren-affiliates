<?php

namespace Siren\Conversions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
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
use Siren\Conversions\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Conversions\Service\Rest\Services\ConversionFromRequestService;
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
class UpdateConversion implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ConversionsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionFromRequestService $conversionFromRequestService;
    protected EventStrategy $event;
    protected EngagementDatastore $engagementDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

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
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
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
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'engagementId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IdsExist($this->engagementDatastore, $this->logger)),
            'type' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'status' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['pending', 'approved', 'rejected', 'expired'])),
            'transactionId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'obligationId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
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
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ConversionActionEvent(ActionTypes::Update, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
