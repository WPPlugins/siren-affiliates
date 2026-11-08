<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Conversions\Core\Models\Conversion;

/**
 * @implements CanHandle<RefundTriggered>
 */
class CancelConversions implements CanHandle
{
    protected ConversionDatastore $conversions;
    protected LoggerStrategy $logger;
    protected EventStrategy $event;

    public function __construct(
        ConversionDatastore $conversions,
        LoggerStrategy      $logger,
        EventStrategy       $event
    )
    {
        $this->event = $event;
        $this->logger = $logger;
        $this->conversions = $conversions;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        try {
            $transactionId = $event->getTransaction()->getId();

            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]
            ]);

            foreach ($conversions as $conversion) {
                $this->cancelConversion($conversion);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    protected function cancelConversion(Conversion $conversion)
    {
        $this->conversions->update($conversion->getId(), [
            'status' => 'rejected'
        ]);

        $this->event->broadcast(new ConversionRejected($conversion, true));
    }
}