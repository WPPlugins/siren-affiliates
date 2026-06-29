<?php

namespace Siren\Conversions\Core\Listeners;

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
class ApproveTransactionConversions implements CanHandle
{
    protected ConversionDatastore $conversions;
    protected ConversionApproveService $approveService;
    protected EngagementDatastore $engagements;
    protected IncentiveConfigDatastore $config;
    protected LoggerStrategy $logger;

    public function __construct(LoggerStrategy $logger, IncentiveConfigDatastore $config, ConversionDatastore $conversions, ConversionApproveService $approveService, EngagementDatastore $engagementDatastore)
    {
        $this->logger = $logger;
        $this->config = $config;
        $this->approveService = $approveService;
        $this->conversions = $conversions;
        $this->engagements = $engagementDatastore;
    }

    /**
     * @param array $conversions
     * @return array
     */
    protected function getAutoApprovableConversions(array $conversions): array
    {
        /** @var Engagement[] $engagements */
        try {
            $engagements = $this->engagements->findMultiple(Arr::unique(Arr::pluck($conversions, 'engagementId')));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $result = [];
        foreach ($conversions as $conversion) {
            /**
             * @var ?Engagement $engagement
             */
            $engagement = Arr::find($engagements, fn(Engagement $engagement) => $engagement->getId() === $conversion->getEngagementId());

            if (!$engagement) {
                continue;
            }

            $autoApprove = (bool) $this->config->getConfig($engagement->getProgramId(), 'autoApprove', false);

            if ($autoApprove) {
                $result[] = $conversion;
            }
        }

        return $result;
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
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return;
            }

            $this->approveService->approveConversions(...$this->getAutoApprovableConversions($conversions));
        }
    }
}