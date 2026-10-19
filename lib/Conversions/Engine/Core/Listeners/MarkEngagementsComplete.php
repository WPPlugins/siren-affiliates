<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionApproveService;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;

/**
 * @extends CanHandle<TransactionCompleted>
 */
class MarkEngagementsComplete implements CanHandle
{
    protected ConversionDatastore $conversions;
    protected ConversionApproveService $approveService;
    protected EngagementDatastore $engagements;
    protected IncentiveConfigDatastore $config;
    protected LoggerStrategy $logger;

    public function __construct(LoggerStrategy $logger, IncentiveConfigDatastore $config, ConversionDatastore $conversions, EngagementDatastore $engagementDatastore)
    {
        $this->logger = $logger;
        $this->config = $config;
        $this->conversions = $conversions;
        $this->engagements = $engagementDatastore;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if ($event instanceof TransactionCompleted) {
            $transaction = $event->getTransaction();

            /** @var Conversion[] $conversions */
            try {
                $conversions = $this->conversions->andWhere([
                    ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()]
                ]);

                $engagements = $this->engagements->findMultiple(Arr::unique(Arr::pluck($conversions, 'engagementId')));

                foreach($engagements as $engagement){
                    $this->engagements->update($engagement->getId(), ['status' => 'complete']);
                }
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return;
            }
        }
    }
}