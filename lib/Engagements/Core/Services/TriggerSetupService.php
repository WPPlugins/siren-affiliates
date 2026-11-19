<?php

namespace Siren\Engagements\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Core\Interfaces\HasConfiguredTriggers;
use Siren\Engagements\Core\Interfaces\InstalledEdition;
use Siren\Engagements\Core\Models\ConfiguredTrigger;
use Siren\Engagements\Core\Models\TriggerDefinition;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * Which events this setup can trigger, which it could, and what each one needs.
 *
 * The edition says whether the event's code is here. The integrations each
 * store runs say whether anything can produce it, because on Siren Cloud the
 * registry holds the same strategies for every org, including one with nothing
 * connected. {@see StoreIntegrationSource} is the read that does know the org.
 *
 * It can't see past what that read reports. A connected site's plugins are as
 * of its last report, a test connection counts as connected, and a store being
 * able to produce an event doesn't mean anyone has used it. An integration
 * preview makes nothing available, because nothing aimed at it reaches a store.
 */
class TriggerSetupService
{
    public const AVAILABLE = 'available';
    public const NEEDS_INTEGRATION = 'needs_integration';
    public const NEEDS_UPGRADE = 'needs_upgrade';
    /** One of the org's own events that was archived, so nothing new fires it. */
    public const ARCHIVED = 'archived';

    /** The WordPress editions from lowest to highest. A later edition holds an earlier one's code. */
    protected const EDITION_ORDER = [
        InstalledEdition::LITE,
        InstalledEdition::ESSENTIALS,
        InstalledEdition::PLUS,
        InstalledEdition::PRO,
    ];

    /** How the list orders its rows. */
    protected const STATUS_ORDER = [self::AVAILABLE => 0, self::NEEDS_INTEGRATION => 1, self::NEEDS_UPGRADE => 2, self::ARCHIVED => 3];

    /** The statuses a program can trigger from, which leaves out what's in the trash. */
    protected const PROGRAM_STATUSES = ['active', 'inactive', 'draft'];

    public function __construct(
        protected TriggerCatalog $catalog,
        protected EngagementTriggerStrategyProviderService $strategies,
        protected StoreIntegrationSource $stores,
        protected InstalledEdition $edition,
        protected ProgramEngagementTypeDatastore $programEngagementTypes,
        protected ProgramDatastore $programs
    ) {
    }

    /**
     * Every event this setup supports or could, supported first.
     *
     * @return array{edition: string, events: list<array<string, mixed>>}
     * @throws DatastoreErrorException
     */
    public function list(): array
    {
        $stores = $this->storesWithIntegrations();
        $counts = $this->programCounts();
        $rows = [];

        foreach ($this->definitionsAndRegistered() as $id => $entry) {
            $rows[] = $this->row($id, $entry['definition'], $entry['registered'], $stores, $counts, $entry['configured']);
        }

        // PHP's sort is stable, so each status keeps the catalog's order.
        usort($rows, fn (array $a, array $b) => self::STATUS_ORDER[$a['status']] <=> self::STATUS_ORDER[$b['status']]);

        return ['edition' => $this->edition->slug(), 'events' => $rows];
    }

    /**
     * One event with how to trigger it, or null for one this setup doesn't know
     * and that no setup can make work.
     *
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException
     */
    public function find(string $id): ?array
    {
        $entries = $this->definitionsAndRegistered();

        if (!isset($entries[$id])) {
            return null;
        }

        $definition = $entries[$id]['definition'];
        $edition = $this->edition->slug();
        $onCloud = $edition === InstalledEdition::CLOUD;

        return $this->row($id, $definition, $entries[$id]['registered'], $this->storesWithIntegrations(), $this->programCounts(), $entries[$id]['configured']) + [
            'howItHappens' => $definition === null ? null : ($onCloud ? $definition->howItHappensOnCloud : $definition->howItHappens),
            'routes' => $definition === null
                ? []
                : array_map(fn ($route) => $route->toArray($edition), $definition->routes),
            'activityType' => $definition?->activityType,
        ];
    }

