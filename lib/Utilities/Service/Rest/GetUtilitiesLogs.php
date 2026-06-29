<?php

namespace Siren\Utilities\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Utilities\Core\Models\LogEntry;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;
use Siren\Utilities\Service\Services\UtilitiesLogService;
use Siren\Utilities\Core\Adapters\LogLevelAdapter;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;

/**
 * GET /utilities/logs. List log entries, newest first, with optional filters.
 *
 * Query params:
 *   - `level`  : level name (debug|info|notice|warning|error|critical|alert|emergency)
 *   - `search` : substring match on the message field (case-insensitive via LIKE)
 *   - `since`  : ISO 8601 timestamp. Only entries created at/after this moment
 *   - `limit`  : max rows to return (default 200, hard cap 1000)
 *   - `offset` : pagination offset
 *
 * Rows are drawn from the siren_log_entries table populated by
 * {@see \Siren\Utilities\Service\Listeners\LogToSirenDatastore}.
 */
class GetUtilitiesLogs implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response                              $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected UtilitiesLogService                       $logs,
        protected LogLevelAdapter                       $levels,
        AuthPolicyEvaluatorService                      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                  $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor         $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        $level = $this->stringParam($request, 'level');
        $search = $this->stringParam($request, 'search');
        $since = $this->stringParam($request, 'since');
        $limit = max(1, min(UtilitiesLogService::MAX_LIMIT, (int) ($request->getParam('limit') ?? UtilitiesLogService::DEFAULT_LIMIT)));
        $offset = max(0, (int) ($request->getParam('offset') ?? 0));

        $entries = $this->logs->list($level, $search, $since, $limit, $offset);
        $total = $this->logs->count($level, $search, $since);

        return $this->response->setJson([
            'success' => true,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'entries' => array_map([$this, 'projectEntry'], $entries),
            'levels' => array_keys($this->levels->levelChoices()),
        ])->setStatus(200);
    }

    /**
     * @return array{id: int, timestamp: string|null, level: string, severity: int, message: string, context: array<string, mixed>}
     */
    protected function projectEntry(LogEntry $entry): array
    {
        return [
            'id' => $entry->getId(),
            'timestamp' => $entry->getCreatedDate()->format(\DateTime::ATOM),
            'level' => $this->levels->severityToLevel($entry->getSeverity()),
            'severity' => $entry->getSeverity(),
            'message' => $entry->getMessage(),
            'context' => $entry->getContext(),
        ];
    }

    protected function stringParam(Request $request, string $key): ?string
    {
        $value = $request->getParam($key);
        if (!is_string($value) || $value === '') {
            return null;
        }
        return $value;
    }

    protected function getEndpointTail(): string
    {
        return '/logs';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, UtilitiesAccess::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
