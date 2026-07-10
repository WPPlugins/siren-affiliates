<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;

/**
 * Resolves obligation ids from coordinates that don't live on the obligations table itself.
 *
 * `obligations` rows carry collaboratorId, status, awardType, payoutId — useful for the common
 * "what does this collaborator owe" queries, but not enough for "what was owed because of this
 * specific customer's activity." Customer/opportunity context lives upstream on the engagement
 * (engagements.opportunityId), reachable only by walking
 * `engagement -> conversion (engagementId) -> obligation (conversion.obligationId)`.
 *
 * This service does that walk in one place so callers — the `?opportunityId=` filter on
 * GET /obligations, the customer-collaborator unbind cascade, anywhere else this lineage is
 * useful — don't reinvent it. Returned ids are intersected with whatever other filters the caller
 * layers on top (status, payoutId, etc.) via the existing FilterMiddleware.
 */
class ObligationLookupService
{
    protected EngagementDatastore $engagements;
    protected ConversionDatastore $conversions;
    protected LoggerStrategy $logger;

    public function __construct(
        EngagementDatastore $engagements,
        ConversionDatastore $conversions,
        LoggerStrategy $logger
    ) {
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $logger;
    }

    /**
     * Returns the set of obligation ids whose engagement lineage matches the given
     * (opportunity, collaborator) coordinates. Empty array means no obligations exist for the
     * pair (caller should short-circuit the surrounding query, since `id IN ()` is invalid SQL).
     *
     * @param int $opportunityId
     * @param int|null $collaboratorId Optional narrowing; omit to get every collaborator's obligations
     *                                 against the opportunity.
     * @return int[]
     */
    public function findIdsForOpportunity(int $opportunityId, ?int $collaboratorId = null): array
    {
        try {
            $engagementCriteria = [
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ];

            if ($collaboratorId !== null) {
                $engagementCriteria[] = ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId];
            }

            $engagements = $this->engagements->andWhere($engagementCriteria);

            if (empty($engagements)) {
                return [];
            }

            $engagementIds = Arr::map($engagements, fn($e) => $e->getId());

            $conversions = $this->conversions->andWhere([
                ['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds],
            ]);

            if (empty($conversions)) {
                return [];
            }

            $obligationIds = [];
            foreach ($conversions as $conversion) {
                $obligationId = $conversion->getObligationId();
                if ($obligationId !== null) {
                    $obligationIds[] = (int) $obligationId;
                }
            }

            return array_values(array_unique($obligationIds));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }
}
