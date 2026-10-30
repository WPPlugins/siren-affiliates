<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Service\Services\LegacyCustomerMirror;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;

/**
 * Copies every write to the older customer mapping rows into Siren's
 * customer records, through {@see LegacyCustomerMirror}, and drops an
 * opportunity's customer link when the opportunity is deleted.
 *
 * A failure is logged without any identifier and never stops the write that
 * raised it. The parity check finds what a failure missed.
 *
 * @implements CanHandle<RecordCreated|RecordDeleted>
 */
class MirrorLegacyCustomerMappings implements CanHandle
{
    public function __construct(
        protected LegacyCustomerMirror $mirror,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecordCreated|RecordDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            if ($event instanceof RecordCreated) {
                $record = $event->getRecord();

                if ($record instanceof Mapping) {
                    $this->mirror->mappingCreated($record);
                }

                return;
            }

            if ($event->getType() === Mapping::class) {
                $this->mirror->mappingDeleted($event->getIdentity());
            } elseif ($event->getType() === Opportunity::class && (int) ($event->getIdentity()['id'] ?? 0) > 0) {
                $this->mirror->opportunityDeleted((int) $event->getIdentity()['id']);
            }
        } catch (LiveMatchTakenException | DatastoreErrorException $e) {
            $this->logger->warning('A change to an older customer mapping could not be copied to Siren\'s customers.', ['error' => get_class($e)]);
        }
    }
}
