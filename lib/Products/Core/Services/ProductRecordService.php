<?php

namespace Siren\Products\Core\Services;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Models\StoreProduct;
use Siren\Core\Exceptions\UnitOfWorkFailedException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Core\Services\OccurredAtContext;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Kinds\ProductRecordKind;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Support\ProductNameKey;
use Siren\StoreRecords\Core\Events\StoreIdentityRecorded;
use Siren\StoreRecords\Core\Models\IdentityOutcome;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Writes Siren's record of a store's products from what the store reports.
 *
 * Every write path goes through it: store events, imports, inbound webhooks,
 * owner imports and sale lines. One store listing is one identity, found by
 * its Property, integration and the store's id.
 *
 * - **An unknown listing** creates a Siren product, named from the listing,
 *   and its identity. When a Property 0 identity from before Properties
 *   already covers the same integration and store id, the new listing joins
 *   that identity's product instead, so its owners keep earning.
 * - **Never merges on its own.** A listing never joins another product
 *   because a name or SKU matches. That becomes a suggestion: each new
 *   listing, and each change to a listing's name or SKU, is announced as
 *   {@see StoreIdentityRecorded}, and the shared suggestion runner checks it.
 * - **Renames.** A store rename changes the listing's name. It renames the
 *   Siren product only while that product has one live listing, so a
 *   product sold on several stores keeps the name the merchant knows. A
 *   product still called by its placeholder, such as "Product #77" from an
 *   owner row, takes the first name a store reports.
 * - **Order.** A store change older than the last one Siren applied to a
 *   listing is ignored, so a late update can't undo a delete or a rename.
 *   It still counts as seeing the listing.
 * - **Removals.** A store delete marks the listing removed. Siren's product
 *   and its owners stay.
 */
class ProductRecordService
{
    /**
     * The modified time of a listing no store change has reached yet, such
     * as one Siren learned from a sale or an owner row. Any store change is
     * newer.
     */
    public const NO_STORE_CHANGE_YET = '1970-01-02 00:00:00';

    /**
     * How long before an import's start a listing must have last been seen
     * for the import's prune to mark it removed. A connected site's clock
     * starts the import and Siren Cloud's clock marks listings seen, so the
     * margin keeps a clock that runs ahead from removing listings the
     * import did see. A listing it spares is caught by the next resync.
     */
    public const PRUNE_MARGIN_SECONDS = 3600;

    public function __construct(
        protected ProductDatastore $products,
        protected ProductIdentityDatastore $identities,
        protected UnitOfWork $unitOfWork,
        protected DateFormatterService $dates,
        protected LoggerStrategy $logger,
        protected ?EventStrategy $events = null
    ) {
    }

    /**
     * Records a product a store reported as created, updated or imported.
     *
     * @return ProductIdentity|null The listing, or null when the store gave no id.
     * @throws DatastoreErrorException
     */
    public function record(int $propertyId, StoreProduct $product): ?ProductIdentity
    {
        $platformId = Fields::platformIdOrNull($product->getPlatformId());

        if ($platformId === null || $product->getIntegration() === '') {
            return null;
        }

        $changedAt = $product->getChangedAt() ?? new DateTimeImmutable();
        $existing = $this->find($propertyId, $product->getIntegration(), $platformId);

        if ($existing === null) {
            return $this->announce(null, $this->createListing($propertyId, $product->getIntegration(), $platformId, [
                'name' => self::name($product->getName()),
                'nameKey' => ProductNameKey::of($product->getName()),
                'sku' => self::sku($product->getSku()),
                'parentPlatformId' => self::parentOf($product->getParentPlatformId(), $platformId),
                Fields::DELETED => $product->isOffered() ? 0 : 1,
                Fields::DATE_MODIFIED => $this->dateString($changedAt),
                'lastSeenAt' => $this->now(),
            ], $product->getName()));
        }

        return $this->announce($existing, $this->apply($existing, $product, $changedAt));
    }

