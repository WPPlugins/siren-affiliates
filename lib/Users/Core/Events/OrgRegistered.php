<?php

namespace Siren\Users\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Organizations\Core\Models\Org;

/**
 * A SELF-SERVE registration founded an org — the public signup saga, never
 * the secret-gated provisioning path. That distinction is the whole reason
 * this event exists alongside {@see \Siren\Organizations\Core\Events\OrgCreated}:
 * OrgCreated fires on both paths and carries no admin identity, so a listener
 * keying trial provisioning (or any signup-only side effect) off it would fire
 * for purchased orgs too. This event is the fact "someone signed themselves
 * up", with the founding admin's email attached.
 */
final class OrgRegistered implements Event
{
    public function __construct(
        private readonly Org $org,
        private readonly string $adminEmail,
    ) {
    }

    public function getOrg(): Org
    {
        return $this->org;
    }

    public function getAdminEmail(): string
    {
        return $this->adminEmail;
    }

    public static function getId(): string
    {
        return 'org_registered';
    }
}
