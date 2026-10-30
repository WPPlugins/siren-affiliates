<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\StoreRecords\Core\Interfaces\IntegrationPreview;
use Siren\StoreRecords\Core\Interfaces\PropertyFeatureSource;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Core\Models\RecordCapability;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Works out, for each kind of store record, whether its screens show for the
 * current member: which reachable Properties have an integration that
 * provides it, and whether the member can reach any of its records.
 *
 * It's the one source both apps read at boot. Siren Cloud sends it with the
 * session (`GET /auth/me`) and WordPress with the admin bootstrap, so the
 * sidebar, the menu and each screen ask the same question. It only gates the
 * interface. The routes answer whatever is active.
 */
class RecordCapabilityService
{
    public function __construct(
        protected StoreRecordKinds $kinds,
        protected PropertyFeatureSource $features,
        protected LoggerStrategy $logger,
        protected ReachableProperties $properties,
        protected ?IntegrationPreview $preview = null
    ) {
    }

    /**
     * Every registered kind's capability, keyed by kind.
     *
     * @return array<string, RecordCapability>
     */
    public function forCurrentMember(): array
    {
        try {
            $features = $this->features->featuresByProperty();
        } catch (DatastoreErrorException $e) {
            $this->logger->warning('Siren could not read which integrations each store has.', ['reason' => $e->getMessage()]);
            $features = [];
        }

        $reachable = $this->properties->getReachablePropertyIds();

        if ($this->preview?->isOn() === true) {
            $features = $this->withEveryKind($features, $reachable);
        }

        $capabilities = [];
        foreach ($this->kinds->all() as $name => $kind) {
            $capabilities[$name] = $this->capabilityOf($kind, $features, $reachable);
        }

        return $capabilities;
    }

    /**
     * Adds every kind's feature to each Property, for the integration
     * preview. A member limited to some Properties gets those, and one with
     * org-wide access every Property the source knows.
     *
     * @param array<int, list<string>> $features
     * @param list<int>|null $reachable
     * @return array<int, list<string>>
     */
    protected function withEveryKind(array $features, ?array $reachable): array
    {
        $every = array_map(fn (StoreRecordKind $kind) => $kind::getFeature(), array_values($this->kinds->all()));

        foreach ($reachable ?? array_keys($features) as $propertyId) {
            $features[(int) $propertyId] = array_values(array_unique([...($features[(int) $propertyId] ?? []), ...$every]));
        }

        return $features;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(fn (RecordCapability $capability) => $capability->toArray(), $this->forCurrentMember());
    }

    /**
     * @param array<int, list<string>> $features
     * @param list<int>|null $reachable
     */
    protected function capabilityOf(StoreRecordKind $kind, array $features, ?array $reachable): RecordCapability
    {
        $feature = $kind::getFeature();
        $candidates = $reachable ?? array_keys($features);

        $providing = [];
        foreach ($features as $propertyId => $provided) {
            if (in_array($feature, $provided, true) && ($reachable === null || in_array((int) $propertyId, $reachable, true))) {
                $providing[] = (int) $propertyId;
            }
        }

        $withRecords = [];
        $hasRecords = false;

        try {
            $identities = $kind->getIdentities();

            foreach ($candidates as $propertyId) {
                if ($identities->countAndWhere([['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => (int) $propertyId]]) > 0) {
                    $withRecords[] = (int) $propertyId;
                }
            }

            // With org-wide access every record counts, including those with
            // only wide identities or none.
            $hasRecords = $reachable === null
                ? $kind->getRecords()->countAndWhere([['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null]]) > 0
                : $withRecords !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->warning('Siren could not count the records of a kind.', ['kind' => $kind::getKind(), 'reason' => $e->getMessage()]);
        }

        sort($providing);
        sort($withRecords);

        return new RecordCapability($kind::getKind(), $feature, array_values(array_unique($providing)), array_values(array_unique($withRecords)), $hasRecords);
    }
}
