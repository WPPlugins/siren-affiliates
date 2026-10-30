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
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Core\Service\Services\ListTotal;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\PropertyIntegrations;
use Siren\Properties\Service\Formatters\PropertyFormatter;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Memberships\Core\Interfaces\StaffAuthMiddleware;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Lists every property in the authenticated user's org.
 *
 * GET /siren/v1/properties
 *
 * Powers the dashboard property selector, the Properties screen and any tooling
 * that needs the org's property set. Each Property lists its integrations, what
 * it is connected to, when the platform can say. Deliberately org-wide (unscoped by property) — the selector must
 * see every property the org has, not just a currently-selected one — so it
 * reads through {@see PropertyService}, whose datastore is org-scoped but NOT
 * property-scoped (the properties table has no propertyId origin column).
 *
 * Staff only. A member limited to some Properties sees only those, here and on
 * each Property's page. `search` narrows the list to the Properties whose name
 * or address holds the text.
 */
class ListProperties implements Controller, HasMiddleware, HasInterceptors
{
    protected Response $response;
    protected PropertyService $properties;
    protected PropertyFormatter $formatter;
    protected ?PropertyIntegrations $integrations;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected StaffAuthMiddleware $staffOnly;
    protected ?PropertyContextProvider $scope;

    public function __construct(
        Response                      $response,
        PropertyService               $properties,
        PropertyFormatter             $formatter,
        LoggerStrategy                $logger,
        SessionAuthMiddleware         $jwtAuth,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        StaffAuthMiddleware $staffOnly,
        ?PropertyIntegrations         $integrations = null,
        ?PropertyContextProvider      $scope = null
    ) {
        $this->integrations = $integrations;
        $this->scope = $scope;
        $this->response = $response;
        $this->properties = $properties;
        $this->formatter = $formatter;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->staffOnly = $staffOnly;
    }

    public function getMiddleware(Request $request): array
    {
        // Staff only: a collaborator's portal session has no business here.
        return [$this->jwtAuth, $this->staffOnly, new PageSizeMiddleware(PageSizeMiddleware::MAX_PAGE_SIZE)];
    }

    public function getResponse(Request $request): Response
    {
        try {
            $search = trim((string) ($request->getParam('search') ?? ''));
            $reach = $this->scope?->getAccessiblePropertyIds();
            $filtered = $search !== '' || $reach !== null;

            $page = $filtered
                ? $this->properties->pageMatching($search, $reach, ListTotal::pageSize($request), ListTotal::offset($request))
                : $this->properties->page(ListTotal::pageSize($request), ListTotal::offset($request));
            $integrations = $this->integrations?->forProperties(array_map(fn($property) => $property->getId(), $page), true);
            $properties = array_map(
                fn($property) => $this->formatter->toArray($property, $integrations === null ? null : ($integrations[$property->getId()] ?? [])),
                $page
            );
            $total = $filtered ? $this->properties->countMatching($search, $reach) : $this->properties->count();

            // `number` (1 to 200, default 200) and `offset` page the list.
            // The total is in the body and in the header the other lists set.
            ListTotal::report($this->response, $total);
            $this->response->setJson(['properties' => $properties, 'total' => $total])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    public function getEndpoint(): string
    {
        return '/properties';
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
