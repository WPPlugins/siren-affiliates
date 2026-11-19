<?php

namespace Siren\Inbound\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Interfaces\HasProductIdFormat;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Enums\ProductIdFormat;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\MappingSetService;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Properties\Core\Events\ProductOwnersChanged;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Models\ConnectedStoreProduct;
use Siren\Properties\Core\Services\ConnectedStoreProductCatalog;
use Siren\Properties\Core\Services\PropertyService;
use Siren\StoreRecords\Core\Interfaces\IntegrationPreview;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * The products a Cloud organization sells through its inbound sources, and
 * who owns each one.
 *
 * Siren has no product catalog for Stripe or Shopify. What it has is every
 * product line it recorded from their orders, each carrying the platform's
 * product id and SKU. The catalog is built from those lines, newest first,
 * plus any product that has owners but has not sold yet, which a merchant
 * adds by its product id.
 *
 * Ownership is the same mapping WordPress writes from a product screen, one
 * row per owner under `{source}_product`, written through the one service
 * every product screen uses ({@see ProductOwnerService}), so a product has
 * up to {@see ProductOwnerService::MAX_OWNERS} owners on every platform.
 * Every read and write goes through the tenant-scoped datastores, so an
 * organization only ever sees and changes its own.
 *
 * Any of the organization's collaborators can own a product, on every
 * platform and Property. Who earns from a sale is up to the programs that run
 * on the Property and the owner's enrollment in them.
 *
 * An inbound source is kept by the Property it is connected on. Two Shopify
 * stores in one organization are two sources, `shopify@property:3` and
 * `shopify@property:9`, each with its own products and owners, under
 * `shopify_product@property:3` and `shopify_product@property:9`. A source
 * with no connection, such as one an organization has since removed, keeps
 * its plain slug. A request that names the plain slug of a source that is
 * on exactly one Property means that Property's.
 *
 * Each commerce integration of a connected property, WooCommerce, Easy
 * Digital Downloads, North Commerce, LifterLMS, LearnDash or Gravity Forms,
 * is a source of its own ({@see ConnectedStoreProductSources}), named `wc@property:5` or
 * `edd@property:5`. Its products come from the catalog the property sent, not
 * from orders, and its owners are the `edd_product@property:5` mappings the
 * property's own product panel reads and writes, so an owner set here shows in
 * the panel and one set in the panel shows here. A connected property reads Cloud's records through a cache that
 * keeps an answer for up to {@see self::PROPERTY_PANEL_DELAY_SECONDS} seconds,
 * and nothing tells it that an owner changed, so the panel can show the
 * previous owners for that long.
 *
 * With the integration preview on for the organization, each Property also
 * offers every WordPress platform it has no source for yet, such as
 * `wc@property:5`, marked `preview`. Owners set there are kept in Cloud like
 * any other, and nothing is sent to a store.
 *
 * @see ProductOwnershipService For how the engine reads ownership.
 */
class ProductOwnerCatalogService
{
    /** How many recorded product lines the catalog reads, newest first. */
    public const RECENT_LINES = 2000;

    /** The most products the catalog lists. */
    public const MAX_PRODUCTS = 500;

    /** The line attribute that holds the platform's product id. */
    protected const PRODUCT_ID_ATTRIBUTE = 'productId';

    /**
     * How long a connected property's product panel can keep showing an owner
     * Cloud has changed: the property's record cache, which an owner set in the
     * panel itself clears at once, keeps a mapping this long.
     */
    public const PROPERTY_PANEL_DELAY_SECONDS = 300;

    /** The line attribute that holds the SKU. */
    protected const SKU_ATTRIBUTE = 'sku';

    /** Platform names a merchant knows, by source slug, beside the connected platforms'. */
    protected const LABELS = [
        'stripe' => 'Stripe',
        'shopify' => 'Shopify',
    ];

    /** How many products a list answers with when the request names no page size. */
    public const DEFAULT_PER_PAGE = self::MAX_PRODUCTS;