    /**
     * The catalog's events, then anything else that registered here, such as a
     * plugin's own trigger, then the events the org set up for itself.
     *
     * A strategy that stands for configured triggers is listed as each of
     * them, archived ones included, and never as itself.
     *
     * @return array<string, array{definition: ?TriggerDefinition, registered: ?EngagementTriggerStrategy, configured: ?ConfiguredTrigger}>
     */
    protected function definitionsAndRegistered(): array
    {
        $all = $this->strategies->getAll();
        $registered = [];
        foreach ($all as $strategy) {
            if (!$strategy instanceof HasConfiguredTriggers) {
                $registered[$strategy::getId()] = $strategy;
            }
        }

        $entries = [];
        foreach ($this->catalog->events() as $id => $definition) {
            $entries[$id] = ['definition' => $definition, 'registered' => $registered[$id] ?? null, 'configured' => null];
            unset($registered[$id]);
        }

        foreach ($registered as $id => $strategy) {
            $entries[$id] = ['definition' => null, 'registered' => $strategy, 'configured' => null];
        }

        foreach (ConfiguredTriggers::all($all) as $id => $trigger) {
            $entries[$id] = ['definition' => $trigger->definition, 'registered' => null, 'configured' => $trigger];
        }

        return $entries;
    }

    /**
     * @param array<int, array{name: string, integrations: list<ReportedIntegration>}> $stores
     * @param array<string, int>|null $counts
     * @return array<string, mixed>
     */
    protected function row(string $id, ?TriggerDefinition $definition, ?EngagementTriggerStrategy $strategy, array $stores, ?array $counts, ?ConfiguredTrigger $configured = null): array
    {
        $programCount = $counts === null ? null : ($counts[$id] ?? 0);
        // What the screens show about an event the org set up. Null for every other event.
        $custom = $configured === null ? null : $configured->details + ['archived' => $configured->archived];

        if ($definition === null) {
            // A trigger Siren's catalog doesn't know. It registered, so it can
            // happen here, and Siren can't say what else it needs.
            return [
                'id' => $id,
                'name' => $strategy?->getName() ?? $id,
                'description' => $strategy?->getDescription() ?? '',
                'status' => self::AVAILABLE,
                'plan' => null,
                'needsEdition' => null,
                'integrationNeed' => null,
                'firesWith' => null,
                'integrations' => [],
                'stores' => [],
                'programCount' => $programCount,
                'fromPlugin' => true,
                'custom' => null,
            ];
        }

        $supplying = $this->storesSupplying($definition, $stores);
        $routeHere = $definition->needsSale && $this->canSendSales();
        $missingIntegration = $this->needsAnIntegration($definition) && $supplying === [] && !$routeHere;
        $needsEdition = $this->isBelowPlan($definition->plan) ? $definition->plan : null;
        $available = $needsEdition === null && !$missingIntegration;

        return [
            'id' => $id,
            // The strategy's own words when its code is here.
            'name' => $strategy?->getName() ?? $definition->name,
            'description' => $strategy?->getDescription() ?? $definition->description,
            'status' => $configured?->archived
                ? self::ARCHIVED
                : ($needsEdition !== null
                    ? self::NEEDS_UPGRADE
                    : ($missingIntegration ? self::NEEDS_INTEGRATION : self::AVAILABLE)),
            // Every Siren Cloud plan has the built-in events. An org's own
            // events need Pro, so they keep their plan there.
            'plan' => $this->edition->slug() === InstalledEdition::CLOUD && $custom === null ? null : $definition->plan,
            'needsEdition' => $needsEdition,
            'integrationNeed' => $missingIntegration ? $definition->integrationNeed : null,
            'firesWith' => $available && $supplying === [] ? $this->firesWithHere($definition) : null,
            'integrations' => $this->integrationsFor($definition, $stores),
            'stores' => $this->storeBreakdown($definition, $stores, $supplying),
            'programCount' => $programCount,
            'fromPlugin' => false,
            'custom' => $custom,
        ];
    }

    /** What sets the event off on this edition with no integration behind it. Null when nothing more does. */
    protected function firesWithHere(TriggerDefinition $definition): ?string
    {
        return $definition->firesWith[$this->edition->slug()] ?? $definition->firesWith[TriggerDefinition::ANY_EDITION] ?? null;
    }

    /** Whether something has to supply the event, as opposed to a visit or a manager's credit. */
    protected function needsAnIntegration(TriggerDefinition $definition): bool
    {
        return $definition->feature !== null || $definition->needsSale;
    }

    /** Where a merchant's own server can send a sale, so a sale event needs no store. */
    protected function canSendSales(): bool
    {
        return in_array($this->edition->slug(), [InstalledEdition::PRO, InstalledEdition::CLOUD], true);
    }

    /** Siren Cloud and the connector load every package, so only a WordPress edition can be below a plan. */
    protected function isBelowPlan(string $plan): bool
    {
        $here = array_search($this->edition->slug(), self::EDITION_ORDER, true);

        if ($here === false) {
            return false;
        }

        return $here < (int) array_search($plan, self::EDITION_ORDER, true);
    }

