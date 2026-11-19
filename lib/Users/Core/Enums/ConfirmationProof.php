<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * What closed a founder's confirmation window, as
 * {@see \Siren\Users\Core\Events\EmailAddressConfirmed} reports it.
 *
 * Every one of these means the identity authority holds the address as
 * confirmed. Only the first two also tie the proof to whoever holds the
 * account. A password founder's link confirms the address without signing
 * anyone in, so whoever reads the mail at the address, or a mail scanner
 * that opens the link, can confirm an account that someone else holds the
 * password to.
 */
class ConfirmationProof
{
    use Enum;

    /**
     * The founder typed the emailed code under the confirmation token their
     * own sign-in or session was given, and that code is what confirmed the
     * address. The person who read the mail is the person signed in.
     */
    public const Code = 'code';

    /**
     * A founder with no password opened the emailed link, its code confirmed
     * the address, and the link signed them in. Every earlier session ended,
     * so the person who read the mail is the only one left signed in.
     */
    public const LinkSignIn = 'link_sign_in';

    /**
     * Siren found the address already confirmed when it asked the identity
     * authority, at a password sign-in, a refresh, the sweep, or a code typed
     * after the address was confirmed some other way. Nothing ties the
     * confirmation to the person holding the account.
     */
    public const AuthorityFlag = 'authority_flag';

    /**
     * Whether this proof shows that the person who read the mail at the
     * address is the person who holds the account.
     */
    public static function bindsAccountHolder(string $proof): bool
    {
        return $proof === self::Code || $proof === self::LinkSignIn;
    }
}