    public function __construct(
        protected InboundSourceProviderService $sources,
        protected MappingDatastore $mappings,
        protected MappingSetService $mappingSet,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected CollaboratorDatastore $collaborators,
        protected ProductOwnershipService $ownership,
        protected LoggerStrategy $logger,
        protected ?ConnectedStoreProductSources $stores = null,
        protected ?InboundConnectionService $connections = null,
        protected ?PropertyService $properties = null,
        protected ?PropertyContextProvider $scope = null,
        protected ?ProductOwnerService $owners = null,
        protected ?EventStrategy $events = null,
        protected ?IntegrationPreview $preview = null
    ) {
        $this->owners ??= new ProductOwnerService($this->mappings, $this->mappingSet);
    }

    /**
     * Whether the request may read and change a source's products and owners.
     *
     * A member granted only some Properties reaches only the sources on them:
     * an inbound source's `shopify@property:3`, a connected site's
     * `wc@property:5`. A source on no Property, such as one whose connection
     * was removed, is the organization's and reaches only a member with no
     * Property limit. A request with no scope reaches every source.
     */
    public function reaches(string $source): bool
    {
        $scope = $this->scope?->getReadScope();

        if ($scope === null) {
            return true;
        }

        $propertyId = ForwardedBinding::propertyOf($source);

        return $propertyId !== null && in_array($propertyId, $scope, true);
    }

    /**
     * The sources a product can be owned under: the inbound sources, then
     * each connected property.
     *
     * Each names its platform (`platformLabel`, such as "Easy Digital
     * Downloads"), the Property it is on (`propertyLabel`, null for a source
     * on none), and the shape of its product ids (`productIdFormat`). A
     * source shown only for the integration preview says `preview: true`.
     *
     * @return list<array{slug: string, label: string, kind: string, platform?: string, platformLabel: string, propertyId?: int, propertyLabel: string|null, productIdFormat: string, preview?: true}>
     * @throws DatastoreErrorException
     */
    public function sources(): array
    {
        $labels = $this->propertyLabels();
        $sources = [];

        foreach ($this->inboundSources() as $source) {
            $label = self::labelFor($source['platform']);

            if ($source['propertyId'] !== null && count($labels) > 1 && isset($labels[$source['propertyId']])) {
                $label .= ', ' . $labels[$source['propertyId']];
            }

            $row = ['slug' => $source['slug'], 'label' => $label, 'kind' => 'inbound', 'platform' => $source['platform'], 'platformLabel' => self::labelFor($source['platform'])];

            if ($source['propertyId'] !== null) {
                $row['propertyId'] = $source['propertyId'];
            }

            $row['propertyLabel'] = $source['propertyId'] === null ? null : ($labels[$source['propertyId']] ?? null);
            $row['productIdFormat'] = $this->productIdFormat($source['slug'])->value;
            $sources[] = $row;
        }

        $stores = $this->storeSources();

        foreach ([...$stores, ...$this->previewStoreSources($stores)] as $store) {
            $row = [
                'slug' => $store['slug'],
                'label' => $store['label'],
                'kind' => $store['kind'],
                'platform' => $store['platform'],
                'platformLabel' => self::labelFor($store['platform']),
                'propertyId' => $store['propertyId'],
                'propertyLabel' => $labels[$store['propertyId']] ?? $store['label'],
                'productIdFormat' => ConnectedStoreProductCatalog::productIdFormat($store['platform'])->value,
            ];

            if ($store['preview'] ?? false) {
                $row['preview'] = true;
            }

            $sources[] = $row;
        }

        return array_values(array_filter($sources, fn(array $row): bool => $this->reaches($row['slug'])));
    }

    /**
     * Every slug a product can be owned under, which is what a request may name.
     *
     * @return string[]
     * @throws DatastoreErrorException
     */
    public function sourceSlugs(): array
    {
        $stores = $this->storeSources();

        return array_values(array_unique([
            ...array_column($this->inboundSources(), 'slug'),
            // The plain slug names the one Property the source is on.
            ...$this->inboundSlugs(),
            ...array_column($stores, 'slug'),
            ...array_column($this->previewStoreSources($stores), 'slug'),
        ]));
    }