    /**
     * The stores with something that can produce this event.
     *
     * @param array<int, array{name: string, integrations: list<ReportedIntegration>}> $stores
     * @return array<int, list<string>> Store id to the names of what supplies it.
     */
    protected function storesSupplying(TriggerDefinition $definition, array $stores): array
    {
        $supplying = [];

        foreach ($stores as $storeId => $store) {
            foreach ($store['integrations'] as $integration) {
                if ($this->supplies($integration, $definition)) {
                    $supplying[$storeId][] = $integration->id;
                }
            }
        }

        return $supplying;
    }

    protected function supplies(ReportedIntegration $integration, TriggerDefinition $definition): bool
    {
        if (in_array($integration->id, $definition->integrations, true)) {
            return true;
        }

        return $definition->feature !== null && in_array($definition->feature, $integration->supports, true);
    }

    /**
     * Each integration that can produce this event, whether a store runs it,
     * and where. A WordPress edition leaves out what only connects to Siren Cloud.
     *
     * @param array<int, array{name: string, integrations: list<ReportedIntegration>}> $stores
     * @return list<array<string, mixed>>
     */
    protected function integrationsFor(TriggerDefinition $definition, array $stores): array
    {
        $onCloud = $this->edition->slug() === InstalledEdition::CLOUD;
        $known = $this->catalog->integrations();
        $rows = [];

        foreach ($definition->integrations as $id) {
            $integration = $known[$id] ?? null;

            if ($integration === null || (!$onCloud && !$integration->onWordPress)) {
                continue;
            }

            $where = [];
            foreach ($stores as $store) {
                foreach ($store['integrations'] as $running) {
                    if ($running->id === $id) {
                        $where[] = $store['name'];
                    }
                }
            }

            $rows[] = [
                'id' => $id,
                'name' => $integration->name,
                'active' => $where !== [],
                'stores' => $onCloud ? $where : [],
                'directorySlug' => $onCloud ? $integration->directorySlug : null,
            ];
        }

        return $rows;
    }

    /**
     * Which stores have the event, only for an org where that can differ.
     *
     * @param array<int, array{name: string, integrations: list<ReportedIntegration>}> $stores
     * @param array<int, list<string>> $supplying
     * @return list<array{id: int, name: string, supplied: bool}>
     */
    protected function storeBreakdown(TriggerDefinition $definition, array $stores, array $supplying): array
    {
        if (count($stores) < 2 || !$this->needsAnIntegration($definition)) {
            return [];
        }

        $rows = [];
        foreach ($stores as $storeId => $store) {
            $rows[] = ['id' => (int) $storeId, 'name' => $store['name'], 'supplied' => isset($supplying[$storeId])];
        }

        return $rows;
    }

    /**
     * The stores and what each really runs. A preview is shown to look at, and
     * reaches no store, so it supplies nothing.
     *
     * @return array<int, array{name: string, integrations: list<ReportedIntegration>}>
     * @throws DatastoreErrorException
     */
    protected function storesWithIntegrations(): array
    {
        $stores = [];

        foreach ($this->stores->integrationsByProperty() as $storeId => $store) {
            $stores[$storeId] = [
                'name' => $store['name'],
                'integrations' => array_values(array_filter($store['integrations'], fn (ReportedIntegration $integration) => !$integration->preview)),
            ];
        }

        return $stores;
    }

    /**
     * How many programs use each event, leaving out those in the trash. Null
     * where this site can't read them, because Siren Cloud holds its programs
     * and doesn't serve this read to connected sites. Asking there logs an
     * error, so the connector doesn't ask.
     *
     * @return array<string, int>|null
     */
    protected function programCounts(): ?array
    {
        if ($this->edition->slug() === InstalledEdition::CONNECTOR) {
            return null;
        }

        try {
            /** @var list<Program> $programs */
            $programs = $this->programs->andWhere([['column' => 'status', 'operator' => 'IN', 'value' => self::PROGRAM_STATUSES]]);

            $programIds = [];
            foreach ($programs as $program) {
                $programIds[$program->getId()] = true;
            }

            /** @var list<ProgramEngagementType> $rows */
            $rows = $this->programEngagementTypes->where([]);

            $counts = [];
            foreach ($rows as $row) {
                if (isset($programIds[$row->getProgramId()])) {
                    $type = $row->getEngagementType();
                    $counts[$type] = ($counts[$type] ?? 0) + 1;
                }
            }

            return $counts;
        } catch (DatastoreErrorException) {
            return null;
        }
    }
}
