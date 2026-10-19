<?php

namespace Siren\Collaborators;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Collaborators contracts package: collaborators, their tracking codes
 * and program enrollments, their events and datastores, signups and
 * accounts, and the route plumbing other domains' routes share. It lives in
 * the domain's own Core and Service folders, so the classes callers use
 * keep their names.
 *
 * Every other Collaborators package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'collaborators';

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
