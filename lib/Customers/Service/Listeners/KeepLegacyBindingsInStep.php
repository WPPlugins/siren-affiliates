<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Events\CustomerIdentitySplit;
use Siren\Customers\Core\Events\CustomersMerged;
use Siren\Customers\Service\Services\CustomerLinkService;

/**
 * After a merge or a split, puts the older collaborator bindings of the
 * customers' opportunities back in step with the customers' links, so
 * lifetime commissions read the merchant's choice.
 *
 * @implements CanHandle<CustomersMerged|CustomerIdentitySplit>
 */
class KeepLegacyBindingsInStep implements CanHandle
{
    public function __construct(
        protected CustomerLinkService $links,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CustomersMerged|CustomerIdentitySplit $event
     */
    public function handle(Event $event): void
    {
        $customerIds = $event instanceof CustomersMerged
            ? [$event->getSurvivorId()]
            : [$event->getFromId(), $event->getIntoId()];

        foreach ($customerIds as $customerId) {
            try {
                $this->links->syncLegacy($customerId);
            } catch (DatastoreErrorException $e) {
                $this->logger->warning('The older collaborator bindings of a customer could not be updated.', ['customer' => $customerId, 'error' => get_class($e)]);
            }
        }
    }
}
