<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Commerce\Adapters\CurrencyAdapter;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class GetProgramCurrencyTypes implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CurrencyAdapter $currencyAdapter;
    protected CurrencyProviderService $currencyProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(AuthPolicyEvaluatorService $authPolicyEvaluatorService, Response $response, CurrencyAdapter $currencyAdapter, ProgramsServiceConfigurationProvider $config, CurrentContextResolverStrategy $contextResolverStrategy, CurrencyProviderService $currencyProviderService, ResponseNormalizerInterceptor $responseNormalizerInterceptor, OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor)
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->currencyProvider = $currencyProviderService;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->currencyAdapter = $currencyAdapter;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Returns a list of available currency types for programs.
     *
     * Retrieves all currencies from the currency provider service and converts them to array representation for the API response.
     *
     * @param Request $request The HTTP request object (unused in current implementation).
     * @return Response Response with status 200 and JSON array of currency data.
     *
     * @see CurrencyProviderService::getCurrencies()
     * @see CurrencyAdapter::toArray()
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setStatus(200);
        $currencies = $this->currencyProvider->getCurrencies();


        $this->response->setJson(Arr::map($currencies, fn(Currency $currency) => $this->currencyAdapter->toArray($currency)));

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/currency-types';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class)
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}