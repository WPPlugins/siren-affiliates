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
use Siren\Properties\Core\Models\Adapters\PropertyAdapter;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Creates a property in the authenticated admin's org.
 *
 * POST /siren/v1/properties  { name, siteUrl, platform? }
 *
 * The org comes from the session (never the request), and the tenant-scoped
 * datastore stamps it, so an admin can only ever create a property in their own
 * org. Admin-only: properties are org structure, managed like members.
 */
class CreateProperty implements Controller, HasMiddleware, HasInterceptors
{
    protected Response $response;
    protected PropertyService $properties;
    protected PropertyAdapter $adapter;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        Response                      $response,
        PropertyService               $properties,
        PropertyAdapter               $adapter,
        LoggerStrategy                $logger,
        SessionAuthMiddleware         $jwtAuth,
        AdminAuthMiddleware           $requiresAdmin,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor
    ) {
        $this->response = $response;
        $this->properties = $properties;
        $this->adapter = $adapter;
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
        $siteUrl = trim((string) ($request->getParam('siteUrl') ?? ''));
        $platform = trim((string) ($request->getParam('platform') ?? 'wordpress'));

        if ($name === '') {
            $this->response->setError('A property name is required.', 400);
            return $this->response;
        }

        if ($platform === '') {
            $platform = 'wordpress';
        }

        try {
            $property = $this->properties->create($name, $siteUrl, $platform);
            $this->response->setJson($this->adapter->toArray($property))->setStatus(201);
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
