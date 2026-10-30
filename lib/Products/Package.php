<?php

namespace Siren\Products;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Products contracts package: Siren's own record of each product, the
 * store listings it is known by, its owners, its sale line links, and
 * suggestions to merge two products, with their datastores. It lives in the
 * domain's own Core and Service folders.
 *
 * Every other Products package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'products';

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
