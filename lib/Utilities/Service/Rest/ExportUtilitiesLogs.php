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
 * GET /utilities/logs/export. Stream the filtered log as a JSON payload.
 *
 * Accepts the same filters as {@see GetUtilitiesLogs} (level, search, since).
 * Limit is capped higher here (up to 10k rows) since an export is a one-shot
 * action. For bigger exports we'd want a streaming / chunked response; today
 * 10k rows of JSON is a few MB and fits comfortably in a single response.
 *
 * Returns `{ success, exportedAt, filters, entries }` so the UI can save
 * it straight to a file with all context intact.
 */
class ExportUtilitiesLogs implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public const MAX_EXPORT_ROWS = 10_000;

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
        $limit = max(1, min(self::MAX_EXPORT_ROWS, (int) ($request->getParam('limit') ?? self::MAX_EXPORT_ROWS)));

        $entries = $this->logs->list($level, $search, $since, $limit, 0);

        return $this->response->setJson([
            'success' => true,
            'exportedAt' => gmdate('c'),
            'filters' => [
                'level' => $level,
                'search' => $search,
                'since' => $since,
                'limit' => $limit,
            ],
            'totalReturned' => count($entries),
            'entries' => array_map([$this, 'projectEntry'], $entries),
        ])->setStatus(200);
    }

    /**
     * @return array{id: int, timestamp: string, level: string, severity: int, message: string, context: array<string, mixed>}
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
        return '/logs/export';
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
