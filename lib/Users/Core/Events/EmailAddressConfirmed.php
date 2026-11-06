<?php

namespace Siren\Users\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Broadcast when a founder who started before confirming their email address
 * proves it, by the emailed code or the emailed link. Their organization may
 * reach people from now on.
 *
 * Every session the account held before this moment has already ended, so
 * whoever only typed the address in cannot keep using the account.
 *
 * An account that confirmed before its first session never had a window, so
 * this is not broadcast for it. Its first session is the confirmation.
 */
final class EmailAddressConfirmed implements Event
{
    public function __construct(
        public readonly int $userId,
        public readonly int $orgId,
    ) {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    /** The organization the founder signed up with. */
    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public static function getId(): string
    {
        return 'email_address_confirmed';
    }
}