    /**
     * Records a listing Siren learned of without a store event, such as from
     * a sale line or an owner row, when it isn't known yet. A known listing
     * is returned as it is, apart from counting as seen when the caller saw
     * it in the store.
     *
     * A variation's parent, when the caller knows it, is kept on a new
     * listing and on a known one that has none yet. The store's own word,
     * from a store event or import, is never overwritten here.
     *
     * @param string $name The name to give a new product, such as the sale line's.
     * @param bool $seen Whether the store itself just confirmed the listing, as a sale does.
     * @param string|null $parentPlatformId The store's id for the variation's parent product, or null.
     * @param bool $announce False to create a missing listing without announcing it, as a back-fill
     *        over old sales does, so no merge suggestion is written on its behalf.
     * @return ProductIdentity|null Null when there is no store id.
     * @throws DatastoreErrorException
     */
    public function ensure(int $propertyId, string $integration, string $platformId, string $name, string $sku = '', bool $seen = true, ?string $parentPlatformId = null, bool $announce = true): ?ProductIdentity
    {
        $platformId = Fields::platformIdOrNull($platformId);

        if ($platformId === null || $integration === '') {
            return null;
        }

        $parentPlatformId = self::parentOf($parentPlatformId, $platformId);

        $existing = $this->find($propertyId, $integration, $platformId);

        if ($existing !== null) {
            $changes = $seen ? ['lastSeenAt' => $this->now()] : [];

            if ($parentPlatformId !== null && $existing->getParentPlatformId() === null) {
                $changes['parentPlatformId'] = $parentPlatformId;
            }

            return $changes === [] ? $existing : $this->updateListing($existing, $changes);
        }

        $created = $this->createListing($propertyId, $integration, $platformId, [
            'name' => self::name($name),
            'nameKey' => ProductNameKey::of($name),
            'sku' => self::sku($sku),
            'parentPlatformId' => $parentPlatformId,
            Fields::DELETED => 0,
            Fields::DATE_MODIFIED => self::NO_STORE_CHANGE_YET,
            'lastSeenAt' => $seen ? $this->now() : null,
        ], $name);

        return $announce ? $this->announce(null, $created) : $created;
    }

    /**
     * Names a listing that has no name of its own yet, such as one carried
     * over from an owner row, and its product while the product is still
     * called by its placeholder.
     *
     * @throws DatastoreErrorException
     */
    public function nameListing(ProductIdentity $listing, string $name): ProductIdentity
    {
        $name = self::name($name);

        if ($name === '' || $listing->getName() !== '') {
            return $listing;
        }

        $this->identities->update($listing->getId(), ['name' => $name, 'nameKey' => ProductNameKey::of($name)]);
        $this->nameIfUnnamed($listing->getProductId(), (string) $listing->getPlatformId(), $name);

        return $this->announce($listing, $this->reread($listing));
    }

    /**
     * Writes a listing's own columns, such as when an import carries over
     * when the store last sent it.
     *
     * @param array<string, mixed> $changes
     * @throws DatastoreErrorException
     */
    public function updateListing(ProductIdentity $listing, array $changes): ProductIdentity
    {
        if ($changes !== []) {
            $this->identities->update($listing->getId(), $changes);
        }

        return $this->reread($listing);
    }

    /**
     * Marks a listing the store deleted for good as removed. A delete for a
     * listing Siren never knew changes nothing.
     *
     * @throws DatastoreErrorException
     */
    public function remove(int $propertyId, string $integration, string $platformId, ?DateTimeInterface $changedAt = null): ?ProductIdentity
    {
        $platformId = Fields::platformIdOrNull($platformId);
        $existing = $platformId === null ? null : $this->find($propertyId, $integration, $platformId);

        if ($existing === null) {
            return null;
        }

        $changedAt ??= new DateTimeImmutable();

        if ($this->isOlderThanApplied($existing, $changedAt) || $existing->isDeleted()) {
            return $existing;
        }

        $this->identities->update($existing->getId(), [
            Fields::DELETED => 1,
            Fields::DATE_MODIFIED => $this->dateString($changedAt),
        ]);

        return $this->reread($existing);
    }

