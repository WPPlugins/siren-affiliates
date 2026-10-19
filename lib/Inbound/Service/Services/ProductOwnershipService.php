<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CollaboratorActiveProgramService;
use Siren\Essentials\Core\Engagements\TriggerStrategies\CollaboratorProductSold;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributesTable;

/**
 * Who owns the products an inbound order sold, as WordPress records it.
 *
 * On WordPress a merchant assigns collaborators to a product on the
 * WooCommerce, EDD or North Commerce product screen. That writes one mapping
 * per owner: `localType` collaborator, `localId` the collaborator,
 * `externalType` `wc_product` (the sale source plus `_product`), and
 * `externalId` the product id. Two things read it when the product sells:
 *
 * - The "Collaborator Product Sold" engagement trigger looks the sale's
 *   product ids up under `{source}_product` and engages each owner on the
 *   sale's opportunity.
 * - The order adapter stamps each product line with a `collaborators`
 *   attribute, the owners' ids, which the line items compiler reads when a
 *   program counts only lines the earning collaborator owns.
 *
 * Products sold through Stripe or Shopify have no product screen in Siren, so
 * Cloud keeps the same mappings under `stripe_product` and `shopify_product`,
 * keyed by the platform's product id, and this service does the adapter's
 * part for inbound orders: it stamps the owners on each product line.
 *
 * It also lets an order nobody referred pay its owners. On WordPress every
 * shopper has an opportunity from their first page view, so a royalty pays
 * on every sale of an owned product. An inbound order with no tracking id
 * has none, so when such an order sells a product whose owner is in an
 * active program that rewards product sales, a fresh opportunity is opened
 * for it. Only the owners are engaged on it, so no referral program pays.
 *
 * @see \Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter::getProductCollaborators()
 * @see \Siren\Essentials\Core\Engagements\TriggerStrategies\CollaboratorProductSold
 * @see \Siren\Incentives\Service\TransactionDetailFilters\IncludeLineItems
 */
class ProductOwnershipService
{
    /** The mapping's local type for an owner, as on WordPress. */
    public const OWNER_LOCAL_TYPE = 'collaborator';

    /** The line attribute that names a product line's owners, as on WordPress. */
    public const OWNERS_ATTRIBUTE = 'collaborators';

    /**
     * The most owners one product may have. The owners are stored on each
     * line as a JSON list in a column of {@see TransactionDetailAttributesTable::VALUE_LENGTH}
     * characters, and ten ids of any realistic size fit.
     */
    public const MAX_OWNERS = 10;

    /** The only collaborator status that earns. */
    protected const ACTIVE = 'active';

    /** Line types that are products, as the order lines record them. */
    protected const PRODUCT_TYPES = ['product', 'subscription'];

    public function __construct(
        protected MappingDatastore $mappings,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorActiveProgramService $activePrograms,
        protected OpportunityCreateOrUpdateService $opportunities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The mapping type a source's products are owned under, such as
     * `stripe_product`. It is the type the "Collaborator Product Sold"
     * trigger looks a sale's products up under.
     */
    public static function productType(string $sourceSlug): string
    {
        return $sourceSlug . '_product';
    }

    /**
     * The owners of each of the given products.
     *
     * @param string $sourceSlug The inbound source, such as `stripe`.
     * @param string[] $productIds The platform's product ids.
     * @return array<string, list<int>> Owner ids by product id, ascending. Products with no owner are left out.
     */
    public function ownersByProduct(string $sourceSlug, array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter(
            array_map('strval', $productIds),
            fn(string $id): bool => $id !== '' && strlen($id) <= Mapping::EXTERNAL_ID_MAX_LENGTH
        )));

        if ($productIds === []) {
            return [];
        }

        try {
            /** @var array<int, Mapping> $mappings */
            $mappings = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => self::productType($sourceSlug)],
                ['column' => 'externalId', 'operator' => 'IN', 'value' => $productIds],
                ['column' => 'localType', 'operator' => '=', 'value' => self::OWNER_LOCAL_TYPE],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        $owners = [];

