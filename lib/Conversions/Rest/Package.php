<?php

namespace Siren\Conversions\Rest;

use Siren\Conversions\Package as Conversions;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The conversion REST routes.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Conversions::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Rest;
    }

    public function getInitializers(PackageSlot $slot): array
    {
        return match ($slot) {
            PackageSlot::Service => [new Service\Initializer()],
            default => [],
        };
    }
}
