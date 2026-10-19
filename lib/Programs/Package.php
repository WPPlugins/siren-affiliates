<?php

namespace Siren\Programs;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Programs contracts package: programs, their engagement types,
 * transaction compilers and post-conversion actions, the events, resolvers
 * and registries around them, and the services that set programs up. It
 * lives in the domain's own Core and Service folders, so the classes callers
 * use keep their names.
 *
 * Every other Programs package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'programs';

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
