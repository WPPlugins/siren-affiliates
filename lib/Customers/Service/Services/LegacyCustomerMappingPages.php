<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Walks every opportunity's older customer rows, a page at a time in
 * opportunity order: the store ids that name a shopper and the bindings to
 * collaborators. The import and the parity check both read through it.
 */
class LegacyCustomerMappingPages
{
    public const PAGE_SIZE = 500;

    public function __construct(protected MappingDatastore $mappings)
    {
    }

    /**
     * Calls `$each` once per opportunity that has customer rows, with all of
     * them.
     *
     * @param callable(int, list<Mapping>): void $each
     * @param int<1, max> $pageSize
     * @throws DatastoreErrorException
     */
    public function each(callable $each, int $pageSize = self::PAGE_SIZE): void
    {
        $cursor = 0;

        while (true) {
            $rows = Rows::of($this->mappings->andWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'localId', 'operator' => '>', 'value' => $cursor],
            ], $pageSize, null, 'localId', 'ASC'), Mapping::class);

            if ($rows === []) {
                return;
            }

            $byOpportunity = [];

            foreach ($rows as $row) {
                $byOpportunity[$row->getLocalId()][] = $row;
            }

            $full = count($rows) >= $pageSize;
            $last = (int) array_key_last($byOpportunity);

            if ($full && count($byOpportunity) > 1) {
                // The last opportunity may have more rows on the next page.
                unset($byOpportunity[$last]);
            } elseif ($full) {
                // One opportunity filled the page: read all of its rows.
                $byOpportunity[$last] = $this->rowsOf($last);
            }

            foreach ($byOpportunity as $opportunityId => $opportunityRows) {
                $customerRows = array_values(array_filter($opportunityRows, static fn (Mapping $row): bool => self::isCustomerRow($row)));

                if ($customerRows !== []) {
                    $each((int) $opportunityId, $customerRows);
                }

                $cursor = (int) $opportunityId;
            }

            if (!$full) {
                return;
            }
        }
    }

    /**
     * One opportunity's older customer rows, in the order {@see each()}
     * hands them over.
     *
     * @return list<Mapping>
     * @throws DatastoreErrorException
     */
    public function customerRowsOf(int $opportunityId): array
    {
        return array_values(array_filter($this->rowsOf($opportunityId), static fn (Mapping $row): bool => self::isCustomerRow($row)));
    }

    public static function isCustomerRow(Mapping $row): bool
    {
        return $row->getExternalType() === CustomerLinkService::BINDING_TYPE || LegacyCustomerMirror::scopeOf($row->getExternalType()) !== null;
    }

    /**
     * @return list<Mapping>
     * @throws DatastoreErrorException
     */
    protected function rowsOf(int $opportunityId): array
    {
        return Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
        ]), Mapping::class);
    }
}
