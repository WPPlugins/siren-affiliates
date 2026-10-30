<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * DELETE endpoint for deleting a conversion.
 *
 * Endpoint: DELETE /conversions/{id}
 *
 * Behavior:
 * - First DELETE on a record: Soft delete (sets status to 'deleted'), returns the updated record with 200
 * - Second DELETE on an already soft-deleted record: Permanent delete, returns 204 No Content
 *
 * This two-stage delete allows users to recover soft-deleted records while still
 * providing a way to permanently remove data when needed.
 */
class DeleteConversion implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ConversionsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionDatastore $datastore;
    protected ConversionAdapter $adapter;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected DeletionGuardService $deletionGuard;

    public function __construct(
        Response                                $response,
        ConversionsServiceConfigurationProvider $config,
        ConversionDatastore                     $datastore,
        ConversionAdapter                       $adapter,
        LoggerStrategy                          $logger,
        EventStrategy                           $event,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        DeletionGuardService $deletionGuard
    ) {
        $this->deletionGuard = $deletionGuard;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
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
     * Deletes a conversion using two-stage delete behavior.
     *
     * If the conversion's status is not 'deleted', performs a soft delete by setting
     * status to 'deleted' and returns the updated record with 200 OK.
     *
     * If the conversion's status is already 'deleted', performs a permanent delete
     * removing the record from the database and returns 204 No Content.
     *
     * @param Request $request The HTTP request containing the 'id' parameter
     * @return Response Response with status 200 (soft delete), 204 (permanent delete), or error status on failure
     */
    public function getResponse(Request $request): Response
    {
        try {
            $id = (int) $request->getParam('id');

            /** @var Conversion $conversion */
            $conversion = $this->datastore->find($id);

            if ($conversion->getStatus() === 'deleted') {
                // Already soft-deleted, perform permanent delete. A conversion
                // whose reward still exists stays, because it is the reward's
                // only link to its program and its sale.
                $this->deletionGuard->assertDeletable(Conversion::class, $id, 'conversion');
                $this->datastore->delete($id);
                $this->response->setStatus(204);
            } else {
                // Soft delete
                $this->datastore->update($id, ['status' => 'deleted']);
                $conversion = $this->datastore->find($id);
                $this->response->setJson($this->adapter->toArray($conversion))->setStatus(200);
            }
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DeletionBlockedException $e) {
            $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to delete the conversion.', 500);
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
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Conversion::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * Returns validation rules for the delete endpoint request parameters.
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

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ConversionActionEvent(ActionTypes::Delete, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
