<?php

namespace Siren\Configs;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Configs contracts package: settings and custom currencies, their
 * events, the currency registry and the services that read and protect
 * settings. It lives in the domain's own Core and Service folders, so the
 * classes callers use keep their names.
 *
 * Every other Configs package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'configs';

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
