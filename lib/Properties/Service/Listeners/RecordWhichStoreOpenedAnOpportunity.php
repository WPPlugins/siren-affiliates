<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Records which store opened an opportunity, when it is opened.
 *
 * Opportunities carry no Property. A connected store's visit, lead, coupon
 * use or sale opens one with the store's Property as the write Property, so
 * Cloud notes that Property on it as `created@property:<id>`. Only that store
 * may later link its customer to the opportunity or merge it into theirs.
 * Activity a store adds later never makes it the owner, and an opportunity
 * opened by an organization-wide sender or by Cloud itself has no record.
 *
 * Runs inside the create's unit of work, so the opportunity and its record
 * land together.
 *
 * @implements CanHandle<RecordCreated>
 * @see \Siren\EventForwarding\Core\Services\ForwardedCustomerOpportunity
 */
class RecordWhichStoreOpenedAnOpportunity implements CanHandle
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected PropertyContextProvider $properties
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        $opportunity = $event->getRecord();
        $propertyId = $this->properties->getWritePropertyId();

        if (!$opportunity instanceof Opportunity || $propertyId === null) {
            return;
        }

        try {
            $this->mappings->createUnique([
                'localType' => Opportunity::MAPPING_LOCAL_TYPE,
                'localId' => $opportunity->getId(),
                'externalType' => ForwardedBinding::qualify(ForwardedBinding::CREATED_TYPE, $propertyId),
                'externalId' => (string) $opportunity->getId(),
            ]);
        } catch (DuplicateEntryException $e) {
            // Already recorded.
        }
    }
}
