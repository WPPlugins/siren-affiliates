<?php

namespace Siren\Mappings\Database;

use Siren\Mappings\Package as Domain;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * Mappings stored in their own table, including the links that only
 * describe this site.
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
