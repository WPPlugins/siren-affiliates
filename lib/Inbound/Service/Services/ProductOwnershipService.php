<?php

namespace Siren\Inbound\Service\Services;

use Siren\Products\Core\Services\ProductOwnerLookup;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CollaboratorActiveProgramService;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Essentials\Core\Engagements\TriggerStrategies\CollaboratorProductSold;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributesTable;

/**
 * Who owns the products an inbound order sold, as WordPress records it.
 *
 * On WordPress a merchant assigns collaborators to a product on the
 * WooCommerce, EDD, North Commerce, LifterLMS or LearnDash product screen,
 * or on a Gravity Forms product field. That writes
 * one mapping per owner ({@see ProductOwnerService}): `localType`
 * collaborator, `localId` the collaborator, `externalType` `wc_product` (the
 * sale source plus `_product`), and `externalId` the product id. Two things
 * read it when the product sells:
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
    public const OWNER_LOCAL_TYPE = ProductOwnerService::OWNER_LOCAL_TYPE;

    /** The line attribute that names a product line's owners, as on WordPress. */
    public const OWNERS_ATTRIBUTE = 'collaborators';

    /** The only collaborator status that earns. */
    protected const ACTIVE = 'active';

    /** Line types that are products, as the order lines record them. */
    protected const PRODUCT_TYPES = ['product', 'subscription'];

    public function __construct(
        protected MappingDatastore $mappings,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorActiveProgramService $activePrograms,
        protected OpportunityCreateOrUpdateService $opportunities,
        protected LoggerStrategy $logger,
        protected ?InboundConnectionService $connections = null,
        ?ProductOwnerLookup $productOwners = null
    ) {
        $this->productOwners = $productOwners ?? new ProductOwnerLookup($this->mappings, $this->logger);
    }

    protected ProductOwnerLookup $productOwners;

    /**
     * The mapping type a source's products are owned under, such as
     * `stripe_product`. It is the type the "Collaborator Product Sold"
     * trigger looks a sale's products up under.
     *
     * A connected property's source names its Property (`wc@property:5`), and
     * its products are owned under the type Cloud keeps that property's
     * mappings under, `wc_product@property:5`. A property's own product panel
     * writes `wc_product`, and Cloud qualifies it with the property's Property
     * on the way in.
     *
     * An inbound source's products are kept the same way, by the Property the
     * source is connected on: `shopify@property:7` owns its products under
     * `shopify_product@property:7`. Two Shopify stores in one org can then
     * give the same product id different owners.
     */
    public static function productType(string $sourceSlug): string
    {
        $propertyId = ForwardedBinding::propertyOf($sourceSlug);

        if ($propertyId === null) {
            return $sourceSlug . '_product';
        }

        return ForwardedBinding::qualify(ForwardedBinding::unqualify($sourceSlug) . '_product', $propertyId);
    }

    /**
     * The owners of each of the given products.
     *
     * @param string $sourceSlug The inbound source, such as `stripe`, or one
     *                           Property's own, such as `shopify@property:7`.
     * @param string[] $productIds The platform's product ids.
     * @return array<string, list<int>> Owner ids by product id, ascending. Products with no owner are left out.
     */
    public function ownersByProduct(string $sourceSlug, array $productIds): array
    {
        // The source's Property names the listing. A product owned before the
        // Property move reached it is still kept for every Property, and is
        // read only where that cannot widen who earns: while at most one
        // Property is connected to the source, every sale of the source is
        // that Property's.
        return $this->productOwners->ownersByProduct(
            ForwardedBinding::unqualify($sourceSlug),
            ForwardedBinding::propertyOf($sourceSlug),
            array_values(array_map('strval', $productIds)),
            $this->mayReadPlainType($sourceSlug)
        );
    }

    /**
     * The type an inbound source's products were kept under before Properties.
     */
    public static function plainProductType(string $sourceSlug): string
    {
        return ForwardedBinding::unqualify($sourceSlug) . '_product';
    }

    /**
     * Whether an owner kept under the plain type may still count for the source.
     * Only an inbound source's qualified slug asks, and only while at most one
     * Property is connected to it.
     */
    protected function mayReadPlainType(string $sourceSlug): bool
    {
        $propertyId = ForwardedBinding::propertyOf($sourceSlug);

        if ($propertyId === null || $this->connections === null) {
            return false;
        }

        $platform = ForwardedBinding::unqualify($sourceSlug);

        if (ConnectedStoreProductSources::parse($sourceSlug) !== null) {
            return false;
        }

        try {
            $connected = $this->connections->connectedPropertyIds($platform);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        return $connected === [] || $connected === [$propertyId];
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
     * JSON. Every write caps a product at {@see ProductOwnerService::MAX_OWNERS}, so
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
