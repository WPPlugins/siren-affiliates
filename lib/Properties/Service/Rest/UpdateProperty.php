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
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Enums\PropertyKind;
use Siren\Properties\Core\Interfaces\PropertyIntegrations;
use Siren\Properties\Core\Models\Property;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Properties\Service\Formatters\PropertyFormatter;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Changes a Property's name, address, status and kind.
 *
 * PUT /siren/v1/properties/{propertyId}  { name, siteUrl, status, kind }
 *
 * The address may also be called `url`, as on create. A field left out keeps
 * its value. The status is `active` or `inactive`. The kind is `site` or
 * `storefront`, and a storefront has no address ({@see PropertyKind}). What the Property connects
 * to is unchanged, since that is its integrations.
 *
 * Admin only, like create. A Property in another org is not found, since the
 * datastore is org scoped.
 */
class UpdateProperty implements Controller, HasMiddleware, HasInterceptors
{
    /** The statuses a Property can have. */
    public const STATUSES = ['active', 'inactive'];

    public function __construct(
        protected Response $response,
        protected PropertyDatastore $datastore,
        protected PropertyService $properties,
        protected PropertyFormatter $formatter,
        protected LoggerStrategy $logger,
        protected SessionAuthMiddleware $jwtAuth,
        protected AdminAuthMiddleware $requiresAdmin,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected ?PropertyIntegrations $integrations = null
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->requiresAdmin];
    }

    public function getResponse(Request $request): Response
    {
        $id = $request->getParam('propertyId');

        if (!is_numeric($id) || (int) $id <= 0) {
            return $this->response->setError('Property not found.', 404);
        }

        try {
            $current = $this->datastore->find((int) $id);

            if (!$current instanceof Property) {
                return $this->response->setError('Property not found.', 404);
            }

            $name = $request->getParam('name');
            $name = $name === null ? $current->getName() : trim((string) $name);

            if ($name === '') {
                return $this->response->setError('A property name is required.', 400);
            }

            $siteUrl = $request->getParam('siteUrl') ?? $request->getParam('url');
            $siteUrl = $siteUrl === null ? $current->getSiteUrl() : trim((string) $siteUrl);

            $status = $request->getParam('status');
            $status = $status === null ? $current->getStatus() : trim((string) $status);

            if (!in_array($status, self::STATUSES, true)) {
                return $this->response->setError('A property status is active or inactive.', 400);
            }

            $kind = $request->getParam('kind');
            $kind = $kind === null ? null : trim((string) $kind);

            if ($kind !== null && !PropertyKind::isValid($kind)) {
                return $this->response->setError('A property is a website or a storefront.', 400);
            }

            // An address kept as it is saves, so an older one never blocks a rename.
            if ($kind !== PropertyKind::Storefront && $siteUrl !== '' && $siteUrl !== $current->getSiteUrl() && !PropertyService::isWebAddress($siteUrl)) {
                return $this->response->setError('A site URL starts with http:// or https://.', 400);
            }

            // A kind left out keeps the one it has.
            $property = $kind === null
                ? $this->properties->update($current->getId(), $name, $siteUrl, $status)
                : $this->properties->update($current->getId(), $name, $siteUrl, $status, $kind);
            $integrations = $this->integrations?->forProperty($property->getId(), true);

            return $this->response->setJson($this->formatter->toArray($property, $integrations))->setStatus(200);
        } catch (RecordNotFoundException) {
            return $this->response->setError('Property not found.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Could not save the property.', 500);
        }
    }

    public function getEndpoint(): string
    {
        return '/properties/{propertyId}';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
