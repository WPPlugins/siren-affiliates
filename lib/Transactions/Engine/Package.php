<?php

namespace Siren\Transactions\Engine;

use Siren\Transactions\Package as Domain;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Transactions engine: cancelling a transaction when its sale is
 * refunded.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Domain::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Engine;
    }

    public function getInitializers(PackageSlot $slot): array
    {
        return match ($slot) {
            PackageSlot::Service => [new Service\Initializer()],
            default => [],
        };
    }
}
