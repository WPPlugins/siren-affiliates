<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Models\EmailConfirmationResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Creates user accounts in the identity authority.
 *
 * The counterpart to {@see IdentityProvider}: where the provider VERIFIES
 * credentials at login, the provisioner CREATES the account that login will
 * later verify. Split into its own seam because provisioning and verification
 * have different privileges (creating a user needs a management-scoped token,
 * verifying needs only a login-scoped one) and different failure semantics.
 *
 * When authoritative (Zitadel on the SaaS), the account MUST be created in the
 * external authority or the user could never authenticate — a failure there
 * blocks local user creation. When not authoritative (the null default — dev,
 * tests, WordPress), the local user record IS the account and provisioning is
 * a no-op.
 *
 * Implementations must never throw — connectivity or configuration problems
 * are reported as an Unavailable outcome.
 *
 * @see \Siren\Users\Core\Models\IdentityProvisionResult
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 */
interface IdentityProvisioner
{
    /**
     * Whether this provisioner creates accounts in an external authority.
     *
     * When false (the null default), no external call is made and the local
     * user record is the sole account of record.
     *
     * @return bool
     */
    public function isAuthoritative(): bool;

    /**
     * Ensures an account for these credentials exists in the identity authority.
     *
     * Nobody has shown they read mail at this address yet, so the authority
     * records it as unconfirmed and asks the owner to confirm it. Use this for
     * any address a caller typed in, such as self-serve signup or a purchase.
     *
     * Idempotent: provisioning an email that already exists reports
     * AlreadyExists rather than failing. The existing account is left as it
     * is, so the caller must not treat AlreadyExists as proof that the person
     * owns that account.
     *
     * @param string $email The account email / login name.
     * @param string $password The initial password.
     * @return IdentityProvisionResult
     */
    public function provisionUser(string $email, string $password): IdentityProvisionResult;

    /**
     * Same as {@see provisionUser()}, for an address the person has already
     * shown they own, so the authority records it as confirmed.
     *
     * Only call this after the person used something that was sent to that
     * address, such as the single-use token in an invitation email. Other
     * systems, like the website's Cloud plan page, trust a confirmed address
     * to say who owns a billing account.
     *
     * @param string $email The account email / login name.
     * @param string $password The initial password.
     * @return IdentityProvisionResult
     */
    public function provisionUserWithConfirmedEmail(string $email, string $password): IdentityProvisionResult;

    /**
     * Creates an account that holds no password, with its address unconfirmed.
     *
     * Nobody can sign in to it with a password until its owner sets one
     * through the authority's reset email. Otherwise this behaves as
     * {@see provisionUser()}, including leaving an existing account alone.
     *
     * @param string $email The address, which also becomes the username.
     * @return IdentityProvisionResult
     */
    public function provisionUserWithoutPassword(string $email): IdentityProvisionResult;

    /**
     * Whether the owner of the account with exactly this address has
     * confirmed it.
     *
     * Returns Confirmed, Unconfirmed, NoAccount or Unavailable. A provisioner
     * that is not authoritative has nothing to confirm and returns Confirmed.
     *
     * A Confirmed or Unconfirmed answer also carries when the account's
     * password last changed, when the authority knows it, so sessions from
     * before a password reset can be ended.
     *
     * @param string $email The account's email address.
     * @return EmailConfirmationResult
     */
    public function emailConfirmation(string $email): EmailConfirmationResult;

    /**
     * Sends a new confirmation code to the account with exactly this address.
     * The new code replaces any earlier one.
     *
     * Returns Sent, Confirmed (the address is already confirmed, so nothing
     * was sent), NoAccount or Unavailable.
     *
     * @param string $email The account's email address.
     * @return EmailConfirmationResult
     */
    public function sendEmailConfirmationCode(string $email): EmailConfirmationResult;

    /**
     * Confirms the address of the account with exactly this address, using the
     * code the identity authority emailed to it.
     *
     * Returns Confirmed, InvalidCode, NoAccount or Unavailable.
     *
     * @param string $email The account's email address.
     * @param string $code The code from the confirmation email.
     * @return EmailConfirmationResult
     */
    public function confirmEmail(string $email, string $code): EmailConfirmationResult;

    /**
     * Same as {@see confirmEmail()}, for the account the identity authority
     * knows by this id. The link in the confirmation email names the account
     * this way.
     *
     * @param string $accountId The identity authority's id for the account.
     * @param string $code The code from the confirmation email.
     * @return EmailConfirmationResult
     */
    public function confirmEmailForAccount(string $accountId, string $code): EmailConfirmationResult;

    /**
     * The address of an account nobody has confirmed yet, found by the id a
     * confirmation link carries.
     *
     * @param string $accountId The identity authority's id for the account.
     * @return string|null Null when there is no such account, its address is
     *         confirmed, or the authority could not be asked.
     */
    public function unconfirmedAddress(string $accountId): ?string;

    /**
     * Moves an account whose address nobody has confirmed to a new address,
     * such as when the person mistyped it at signup. The new address is
     * unconfirmed too, and the authority emails a code to it. Signing in
     * uses the new address afterwards.
     *
     * Never moves a confirmed address, since other systems trust it.
     *
     * Returns Sent, Confirmed (refused, nothing changed), AddressTaken,
     * NoAccount or Unavailable.
     *
     * @param string $email The account's current address.
     * @param string $newEmail The address to move it to.
     * @return EmailConfirmationResult
     */
    public function changeUnconfirmedEmail(string $email, string $newEmail): EmailConfirmationResult;

    /**
     * Deletes an account whose address nobody has confirmed, so the address
     * is free again.
     *
     * Never deletes an account with a confirmed address, since other systems
     * share the authority and may know that person.
     *
     * Named by the authority's id, so the delete can be retried after the
     * Siren account and its address are gone, and so only the login a signup
     * created is ever named.
     *
     * Returns Deleted, NoAccount (nothing to delete), Confirmed (refused,
     * nothing deleted) or Unavailable. The result's reason says why it was
     * Unavailable, such as a missing delete credential.
     *
     * @param string $accountId The authority's id for the account.
     * @return EmailConfirmationResult
     */
    public function deleteUnconfirmedAccountById(string $accountId): EmailConfirmationResult;

    /**
     * Stops an account whose address nobody has confirmed from signing in,
     * keeping the account, so support can bring it back. Deactivating one
     * already inactive reports Deactivated.
     *
     * Never deactivates an account with a confirmed address.
     *
     * Returns Deactivated, NoAccount, Confirmed (refused, nothing changed)
     * or Unavailable.
     *
     * @param string $email The account's address.
     * @return EmailConfirmationResult
     */
    public function deactivateUnconfirmedAccount(string $email): EmailConfirmationResult;

    /**
     * Lets a deactivated account sign in again, for support reopening it.
     * Reactivating one already active reports Reactivated.
     *
     * Returns Reactivated, NoAccount or Unavailable.
     *
     * @param string $email The account's address.
     * @return EmailConfirmationResult
     */
    public function reactivateAccount(string $email): EmailConfirmationResult;
}
