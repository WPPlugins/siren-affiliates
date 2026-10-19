<?php

namespace Siren\EngineActivity\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\EngineActivity\Service\Providers\EngineActivityServiceConfigurationProvider;
use Siren\EngineActivity\Service\Services\EngineActivityReportService;
use Siren\Users\Core\Interfaces\ProvisioningAuthMiddleware;

/**
 * Service-to-service usage report the billing service pulls at month close.
 *
 * Endpoint: GET /usage/engine-activity/report?period=YYYY-MM
 *
 * Returns every org's engine activity for the month, recounted from the
 * engagements/metrics source tables (invoice-grade), with the meter
 * aggregate riding along for drift visibility. The billing side computes
 * each org's overage against its plan allowance and reports it to the
 * payment provider — Siren only states what happened.
 *
 * Guarded by the same shared provisioning secret the store uses for
 * {@see \Siren\SaaS\Rest\ProvisionOrg}: this is cross-tenant data and must
 * never be reachable with a customer credential.
 *
 * @see \Siren\EngineActivity\Service\Services\EngineActivityReportService
 */
class GetEngineActivityUsageReport implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;

    protected Response $response;
    protected EngineActivityReportService $report;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected ProvisioningAuthMiddleware $provisioningAuth;

    public function __construct(
        Response                                   $response,
        EngineActivityServiceConfigurationProvider $config,
        EngineActivityReportService                $report,
        LoggerStrategy                             $logger,
        ResponseNormalizerInterceptor              $responseNormalizerInterceptor,
        ProvisioningAuthMiddleware                 $provisioningAuth
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->report = $report;
        $this->logger = $logger;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->provisioningAuth = $provisioningAuth;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->provisioningAuth];
    }

    public function getResponse(Request $request): Response
    {
        $period = (string) $request->getParam('period');

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $this->response->setError('A period query param is required, as YYYY-MM.', 400);
            return $this->response;
        }

        try {
            $this->response->setJson([
                'period' => $period,
                'orgs' => $this->report->reportFor($period),
            ])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Could not build the usage report.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/engine-activity/report';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
