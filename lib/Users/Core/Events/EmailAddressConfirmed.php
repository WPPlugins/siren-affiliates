<?php

namespace Siren\Users\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Users\Core\Enums\ConfirmationProof;

/**
 * Broadcast when the confirmation window of a founder who started before
 * confirming their email address closes, because the identity authority now
 * holds the address as confirmed. Their organization may reach people from
 * now on.
 *
 * Every session the account held before this moment has already ended, so
 * whoever only typed the address in cannot keep using the account.
 *
 * The proof says what closed the window ({@see ConfirmationProof}). A code
 * typed under the founder's own confirmation token, and the link that signs
 * in a founder with no password, tie the confirmation to the person holding
 * the account. A sign-in, a refresh or the sweep that finds the address
 * already confirmed does not, since a password founder's link confirms the
 * address without signing anyone in.
 *
 * An account that confirmed before its first session never had a window, so
 * this is not broadcast for it. Its first session is the confirmation.
 */
final class EmailAddressConfirmed implements Event
{
    /**
     * @param string $proof One of the ConfirmationProof constants.
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $orgId,
        public readonly string $proof,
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

    /**
     * What closed the window.
     *
     * @return string One of the ConfirmationProof constants.
     */
    public function getProof(): string
    {
        return $this->proof;
    }

    /**
     * Whether the person who read the mail at the address is the person who
     * holds the account.
     */
    public function provesTheAccountHolder(): bool
    {
        return ConfirmationProof::bindsAccountHolder($this->proof);
    }

    public static function getId(): string
    {
        return 'email_address_confirmed';
    }
}
