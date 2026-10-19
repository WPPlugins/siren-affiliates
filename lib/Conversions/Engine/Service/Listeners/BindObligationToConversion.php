<?php

namespace Siren\Conversions\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Obligations\Core\Events\ObligationIssued;

/**
 * @extends CanHandle<ObligationIssued>
 */
class BindObligationToConversion implements CanHandle
{
    protected LoggerStrategy $logger;
    protected ConversionDatastore $conversions;

    public function __construct(LoggerStrategy $logger, ConversionDatastore $datastore)
    {
        $this->conversions = $datastore;
        $this->logger = $logger;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if(!$event instanceof ObligationIssued){
            return;
        }

        $conversionId = $event->getConversionId();
        if ($conversionId === null) {
            // Some flows (e.g. distribution allocations) issue obligations
            // that aren't tied to a conversion. Nothing to bind here.
            return;
        }

        $this->conversions->update($conversionId, [
            'obligationId' => $event->getObligation()->getId()
        ]);
    }
}