<?php

namespace Siren\Roles\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * The Siren roles a WordPress user can hold, by name. The WordPress role is
 * the name with a `siren_` prefix, such as `siren_program_manager`.
 *
 * What each role may do comes from the per-role grant table
 * ({@see \Siren\Roles\Grants\RoleGrants}), the one Siren Cloud reads too.
 * The staff roles here match the Siren Cloud membership roles of the same
 * name ({@see \Siren\Memberships\Core\Enums\Roles}). A WordPress
 * administrator stands in for the Siren Cloud admin.
 */
class Roles
{
    use Enum;

    public const Collaborator = 'collaborator';
    public const PlatformManager = 'platform_manager';
    public const ProgramManager = 'program_manager';
    public const PayoutManager = 'payout_manager';
    public const Viewer = 'viewer';
}
