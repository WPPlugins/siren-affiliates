<?php

namespace Siren\Mappings\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Who owns a product, the same way on every integration.
 *
 * A product's owners are the collaborators a program that rewards product
 * sales pays when the product sells. Each owner is one mapping:
 * `localType` collaborator, `localId` the collaborator, `externalType` the
 * platform's short name plus `_product` (`wc_product`, `edd_product`,
 * `nc_product`, `llms_product`, `shopify_product`, `stripe_product`), and
 * `externalId` the platform's product id. Siren Cloud keeps each Property's
 * owners under the type qualified with it, `edd_product@property:5`, and a
 * connected site's own reads and writes are qualified on their way to Cloud,
 * so the site names the plain type.
 *
 * Every product may have up to {@see self::MAX_OWNERS} owners, on every
 * platform. A product with one owner from before owners could be many reads
 * as a list of one, because each owner was always its own mapping.
 *
 * Every product screen's panel, Siren Cloud's Product owners screen and its
 * API write through {@see self::replace()}, so the cap holds everywhere.
 */
class ProductOwnerService
{
    /**
     * The most owners one product may have. Siren Cloud stamps a sale's
     * product lines with their owners as a JSON list in a column of
     * {@see \Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributesTable::VALUE_LENGTH}
     * characters, and ten ids of any realistic size fit.
     */
    public const MAX_OWNERS = 10;

    /** The mapping's local type for an owner. */
    public const OWNER_LOCAL_TYPE = 'collaborator';

    public function __construct(
        protected MappingDatastore $mappings,
        protected MappingSetService $mappingSet
    ) {
    }

    /**
     * The mapping type a platform's products are owned under, such as
     * `edd_product` for `edd`.
     */
    public static function typeFor(string $platform): string
    {
        return $platform . '_product';
    }

    /**
     * The owner ids a request names, each once, in the order named: a list,
     * or text of ids split by commas, as a product panel sends them. Anything
     * that is not a whole number of 1 or more is left out.
     *
     * @param mixed $raw
     * @return list<int>
     */
    public static function ownerIds($raw): array
    {
        if (is_string($raw)) {
            $raw = $raw === '' ? [] : explode(',', $raw);
        } elseif (is_int($raw)) {
            $raw = [$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $id) {
            if (is_string($id)) {
                $id = trim($id);
            }

            if ((is_int($id) && $id > 0) || (is_string($id) && preg_match('/^[1-9][0-9]{0,18}$/', $id) === 1)) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /**
     * The owners of one product, by collaborator id, ascending.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function owners(string $type, string $productId): array
    {
        if ($productId === '') {
            return [];
        }

        /** @var array<int, Mapping> $rows */
        $rows = $this->mappings->andWhere([
            ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $type],
            ['column' => 'localType', 'operator' => '=', 'value' => self::OWNER_LOCAL_TYPE],
        ]);

        $ids = [];

        foreach ($rows as $row) {
            $ids[$row->getLocalId()] = $row->getLocalId();
        }

        sort($ids);

        return $ids;
    }

    /**
     * Replaces a product's owners. An empty list removes every owner.
     *
     * The current owners are read first, and only what changed is written:
     * nothing when the owners are the same, each owner taken off removed on
     * their own, and each new owner added. The owners who stay are never
     * touched, so Siren Cloud's activity names only who changed. Owners are
     * taken off before new ones are added, so a product never has more than
     * {@see self::MAX_OWNERS}, even for a moment. An empty list removes every
     * owner in one delete.
     *
     * @param list<int> $collaboratorIds The new owners, each once.
     * @throws TooManyProductOwnersException When the list names more than {@see self::MAX_OWNERS}. Nothing is written.
     * @throws DatastoreErrorException When the current owners can't be read, or a write fails. Nothing is written when the read fails.
     */
    public function replace(string $type, string $productId, array $collaboratorIds): void
    {
        $collaboratorIds = self::ownerIds($collaboratorIds);

        if (count($collaboratorIds) > self::MAX_OWNERS) {
            throw new TooManyProductOwnersException(\esc_html(count($collaboratorIds)));
        }

        $current = $this->owners($type, $productId);
        $added = array_values(array_diff($collaboratorIds, $current));
        $removed = array_diff($current, $collaboratorIds);

        if ($added === [] && $removed === []) {
            return;
        }

        $row = static fn(int $collaboratorId): array => [
            'localId' => $collaboratorId,
            'localType' => self::OWNER_LOCAL_TYPE,
            'externalId' => $productId,
            'externalType' => $type,
        ];

        $product = [
            ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $type],
            ['column' => 'localType', 'operator' => '=', 'value' => self::OWNER_LOCAL_TYPE],
        ];

        if ($collaboratorIds === []) {
            // Every owner goes, in one delete.
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->mappings->deleteWhere($product);

            return;
        }

        foreach ($removed as $collaboratorId) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->mappings->deleteWhere([...$product, ['column' => 'localId', 'operator' => '=', 'value' => $collaboratorId]]);
        }

        foreach ($added as $collaboratorId) {
            $this->mappingSet->createIfMissing($row($collaboratorId));
        }
    }

    /**
     * Removes every owner of a product, such as one deleted for good.
     *
     * @throws DatastoreErrorException
     */
    public function forget(string $type, string $productId): void
    {
        $this->replace($type, $productId, []);
    }
}
