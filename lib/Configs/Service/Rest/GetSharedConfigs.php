<?php

namespace Siren\Configs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Adapters\ConfigAdapter;
use Siren\Configs\Core\Models\Config;
use Siren\Core\Service\Rest\AdapterListController;
use Siren\Validations\Core\IsOneOf;

/**
 * GET /configs?type=collaborator: the organization settings a connected site
 * needs to do its own work.
 *
 * Query parameters, each an exact match: `type` (required), `subtype` and
 * `configKey`. Rows hold `type`, `subtype`, `configKey` and `value`.
 *
 * Only the settings named in {@see SHARED} can be read here, each by its
 * type, subtype and key. Settings such as payout provider credentials share
 * the same table, and they never leave Cloud through this route.
 */
class GetSharedConfigs extends AdapterListController
{
    /**
     * The settings that leave Cloud, as type => subtype => config keys.
     *
     * `collaborator` / `urlReference` / `key` is the referral link's query
     * parameter, which a site reads on every page view to spot a referral and
     * uses to build collaborators' referral links. A setting is shared only
     * when it is named here, even within a shared type.
     */
    public const SHARED = [
        'collaborator' => [
            'urlReference' => ['key'],
        ],
    ];

    /** @var string[] */
    public const SHARED_TYPES = ['collaborator'];

    public function __construct(
        Response $response,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ConfigDatastore $configs,
        protected ConfigAdapter $adapter
    ) {
        parent::__construct($response, $authPolicyEvaluatorService, $currentContextResolver);
    }

    public function getEndpoint(): string
    {
        return '/configs';
    }

    protected function getDatastore(): DatastoreHasWhere&DatastoreHasCounts
    {
        return $this->configs;
    }

    protected function present(object $record): ?array
    {
        if (!$record instanceof Config) {
            return null;
        }

        $allowed = self::SHARED[$record->getType()][$record->getSubtype()] ?? [];

        return in_array($record->getKey(), $allowed, true) ? $this->adapter->toArray($record) : null;
    }

    protected function narrowFilters(array $filters, Request $request): array
    {
        $subtypes = self::SHARED[(string) $request->getParam('type')] ?? [];
        $keys = array_values(array_unique(array_merge([], ...array_values($subtypes))));

        $filters[] = [
            'type' => 'AND',
            'clauses' => [
                ['column' => 'subtype', 'operator' => 'IN', 'value' => $subtypes === [] ? [''] : array_keys($subtypes)],
                ['column' => 'configKey', 'operator' => 'IN', 'value' => $keys === [] ? [''] : $keys],
            ],
        ];

        return $filters;
    }

    protected function getModelClass(): string
    {
        return Config::class;
    }

    protected function getFilterableColumns(): array
    {
        return ['type', 'subtype', 'configKey'];
    }

    protected function getSortableColumns(): array
    {
        return ['type', 'subtype', 'configKey'];
    }

    public function getValidations(): array
    {
        return [
            ...parent::getValidations(),
            'type' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf(self::SHARED_TYPES)),
        ];
    }
}
