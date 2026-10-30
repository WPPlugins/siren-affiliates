<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Fulfillments\Core\Services\FulfillmentDeletionService;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Models\Adapters\FulfillmentAdapter;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Rest\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * DELETE endpoint for removing a fulfillment.
 *
 * Endpoint: DELETE /fulfillments/{id}
 *
 * Behavior:
 * - First DELETE: Sets status to 'failed' (soft delete)
 * - Second DELETE: Permanently removes the record
 *
 * Examples:
 * - DELETE /fulfillments/1 (sets status to 'failed')
 * - DELETE /fulfillments/1 (permanently removes if already failed)
 */
class DeleteFulfillment implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentDatastore $datastore;
    protected FulfillmentAdapter $adapter;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected FulfillmentDeletionService $deletionService;

    public function __construct(
        Response                                 $response,
        FulfillmentsServiceConfigurationProvider $config,
        FulfillmentDatastore                     $datastore,
        FulfillmentAdapter                       $adapter,
        LoggerStrategy                           $logger,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        FulfillmentDeletionService $deletionService
    ) {
        $this->deletionService = $deletionService;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Deletes a fulfillment using two-stage delete pattern.
     *
     * @param Request $request The HTTP request containing the fulfillment ID
     * @return Response Response with updated fulfillment or 204 on permanent delete
     */
    public function getResponse(Request $request): Response
    {
        try {
            $id = (int) $request->getParam('id');
            /** @var Fulfillment $fulfillment */
            $fulfillment = $this->datastore->find($id);

            if ($fulfillment->getStatus() === FulfillmentDeletionService::TRASHED) {
                // Already soft-deleted, perform permanent delete. The service
                // refuses when a payout in the batch was paid, and undoes the
                // unpaid ones so their rewards can be generated again.
                $this->deletionService->delete($id);
                $this->response->setStatus(204);
            } else {
                // Soft delete - set status to failed
                $this->datastore->update($id, ['status' => 'failed']);
                /** @var Fulfillment $fulfillment */
                $fulfillment = $this->datastore->find($id);
                $this->response->setJson($this->adapter->toArray($fulfillment))->setStatus(200);
            }
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DeletionBlockedException $e) {
            $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to delete the fulfillment.', 500);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Delete;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Fulfillment::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the DeleteFulfillment endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
