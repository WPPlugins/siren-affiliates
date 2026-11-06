<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Services\ProductRecordService;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Siren\StoreRecords\Service\Services\StoreIntegrations;

/**
 * Finds the product a recipe's `products` entry names, and the
 * collaborators it names as owners, for both the preview and the import.
 *
 * An entry names its product one of two ways. With the store's own id
 * (`platformId` and `integration`, and `propertyId` for a store on Siren
 * Cloud) it names one listing, and that listing can be created when Siren
 * doesn't have it yet. With only a `sku` it names whichever product a store
 * listed under that SKU, narrowed to one store or integration when the entry
 * names them. A SKU two different products share names neither, and the
 * entry is refused rather than guessed. Merged products are followed to the
 * one that stands.
 *
 * Owners are named by a collaborator's email, referral code, ID, or the
 * recipe key of a collaborator the same recipe adds. One that can't be
 * found is a problem on the entry.
 */
class RecipeProducts
{
    /** The product exists. */
    public const EXISTING = 'existing';

    /** The listing doesn't exist yet and the entry names enough to create it. */
    public const NEW = 'new';

    /** Nothing matches and nothing can be created. */
    public const MISSING = 'missing';

    /** The SKU matches more than one product. */
    public const AMBIGUOUS = 'ambiguous';

    public function __construct(
        protected ProductIdentityDatastore $identities,
        protected ProductCatalog $catalog,
        protected ProductRecordService $records,
        protected StoreIntegrations $stores,
        protected CollaboratorDatastore $collaborators,
        protected TrackingCodeService $codes
    ) {
    }

    /**
     * What the entry names: its state, the product ID when it exists, and
     * why it can't be applied when it can't.
     *
     * @param array<mixed> $entry
     * @return array{state: string, productId: int|null, problem: string|null}
     * @throws DatastoreErrorException
     */
    public function match(array $entry): array
    {
        $platformId = self::text($entry['platformId'] ?? null);
        $integration = self::text($entry['integration'] ?? null);
        $propertyId = is_int($entry['propertyId'] ?? null) ? $entry['propertyId'] : Fields::EVERY_PROPERTY;

        if ($platformId !== null && $integration !== null) {
            $listing = $this->records->find($propertyId, $integration, $platformId);

            if ($listing !== null) {
                $product = $this->catalog->survivorOf($listing->getProductId());

                if ($product !== null) {
                    return ['state' => self::EXISTING, 'productId' => $product->getId(), 'problem' => null];
                }
            }

            if (!$this->stores->runs($propertyId, $integration)) {
                return ['state' => self::MISSING, 'productId' => null, 'problem' => sprintf('This store does not run the %s integration, so the product can\'t be added to it.', $integration)];
            }

            return ['state' => self::NEW, 'productId' => null, 'problem' => null];
        }

        $sku = self::text($entry['sku'] ?? null);

        if ($sku === null) {
            return ['state' => self::MISSING, 'productId' => null, 'problem' => 'Name the product by its SKU, or by its store\'s id and integration.'];
        }

        $productIds = $this->productIdsForSku($sku, $entry['propertyId'] ?? null, $integration);

        if ($productIds === []) {
            return ['state' => self::MISSING, 'productId' => null, 'problem' => sprintf('No store has sent a product with the SKU %s. Products come from your stores, so add it there first, or name its store\'s id to add it here.', $sku)];
        }

        if (count($productIds) > 1) {
            return ['state' => self::AMBIGUOUS, 'productId' => null, 'problem' => sprintf('The SKU %s belongs to %d different products. Name the store or the store\'s id to pick one.', $sku, count($productIds))];
        }

        return ['state' => self::EXISTING, 'productId' => $productIds[0], 'problem' => null];
    }

    /**
     * Creates the listing a new entry names, with its product.
     *
     * @param array<mixed> $entry
     * @throws DatastoreErrorException
     */
    public function create(array $entry): ?ProductIdentity
    {
        $platformId = self::text($entry['platformId'] ?? null);
        $integration = self::text($entry['integration'] ?? null);

        if ($platformId === null || $integration === null) {
            return null;
        }

        return $this->records->ensure(
            is_int($entry['propertyId'] ?? null) ? $entry['propertyId'] : Fields::EVERY_PROPERTY,
            $integration,
            $platformId,
            self::text($entry['name'] ?? null) ?? '',
            self::text($entry['sku'] ?? null) ?? '',
            false
        );
    }

    /**
     * The collaborator each owner reference names, and a problem for each
     * one that can't be found.
     *
     * @param list<mixed> $references
     * @param callable(string): ?int $idForKey The ID of a collaborator the same recipe adds, by recipe key.
     * @return array{ids: list<int>, problems: list<string>}
     * @throws DatastoreErrorException
     */
    public function owners(array $references, callable $idForKey): array
    {
        $ids = [];
        $problems = [];

        foreach ($references as $reference) {
            if (!is_array($reference)) {
                continue;
            }

            [$id, $problem] = $this->owner($reference, $idForKey);

            if ($id !== null) {
                $ids[] = $id;
            } elseif ($problem !== null) {
                $problems[] = $problem;
            }
        }

        return ['ids' => array_values(array_unique($ids)), 'problems' => $problems];
    }

    /**
     * @param array<mixed> $reference
     * @param callable(string): ?int $idForKey
     * @return array{0: int|null, 1: string|null}
     * @throws DatastoreErrorException
     */
    protected function owner(array $reference, callable $idForKey): array
    {
        $key = self::text($reference['collaboratorKey'] ?? null);

        if ($key !== null) {
            $id = $idForKey($key);

            return $id === null
                ? [null, sprintf('The owner %s is not a collaborator this import adds.', $key)]
                : [$id, null];
        }

        if (is_int($reference['collaboratorId'] ?? null)) {
            try {
                $collaborator = $this->collaborators->find($reference['collaboratorId']);

                return $collaborator instanceof Collaborator ? [$collaborator->getId(), null] : [null, sprintf('There is no collaborator %d.', $reference['collaboratorId'])];
            } catch (RecordNotFoundException $e) {
                return [null, sprintf('There is no collaborator %d.', $reference['collaboratorId'])];
            }
        }

        $email = self::text($reference['email'] ?? null);

        if ($email !== null) {
            try {
                return [$this->collaborators->getByEmail($email)->getId(), null];
            } catch (RecordNotFoundException $e) {
                return [null, sprintf('No collaborator has the email address %s.', $email)];
            }
        }

        $code = self::text($reference['referralCode'] ?? null);

        if ($code !== null) {
            $holder = $this->codes->holderOf($code);

            return $holder === null
                ? [null, sprintf('No collaborator has the referral code %s.', $code)]
                : [$holder, null];
        }

        return [null, null];
    }

    /**
     * The products listed under a SKU, followed through merges.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function productIdsForSku(string $sku, mixed $propertyId, ?string $integration): array
    {
        $clauses = [
            ['column' => 'sku', 'operator' => '=', 'value' => $sku],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ];

        if (is_int($propertyId)) {
            $clauses[] = ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $propertyId];
        }

        if ($integration !== null) {
            $clauses[] = ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $integration];
        }

        $ids = [];

        /** @var list<mixed> $listings */
        $listings = $this->identities->andWhere($clauses, 50);

        foreach ($listings as $listing) {
            if (!$listing instanceof ProductIdentity) {
                continue;
            }

            $product = $this->catalog->survivorOf($listing->getProductId());

            if ($product !== null) {
                $ids[$product->getId()] = true;
            }
        }

        return array_keys($ids);
    }

    protected static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
