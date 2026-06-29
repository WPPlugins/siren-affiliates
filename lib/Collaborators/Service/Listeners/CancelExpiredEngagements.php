<?php

namespace Siren\Collaborators\Service\Listeners;

use DateInterval;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Models\Program;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Conversions\Core\Events\ConversionInit;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;

/**
 * @extends CanHandle<ConversionInit>
 */
class CancelExpiredEngagements implements CanHandle
{
    protected EngagementDatastore $engagements;
    protected LoggerStrategy $logger;
    protected DateFormatterService $dateFormatterService;
    protected ConfigDatastore $configDatastore;

    public function __construct(ConfigDatastore $configDatastore, EngagementDatastore $engagements, LoggerStrategy $logger, DateFormatterService $dateFormatterService)
    {
        $this->configDatastore = $configDatastore;
        $this->dateFormatterService = $dateFormatterService;
        $this->logger = $logger;
        $this->engagements = $engagements;
    }

    /**
     * @param int $opportunityId
     * @param Program $program
     * @return Engagement[]
     */
    protected function getExpiredEngagements(int $opportunityId, Program $program): array
    {
        $programExpirationTime = $this->configDatastore->getConfigValue('program', $program->getId(), 'expirationTime');

        if (!$programExpirationTime) {
            return [];
        }

        $dateTime = new DateTime();
        $dateTime->sub(new DateInterval("PT{$programExpirationTime}S"));
        $date = $this->dateFormatterService->getDateStringOrNull($dateTime);

        if (!$date) {
            return [];
        }

        try {
            return $this->engagements->andWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
                ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()],
                ['column' => 'status', 'operator' => '=', 'value' => 'active'],
                ['column' => 'dateModified', 'operator' => '<=', 'value' => $date]
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    public function handle(Event $event): void
    {
        if ($event instanceof ConversionInit) {
            $expiredEngagements = $this->getExpiredEngagements($event->getOpportunityId(), $event->getProgram());

            foreach ($expiredEngagements as $expiredEngagement) {
                $this->engagements->update($expiredEngagement->getId(), [
                    'status' => 'expired',
                ]);
            }
        }
    }
}