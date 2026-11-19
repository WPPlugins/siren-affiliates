<?php

namespace Siren\Users\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Broadcast when a new account is made with an address its owner proved at
 * that moment. An invitation's token went only to that address, and a sign-in
 * through Google, GitHub or Microsoft that matched an invitation proved it
 * the same way.
 *
 * Only the registration call knows this. The account row and its
 * RecordCreated event say nothing about how the address was proved, and with
 * no identity authority bound every address reads as confirmed, so neither
 * can stand in for this event.
 *
 * Never broadcast for an address someone only typed in, such as a founder's
 * signup, a purchase or an account an operator made, even when the account
 * gets a session at once. Never broadcast for an account that already
 * existed. Listeners may treat the address as proved, because nothing else
 * raises this event.
 *
 * Broadcast after the account's membership exists, so a listener can link
 * the collaborators under the address without racing the membership the
 * registration writes.
 *
 * @see \Siren\Users\Service\Services\AuthService::register()
 * @see \Siren\Users\Service\Services\AuthService::registerVerifiedIdentity()
 */
final class AccountCreatedWithConfirmedAddress implements Event
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
    ) {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    /** The new account's own address, as stored. */
    public function getEmail(): string
    {
        return $this->email;
    }

    public static function getId(): string
    {
        return 'account_created_with_confirmed_address';
    }
}
