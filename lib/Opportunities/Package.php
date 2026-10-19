<?php

namespace Siren\Opportunities;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Opportunities contracts package: opportunities, their locators,
 * triggers, events and resolvers, and the services that create and merge
 * them. It lives in the domain's own Core and Service folders, so the
 * classes callers use keep their names.
 *
 * Every other Opportunities package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'opportunities';

    public function getDomain(): string
    {
        return self::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Contracts;
    }

    public function getInitializers(PackageSlot $slot): array
    {
        return match ($slot) {
            PackageSlot::Core => [new Core\Initializer()],
            PackageSlot::Service => [new Service\Initializer()],
            default => [],
        };
    }
}
