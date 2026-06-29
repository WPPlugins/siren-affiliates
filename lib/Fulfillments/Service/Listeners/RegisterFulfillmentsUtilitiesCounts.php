<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Service\Contributors\ClosureUtilitiesInfoContributor;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;

/**
 * Contributes the Fulfillments count to the Utilities info panel.
 *
 * @implements CanHandle<UtilitiesInfoRequested>
 */
class RegisterFulfillmentsUtilitiesCounts implements CanHandle
{
    public function __construct(
        protected FulfillmentDatastore $datastore,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UtilitiesInfoRequested) {
            return;
        }
        $event->addContributor(new ClosureUtilitiesInfoContributor(
            'fulfillments',
            'Fulfillments',
            fn (): array => $this->safeCount(),
        ));
    }

    /**
     * Returns the row the debug contributor should render: either a count
     * or an error message. Emitting the error inline keeps the row visible
     * in the panel (with context) instead of hiding behind a -1 sentinel
     * that renders as "-1 rows" and tells no one what broke.
     *
     * @return array{count?: int, error?: string}
     */
    protected function safeCount(): array
    {
        try {
            return ['count' => (int) $this->datastore->countAndWhere([])];
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return ['error' => $e->getMessage()];
        }
    }
}
