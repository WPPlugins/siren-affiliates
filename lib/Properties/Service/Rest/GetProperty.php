<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\PropertyIntegrations;
use Siren\Properties\Core\Models\Property;
use Siren\Properties\Service\Formatters\PropertyFormatter;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Memberships\Core\Interfaces\StaffAuthMiddleware;

/**
 * Returns one Property of the authenticated user's org, with its integrations.
 *
 * GET /siren/v1/properties/{propertyId}
 *
 * Staff only, like the list. A Property in another org is not found, since
 * the datastore is org scoped. Nor is one outside the Properties a limited
 * member was granted.
 */
class GetProperty implements Controller, HasMiddleware, HasInterceptors
{
    public function __construct(
        protected Response $response,
        protected PropertyDatastore $properties,
        protected PropertyFormatter $formatter,
        protected LoggerStrategy $logger,
        protected SessionAuthMiddleware $jwtAuth,
        protected StaffAuthMiddleware $staffOnly,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected ?PropertyIntegrations $integrations = null,
        protected ?PropertyContextProvider $scope = null
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->staffOnly];
    }

    public function getResponse(Request $request): Response
    {
        $id = $request->getParam('propertyId');

        if (!is_numeric($id) || (int) $id <= 0) {
            return $this->response->setError('Property not found.', 404);
        }

        $reach = $this->scope?->getAccessiblePropertyIds();

        if ($reach !== null && !in_array((int) $id, $reach, true)) {
            return $this->response->setError('Property not found.', 404);
        }

        try {
            $property = $this->properties->find((int) $id);

            if (!$property instanceof Property) {
                return $this->response->setError('Property not found.', 404);
            }

            $integrations = $this->integrations?->forProperty($property->getId(), true);

            return $this->response->setJson($this->formatter->toArray($property, $integrations))->setStatus(200);
        } catch (RecordNotFoundException) {
            return $this->response->setError('Property not found.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong.', 500);
        }
    }

    public function getEndpoint(): string
    {
        return '/properties/{propertyId}';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
