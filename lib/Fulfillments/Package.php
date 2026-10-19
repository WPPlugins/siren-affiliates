<?php

namespace Siren\Fulfillments;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Fulfillments contracts package: fulfillments, payouts and payout
 * rules, their events, tasks and datastores, the fulfillment methods and
 * the services that change and settle them. It lives in the domain's own
 * Core and Service folders, so the classes callers use keep their names.
 *
 * Every other Fulfillments package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'fulfillments';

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
