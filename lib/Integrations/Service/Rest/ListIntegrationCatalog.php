<?php

namespace Siren\Integrations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Integrations\Core\Exceptions\IntegrationCatalogFetchException;
use Siren\Integrations\Service\Providers\BeaconIntegrationCatalogStrategy;
use Siren\Integrations\Service\Services\IntegrationConnectStateService;
use Siren\Integrations\Service\Services\WordPressIntegrationCard;

/**
 * GET /integrations/catalog — the Integrations directory's data source.
 *
 * Proxies Beacon's public integration connector catalog (single origin, no CORS),
 * then hands it to {@see IntegrationConnectStateService::annotate()} to attach the
 * org's live connect-state and the resolved `setupMode` the screen keys its
 * primary action off (auto / coming_soon / link / managed / unknown).
 *
 * Siren Cloud adds its own WordPress card first ({@see WordPressIntegrationCard}),
 * since only Cloud knows whether the org's WordPress sites are connected
 * through the Siren Cloud connector.
 *
 * The full catalog is returned unfiltered and faceted client-side, exactly like
 * the recipe browser — the connector set is small, and it keeps this endpoint to a
 * single cached Beacon fetch rather than one per filter combination.
 *
 * @see \Siren\Integrations\Service\Providers\BeaconIntegrationCatalogStrategy
 * @see \Siren\Integrations\Service\Services\IntegrationConnectStateService
 */
class ListIntegrationCatalog implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected BeaconIntegrationCatalogStrategy $catalog;
    protected IntegrationConnectStateService $connectState;
    protected LoggerStrategy $logger;

    public function __construct(
        Response                        $response,
        BeaconIntegrationCatalogStrategy $catalog,
        IntegrationConnectStateService  $connectState,
        LoggerStrategy                  $logger,
        AuthPolicyEvaluatorService      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy  $currentContextResolverStrategy,
        protected ?WordPressIntegrationCard $wordpress = null
    ) {
        $this->response = $response;
        $this->catalog = $catalog;
        $this->connectState = $connectState;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /**
     * Fetch the full catalog from Beacon and annotate each connector with the
     * org's connect-state + resolved setup mode. Returns a 502 when Beacon is
     * unreachable — the directory can't be rendered without the catalog.
     */
    public function getResponse(Request $request): Response
    {
        try {
            $catalog = $this->catalog->fetchCatalog();
        } catch (IntegrationCatalogFetchException $e) {
            $this->logger->logException($e);

            return $this->response->setError(
                'Could not load integrations from Beacon. Check the connection and try again.',
                502
            );
        }

        $integrations = $this->connectState->annotate($catalog['integrations']);

        if ($this->wordpress !== null) {
            // A WordPress card Beacon might list one day gives way to Cloud's own.
            $integrations = [
                $this->wordpress->card(),
                ...array_values(array_filter($integrations, static fn(array $card): bool => ($card['slug'] ?? null) !== WordPressIntegrationCard::SLUG)),
            ];
        }

        return $this->response->setJson([
            'success' => true,
            'integrations' => $integrations,
            'facets' => $catalog['facets'],
        ])->setStatus(200);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/integrations/catalog';
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, InboundConnection::class),
        ];
    }
}
