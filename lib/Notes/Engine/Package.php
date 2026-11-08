<?php

namespace Siren\Notes\Engine;

use Siren\Notes\Package as Domain;
use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Notes engine: the notes recorded about engine work: conversions, obligations, payouts,
 * fulfillments, refunds and engagements.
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
            PackageSlot::Service => [new Service\Initializer(), new Service\PayoutOutcomeInitializer(), new Service\NearMissInitializer()],
            default => [],
        };
    }
}
