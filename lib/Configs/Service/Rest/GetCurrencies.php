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
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Service\Providers\RegistriesServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available currencies.
 *
 * Endpoint: GET /registries/currencies
 *
 * Returns an array of currency options with:
 * - code: The currency code (e.g., 'USD', 'EUR')
 * - label: Human-readable label (same as code)
 * - symbol: The currency symbol (e.g., '$', '€')
 *
 * Example:
 * - GET /registries/currencies
 *   Response: [{ "code": "USD", "label": "USD", "symbol": "$" }, ...]
 */
class GetCurrencies implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CurrencyProviderService $currencyProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        RegistriesServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        CurrencyProviderService $currencyProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->currencyProvider = $currencyProvider;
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
        /** @var Currency[] $currencies */
        $currencies = $this->currencyProvider->getCurrencies();

        $result = array_map(function (Currency $currency) {
            return [
                'code' => $currency->getId(),
                'label' => $currency->getId(),
                'symbol' => $currency->getSymbol(),
            ];
        }, $currencies);

        $this->response->setJson(array_values($result))->setStatus(200);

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
