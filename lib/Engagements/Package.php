<?php

namespace Siren\Engagements;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Engagements contracts package: engagements, their events, trigger
 * strategies, calculations and eligibility resolvers, and the services that
 * trigger, expire and locate them. It lives in the domain's own Core and
 * Service folders, so the classes callers use keep their names.
 *
 * Every other Engagements package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'engagements';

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
