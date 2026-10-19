<?php

namespace Siren\Core\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Validations\Core\IsOneOf;

/**
 * A GET list of one kind of record, filtered by exact column values and
 * written out by the record's own model adapter.
 *
 * For records that have no list route of their own and no computed fields,
 * such as tracking aliases, external id mappings, program enrollments and
 * store credit entries. A subclass names the datastore, the adapter, the
 * model the caller must be allowed to read, and the columns a caller may
 * filter and sort by.
 *
 * Filters are exact matches. A comma separated value matches any of its
 * parts. The page size rule is {@see PageSizeMiddleware}, and the response is
 * wrapped by {@see ListResponseWrapperInterceptor} like every other list.
 */
abstract class AdapterListController implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;

    public function __construct(
        Response $response,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->response = $response;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    /**
     * The datastore the list reads.
     */
    abstract protected function getDatastore(): DatastoreHasWhere&DatastoreHasCounts;

    /**
     * Writes one record out with the record's own model adapter, or returns
     * null for anything that is not that kind of record.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function present(object $record): ?array;

    /**
     * The model a caller must be allowed to read.
     *
     * @return class-string
     */
    abstract protected function getModelClass(): string;

    /**
     * Columns a caller may filter by, as exact matches.
     *
     * @return string[]
     */
    abstract protected function getFilterableColumns(): array;

    /**
     * Columns a caller may sort by. The first is the default.
     *
     * @return string[]
     */
    abstract protected function getSortableColumns(): array;

    /**
     * The default sort direction.
     */
    protected function getDefaultOrder(): string
    {
        return 'ASC';
    }

    /**
     * The middleware that runs after authorization and before filtering. A
     * subclass adds its own checks here.
     *
     * @return \Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware[]
     */
    protected function getExtraMiddleware(Request $request): array
    {
        return [];
    }

    /**
     * Lets a subclass add conditions every query must meet, on top of the
     * caller's filters.
     *
     * @param array<int, array{type?: string, groupType?: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}> $filters
     * @return array<int, array{type?: string, groupType?: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>
     */
    protected function narrowFilters(array $filters, Request $request): array
    {
        return $filters;
    }

    public function getResponse(Request $request): Response
    {
        $filters = $this->narrowFilters($request->getParam('_filters') ?? [], $request);
        $sortable = $this->getSortableColumns();

        try {
            $number = max(1, (int) ($request->getParam('number') ?? PageSizeMiddleware::DEFAULT_PAGE_SIZE));
            $offset = (int) ($request->getParam('offset') ?? 0);

            $records = $this->getDatastore()->where(
                $filters,
                $number,
                $offset > 0 ? $offset : null,
                (string) ($request->getParam('orderBy') ?? $sortable[0]),
                strtoupper((string) ($request->getParam('order') ?? $this->getDefaultOrder()))
            );
            $count = $filters === []
                ? $this->getDatastore()->getEstimatedCount()
                : $this->getDatastore()->countWhere($filters);
        } catch (RecordNotFoundException $e) {
            $records = [];
            $count = 0;
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Something went wrong while reading these records.', 500);
        }

        $items = [];
        foreach ($records as $record) {
            $item = $this->present($record);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        $this->response->setHeader('x-siren-estimated-count', (string) $count);
        $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

        return $this->response->setJson($items)->setStatus(200);
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, $this->getModelClass()),
            ...$this->getExtraMiddleware($request),
            new ValidationMiddleware($this),
            new FilterMiddleware($this->getFilterableColumns()),
            new PageSizeMiddleware(),
        ];
    }

    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->getSortableColumns())),
            'order' => (new ValidationSet())->addValidation(fn() => new IsOneOf(['ASC', 'DESC', 'asc', 'desc'])),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new ListResponseWrapperInterceptor(),
        ];
    }
}
