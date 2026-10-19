<?php

namespace Siren\Extensions\Core\Interfaces;

/**
 * An extension that reports the features its loaded add-ons bring as its
 * own, through {@see Extension::getSupports()}.
 */
interface AcceptsAddOns
{
    public function addOn(ExtensionAddOn $addOn): void;
}