    /**
     * The slug a request means, with the Property an inbound source is on.
     *
     * A source's plain slug, such as `shopify`, means the Property it is
     * connected on when that is one. When several have it the caller has to
     * say which. A source no Property is connected to keeps its plain slug,
     * and so do the slugs of connected WooCommerce properties.
     *
     * @throws PropertyRequiredException When the source is on several Properties and the slug names none.
     * @throws DatastoreErrorException
     */
    public function resolveSource(string $source): string
    {
        if ($source === '' || ForwardedBinding::propertyOf($source) !== null || !in_array($source, $this->inboundSlugs(), true)) {
            return $source;
        }

        $connected = $this->connections?->connectedPropertyIds($source) ?? [];

        if (count($connected) > 1) {
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new PropertyRequiredException($connected, 'This organization sells ' . self::labelFor($source) . ' products on more than one property. Choose which property these products are for.');
        }

        return $connected === [] ? $source : ForwardedBinding::qualify($source, $connected[0]);
    }

    /**
     * Each inbound source by the Property it is connected on. A source no
     * Property is connected to is listed once, by its plain slug.
     *
     * @return list<array{slug: string, platform: string, propertyId: int|null}>
     * @throws DatastoreErrorException
     */
    protected function inboundSources(): array
    {
        $slugs = $this->inboundSlugs();
        sort($slugs);

        $sources = [];

        foreach ($slugs as $slug) {
            $connected = $this->connections?->connectedPropertyIds($slug) ?? [];

            if ($connected === []) {
                $sources[] = ['slug' => $slug, 'platform' => $slug, 'propertyId' => null];

                continue;
            }

            foreach ($connected as $propertyId) {
                $sources[] = ['slug' => ForwardedBinding::qualify($slug, $propertyId), 'platform' => $slug, 'propertyId' => $propertyId];
            }
        }

        return $sources;
    }

    /**
     * What a merchant calls each Property, by id.
     *
     * @return array<int, string>
     * @throws DatastoreErrorException
     */
    protected function propertyLabels(): array
    {
        $labels = [];

        foreach ($this->properties?->all() ?? [] as $property) {
            $labels[$property->getId()] = ConnectedStoreProductSources::labelFor($property, '');
        }

        return $labels;
    }

    /**
     * The inbound sources, such as Stripe and Shopify.
     *
     * @return string[]
     */
    public function inboundSlugs(): array
    {
        return array_values(array_filter(
            array_map('strval', $this->sources->getSlugs()),
            fn(string $slug): bool => $slug !== ''
        ));
    }

    /**
     * The shape of a source's product ids. A connected property's platform
     * has its own ({@see ConnectedStoreProductCatalog::productIdFormat()}).
     * An inbound source says what its platform does, and one that does not
     * takes any text.
     */
    public function productIdFormat(string $source): ProductIdFormat
    {
        $store = ConnectedStoreProductSources::parse($source);

        if ($store !== null) {
            return ConnectedStoreProductCatalog::productIdFormat($store['platform']);
        }

        $strategy = $this->sources->get(ForwardedBinding::unqualify($source));

        return $strategy instanceof HasProductIdFormat ? $strategy->getProductIdFormat() : ProductIdFormat::Text;
    }

    /**
     * The collaborators who may own a source's products, by name, for the
     * owner picker: anyone in the organization, whatever the source. Deleted
     * collaborators are left out, and so is anyone only invited.
     *
     * @return array{items: list<array{id: int, name: string, email: string|null, status: string|null}>, total: int}
     * @throws DatastoreErrorException
     */
    public function candidates(string $source, string $search, int $page, int $perPage): array
    {
        $clauses = [['column' => 'status', 'operator' => 'NOT IN', 'value' => ['deleted', \Siren\Collaborators\Core\Models\Collaborator::INVITED]]];
        $conditions = [['type' => 'AND', 'clauses' => $clauses]];
        $search = mb_substr(trim($search), 0, ConnectedStoreProductCatalog::MAX_SEARCH_LENGTH);

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $conditions[] = ['type' => 'OR', 'clauses' => [
                ['column' => 'fullName', 'operator' => 'LIKE', 'value' => $like],
                ['column' => 'nickname', 'operator' => 'LIKE', 'value' => $like],
                ['column' => 'email', 'operator' => 'LIKE', 'value' => $like],
            ]];
        }

