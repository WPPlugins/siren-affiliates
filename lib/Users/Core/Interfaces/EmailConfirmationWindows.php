<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;

/**
 * The time a founder has to confirm their email address after starting
 * before confirming it.
 *
 * A founder whose organization may start before confirmation gets a window
 * at signup. While it is open they sign in on the password alone for seven
 * days, their organization reaches no people and moves no money, and the
 * window closes when the address is confirmed.
 *
 * Where accounts never start before confirmation, no window ever opens.
 *
 * @see \Siren\EmailConfirmations\Core\Models\ConfirmationWindow
 */
interface EmailConfirmationWindows
{
    /**
     * Opens a window for a founder who just signed up, when their
     * organization may start before the address is confirmed.
     *
     * @param string|null $createdLoginId The identity authority's id for the login this signup created. Null when it created none, as when the address already had a login there.
     * @return ConfirmationWindow|null The window, or null when the founder must confirm first.
     * @throws DatastoreErrorException
     */
    public function open(int $userId, int $orgId, ?string $createdLoginId = null): ?ConfirmationWindow;

    /**
     * The account's open window, if it has one.
     *
     * @throws DatastoreErrorException
     */
    public function find(int $userId): ?ConfirmationWindow;

    /**
     * Closes the account's window, once its address is confirmed.
     *
     * @throws DatastoreErrorException
     */
    public function close(int $userId): void;
}
