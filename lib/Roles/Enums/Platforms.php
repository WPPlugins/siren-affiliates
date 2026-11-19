<?php

namespace Siren\Roles\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * The platforms a role's grants are written for.
 *
 * The per-role grant table ({@see \Siren\Roles\Grants\RoleGrants}) says which
 * platform each grant applies on, because a few grants differ between the two
 * today. Most apply on both.
 */
class Platforms
{
    use Enum;

    /** Siren Cloud, where a role lives on the org membership. */
    public const Cloud = 'cloud';

    /** The WordPress plugin, where a role is a WordPress role or capability. */
    public const WordPress = 'wordpress';
}
