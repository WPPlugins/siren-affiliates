<?php

namespace Siren\Core\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Core\Core\Events\RelatedRecordFiltersInitiated;
use Siren\Core\Core\Models\RelatedRecordFilters;

/**
 * Narrows a list route to the records related to another record, for each
 * related-record param the request carries.
 *
 * The route lists every record when no feature adds the param it was sent,
 * as it does for any param it does not know. A lookup that finds no related
 * records, or no record to relate to, lists nothing.
 *
 * @see RelatedRecordFilters
 */
class RelatedRecordFilterService
{
    /** @var array<string, RelatedRecordFilters> */
    private array $filtersBySubject = [];

    public function __construct(private readonly EventStrategy $events)
    {
    }

    /**
     * @param class-string|string $subject What the route lists.
     * @param array<mixed> $filters The route's filters so far.
     * @return array<mixed> The filters with one id clause per related-record param the request carries.
     * @throws DatastoreErrorException
     */
    public function apply(string $subject, Request $request, array $filters): array
    {
        foreach ($this->filtersFor($subject)->all() as $param => $lookup) {
            if (!$request->hasParam($param)) {
                continue;
            }

            try {
                $ids = array_values(array_map('intval', $lookup((int) $request->getParam($param))));
            } catch (RecordNotFoundException $e) {
                $ids = [];
            }

            $filters[] = [
                'type' => 'AND',
                'clauses' => [
                    // No related records: an impossible id lists nothing.
                    $ids === []
                        ? ['column' => 'id', 'operator' => '=', 'value' => -1]
                        : ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
                ],
            ];
        }

        return $filters;
    }

    /**
     * Whether a feature narrows this route by $param, for a route that has its
     * own way to read the param when no feature does.
     *
     * @param class-string|string $subject What the route lists.
     */
    public function handles(string $subject, string $param): bool
    {
        return array_key_exists($param, $this->filtersFor($subject)->all());
    }

    private function filtersFor(string $subject): RelatedRecordFilters
    {
        if (!isset($this->filtersBySubject[$subject])) {
            $filters = new RelatedRecordFilters($subject);
            $this->events->broadcast(new RelatedRecordFiltersInitiated($filters));
            $this->filtersBySubject[$subject] = $filters;
        }

        return $this->filtersBySubject[$subject];
    }
}
