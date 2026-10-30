<?php

namespace Siren\Products\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\SaleInitialized;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\PlainProductOwnersFallback;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Who earns from the products a sale names: the one place Collaborator
 * Product Sold, its metric and the inbound owner stamp read product owners.
 *
 * A sale line names a product by its store's id. The listing at the sale's
 * Property, integration and id leads to the Siren product, and its owners
 * are the answer. Owners belong to the product, so a product sold on several
 * stores pays the same owners on each.
 *
 * - **Property 0.** A listing from before Properties counts for a
 *   Property's sale only where the caller allows it, under today's rule
 *   ({@see \Siren\EventForwarding\Core\Services\PlainProductOwnersFallback}),
 *   so nobody earns where they didn't before.
 * - **Owner mappings.** Until Siren Cloud's import has built every org's
 *   product records, a listing with no product owners falls back to the
 *   owner mappings it was kept under, `{integration}_product@property:N`
 *   then `{integration}_product`, by the same rule. The mappings and the
 *   product owners are written together, so both give the same owners.
 */
class ProductOwnerLookup
{
    /**
     * @param ProductRecordService|null $records Null reads owner mappings only, as a caller built by hand without product records does.
     */
    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger,
        protected ?ProductRecordService $records = null,
        protected ?ProductOwnerRecords $owners = null
    ) {
    }

    /**
     * The owners of the products a sale names, one entry for each owner of
     * each product, in the order the sale names its products. A collaborator
     * who owns two of the products appears twice, as each product credits
     * them.
     *
     * The sale's binding type names its Property when a connected site or an
     * inbound source sent it, such as `wc_order@property:5`. A Property 0
     * listing counts for that Property's sale only where `$fallback` allows.
     *
     * @return list<int>
     */
    public function ownersOfSale(SaleInitialized $sale, PlainProductOwnersFallback $fallback): array
    {
        // Store ids are whole numbers on most stores and text on others, such
        // as `3__5` or `prod_…`. Empty ones are dropped below.
        $platformIds = array_values(array_map('strval', Arr::whereNotNull(Arr::pluck($sale->getTransactionDetails(), 'externalId'))));

        if ($platformIds === []) {
            return [];
        }

        try {
            $bindingType = $sale->getType();
        } catch (\TypeError $e) {
            // A sale with no binding type has no Property to scope by.
            $bindingType = '';
        }

        $source = ForwardedBinding::unqualify($sale->getSource());
        $propertyId = ForwardedBinding::propertyOf($bindingType);
        $allowWide = $propertyId !== null && $fallback->allows($source, $propertyId);

        return array_merge([], ...array_values($this->ownersByProduct($source, $propertyId, $platformIds, $allowWide)));
    }

    /**
     * The owners of each product a sale names.
     *
     * @param string $integration The sale's source, such as `wc` or `shopify`.
     * @param int|null $propertyId The sale's Property, or null on a WordPress install.
     * @param list<string> $platformIds The store's ids for the products.
     * @param bool $allowWide Whether a Property 0 listing counts for this Property's sale.
     * @return array<string, list<int>> Owner ids by product id, ascending. Products with no owner are left out.
     */
    public function ownersByProduct(string $integration, ?int $propertyId, array $platformIds, bool $allowWide): array
    {
        $platformIds = array_values(array_unique(array_filter(array_map(fn($id) => trim((string) $id), $platformIds), fn(string $id) => $id !== '')));
        $scopes = $propertyId === null || $propertyId === Fields::EVERY_PROPERTY
            ? [Fields::EVERY_PROPERTY]
            : ($allowWide ? [$propertyId, Fields::EVERY_PROPERTY] : [$propertyId]);
        $owners = [];

        try {
            foreach ($platformIds as $platformId) {
                $found = $this->productOwnersOf($integration, $platformId, $scopes);

                if ($found !== []) {
                    $owners[$platformId] = $found;
                }
            }

            $unowned = array_values(array_diff($platformIds, array_keys($owners)));

            foreach ($this->mappedOwners($integration, $scopes, $unowned) as $platformId => $found) {
                $owners[$platformId] = $found;
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $owners;
    }

    /**
     * The owners of the first listing among the scopes whose product has any.
     *
     * @param list<int> $scopes Properties to look in, most specific first.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function productOwnersOf(string $integration, string $platformId, array $scopes): array
    {
        if ($this->records === null || $this->owners === null) {
            return [];
        }

        foreach ($scopes as $scope) {
            $listing = $this->records->find($scope, $integration, $platformId);
            $owners = $listing === null ? [] : $this->owners->owners($listing->getProductId());

            if ($owners !== []) {
                return $owners;
            }
        }

        return [];
    }

    /**
     * The owners the owner mappings keep for each product, under each scope's
     * type in turn: `{integration}_product@property:N` before
     * `{integration}_product`. A product the first type has owners for takes
     * only those.
     *
     * @param list<int> $scopes
     * @param list<string> $platformIds
     * @return array<string, list<int>>
     * @throws DatastoreErrorException
     */
    protected function mappedOwners(string $integration, array $scopes, array $platformIds): array
    {
        $platformIds = array_values(array_filter($platformIds, fn(string $id) => strlen($id) <= Mapping::EXTERNAL_ID_MAX_LENGTH));

        if ($platformIds === []) {
            return [];
        }

        $types = array_map(
            fn(int $scope) => $scope === Fields::EVERY_PROPERTY ? $integration . '_product' : ForwardedBinding::qualify($integration . '_product', $scope),
            $scopes
        );

        $rows = $this->mappings->andWhere([
            count($types) === 1
                ? ['column' => 'externalType', 'operator' => '=', 'value' => $types[0]]
                : ['column' => 'externalType', 'operator' => 'IN', 'value' => $types],
            ['column' => 'externalId', 'operator' => 'IN', 'value' => $platformIds],
            ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
        ]);

        $byType = [];

        foreach ($rows as $row) {
            if ($row instanceof Mapping) {
                self::collect($byType, $row);
            }
        }

        $owners = [];

        foreach ($types as $type) {
            foreach ($byType[$type] ?? [] as $platformId => $ids) {
                if (isset($owners[$platformId])) {
                    continue;
                }

                $ids = array_values($ids);
                sort($ids);
                $owners[(string) $platformId] = $ids;
            }
        }

        return $owners;
    }

    /**
     * @param array<string, array<string, array<int, int>>> $byType
     */
    protected static function collect(array &$byType, Mapping $row): void
    {
        $byType[$row->getExternalType()][(string) $row->getExternalId()][$row->getLocalId()] = $row->getLocalId();
    }
}
