<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Core\Support\ShippedCode;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecords;

/**
 * Reads the org's records through its own datastores, which are tenant
 * scoped on Cloud, so another org's record never counts as the org's own.
 *
 * It looks up `program`, `distributor`, `property` and `product` (a merged
 * product still counts, since a sale's lines follow it to the product it was
 * merged into). Any other type gives every id back as unknown. A module that
 * owns another record type registers a reader for it on
 * {@see \Siren\RuleTriggers\Core\Events\RuleTriggerRecordReadersInitiated},
 * and {@see RegisteredRuleTriggerRecords} asks that reader and hands every
 * other type to this class.
 *
 * Programs and products ship in every edition, so their datastores are
 * constructor parameters. Distributors and properties don't: the Lite
 * build leaves out `lib/Distributions` (bin/build.php), and WordPress never
 * loads the Properties initializer (lib/Core/Loader.php), so
 * `PropertyDatastore` is unbound there. So this class names neither in its
 * constructor, which the container would fail to build there. It asks the
 * container for `Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore`
 * or `Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore`
 * on the first lookup of that type, by name, so the class loads where the
 * interface doesn't exist. {@see supports()} says which types this build
 * looks up: a type whose interface this build doesn't ship
 * ({@see \Siren\Core\Support\ShippedCode::has()}, asked before the
 * container), or that the container can't give
 * ({@see \PHPNomad\Di\Exceptions\DiException}), isn't supported, and
 * `unknown()` then gives every id back. So is a type no module declares. Nothing is logged,
 * since an edition without a module is the designed case.
 *
 * Why not `OrgRecords` (lib/Notifications/Service/Services/StoredOrgRecords.php),
 * which answers the same question for notification scopes: it lives in
 * lib/Notifications, which `lib/RuleTriggers` may not name, and it leaves a
 * type it doesn't know unchecked, where a trigger setting must fail closed.
 * A later change may make `OrgRecords` hand its lookups to this class.
 */
class StoredRuleTriggerRecords implements RuleTriggerRecords
{
    /** The optional types, by the datastore interface that serves each. */
    private const OPTIONAL_STORES = [
        'distributor' => 'Siren\\Distributions\\Core\\Datastores\\Distributor\\Interfaces\\DistributorDatastore',
        'property' => 'Siren\\Properties\\Core\\Datastores\\Property\\Interfaces\\PropertyDatastore',
    ];

    /** @var array<string, DatastoreHasPrimaryKey|null> The optional stores already asked for, null for one this build lacks. */
    private array $optional = [];

    public function __construct(
        protected ProgramDatastore $programs,
        protected ProductDatastore $products,
        protected InstanceProvider $container
    ) {
    }

    /** @inheritDoc */
    public function supports(string $recordType): bool
    {
        return $this->storeFor($recordType) !== null;
    }

    /** @inheritDoc */
    public function unknown(string $recordType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $store = $this->storeFor($recordType);

        if ($store === null) {
            return $ids;
        }

        $known = [];

        foreach ($store->findMultiple($ids) as $record) {
            $known[$record->getId()] = true;
        }

        return array_values(array_filter($ids, static fn(int $id): bool => !isset($known[$id])));
    }

    /**
     * The datastore for a type, or null when this build doesn't look the type
     * up. The optional two are asked of the container by name, once.
     */
    private function storeFor(string $recordType): ?DatastoreHasPrimaryKey
    {
        if ($recordType === 'program') {
            return $this->programs;
        }

        if ($recordType === 'product') {
            return $this->products;
        }

        $interface = self::OPTIONAL_STORES[$recordType] ?? null;

        if ($interface === null) {
            return null;
        }

        if (!array_key_exists($recordType, $this->optional)) {
            $this->optional[$recordType] = $this->resolve($interface);
        }

        return $this->optional[$recordType];
    }

    /**
     * @param string $interface The datastore interface's name.
     */
    private function resolve(string $interface): ?DatastoreHasPrimaryKey
    {
        if (!ShippedCode::has($interface)) {
            return null;
        }

        try {
            /** @var class-string $interface */
            // The container is asked by name on purpose: a constructor parameter
            // would fail to build where the build strips or never binds the type.
            // @phpstan-ignore phpnomad.di.serviceLocator
            $store = $this->container->get($interface);
        } catch (DiException) {
            return null;
        }

        return $store instanceof DatastoreHasPrimaryKey ? $store : null;
    }
}