        $perPage = max(1, $perPage);
        $total = $this->collaborators->countWhere($conditions);
        $items = [];

        $offset = (max(1, $page) - 1) * $perPage;

        foreach ($this->collaborators->where($conditions, $perPage, $offset > 0 ? $offset : null, 'fullName', 'ASC') as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $items[] = $this->describeOwner($collaborator);
            }
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * The connected properties, as {@see ConnectedStoreProductSources::sources()} lists them.
     *
     * @return list<array{slug: string, label: string, platform: string, kind: string, propertyId: int}>
     * @throws DatastoreErrorException
     */
    protected function storeSources(): array
    {
        return $this->stores?->sources() ?? [];
    }

    /**
     * For the integration preview, each WordPress platform on each Property
     * that isn't a source already, marked `preview`. Empty with the preview off.
     *
     * @param list<array{slug: string, label: string, platform: string, kind: string, propertyId: int}> $stores The connected properties' sources.
     * @return list<array{slug: string, label: string, platform: string, kind: string, propertyId: int, preview: bool}>
     * @throws DatastoreErrorException
     */
    protected function previewStoreSources(array $stores): array
    {
        if ($this->preview?->isOn() !== true) {
            return [];
        }

        $known = array_flip(array_column($stores, 'slug'));
        $previews = [];

        foreach ($this->properties?->all() ?? [] as $property) {
            foreach (array_keys(CouponAliasType::WORDPRESS_PLATFORMS) as $platform) {
                $slug = ConnectedStoreProductSources::slug($platform, $property->getId());

                if (!isset($known[$slug])) {
                    $previews[] = [
                        'slug' => $slug,
                        'label' => ConnectedStoreProductSources::labelFor($property, $platform),
                        'platform' => $platform,
                        'kind' => ConnectedStoreProductSources::KIND,
                        'propertyId' => $property->getId(),
                        'preview' => true,
                    ];
                }
            }
        }

        return $previews;
    }

    /**
     * The name a merchant knows a platform by, such as "Easy Digital Downloads" for `edd`.
     */
    public static function labelFor(string $slug): string
    {
        return self::LABELS[$slug] ?? ConnectedStoreProductCatalog::PLATFORMS[$slug] ?? ucfirst($slug);
    }

    /**
     * One page of the products the organization has sold or assigned, and
     * each connected property's catalog, owned ones first, then the most
     * recently sold.
     *
     * The search matches a product's name, id or SKU, or an owner's name or
     * email, on every platform. It also narrows what is read from a
     * property's catalog, which can hold thousands of products: without one,
     * a property lists its first {@see ConnectedStoreProductCatalog::MAX_BATCH}
     * products by name, and every product that has owners.
     *
     * Naming a source lists that source only, a Property lists that
     * Property's sources only, and a platform, such as `edd`, lists that
     * platform's sources only, on every Property. Nothing is read for a source
     * left out.
     *
     * @return array{products: list<array<string, mixed>>, total: int}
     * @throws DatastoreErrorException
     */
    public function page(string $search = '', string $source = '', ?int $propertyId = null, string $platform = '', int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $products = $this->products($search, $source, $propertyId, $platform);
        $perPage = max(1, $perPage);

        return [
            'products' => array_slice($products, (max(1, $page) - 1) * $perPage, $perPage),
            'total' => count($products),
        ];
    }

