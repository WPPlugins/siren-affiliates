<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Properties\Core\Enums\PropertyKind;
use Siren\Properties\Service\Formatters\PropertyFormatter;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Creates a property in the authenticated admin's org.
 *
 * POST /siren/v1/properties  { name, siteUrl, kind }
 *
 * A Property is a name and an address. It has no platform, so a `platform`
 * in the body is ignored. What it connects to is added afterwards, as
 * integrations. `kind` is `site`, the default, or `storefront` for a shop
 * people visit in person, which has no address ({@see PropertyKind}).
 *
 * The org comes from the session (never the request), and the tenant-scoped
 * datastore stamps it, so an admin can only ever create a property in their own
 * org. Admin-only: properties are org structure, managed like members.
 */
class CreateProperty implements Controller, HasMiddleware, HasInterceptors
{
    protected Response $response;
    protected PropertyService $properties;
    protected PropertyFormatter $formatter;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        Response                      $response,
        PropertyService               $properties,
        PropertyFormatter             $formatter,
        LoggerStrategy                $logger,
        SessionAuthMiddleware         $jwtAuth,
        AdminAuthMiddleware           $requiresAdmin,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor
    ) {
        $this->response = $response;
        $this->properties = $properties;
        $this->formatter = $formatter;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->requiresAdmin = $requiresAdmin;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->requiresAdmin];
    }

    public function getResponse(Request $request): Response
    {
        $name = trim((string) ($request->getParam('name') ?? ''));
        // The address is `siteUrl`, or `url`, which is what the Add property
        // form calls it. A Property needs only a name and an address.
        $siteUrl = trim((string) ($request->getParam('siteUrl') ?? $request->getParam('url') ?? ''));

        $kind = trim((string) ($request->getParam('kind') ?? PropertyKind::Site));

        if ($name === '') {
            $this->response->setError('A property name is required.', 400);
            return $this->response;
        }

        if (!PropertyKind::isValid($kind)) {
            $this->response->setError('A property is a website or a storefront.', 400);
            return $this->response;
        }

        if ($kind === PropertyKind::Site && $siteUrl !== '' && !PropertyService::isWebAddress($siteUrl)) {
            $this->response->setError('A site URL starts with http:// or https://.', 400);
            return $this->response;
        }

        try {
            $property = $kind === PropertyKind::Storefront
                ? $this->properties->create($name, '', 'wordpress', null, PropertyKind::Storefront)
                : $this->properties->create($name, $siteUrl);
            $this->response->setJson($this->formatter->toArray($property, []))->setStatus(201);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Could not create the property.', 500);
        }

        return $this->response;
    }

    public function getEndpoint(): string
    {
        return '/properties';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
