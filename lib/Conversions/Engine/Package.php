<?php

namespace Siren\Conversions\Engine;

use Siren\Conversions\Package as Conversions;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Conversions engine: the listeners that start, build, approve, cancel
 * and renew conversions, the award strategy, sale ingestion, manual
 * attribution and automatic approval.
 */
final class Package implements PackageInterface
{
    public function getDomain(): string
    {
        return Conversions::DOMAIN;
    }

    public function getRole(): PackageRole
    {
        return PackageRole::Engine;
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