        foreach ($mappings as $mapping) {
            $owners[(string) $mapping->getExternalId()][] = $mapping->getLocalId();
        }

        foreach ($owners as $productId => $ids) {
            $ids = array_values(array_unique($ids));
            sort($ids);
            $owners[$productId] = $ids;
        }

        return $owners;
    }

    /**
     * Stamps each product line with its product's owners.
     *
     * Every product line that names a product gets the attribute, empty when
     * the product has no owner, as the WooCommerce adapter writes it. Lines
     * that name no product, such as shipping or "Other items", are left as
     * they are.
     *
     * @param string $sourceSlug The inbound source.
     * @param array<int, array<string, mixed>> $lines The order's lines.
     * @return array<int, array<string, mixed>>
     */
    public function withOwners(string $sourceSlug, array $lines): array
    {
        $productIds = [];

        foreach ($lines as $line) {
            $productId = $this->productIdOf($line);

            if ($productId !== null) {
                $productIds[] = $productId;
            }
        }

        if ($productIds === []) {
            return $lines;
        }

        $owners = $this->ownersByProduct($sourceSlug, $productIds);

        foreach ($lines as $index => $line) {
            $productId = $this->productIdOf($line);

            if ($productId === null) {
                continue;
            }

            $attributes = is_array($line['attributes'] ?? null) ? $line['attributes'] : [];
            $attributes[self::OWNERS_ATTRIBUTE] = $this->storable($owners[$productId] ?? []);
            $lines[$index]['attributes'] = $attributes;
        }

        return $lines;
    }

    /**
     * Whether the lines sell a product whose owner a program would pay now:
     * an active owner in an active program that rewards product sales.
     *
     * @param array<int, array<string, mixed>> $lines Lines stamped by {@see self::withOwners()}.
     */
    public function paysAnOwner(array $lines): bool
    {
        $ownerIds = [];

        foreach ($lines as $line) {
            $owners = $line['attributes'][self::OWNERS_ATTRIBUTE] ?? null;

            if ($this->productIdOf($line) === null || !is_array($owners)) {
                continue;
            }

            foreach ($owners as $ownerId) {
                $ownerIds[] = (int) $ownerId;
            }
        }

        $ownerIds = array_values(array_unique(array_filter($ownerIds, fn(int $id): bool => $id > 0)));

        if ($ownerIds === []) {
            return false;
        }

        try {
            $collaborators = $this->collaborators->findMultiple($ownerIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        foreach ($collaborators as $collaborator) {
            if (!$collaborator instanceof Collaborator || $collaborator->getStatus() !== self::ACTIVE) {
                continue;
            }

            if ($this->activePrograms->getActiveProgramIds(CollaboratorProductSold::getId(), $collaborator->getId()) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Opens an opportunity for an order nobody referred, so its owners can be
     * engaged on it.
     *
     * @return int The opportunity id.
     */
    public function openOpportunity(): int
    {
        return $this->opportunities->createOrUpdateOpportunity(null)->getId();
    }

    /**
     * The product id a line sells, or null for a line that is not a product
     * or names none.
     *
     * @param mixed $line
     */
    protected function productIdOf($line): ?string
    {
        if (!is_array($line) || !in_array($line['type'] ?? null, self::PRODUCT_TYPES, true)) {
            return null;
        }

        $productId = $line['externalId'] ?? null;

        if (is_int($productId)) {
            $productId = (string) $productId;
        }

        return is_string($productId) && $productId !== '' ? $productId : null;
    }

    /**
     * The owner ids as many as fit in the attribute column once stored as
     * JSON. The admin screen caps a product at {@see self::MAX_OWNERS}, so
     * this only trims mappings written some other way.
     *
     * @param list<int> $owners
     * @return list<int>
     */
    protected function storable(array $owners): array
    {
        while ($owners !== [] && strlen((string) json_encode($owners)) > TransactionDetailAttributesTable::VALUE_LENGTH) {
            array_pop($owners);
        }

        return $owners;
    }
}
