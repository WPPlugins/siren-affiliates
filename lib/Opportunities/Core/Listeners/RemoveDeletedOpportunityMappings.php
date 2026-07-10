<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * @implements CanHandle<RecordDeleted>
 */
class RemoveDeletedOpportunityMappings implements CanHandle
{
    protected MappingDatastore $mappingDatastore;

    public function __construct(MappingDatastore $mappingDatastore)
    {
        $this->mappingDatastore = $mappingDatastore;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (Opportunity::class !== $event->getType()) {
            return;
        }

        $id = Arr::get($event->getIdentity(), 'id');

        if ($id) {
            $this->mappingDatastore->deleteMappingsForLocalId($id, Opportunity::MAPPING_LOCAL_TYPE);
        }
    }
}