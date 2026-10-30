<?php

namespace Siren\Products\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Products\Core\Kinds\ProductRecordKind;
use Siren\StoreRecords\Service\Services\MergeSuggestionBackfill;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\Products\Core\Services\ProductRecordService;
use Siren\Products\Service\Services\ProductImport;

/**
 * Builds Siren's product records on a WordPress install from what it already
 * has, then reads the store's products in.
 *
 * 1. **Owners.** Each product a collaborator owns under `{integration}_product`,
 *    or under LearnDash's older `ld_course`, becomes a Siren product with a
 *    Property 0 listing, called "Product #id" until the store names it, and
 *    its owners join it. A row whose collaborator is gone is skipped. A
 *    product with more than the cap keeps the lowest ids, and the rest are
 *    logged. The mapping rows stay, so an older plugin still reads them.
 * 2. **The store's products.** An import job is queued for each active
 *    integration that can list its products. It names the products the
 *    owner rows made, adds those with no owners, and marks a listing whose
 *    product the store no longer has as removed.
 * 3. **Possible duplicates.** The shared suggestion backfill is queued for
 *    products, so products that share a SKU or a name across stores are
 *    suggested for merging.
 *
 * Past sale lines stay unlinked: they kept no product id. Running it again
 * changes nothing, because each listing is found by its key. A site
 * connected to Siren Cloud keeps no product tables, so this never runs there.
 */
class ImportProductRecords implements UpgradeRoutine
{
    /** LearnDash's older owner type, which the 3.6.263 move may have left. */
    public const OLD_LEARNDASH_TYPE = 'ld_course';

    public function __construct(
        protected MappingDatastore $mappings,
        protected CollaboratorDatastore $collaborators,
        protected ProductRecordService $records,
        protected ProductOwnerRecords $owners,
        protected ProductImport $import,
        protected LoggerStrategy $logger,
        protected ?ProductRecordKind $kind = null,
        protected ?MergeSuggestionBackfill $suggestions = null
    ) {
    }

    /**
     * The release that ships product records, as for
     * {@see CreateProductTables}.
     */
    public static function getTargetVersion(): string
    {
        return CreateProductTables::getTargetVersion();
    }

    public function up(): void
    {
        try {
            $this->importOwners();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Siren could not import product owners into its product records.');
        }

        $this->import->start();
        $this->suggestMerges();
    }

    /**
     * Queues the search for products that may be the same, over every
     * product the import carried over. The store imports check their own
     * products as they land.
     */
    protected function suggestMerges(): void
    {
        if ($this->kind === null || $this->suggestions === null) {
            return;
        }

        try {
            $this->suggestions->start($this->kind);
        } catch (\Throwable $e) {
            $this->logger->warning('Siren imported its products but could not queue the search for possible duplicates.', ['reason' => $e->getMessage()]);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function importOwners(): void
    {
        $byListing = [];

        foreach ($this->ownerRows() as $row) {
            $integration = self::integrationOf($row->getExternalType());
            $platformId = trim((string) $row->getExternalId());

            if ($integration === null || $platformId === '') {
                continue;
            }

            $byListing[$integration . "\n" . $platformId][] = $row->getLocalId();
        }

        $existing = $this->existingCollaborators(array_merge([], ...array_values($byListing)));
        $products = 0;
        $skipped = 0;

        foreach ($byListing as $key => $collaboratorIds) {
            [$integration, $platformId] = explode("\n", $key, 2);
            $known = array_values(array_intersect(array_unique($collaboratorIds), $existing));
            $skipped += count(array_unique($collaboratorIds)) - count($known);

            $listing = $this->records->ensure(0, $integration, $platformId, '', '', false);

            if ($listing === null) {
                continue;
            }

            $products++;
            $left = $this->owners->addUpToCap($listing->getProductId(), $known);

            if ($left !== []) {
                $this->logger->warning(sprintf('Product %s %s has more owners than a product can keep. These collaborators were not added: %s.', $integration, $platformId, implode(', ', $left)));
            }
        }

        if ($products > 0 || $skipped > 0) {
            $this->logger->info(sprintf('Imported the owners of %d products into Siren\'s product records. Skipped %d owner rows whose collaborator no longer exists.', $products, $skipped));
        }
    }

    /**
     * Every owner row of a product.
     *
     * @return list<Mapping>
     * @throws DatastoreErrorException
     */
    protected function ownerRows(): array
    {
        $rows = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnerService::OWNER_LOCAL_TYPE],
            ['column' => 'externalType', 'operator' => 'LIKE', 'value' => '%\_product'],
        ]);
        $older = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnerService::OWNER_LOCAL_TYPE],
            ['column' => 'externalType', 'operator' => '=', 'value' => self::OLD_LEARNDASH_TYPE],
        ]);

        return array_values(array_filter([...$rows, ...$older], fn($row) => $row instanceof Mapping));
    }

    /**
     * The integration an owner row's type names: `wc` for `wc_product`, `ld`
     * for `ld_course`. A type scoped to a Property belongs to Siren Cloud,
     * and none is expected here.
     */
    public static function integrationOf(string $type): ?string
    {
        if ($type === self::OLD_LEARNDASH_TYPE) {
            return 'ld';
        }

        if (str_contains($type, '@') || !str_ends_with($type, '_product')) {
            return null;
        }

        $integration = substr($type, 0, -strlen('_product'));

        return $integration === '' ? null : $integration;
    }

    /**
     * The ids among these that name a collaborator the site still has.
     *
     * @param list<int> $ids
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function existingCollaborators(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $found = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->collaborators->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $chunk]]) as $collaborator) {
                if ($collaborator instanceof Collaborator) {
                    $found[] = self::idOf($collaborator);
                }
            }
        }

        return $found;
    }

    protected static function idOf(Collaborator $collaborator): int
    {
        return $collaborator->getId();
    }
}