    /**
     * Every product {@see self::page()} lists, up to {@see self::MAX_PRODUCTS}.
     *
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function products(string $search = '', string $source = '', ?int $propertyId = null, string $platform = ''): array
    {
        $onlyStore = $source !== '' && ConnectedStoreProductSources::parse($source) !== null;
        $wanted = fn(string $slug): bool => ($source === '' || $source === $slug)
            && ($propertyId === null || ForwardedBinding::propertyOf($slug) === $propertyId)
            && ($platform === '' || self::platformOf($slug) === $platform);
        $products = $onlyStore ? [] : array_filter($this->seenProducts(), static fn(array $product): bool => $wanted((string) $product['source']));

        foreach ($onlyStore ? [] : array_column($this->inboundSources(), 'slug') as $slug) {
            if (!$wanted($slug)) {
                continue;
            }

            /** @var array<int, Mapping> $assigned */
            $assigned = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => ProductOwnershipService::productType($slug)],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnershipService::OWNER_LOCAL_TYPE],
            ]);

            foreach ($assigned as $mapping) {
                $key = $slug . "\n" . $mapping->getExternalId();
                $products[$key] ??= $this->blank($slug, (string) $mapping->getExternalId());
            }
        }

        foreach ($this->storeSources() as $store) {
            if (!$wanted($store['slug'])) {
                continue;
            }

            foreach ($this->storeProducts($store, $search) as $key => $product) {
                $products[$key] = $product;
            }
        }

        $products = array_filter($products, fn(array $product): bool => $this->reaches((string) $product['source']));
        $products = array_values(array_filter(
            $this->withOwners(array_values($products)),
            static fn(array $product): bool => self::matches($product, $search)
        ));

        // Owned products first, then the most recently sold.
        usort($products, fn(array $a, array $b): int => [$b['owners'] !== [], $b['lastSeenLineId']] <=> [$a['owners'] !== [], $a['lastSeenLineId']]);

        return $this->described(array_slice($products, 0, self::MAX_PRODUCTS));
    }

    /**
     * Whether a product matches a search: its name, id or SKU, or one of its
     * owners' names or emails, ignoring case.
     *
     * @param array<string, mixed> $product
     */
    public static function matches(array $product, string $search): bool
    {
        $needle = mb_strtolower(trim($search));

        if ($needle === '') {
            return true;
        }

        $haystack = [$product['name'] ?? null, $product['productId'] ?? null, $product['sku'] ?? null];

        foreach (is_array($product['owners'] ?? null) ? $product['owners'] : [] as $owner) {
            $haystack[] = $owner['name'] ?? null;
            $haystack[] = $owner['email'] ?? null;
        }

        foreach ($haystack as $value) {
            if (is_string($value) && str_contains(mb_strtolower($value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The platform a source sells through, such as `edd` for `edd@property:5`.
     */
    public static function platformOf(string $source): string
    {
        return ForwardedBinding::unqualify($source);
    }

    /**
     * Products as a list answers them: with their platform's and Property's
     * names, and without what was only kept for sorting.
     *
     * @param list<array<string, mixed>> $products
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function described(array $products): array
    {
        $labels = $products === [] ? [] : $this->propertyLabels();

        return array_map(
            static function (array $product) use ($labels): array {
                unset($product['lastSeenLineId']);
                $product['platform'] = self::platformOf((string) $product['source']);
                $product['platformLabel'] = self::labelFor($product['platform']);
                // A connected property's source is named for its Property.
                $product['propertyLabel'] = $product['propertyId'] === null
                    ? null
                    : ($labels[$product['propertyId']] ?? (ConnectedStoreProductSources::parse((string) $product['source']) !== null ? $product['sourceLabel'] : null));

                return $product;
            },
            $products
        );
    }

    /**
     * One product, as {@see self::products()} lists it.
     *
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    public function product(string $source, string $productId): array
    {
        $store = ConnectedStoreProductSources::parse($source);

        if ($store !== null) {
            $row = $this->stores?->product($store['propertyId'], $store['platform'], $productId);
            $product = $this->blank($source, $productId, $this->storeLabel($source));

            if ($row !== null) {
                $product = $this->describeStoreProduct($product, $row);
            }
        } else {
            $product = $this->seenProducts()[$source . "\n" . $productId] ?? $this->blank($source, $productId);
        }

        return $this->described($this->withOwners([$product]))[0];
    }

    /**
     * Replaces a product's owners.
     *
     * @param string $source The source slug.
     * @param string $productId The platform's product id.
     * @param list<int> $collaboratorIds The new owners. Empty removes every owner.
     * @throws TooManyProductOwnersException When they are more than {@see ProductOwnerService::MAX_OWNERS}. Nothing is written.
     * @throws DatastoreErrorException
     *
     * When the owners change, the change is announced after the write
     * ({@see ProductOwnersChanged}), so it shows in each collaborator's
     * activity and the product's Property's.
     */
    public function assign(string $source, string $productId, array $collaboratorIds): void
    {
        $type = ProductOwnershipService::productType($source);
        $before = $this->events === null
            ? []
            : array_map('intval', $this->ownership->ownersByProduct($source, [$productId])[$productId] ?? []);

        /** @var ProductOwnerService $owners Set by the constructor. */
        $owners = $this->owners;
        $owners->replace($type, $productId, $collaboratorIds);

        if ($this->events === null) {
            return;
        }

        // Read again rather than trusting the request, since owners kept under
        // the source's plain type from before the Property move still count.
        $after = array_map('intval', $this->ownership->ownersByProduct($source, [$productId])[$productId] ?? []);

        $this->announceOwnerChange($source, $productId, array_diff($after, $before), array_diff($before, $after));
    }

    /**
     * Announces owners added to and taken off one product
     * ({@see ProductOwnersChanged}), so the change shows in each
     * collaborator's activity and the product's Property's. Nothing is sent
     * when neither list names anyone.
     *
     * The Product owners screen announces through {@see assign()}. A
     * connected site's product panel writes its owners through the mapping
     * routes, and Siren Cloud announces those here too.
     *
     * @param string $source The source slug, such as `shopify@property:3` or `wc@property:5`.
     * @param int[] $added
     * @param int[] $removed
     */
    public function announceOwnerChange(string $source, string $productId, array $added, array $removed): void
    {
        $added = array_values(array_unique(array_map('intval', $added)));
        $removed = array_values(array_unique(array_map('intval', $removed)));

        if ($this->events === null || ($added === [] && $removed === [])) {
            return;
        }

        $this->events->broadcast(new ProductOwnersChanged(
            $source,
            $productId,
            $this->productName($source, $productId),
            ForwardedBinding::propertyOf($source),
            $added,
            $removed
        ));
    }

    /**
     * Whether products from a platform have owners: Shopify, Stripe and each
     * WordPress platform a connected site runs.
     */
    public static function hasOwners(string $platform): bool
    {
        return isset(self::LABELS[$platform]) || isset(ConnectedStoreProductCatalog::PLATFORMS[$platform]);
    }

    /**
     * A product's name for its owners' activity, or null when Siren never saw
     * one or could not read it. The owners are already saved, so a failed
     * read only leaves the name out.
     */
    protected function productName(string $source, string $productId): ?string
    {
        try {
            $name = $this->product($source, $productId)['name'] ?? null;
        } catch (\Exception $e) {
            $this->logger->logException($e, 'Could not read the name of a product whose owners changed.');

            return null;
        }

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /**
     * The products recorded order lines sold, keyed by source and product id.
     *
     * @return array<string, array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function seenProducts(): array
    {
        $productIds = [];

        /** @var array<int, TransactionDetailAttribute> $recent */
        $recent = $this->attributes->where(
            [['type' => 'AND', 'clauses' => [['column' => 'detailKey', 'operator' => '=', 'value' => self::PRODUCT_ID_ATTRIBUTE]]]],
            self::RECENT_LINES,
            null,
            'transactionDetailId',
            'DESC'
        );

        foreach ($recent as $attribute) {
            $value = $attribute->getValue();

            if (is_string($value) && $value !== '') {
                $productIds[$attribute->getTransactionDetailId()] = $value;
            }
        }

        if ($productIds === []) {
            return [];
        }

        $lines = [];

        foreach ($this->details->findMultiple(array_keys($productIds)) as $detail) {
            if ($detail instanceof TransactionDetail) {
                $lines[$detail->getId()] = $detail;
            }
        }

        $skus = [];

        /** @var array<int, TransactionDetailAttribute> $skuAttributes */
        $skuAttributes = $lines === [] ? [] : $this->attributes->andWhere([
            ['column' => 'detailKey', 'operator' => '=', 'value' => self::SKU_ATTRIBUTE],
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => array_keys($lines)],
        ]);

        foreach ($skuAttributes as $attribute) {
            $skus[$attribute->getTransactionDetailId()] = (string) $attribute->getValue();
        }

        $sourceOf = $this->transactionSources(array_values(array_unique(array_map(
            fn(TransactionDetail $line): int => $line->getTransactionId(),
            $lines
        ))));

        $products = [];

        // Newest line first, so the first line seen names the product.
        krsort($lines);

        foreach ($lines as $lineId => $line) {
            $source = $sourceOf[$line->getTransactionId()] ?? null;

            if ($source === null) {
                continue;
            }

            $productId = $productIds[$lineId];
            $key = $source . "\n" . $productId;

            if (!isset($products[$key])) {
                $products[$key] = $this->blank($source, $productId);
                $products[$key]['name'] = $line->getName();
                $products[$key]['lastSeenLineId'] = $lineId;
            }

            $products[$key]['sku'] ??= ($skus[$lineId] ?? '') !== '' ? $skus[$lineId] : null;
            $products[$key]['lines']++;
        }

        return $products;
    }

    /**
     * The inbound source each transaction was recorded from.
     *
     * @param list<int> $transactionIds
     * @return array<int, string> Source slugs by transaction id.
     * @throws DatastoreErrorException
     */
    protected function transactionSources(array $transactionIds): array
    {
        $slugByType = [];

        foreach ($this->inboundSlugs() as $slug) {
            $slugByType[$slug . '_order'] = $slug;
        }

        if ($transactionIds === [] || $slugByType === []) {
            return [];
        }

        $sources = [];

        // An order is kept under its source's type, qualified by the Property
        // it came in through.
        $orClauses = [];

        foreach (array_keys($slugByType) as $type) {
            array_push($orClauses, ...ForwardedBinding::anyPropertyGroup('externalType', $type)['clauses']);
        }

        /** @var array<int, Mapping> $orders */
        $orders = $this->mappings->where([
            ['type' => 'AND', 'clauses' => [
                ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                ['column' => 'localId', 'operator' => 'IN', 'value' => $transactionIds],
            ]],
            ['type' => 'OR', 'clauses' => $orClauses],
        ]);

        $only = [];

        foreach ($orders as $mapping) {
            $slug = $slugByType[ForwardedBinding::unqualify($mapping->getExternalType())] ?? null;

            if ($slug === null) {
                continue;
            }

            // An order kept under the Property it came in through belongs to
            // that Property's source. A plain one, from before the move, to the
            // Property the source is on, when that is one.
            $propertyId = ForwardedBinding::propertyOf($mapping->getExternalType());

            if ($propertyId === null) {
                $only[$slug] ??= $this->connections?->connectedPropertyIds($slug) ?? [];
                $propertyId = count($only[$slug]) === 1 ? $only[$slug][0] : null;
            }

            $sources[$mapping->getLocalId()] = ForwardedBinding::qualify($slug, $propertyId);
        }

        return $sources;
    }

    /**
     * Adds each product's owners.
     *
     * @param list<array<string, mixed>> $products
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function withOwners(array $products): array
    {
        $ownerIds = [];
        $bySource = [];

        foreach ($products as $product) {
            $bySource[$product['source']][] = $product['productId'];
        }

        $owners = [];

        foreach ($bySource as $source => $productIds) {
            $owners[$source] = $this->ownership->ownersByProduct($source, $productIds);

            foreach ($owners[$source] as $ids) {
                array_push($ownerIds, ...$ids);
            }
        }

        $collaborators = [];

        foreach ($ownerIds === [] ? [] : $this->collaborators->findMultiple(array_values(array_unique($ownerIds))) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $collaborators[$collaborator->getId()] = $collaborator;
            }
        }

        foreach ($products as $index => $product) {
            $products[$index]['owners'] = array_values(array_filter(array_map(
                fn(int $id): ?array => isset($collaborators[$id]) ? $this->describeOwner($collaborators[$id]) : null,
                $owners[$product['source']][$product['productId']] ?? []
            )));
        }

        return $products;
    }

    /**
     * @return array{id: int, name: string, email: string|null, status: string|null}
     */
    protected function describeOwner(Collaborator $collaborator): array
    {
        return [
            'id' => $collaborator->getId(),
            'name' => CollaboratorDisplayName::forMerchant($collaborator),
            'email' => $collaborator->getEmail(),
            'status' => $collaborator->getStatus(),
        ];
    }

    /**
     * A product with nothing known about it beyond its id.
     *
     * @return array<string, mixed>
     */
    protected function blank(string $source, string $productId, ?string $label = null): array
    {
        return [
            'source' => $source,
            'sourceLabel' => $label ?? self::labelFor(ForwardedBinding::unqualify($source)),
            'propertyId' => ForwardedBinding::propertyOf($source),
            'productId' => $productId,
            'name' => null,
            'sku' => null,
            'productType' => null,
            'status' => null,
            'editUrl' => null,
            'lines' => 0,
            'owners' => [],
            'lastSeenLineId' => 0,
        ];
    }

    /**
     * One connected property's products to list: those the catalog finds for the
     * search, and the ones that have owners, which a product the property has
     * since deleted still is.
     *
     * @param array{slug: string, label: string, platform: string, kind: string, propertyId: int} $store
     * @return array<string, array<string, mixed>> By source and product id.
     * @throws DatastoreErrorException
     */
    protected function storeProducts(array $store, string $search): array
    {
        if ($this->stores === null) {
            return [];
        }

        $owned = [];

        /** @var array<int, Mapping> $assigned */
        $assigned = $this->mappings->andWhere([
            ['column' => 'externalType', 'operator' => '=', 'value' => ProductOwnershipService::productType($store['slug'])],
            ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnershipService::OWNER_LOCAL_TYPE],
        ]);

        foreach ($assigned as $mapping) {
            $owned[(string) $mapping->getExternalId()] = true;
        }

        $products = [];

        foreach ($this->stores->products($store['propertyId'], $store['platform'], $search, $owned) as $row) {
            $products[$store['slug'] . "\n" . $row->getExternalId()] = $this->describeStoreProduct($this->blank($store['slug'], $row->getExternalId(), $store['label']), $row);
        }

        foreach (array_keys($owned) as $productId) {
            $products[$store['slug'] . "\n" . $productId] ??= $this->blank($store['slug'], (string) $productId, $store['label']);
        }

        return $products;
    }

    /**
     * A product with what the property's catalog says about it.
     *
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    protected function describeStoreProduct(array $product, ConnectedStoreProduct $row): array
    {
        return [
            'name' => $row->getName(),
            'sku' => $row->getSku(),
            'productType' => $row->getProductType(),
            'status' => $row->getStatus(),
            'editUrl' => $row->getEditUrl(),
            'parentProductId' => $row->getParentExternalId(),
        ] + $product;
    }

    /**
     * The label of a connected property's source, or the plain label of any other.
     *
     * @throws DatastoreErrorException
     */
    protected function storeLabel(string $source): string
    {
        foreach ($this->storeSources() as $store) {
            if ($store['slug'] === $source) {
                return $store['label'];
            }
        }

        return self::labelFor($source);
    }
}
