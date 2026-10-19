<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;

/**
 * Resolves the engagements a conversion list must be limited to when the caller filters by a
 * coordinate that does not live on the conversions table.
 *
 * `conversions` rows carry engagementId, transactionId, obligationId, type and status. The
 * collaborator who earned a conversion and the program it was earned in live on the engagement
 * (engagements.collaboratorId, engagements.programId). This service walks that one hop so the
 * `?collaboratorId=` and `?programId=` filters on GET /conversions can be expressed as an
 * `engagementId IN (...)` clause that composes with the column filters FilterMiddleware builds.
 *
 * The walk loads every engagement of the collaborator or program. That matches how
 * {@see \Siren\Obligations\Core\Services\ObligationLookupService} resolves obligations by
 * opportunity, and it is fine at launch volumes. A collaborator with a very large number of
 * engagements would be better served by a join in the conversions datastore handler.
 */
class ConversionLookupService
{
    protected EngagementDatastore $engagements;
    protected LoggerStrategy $logger;

    public function __construct(EngagementDatastore $engagements, LoggerStrategy $logger)
    {
        $this->engagements = $engagements;
        $this->logger = $logger;
    }

    /**
     * Returns the ids of the engagements owned by the given collaborator, in the given program,
     * or both. An empty array means no engagement matches, so no conversion can match either.
     * The caller should short-circuit the surrounding query, since `IN ()` is invalid SQL.
     *
     * @param int|null $collaboratorId Limit to this collaborator's engagements.
     * @param int|null $programId Limit to engagements in this program.
     * @return int[]
     */
    public function findEngagementIds(?int $collaboratorId, ?int $programId = null): array
    {
        $criteria = [];

        if ($collaboratorId !== null) {
            $criteria[] = ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId];
        }

        if ($programId !== null) {
            $criteria[] = ['column' => 'programId', 'operator' => '=', 'value' => $programId];
        }

        if ($criteria === []) {
            return [];
        }

        try {
            $engagements = $this->engagements->andWhere($criteria);

            return array_values(array_unique(Arr::map($engagements, fn($engagement) => (int) $engagement->getId())));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }
}
