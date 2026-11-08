<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;

/**
 * Works out why a recorded sale earned no conversion, from the engagements on
 * its opportunity.
 *
 * An engagement is spent by the first conversion it earns. That is the
 * attribution rule, on WordPress and on Siren Cloud: a referral pays for the
 * sale it led to, and a later purchase by the same visitor earns again only
 * when something gives the opportunity a fresh engagement first. A new
 * referral click does, a collaborator's coupon does, and so does a program
 * that binds the customer to the collaborator for repeat sales.
 *
 * Two callers ask. {@see SaleIngestionService} answers the sender of a sale
 * with the reason, and {@see SaleOutcomeAnnouncer} raises it as an event for
 * the activity notes, on every platform. Both use the codes of
 * {@see SaleIngestion}.
 */
class SaleNotAwardedReasons
{
    public function __construct(
        protected EngagementDatastore $engagements,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param list<int>|null $programIds When given, only the engagements of these programs count, such as the programs that take sales. An engagement in a program that never pays on this kind of conversion says nothing about it.
     * @return array{0: string, 1: string, 2: list<Engagement>} The reason code, the message and the engagements the reason rests on.
     */
    public function forOpportunity(int $opportunityId, ?array $programIds = null): array
    {
        try {
            $engagements = $this->engagements->getEngagementsForOpportunity($opportunityId);
        } catch (RecordNotFoundException $e) {
            $engagements = [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [SaleIngestion::REASON_NOT_AWARDED, 'The sale was recorded. No program awarded a conversion for it.', []];
        }

        $engagements = array_values($engagements);

        if ($programIds !== null) {
            $engagements = array_values(array_filter(
                $engagements,
                fn(Engagement $engagement) => in_array($engagement->getProgramId(), $programIds, true)
            ));
        }

        $statuses = array_map(fn(Engagement $engagement) => $engagement->getStatus(), $engagements);

        if ($statuses === []) {
            return [
                SaleIngestion::REASON_NO_ENGAGEMENT,
                'The sale was recorded. Nothing was awarded because no collaborator has an engagement with this visitor.',
                [],
            ];
        }

        if (in_array('active', $statuses, true)) {
            return [
                SaleIngestion::REASON_NOT_AWARDED,
                'The sale was recorded. A collaborator has an active engagement with this visitor, '
                . 'and no program awarded a conversion for this sale.',
                $this->withStatus($engagements, 'active'),
            ];
        }

        if (in_array('complete', $statuses, true)) {
            return [
                SaleIngestion::REASON_ENGAGEMENT_USED,
                'The sale was recorded. Nothing was awarded because this visitor\'s referral already earned its conversion '
                . 'on an earlier sale. A repeat purchase earns again after a new referral visit or coupon, '
                . 'or under a program that pays on repeat sales.',
                $this->withStatus($engagements, 'complete'),
            ];
        }

        return [
            SaleIngestion::REASON_ENGAGEMENT_ENDED,
            'The sale was recorded. Nothing was awarded because the engagements with this visitor have expired or been cancelled.',
            $engagements,
        ];
    }

    /**
     * @param list<Engagement> $engagements
     * @return list<Engagement>
     */
    protected function withStatus(array $engagements, string $status): array
    {
        return array_values(array_filter($engagements, fn(Engagement $engagement) => $engagement->getStatus() === $status));
    }
}