    /**
     * Marks the integration's live listings at a store that an import didn't
     * see as removed: those last seen more than
     * {@see self::PRUNE_MARGIN_SECONDS} before the import started. A listing
     * nothing has seen yet, such as one carried over from an owner row,
     * counts as unseen.
     *
     * @return int How many listings it marked.
     * @throws DatastoreErrorException
     */
    public function pruneUnseen(int $propertyId, string $integration, DateTimeInterface $importStartedAt): int
    {
        $before = DateTime::createFromInterface($importStartedAt)->modify('-' . self::PRUNE_MARGIN_SECONDS . ' seconds');
        $scope = [
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $propertyId],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $integration],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ];

        $unseen = [
            ...$this->listings([...$scope, ['column' => 'lastSeenAt', 'operator' => '<', 'value' => $this->dateString($before)]]),
            ...$this->listings([...$scope, ['column' => 'lastSeenAt', 'operator' => 'IS NULL', 'value' => []]]),
        ];

        foreach ($unseen as $identity) {
            $this->identities->update($identity->getId(), [Fields::DELETED => 1]);
        }

        return count($unseen);
    }

    /**
     * A variation's parent as a listing keeps it: null for none, for `0`,
     * and for a product named as its own parent.
     */
    public static function parentOf(?string $parentPlatformId, string $platformId): ?string
    {
        $parentPlatformId = Fields::platformIdOrNull($parentPlatformId);

        return $parentPlatformId === null || $parentPlatformId === '0' || $parentPlatformId === $platformId ? null : $parentPlatformId;
    }

    /**
     * The listing at a store, by its key, or null.
     */
    public function find(int $propertyId, string $integration, string $platformId): ?ProductIdentity
    {
        return $this->listings([
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $propertyId],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $integration],
            ['column' => Fields::PLATFORM_ID, 'operator' => '=', 'value' => $platformId],
        ], 1)[0] ?? null;
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @param positive-int|null $limit
     * @return list<ProductIdentity>
     */
    protected function listings(array $clauses, ?int $limit = null): array
    {
        return array_values(array_filter(
            $this->identities->andWhere($clauses, $limit),
            fn ($identity) => $identity instanceof ProductIdentity
        ));
    }

    /**
     * Applies a store change to a listing Siren knows.
     *
     * @throws DatastoreErrorException
     */
    protected function apply(ProductIdentity $identity, StoreProduct $product, DateTimeInterface $changedAt): ProductIdentity
    {
        if ($this->isOlderThanApplied($identity, $changedAt)) {
            $this->identities->update($identity->getId(), ['lastSeenAt' => $this->now()]);

            return $identity;
        }

        $name = self::name($product->getName());
        $renamed = $name !== '' && $name !== $identity->getName();
        $changes = [
            Fields::DELETED => $product->isOffered() ? 0 : 1,
            'sku' => self::sku($product->getSku()),
            'parentPlatformId' => self::parentOf($product->getParentPlatformId(), (string) $identity->getPlatformId()),
            Fields::DATE_MODIFIED => $this->dateString($changedAt),
            'lastSeenAt' => $this->now(),
        ];

        if ($renamed) {
            $changes['name'] = $name;
            $changes['nameKey'] = ProductNameKey::of($name);
        }

        $this->identities->update($identity->getId(), $changes);

        if ($renamed && $this->isOnlyLiveListing($identity, $product->isOffered())) {
            $this->products->update($identity->getProductId(), ['name' => $name]);
        } elseif ($renamed) {
            $this->nameIfUnnamed($identity->getProductId(), (string) $identity->getPlatformId(), $name);
        }

        return $this->reread($identity);
    }

    /**
     * Tells the shared store record services about a listing that is new, or
     * whose name or SKU changed, or that the store restored, so its merge
     * suggestions are brought up to date. Nothing listens on a connected
     * site, which keeps no products.
     *
     * @param ProductIdentity|null $before The listing before the change, or null for a new one.
     */
    protected function announce(?ProductIdentity $before, ProductIdentity $after): ProductIdentity
    {
        if ($this->events === null) {
            return $after;
        }

        $result = $before === null ? IdentityOutcome::CREATED : IdentityOutcome::UPDATED;
        $fact = new StoreFact(
            $after->getPropertyId(),
            $after->getIntegration(),
            $after->getPlatformId(),
            ['name' => $after->getName(), 'sku' => $after->getSku()],
            $after->isDeleted()
        );

        try {
            $this->events->broadcast(new StoreIdentityRecorded(new IdentityOutcome(ProductRecordKind::KIND, $result, $after, $before, $fact)));
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not announce a store product it recorded.', ['reason' => $e->getMessage()]);
        }

        return $after;
    }

    /**
     * The listing as it is stored now.
     */
    protected function reread(ProductIdentity $identity): ProductIdentity
    {
        $read = $this->identities->find($identity->getId());

        return $read instanceof ProductIdentity ? $read : $identity;
    }

    /**
     * Creates a listing, and its product unless a Property 0 listing of the
     * same store id already has one. When another request created the same
     * listing first, the winner's row is used.
     *
     * @param array<string, mixed> $fields The listing's own fields.
     * @throws DatastoreErrorException
     */
    protected function createListing(int $propertyId, string $integration, string $platformId, array $fields, string $reportedName): ProductIdentity
    {
        try {
            return $this->unitOfWork->run(function () use ($propertyId, $integration, $platformId, $fields, $reportedName): ProductIdentity {
                $productId = $this->joinableProductId($propertyId, $integration, $platformId);

                if ($productId === null) {
                    $productId = $this->createProduct($reportedName, $platformId)->getId();
                } else {
                    $this->nameIfUnnamed($productId, $platformId, $reportedName);
                }

                /** @var ProductIdentity $identity */
                $identity = $this->identities->create([
                    ...$fields,
                    'productId' => $productId,
                    Fields::PROPERTY_ID => $propertyId,
                    Fields::INTEGRATION => $integration,
                    Fields::PLATFORM_ID => $platformId,
                ]);

                return $identity;
            });
        } catch (DuplicateEntryException|UnitOfWorkFailedException $e) {
            $winner = $this->find($propertyId, $integration, $platformId);

            if ($winner === null) {
                throw new DatastoreErrorException(\esc_html('Siren could not record the store product ' . $integration . ' ' . $platformId . '.'), 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            return $winner;
        }
    }

    /**
     * The product of a Property 0 listing that covers this one, from before
     * Properties. Property 0 listings join nothing.
     */
    protected function joinableProductId(int $propertyId, string $integration, string $platformId): ?int
    {
        if ($propertyId === Fields::EVERY_PROPERTY) {
            return null;
        }

        return $this->find(Fields::EVERY_PROPERTY, $integration, $platformId)?->getProductId();
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function createProduct(string $name, string $platformId): Product
    {
        $name = self::name($name);

        /** @var Product $product */
        $product = $this->products->create(['name' => $name !== '' ? $name : self::placeholderName($platformId)]);

        return $product;
    }

    /**
     * Gives a product still called by its placeholder, such as one carried
     * over from an owner row, the first name a store reports for it.
     *
     * @throws DatastoreErrorException
     */
    protected function nameIfUnnamed(int $productId, string $platformId, string $name): void
    {
        $name = self::name($name);

        if ($name === '') {
            return;
        }

        /** @var Product $product */
        $product = $this->products->find($productId);

        if ($product->getName() === '' || $product->getName() === self::placeholderName($platformId)) {
            $this->products->update($productId, ['name' => $name]);
        }
    }

    /**
     * Whether this listing is the product's only live one, as it stands
     * after the change.
     */
    protected function isOnlyLiveListing(ProductIdentity $identity, bool $isLive): bool
    {
        if (!$isLive) {
            return false;
        }

        $others = $this->identities->countAndWhere([
            ['column' => 'productId', 'operator' => '=', 'value' => $identity->getProductId()],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ['column' => Fields::ID, 'operator' => '!=', 'value' => $identity->getId()],
        ]);

        return $others === 0;
    }

    protected function isOlderThanApplied(ProductIdentity $identity, DateTimeInterface $changedAt): bool
    {
        return $changedAt->getTimestamp() < $identity->getModifiedDate()->getTimestamp();
    }

    protected function now(): string
    {
        return $this->dateString(OccurredAtContext::recordNow());
    }

    /**
     * A time as the tables keep it, in the server's zone, which reading a
     * row back assumes.
     */
    protected function dateString(DateTimeInterface $time): string
    {
        return (string) $this->dates->getDateStringOrNull(
            DateTime::createFromInterface($time)->setTimezone(new DateTimeZone(date_default_timezone_get()))
        );
    }

    /**
     * The name a product without one takes until a store names it.
     */
    public static function placeholderName(string $platformId): string
    {
        return 'Product #' . $platformId;
    }

    protected static function name(string $name): string
    {
        return mb_substr(trim($name), 0, Product::NAME_LENGTH, 'UTF-8');
    }

    /**
     * A SKU too long to keep is left out. It only feeds suggestions.
     */
    protected static function sku(string $sku): string
    {
        $sku = trim($sku);

        return mb_strlen($sku, 'UTF-8') <= ProductIdentity::SKU_LENGTH ? $sku : '';
    }
}
