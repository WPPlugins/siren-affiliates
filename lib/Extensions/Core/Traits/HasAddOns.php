<?php

namespace Siren\Extensions\Core\Traits;

use Siren\Extensions\Core\Interfaces\ExtensionAddOn;

/**
 * Keeps the add-ons loaded for an extension, for
 * {@see \Siren\Extensions\Core\Interfaces\AcceptsAddOns}.
 */
trait HasAddOns
{
    /** @var list<ExtensionAddOn> */
    protected array $addOns = [];

    public function addOn(ExtensionAddOn $addOn): void
    {
        $this->addOns[] = $addOn;
    }

    /**
     * The features the loaded add-ons bring.
     *
     * @return string[]
     */
    protected function getAddOnSupports(): array
    {
        return array_values(array_unique(array_merge(...array_map(
            fn(ExtensionAddOn $addOn): array => $addOn->getSupports(),
            $this->addOns
        ))));
    }
}
