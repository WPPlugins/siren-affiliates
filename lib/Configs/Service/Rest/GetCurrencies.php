<?php

namespace Siren\Configs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Service\Providers\RegistriesServiceConfigurationProvider;
use Siren\Configs\Service\Services\CurrencyDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available currencies.
 *
 * Endpoint: GET /registries/currencies
 *
 * Returns every registered currency with the definition a client needs to
 * convert and format its amounts. Clients hold no currency rules of their own.
 *
 * - code: The currency code (e.g., 'USD', or an org's own 'POINTS')
 * - label: Same as code. Kept for older clients.
 * - name: The name a person reads (e.g., 'US Dollar')
 * - symbol: The currency symbol (e.g., '$', '€')
 * - symbolPosition: 'before' or 'after' the number
 * - scale: Digits of a stored amount after the decimal point. A stored
 *   amount is the shown amount times ten to the power of the scale.
 * - decimalPlaces: Digits shown and typed. Never more than scale.
 * - type: 'monetary' for money, 'internal' for a ledger unit such as points
 * - isDefault: True on the org's default currency, which amounts with no
 *   code are read in.
 *
 * Example:
 * - GET /registries/currencies
 *   Response: [{ "code": "USD", "label": "USD", "name": "US Dollar", "symbol": "$",
 *     "symbolPosition": "before", "scale": 2, "decimalPlaces": 2,
 *     "type": "monetary", "isDefault": true }, ...]
 *
 * A collaborator session may read this endpoint. It carries no exchange rate.
 *
 * @see docs/architecture/currency-formatting.md
 */
class GetCurrencies implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CurrencyDefinitions $currencies;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        RegistriesServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        CurrencyDefinitions $currencies,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->currencies = $currencies;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves the list of available currencies.
     *
     * @param Request $request The HTTP request
     * @return Response Response with status 200 and JSON array of currency options
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->currencies->all())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/currencies';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Currency::class)
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
