<?php

namespace Siren\Mappings\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Core\Service\Middlewares\RequireAnyParamMiddleware;
use Siren\Core\Service\Rest\AdapterListController;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Adapters\MappingAdapter;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Products\Service\Services\ProductMappingUse;

/**
 * GET /mappings: links between a Siren record and a record outside Siren,
 * such as a WooCommerce order and its transaction, or a WordPress user and
 * their collaborator.
 *
 * Query parameters, each an exact match:
 * - localId, localType: the Siren side, such as 12 and transaction
 * - externalId, externalType: the other side, such as 1043 and wc_order
 *
 * A query must name at least one type, so it never lists every mapping of an
 * organization. The two lookups a site makes are
 * `?externalId=1043&externalType=wc_order&localType=transaction` and
 * `?localId=4&localType=collaborator&externalType=user`.
 */
class GetMappings extends AdapterListController
{
    public function __construct(
        Response $response,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected MappingDatastore $mappings,
        protected MappingAdapter $adapter,
        protected ?ProductMappingUse $productUse = null
    ) {
        parent::__construct($response, $authPolicyEvaluatorService, $currentContextResolver);
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        $interceptors = parent::getInterceptors($request, $response);

        if ($this->productUse !== null) {
            $interceptors[] = $this->productUse->interceptorFor('GET /mappings');
        }

        return $interceptors;
    }

    public function getEndpoint(): string
    {
        return '/mappings';
    }

    protected function getDatastore(): DatastoreHasWhere&DatastoreHasCounts
    {
        return $this->mappings;
    }

    protected function present(object $record): ?array
    {
        return $record instanceof Mapping ? $this->adapter->toArray($record) : null;
    }

    protected function getModelClass(): string
    {
        return Mapping::class;
    }

    protected function getFilterableColumns(): array
    {
        return ['localId', 'localType', 'externalId', 'externalType'];
    }

    protected function getSortableColumns(): array
    {
        return ['localId', 'externalId', 'localType', 'externalType'];
    }

    protected function getExtraMiddleware(Request $request): array
    {
        return [new RequireAnyParamMiddleware(['localType', 'externalType'])];
    }
}
