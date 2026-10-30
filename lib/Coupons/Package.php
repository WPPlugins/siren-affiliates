<?php

namespace Siren\Coupons;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Coupons contracts package: Siren's own record of each coupon, the store
 * copies it is known by, its uses, and suggestions to merge two coupons, with
 * their datastores. It lives in the domain's own Core and Service folders.
 *
 * Every other Coupons package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'coupons';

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
            PackageSlot::Service => [new Service\Initializer()],
            default => [],
        };
    }
}
