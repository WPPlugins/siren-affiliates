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
 *
 * It also says who the founding admin is, whether signup signed them in
 * straight away, and the attribution the signup form passed along (campaign
 * and analytics ids from the website, never personal data). A typed-in
 * address gets no session until it is confirmed, so `startedSession()` is
 * false on Siren Cloud unless the address was already confirmed, or the org
 * may start before confirming. In that case `addressConfirmed()` is false
 * and the address is confirmed later, announced by
 * {@see EmailAddressConfirmed}.
 */
final class OrgRegistered implements Event
{
    /**
     * @param array<string, string> $attribution What the signup form passed in `attribution`, already reduced to short strings.
     */
    public function __construct(
        private readonly Org $org,
        private readonly string $adminEmail,
        private readonly ?int $adminUserId = null,
        private readonly bool $startedSession = false,
        private readonly array $attribution = [],
        private readonly bool $addressConfirmed = true,
    ) {
    }

    /**
     * Whether the founder's address is confirmed. False when signup signed
     * them in before they confirmed it.
     */
    public function addressConfirmed(): bool
    {
        return $this->addressConfirmed;
    }

    public function getOrg(): Org
    {
        return $this->org;
    }

    public function getAdminEmail(): string
    {
        return $this->adminEmail;
    }

    /**
     * The founding admin's user id, when signup reported it.
     */
    public function getAdminUserId(): ?int
    {
        return $this->adminUserId;
    }

    /**
     * Whether signup signed the founding admin in. False when they still have
     * to confirm their address before the first session.
     */
    public function startedSession(): bool
    {
        return $this->startedSession;
    }

    /**
     * The attribution the signup form passed along.
     *
     * @return array<string, string>
     */
    public function getAttribution(): array
    {
        return $this->attribution;
    }

    public static function getId(): string
    {
        return 'org_registered';
    }
}
