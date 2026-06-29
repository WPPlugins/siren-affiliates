<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\ConversionType;
use Siren\Conversions\Service\Registries\ConversionTypeRegistry;

class ConversionTypeRegistryInitiated implements Event
{
    protected ConversionTypeRegistry $registry;

    public function __construct(ConversionTypeRegistry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Removes a conversion type from the registry by its unique identifier.
     *
     * @param string $id The unique identifier of the conversion type to delete.
     * @return void
     * @see ConversionTypeRegistryInitiated::addConversionType()
     * @see ConversionTypeRegistry
     */
    public function deleteConversionType(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a conversion type in the registry.
     *
     * @param string $field The unique identifier for the conversion type.
     * @param callable(): ConversionType $resolver The callable that creates and returns the ConversionType instance.
     * @return void
     */
    public function addConversionType(string $field, callable $resolver): void
    {
        $this->registry->set($field, $resolver);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'conversion_type_registry_initiated';
    }
}
