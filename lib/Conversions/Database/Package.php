<?php

namespace Siren\Conversions\Database;

use Siren\Conversions\Package as Conversions;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * Conversions stored in the site's or Cloud's own conversions table.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Conversions::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Database;
    }

    public function getInitializers(PackageSlot $slot): array
    {
        return match ($slot) {
            PackageSlot::Service => [new Service\Initializer()],
            PackageSlot::Install => [new Service\Installer()],
            default => [],
        };
    }
}
