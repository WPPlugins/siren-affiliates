<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Models\Collaborator;

/**
 * The one place that decides what to call a collaborator.
 *
 * A collaborator's full name is optional. Someone the merchant invites by
 * email, or adds to a chain with only an address, has none until they fill
 * it in themselves. Every screen, email and export that prints a
 * collaborator asks this class, so each one falls back the same way for the
 * person reading it.
 *
 * - The merchant and their team see the email, because they need to tell
 *   people apart. A record with no address left shows its number.
 * - The collaborator, reading about themselves, sees "Collaborator", or
 *   "there" in a greeting such as "Hi there".
 * - Another collaborator, such as someone higher in a chain, sees "a
 *   collaborator", never the person's email.
 *
 * A name that is set always wins, whoever reads it.
 */
final class CollaboratorDisplayName
{
    /** The merchant and their team: screens, exports, and emails to admins. */
    public const MERCHANT = 'merchant';

    /** The collaborator reading about themselves. */
    public const COLLABORATOR = 'collaborator';

    /** The collaborator, greeted by name: "Hi there". */
    public const GREETING = 'greeting';

    /** Another collaborator, who must never see this person's email. */
    public const PEER = 'peer';

    /**
     * What the given reader should call the collaborator.
     *
     * @param string $audience One of the class constants. Anything else reads as {@see self::PEER}, the most private.
     */
    public static function for(Collaborator $collaborator, string $audience): string
    {
        return self::fromParts($collaborator->getFullName(), $collaborator->getEmail(), $collaborator->getId(), $audience);
    }

    /** What the merchant and their team call the collaborator. */
    public static function forMerchant(Collaborator $collaborator): string
    {
        return self::for($collaborator, self::MERCHANT);
    }

    /** What an email to the collaborator calls them. */
    public static function forCollaborator(Collaborator $collaborator): string
    {
        return self::for($collaborator, self::COLLABORATOR);
    }

    /** How an email to the collaborator greets them, as in "Hello there". */
    public static function greeting(Collaborator $collaborator): string
    {
        return self::for($collaborator, self::GREETING);
    }

    /** What another collaborator sees. */
    public static function forPeer(Collaborator $collaborator): string
    {
        return self::for($collaborator, self::PEER);
    }

    /**
     * The collaborator's own name, trimmed, or null when they have none.
     */
    public static function nameOf(Collaborator $collaborator): ?string
    {
        return self::clean($collaborator->getFullName());
    }

    /**
     * The same answer from loose values, for code that holds a row rather
     * than a record.
     *
     * @param string $audience One of the class constants.
     */
    public static function fromParts(?string $fullName, ?string $email, ?int $id, string $audience): string
    {
        $name = self::clean($fullName);

        if ($name !== null) {
            return $name;
        }

        switch ($audience) {
            case self::MERCHANT:
                $email = self::clean($email);

                if ($email !== null) {
                    return $email;
                }

                return $id !== null && $id > 0 ? sprintf('Collaborator #%d', $id) : 'Collaborator';
            case self::COLLABORATOR:
                return 'Collaborator';
            case self::GREETING:
                return 'there';
            default:
                return 'a collaborator';
        }
    }

    protected static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
