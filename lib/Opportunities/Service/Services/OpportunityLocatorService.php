<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Events\OpportunityLocatorRegistryInitiated;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService as OpportunityLocatorServiceInterface;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Registries\OpportunityLocatorRegistry;

class OpportunityLocatorService implements OpportunityLocatorServiceInterface
{
    protected OpportunityLocatorRegistry $registry;
    protected EventStrategy $event;
    /**
     * @var true
     */
    protected bool $loaded = false;
    protected InstanceProvider $instanceProvider;
    protected OpportunityDatastore $opportunities;
    protected LoggerStrategy $logger;

    public function __construct(LoggerStrategy $logger, OpportunityLocatorRegistry $registry, EventStrategy $event, InstanceProvider $instanceProvider, OpportunityDatastore $opportunities)
    {
        $this->logger = $logger;
        $this->opportunities = $opportunities;
        $this->instanceProvider = $instanceProvider;
        $this->registry = $registry;
        $this->event = $event;
    }

    protected function getLocatorFromArg($item)
    {
        return is_array($item) ? $item['locator'] : $item;
    }

    protected function prepareRegistry(): void
    {
        if(!$this->loaded){
            $this->event->broadcast(new OpportunityLocatorRegistryInitiated($this->registry, $this->instanceProvider));
            $this->loaded = true;
        }
    }

    /** @inheritDoc */
    public function locateUsing(...$locators): ?Opportunity
    {
        $this->prepareRegistry();

        $foundLocators = Arr::process($locators)
            ->map(fn($item) => $this->getLocatorFromArg($item))
            ->intersect($this->registry->getKeys())
            ->toArray();

        foreach ($foundLocators as $key => $locator) {
            /** @var OpportunityLocator $item */
            $item = clone $this->registry->get($locator);
            $transformer = Arr::dot($locators, "$key.transformer");

            if (is_callable($transformer)) {
                $item = $transformer($item);
            }

            if ($opportunityId = $item->getOpportunityId()) {
                try {
                    /** @var Opportunity $opportunity */
                    $opportunity = $this->opportunities->find($opportunityId);

                    // An erased shopper's opportunity is never found again,
                    // so a cookie or header that still names it leads nowhere.
                    if ($opportunity->isErased()) {
                        continue;
                    }

                    return $opportunity;
                } catch (RecordNotFoundException $e) {
                    continue;
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }
        }

        return null;
    }

    public function locate(): ?Opportunity
    {
        // TODO: Implement locate() method.
        return null;
    }
}