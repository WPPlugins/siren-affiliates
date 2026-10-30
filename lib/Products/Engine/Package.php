<?php

namespace Siren\Products\Engine;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;
use Siren\Products\Package as Products;

/**
 * The Products engine: the listeners that write Siren's record of a store's
 * products from its product events and sales, and keep each product's owners
 * in step.
 *
 * A Siren Cloud connector ships no engine. Its integrations' product events
 * wait in the outbox, and Siren Cloud's engine records them.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Products::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Engine;
    }

    public function getInitializers(PackageSlot $slot): array
    {
        return match ($slot) {
            PackageSlot::Service => [new Service\Initializer()],
            default => [],
        };
    }
}
