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
 * Product Sold, its metric and every recorded sale line's owners
 * ({@see SaleLineOwners}) read product owners.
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
 * - **Variations.** A sale of a variation names the variation. A variation
 *   with no owners of its own is paid to its parent product's owners, so
 *   owners kept on the parent earn as they did when sales named the parent.
 *   The parent is the one the line names (`parentProductId`), or else the
 *   one the variation's listing keeps. A parent and its variations are one
 *   family, and a collaborator is credited once per family in a sale,
 *   whether they own the parent, a variation, or both.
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
        $platformIds = array_values(array_unique(array_filter(array_map('trim', $platformIds), fn(string $id) => $id !== '')));
        $owners = self::byText($this->ownersByProduct($source, $propertyId, $platformIds, $allowWide));
        $parentOf = $this->parentsOf($source, $propertyId, $platformIds, self::parentsNamedBy($sale), $allowWide);
        $unownedParents = [];

        foreach ($parentOf as $platformId => $parent) {
            if (!isset($owners[$platformId])) {
                $unownedParents[$parent] = $parent;
            }
        }

        $inherited = $unownedParents === [] ? [] : self::byText($this->ownersByProduct($source, $propertyId, array_values($unownedParents), $allowWide));

        // A product and its variations are one family. Each collaborator is
        // credited once for a family, however many of its products the sale
        // names and whether they own the parent, a variation, or both, as a
        // sale that named the parent on two lines credited them once. A
        // variation with no owners of its own credits its parent's. Products
        // of different families still credit their owners each.
        $families = [];

        foreach ($platformIds as $platformId) {
            $family = $parentOf[$platformId] ?? $platformId;
            $credited = $owners[$platformId] ?? (isset($parentOf[$platformId]) ? ($inherited[$parentOf[$platformId]] ?? []) : []);

            foreach ($credited as $collaboratorId) {
                $families[$family][$collaboratorId] = $collaboratorId;
            }
        }

        return array_merge([], ...array_map('array_values', array_values($families)));
    }

    /**
     * The owners of each sale line, by the line's key: the owners of the
     * product the line sold, or, for a variation with no owners of its own,
     * its parent product's, by the same rules as {@see self::ownersOfSale()}.
     * A line that sells no product but names the one it is charged for as
     * its parent, such as a subscription's signup fee, takes that product's
     * owners. Lines that name neither are left out.
     *
     * @param string $integration The store's integration, such as `wc` or `medusa`.
     * @param int|null $propertyId The sale's Property, or null on a WordPress install.
     * @param array<array-key, mixed> $lines The sale's lines.
     * @param bool $allowWide Whether a Property 0 listing counts for this Property's sale.
     * @return array<array-key, list<int>> Owner ids by line key, empty for a line whose product has none.
     */
    public function ownersOfLines(string $integration, ?int $propertyId, array $lines, bool $allowWide): array
    {
        $named = [];

        foreach ($lines as $key => $line) {
            if (!is_array($line)) {
                continue;
            }

            $platformId = ProductSaleLinks::productIdOf($line);
            $parent = ProductSaleLinks::parentIdOf($line);

            if ($platformId !== null || $parent !== null) {
                $named[$key] = [$platformId, $parent];
            }
        }

        if ($named === []) {
            return [];
        }

        $platformIds = array_values(array_unique(array_filter(array_column($named, 0), fn($id) => $id !== null)));
        $owners = self::byText($this->ownersByProduct($integration, $propertyId, $platformIds, $allowWide));
        $namedParents = [];

        foreach ($named as [$platformId, $parent]) {
            if ($platformId !== null && $parent !== null) {
                $namedParents[$platformId] = $parent;
            }
        }

        $unowned = array_values(array_filter($platformIds, fn(string $id) => !isset($owners[$id])));
        $parentOf = $unowned === [] ? [] : $this->parentsOf($integration, $propertyId, $unowned, $namedParents, $allowWide);
        $parents = array_values($parentOf);

        foreach ($named as [$platformId, $parent]) {
            if ($platformId === null) {
                $parents[] = $parent;
            }
        }

        $parents = array_values(array_unique(array_filter($parents, fn($id) => $id !== null)));
        $inherited = $parents === [] ? [] : self::byText($this->ownersByProduct($integration, $propertyId, $parents, $allowWide));
        $byLine = [];

        foreach ($named as $key => [$platformId, $parent]) {
            $byLine[$key] = $platformId === null
                ? ($inherited[(string) $parent] ?? [])
                : ($owners[$platformId] ?? (isset($parentOf[$platformId]) ? ($inherited[$parentOf[$platformId]] ?? []) : []));
        }

        return $byLine;
    }

    /**
     * Owner ids by product id, the ids as text.
     *
     * @param array<array-key, list<int>> $owners
     * @return array<string, list<int>>
     */
    protected static function byText(array $owners): array
    {
        $byText = [];

        foreach ($owners as $platformId => $ids) {
            $byText[(string) $platformId] = $ids;
        }

        return $byText;
    }

    /**
     * The parent of each of these products that is a variation: the one the
     * sale's line names, or else the one its listing keeps.
     *
     * @param list<string> $platformIds
     * @param array<string, string> $parents The parent each line names, by the line's product id.
     * @return array<string, string> Parent ids by variation id.
     */
    protected function parentsOf(string $integration, ?int $propertyId, array $platformIds, array $parents, bool $allowWide): array
    {
        $scopes = $propertyId === null || $propertyId === Fields::EVERY_PROPERTY
            ? [Fields::EVERY_PROPERTY]
            : ($allowWide ? [$propertyId, Fields::EVERY_PROPERTY] : [$propertyId]);
        $parentOf = [];

        try {
            foreach ($platformIds as $platformId) {
                $parent = $parents[$platformId] ?? $this->listedParentOf($integration, $platformId, $scopes);

                if ($parent !== null && $parent !== $platformId) {
                    $parentOf[(string) $platformId] = $parent;
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $parentOf;
    }

    /**
     * The owners that variations with none of their own inherit: their
     * parent products' owners, read by the same Property rule, once for each
     * parent however many of its variations are given.
     *
     * @param list<string> $platformIds The store's ids for products that have no owners.
     * @param array<string, string> $parents The parent each line names, by the line's product id.
     * @return array<string, list<int>> Owner ids by parent product id. Parents with no owner are left out.
     */
    public function inheritedOwners(string $integration, ?int $propertyId, array $platformIds, array $parents, bool $allowWide): array
    {
        $parentOf = $this->parentsOf($integration, $propertyId, $platformIds, $parents, $allowWide);

        if ($parentOf === []) {
            return [];
        }

        return $this->ownersByProduct($integration, $propertyId, array_values(array_unique($parentOf)), $allowWide);
    }

    /**
     * The parent the first listing among the scopes keeps for a variation.
     *
     * @param list<int> $scopes
     * @throws DatastoreErrorException
     */
    protected function listedParentOf(string $integration, string $platformId, array $scopes): ?string
    {
        if ($this->records === null) {
            return null;
        }

        foreach ($scopes as $scope) {
            $parent = $this->records->find($scope, $integration, $platformId)?->getParentPlatformId();

            if ($parent !== null && $parent !== '') {
                return $parent;
            }
        }

        return null;
    }

    /**
     * The parent product each of the sale's lines names, by the line's
     * product id.
     *
     * @return array<string, string>
     */
    protected static function parentsNamedBy(SaleInitialized $sale): array
    {
        $parents = [];

        foreach ($sale->getTransactionDetails() as $line) {
            $platformId = ProductSaleLinks::productIdOf($line);
            $parent = ProductSaleLinks::parentIdOf($line);

            if ($platformId !== null && $parent !== null) {
                $parents[$platformId] = $parent;
            }
        }

        return $parents;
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
