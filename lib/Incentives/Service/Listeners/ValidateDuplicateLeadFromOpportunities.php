<?php

namespace Siren\Incentives\Service\Listeners;

use DateInterval;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Events\LeadDuplicationCheckRequested;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;

/**
 * @extends CanHandle<LeadDuplicationCheckRequested>
 */
class ValidateDuplicateLeadFromOpportunities implements CanHandle
{
    public function __construct(
        protected ConversionDatastore $conversionDatastore,
        protected DateFormatterService $dateFormatter,
        protected EngagementDatastore $engagementDatastore,
        protected IncentiveConfigDatastore $incentiveConfigDatastore,
        protected LoggerStrategy $logger
    )
    {

    }

    public function handle(Event $event): void
    {

        try {
            // Extract data from the event
            $opportunityId = $event->opportunityId;
            $programId = $event->programId;
            $currentEngagement = $event->currentEngagement;

            // Get all engagements for this opportunity and program
            $engagements = $this->engagementDatastore->andWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
                ['column' => 'id', 'operator' => '!=', 'value' => $currentEngagement],
            ]);

            if (empty($engagements)) {
                return;
            }

            // Get all engagement IDs
            $engagementIds = array_map(fn(Engagement $e) => $e->getId(), $engagements);

            // Build the where conditions for conversions
            $whereConditions = [
                ['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds],
                ['column' => 'type', 'operator' => '=', 'value' => 'lead']
            ];
            // Get program expiration time
            $requalificationDays = (int)$this->incentiveConfigDatastore->getConfig($programId, 'leadRequalificationDays', null);

            // If there's an expiration time, only check recent conversions
            if ($requalificationDays) {
                $dateTime = new DateTime();
                $dateTime->sub(new DateInterval("P{$requalificationDays}D"));
                $cutoffDate = $this->dateFormatter->getDateStringOrNull($dateTime);

                if ($cutoffDate) {
                    $whereConditions[] = ['column' => 'dateCreated', 'operator' => '>', 'value' => $cutoffDate];
                }
            }

            // Check if any lead conversions exist
            $conversions = $this->conversionDatastore->andWhere($whereConditions);


            $event->setHasDuplicateLead(!empty($conversions));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}