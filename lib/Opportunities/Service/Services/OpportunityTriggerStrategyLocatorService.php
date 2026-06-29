<?php

namespace Siren\Opportunities\Service\Services;


use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Opportunities\Core\Events\OpportunityTriggerRegistryInitiated;
use Siren\Opportunities\Core\Interfaces\ActiveTriggerTypesDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityStrategyLocatorService;
use Siren\Opportunities\Core\Interfaces\OpportunityTriggerStrategy;
use Siren\Opportunities\Core\Registries\OpportunityTriggerRegistry;

class OpportunityTriggerStrategyLocatorService implements OpportunityStrategyLocatorService
{
    protected OpportunityTriggerRegistry $registry;
    protected EventStrategy $event;
    /**
     * @var true
     */
    protected bool $loaded = false;
    protected ConfigDatastore $config;
//    protected ActiveTriggerTypesDatastore $activeTriggerTypesDatastore;

    public function __construct(
        OpportunityTriggerRegistry $registry,
        EventStrategy $event
//        ActiveTriggerTypesDatastore $activeTriggerTypesDatastore
    )
    {
        $this->registry = $registry;
        $this->event = $event;
//        $this->activeTriggerTypesDatastore = $activeTriggerTypesDatastore;
    }

    protected function prepareRegistry()
    {
        if(!$this->loaded){
            $this->event->broadcast(new OpportunityTriggerRegistryInitiated($this->registry));
            $this->loaded = true;
        }

        return $this;
    }

    public function getActive(): array
    {
        return $this->prepareRegistry()->registry->getAll();

        //TODO: UPDATE OPPORTUNITIES SO THAT TRIGGER TYPES CAN BE ACTIVATED/DEACTIVATED.
        // PROBABLY NEEDS A TABLE SIMILAR TO wp_siren_program_engagement_types AND SOME INTERFACE WORK.
//        $active = $this->prepareRegistry()->activeTriggerTypesDatastore->getActiveTriggerTypes();
//
//        $result = [];
//
//        foreach($active as $registryId){
//            /** @var OpportunityTriggerStrategy $strategy */
//            $result[] = $this->registry->get($registryId);
//        }
//
//        return $result;
    }
}