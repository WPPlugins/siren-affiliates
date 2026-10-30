<?php

namespace Siren\Customers;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Package as PackageInterface;

/**
 * The Customers contracts package: what Siren holds about the shoppers who
 * take part in a merchant's program, and the export and erasure of it.
 *
 * Siren keeps no customer table yet. A shopper is the opportunities that the
 * store's identifiers point at, through mapping rows, and everything Siren
 * linked to those opportunities. Every domain that keeps something about a
 * shopper registers a {@see Core\Interfaces\CustomerDataSource}, so one
 * export or erasure request reaches all of it.
 *
 * Every other Customers package depends on this one. See
 * docs/architecture/package-split.md.
 */
final class Package implements PackageInterface
{
    public const DOMAIN = 'customers';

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
