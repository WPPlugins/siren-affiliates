<?php

namespace Siren\Extensions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Extensions\Core\Interfaces\ExtensionAddOn;

/**
 * Asks the loaded editions for their extension add-ons, just before the
 * extensions load.
 *
 * A paid edition's initializer listens and adds the add-ons it ships. The
 * free plugin adds none.
 */
final class ExtensionAddOnsRequested implements Event
{
    /** @var \ArrayObject<string, list<class-string<ExtensionAddOn>>> */
    private readonly \ArrayObject $addOns;

    public function __construct()
    {
        /** @var \ArrayObject<string, list<class-string<ExtensionAddOn>>> $addOns */
        $addOns = new \ArrayObject();
        $this->addOns = $addOns;
    }

    /**
     * @param class-string<ExtensionAddOn> $addOn
     */
    public function add(string $addOn): void
    {
        $extensionId = $addOn::getExtensionId();
        $this->addOns[$extensionId] = [...($this->addOns[$extensionId] ?? []), $addOn];
    }

    /**
     * The add-ons for one extension, in the order they were added.
     *
     * @return list<class-string<ExtensionAddOn>>
     */
    public function for(string $extensionId): array
    {
        return $this->addOns[$extensionId] ?? [];
    }

    public static function getId(): string
    {
        return 'extension_add_ons_requested';
    }
}
