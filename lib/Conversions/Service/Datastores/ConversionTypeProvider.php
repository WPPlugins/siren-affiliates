<?php

namespace Siren\Conversions\Service\Datastores;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Events\ConversionTypeRegistryInitiated;
use Siren\Conversions\Core\Models\ConversionType;
use Siren\Conversions\Service\Registries\ConversionTypeRegistry;

class ConversionTypeProvider
{
    protected ConversionTypeRegistry $registry;
    private bool $registryInitiated = false;
    protected EventStrategy $events;

    public function __construct(ConversionTypeRegistry $registry, EventStrategy $events)
    {
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Sets up the conversion type registry.
     *
     * @return $this
     */
    private function initRegistry()
    {
        if(!$this->registryInitiated) {
            $this->events->broadcast(new ConversionTypeRegistryInitiated($this->registry));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getConversionTypeFromId(string $id): ?ConversionType
    {
        return $this->initRegistry()->registry->get($id);
    }

    /**
     * @inheritDoc
     */
    public function getConversionTypeIdentifiers(): array
    {
        return $this->initRegistry()->registry->getKeys();
    }

    /**
     * Retrieves all registered conversion types from the registry.
     *
     * @return ConversionType[] An array of all registered conversion type instances.
     */
    public function getConversionTypes(): array
    {
        return $this->initRegistry()->registry->getAll();
    }

    /**
     * Get conversion types that support a specific incentive type
     *
     * @param string $incentiveTypeId
     * @return ConversionType[]
     */
    public function getConversionTypesForIncentive(string $incentiveTypeId): array
    {
        $allTypes = $this->getConversionTypes();

        return Arr::filter(
            $allTypes,
            fn(ConversionType $type) => $type->supportsIncentive($incentiveTypeId)
        );
    }
}
