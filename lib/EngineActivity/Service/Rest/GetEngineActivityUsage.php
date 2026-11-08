<?php

namespace Siren\EngineActivity\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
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
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Service\Providers\EngineActivityServiceConfigurationProvider;
use Siren\EngineActivity\Service\Services\EngineActivityUsageService;
use Siren\Memberships\Core\Interfaces\StaffAuthMiddleware;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Users\Service\Services\AuthService;

/**
 * Reports the org's engine-activity usage for the current billing month.
 *
 * Endpoint: GET /usage/engine-activity
 *
 * Returns used vs allowance so the dashboard can show the meter and stage
 * warnings as the org approaches its plan allowance. Purely informational:
 * billing or the plan rules decide what happens at the allowance, elsewhere.
 *
 * Also says whether the engine is paused right now (`paused`) and what the
 * org received while it was (`queuedEvents`: waiting, failed, and when the
 * oldest waiting one arrived), so the app can show the merchant that events
 * are waiting.
 *
 * The allowance is resolved from the access token's `entitlements` claim
 * (the same claim the capability gate uses). An empty claim can mean no plan,
 * so the service asks what limit the org runs under, and adds `planStanding`
 * when it knows one. The usage counts are read from the tenant-scoped monthly
 * aggregate, so the org is whichever one the session is bound to.
 *
 * @see \Siren\EngineActivity\Service\Services\EngineActivityUsageService
 */
class GetEngineActivityUsage implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;

    protected Response $response;
    protected AuthService $authService;
    protected EngineActivityUsageService $usage;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected StaffAuthMiddleware $staffOnly;
    protected EngineGate $engineGate;
    protected PausedIngestQueue $pausedEvents;

    public function __construct(
        Response                                   $response,
        EngineActivityServiceConfigurationProvider $config,
        AuthService                                $authService,
        EngineActivityUsageService                 $usage,
        LoggerStrategy                             $logger,
        SessionAuthMiddleware                          $jwtAuth,
        ResponseNormalizerInterceptor              $responseNormalizerInterceptor,
        StaffAuthMiddleware $staffOnly,
        EngineGate $engineGate,
        PausedIngestQueue $pausedEvents
    ) {
        $this->engineGate = $engineGate;
        $this->pausedEvents = $pausedEvents;
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->authService = $authService;
        $this->usage = $usage;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->staffOnly = $staffOnly;
    }

    public function getMiddleware(Request $request): array
    {
        // Staff only: a collaborator's portal session has no business here.
        return [$this->jwtAuth, $this->staffOnly];
    }

    public function getResponse(Request $request): Response
    {
        $authHeader = $request->getHeader('Authorization');

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            $this->response->setError('Authorization header is required.', 401);
            return $this->response;
        }

        try {
            $payload = $this->authService->decodeAccessToken(substr($authHeader, 7));

            // Absent claim = unrestricted session = unlimited allowance; the
            // meter still reports usage so the dashboard can show volume.
            $entitlements = isset($payload['entitlements']) && is_array($payload['entitlements'])
                ? $payload['entitlements']
                : null;

            $this->response->setJson($this->withQueue($this->usage->getUsage($entitlements)))->setStatus(200);
        } catch (JwtException $e) {
            $this->response->setError('Invalid or expired token.', 401);
        } catch (DatastoreErrorException $e) {
            // No readable monthly aggregate: a freshly-provisioned org with no
            // usage row yet, or a collaborator token whose session is not bound
            // to a billable org. This endpoint is informational (the meter hides
            // on empty), so report zero usage rather than a 500. Logged at
            // warning so a genuine datastore outage is still visible.
            $this->logger->warning('Engine-activity usage unavailable, reporting zero usage: ' . $e->getMessage());
            $this->response->setJson($this->withQueue($this->usage->emptyUsage($entitlements ?? null)))->setStatus(200);
        }

        return $this->response;
    }

    /**
     * Adds the engine's standing and the paused-event queue to a usage summary.
     *
     * @param array<string, mixed> $usage
     * @return array<string, mixed>
     */
    protected function withQueue(array $usage): array
    {
        $usage['paused'] = !$this->engineGate->isOpen();
        $usage['queuedEvents'] = $this->pausedEvents->summary();

        return $usage;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/engine-activity';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
