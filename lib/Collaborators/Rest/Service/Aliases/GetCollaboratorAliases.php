<?php

namespace Siren\Collaborators\Rest\Service\Aliases;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Adapters\AliasAdapter;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Core\Service\Rest\AdapterListController;

/**
 * GET /collaborator-aliases: tracking codes, coupon codes and store credit
 * coupon codes, found by exact value.
 *
 * Query parameters, each an exact match:
 * - code: the alias code, such as a coupon code
 * - type: tracking, coupon, or credit_coupon_{CURRENCY}, matched in every
 *   namespace, so `coupon` also finds a connected site's `coupon@property:5`
 * - collaboratorId: the collaborator who holds it
 *
 * Newest first by default, so `?code=SAVE10&type=coupon&number=1` answers
 * "who holds this coupon" and `?collaboratorId=4&type=tracking&number=1`
 * answers "what is this collaborator's tracking code", which are the two
 * lookups {@see CollaboratorAliasesDatastore} offers.
 */
class GetCollaboratorAliases extends AdapterListController
{
    public function __construct(
        Response $response,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected CollaboratorAliasesDatastore $aliases,
        protected AliasAdapter $adapter
    ) {
        parent::__construct($response, $authPolicyEvaluatorService, $currentContextResolver);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-aliases';
    }

    protected function getDatastore(): DatastoreHasWhere&DatastoreHasCounts
    {
        return $this->aliases;
    }

    protected function present(object $record): ?array
    {
        return $record instanceof Alias ? $this->adapter->toArray($record) : null;
    }

    protected function getModelClass(): string
    {
        return Alias::class;
    }

    protected function getFilterableColumns(): array
    {
        return ['code', 'type', 'collaboratorId'];
    }

    protected function getSortableColumns(): array
    {
        return ['dateIssued', 'code', 'type', 'collaboratorId'];
    }

    protected function getDefaultOrder(): string
    {
        return 'DESC';
    }

    /**
     * A type filter matches that type in every namespace, as checkout and
     * tracking do, so `type=coupon` also finds `coupon@property:5`.
     */
    protected function narrowFilters(array $filters, Request $request): array
    {
        $narrowed = [];
        $typeGroups = [];

        foreach ($filters as $group) {
            $clauses = [];
            foreach ($group['clauses'] as $clause) {
                if ($clause['column'] !== 'type' || !in_array($clause['operator'], ['=', 'IN'], true)) {
                    $clauses[] = $clause;
                    continue;
                }

                $either = [];
                foreach ((array) $clause['value'] as $type) {
                    $either = [...$either, ...ForwardedBinding::anyPropertyGroup('type', ForwardedBinding::unqualify((string) $type))['clauses']];
                }
                $typeGroups[] = ['type' => 'OR', 'clauses' => $either];
            }

            if ($clauses !== []) {
                $group['clauses'] = $clauses;
                $narrowed[] = $group;
            }
        }

        return [...$narrowed, ...$typeGroups];
    }
}
