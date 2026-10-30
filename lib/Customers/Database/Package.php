<?php

namespace Siren\Customers\Database;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;
use Siren\Customers\Package as Domain;

/**
 * Customers stored in their own tables.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Domain::DOMAIN;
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
