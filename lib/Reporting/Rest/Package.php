<?php

namespace Siren\Reporting\Rest;

use Siren\Reporting\Package as Domain;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The reporting query route.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Domain::DOMAIN;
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
