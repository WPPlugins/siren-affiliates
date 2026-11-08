<?php

namespace Siren\Notes\Core\Support;

/**
 * Hides personal data in free text that a note has to quote.
 *
 * A note stores no personal data, but a few details come from outside Siren
 * as text, such as the reason a mail server or a payout provider gave for a
 * failure. That text can repeat the address it was sent to. {@see scrub()}
 * replaces email addresses and IP addresses before the text is stored.
 */
final class PersonalData
{
    /** What an address in a quoted text becomes. */
    public const HIDDEN = '[hidden]';

    /**
     * The text with every email address and IP address replaced.
     */
    public static function scrub(string $text): string
    {
        $text = (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+/', self::HIDDEN, $text);
        // A valid IPv4 address: four parts from 0 to 255, with no leading zeros.
        // A dotted amount such as 1.000.000.00 is not one.
        $octet = '(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)';
        $text = (string) preg_replace('/(?<![\w.])' . $octet . '(?:\.' . $octet . '){3}(?![\w.]*\d)(?!\.\d)/', self::HIDDEN, $text);

        // An IPv6 address, such as 2001:db8::1. A time such as 12:30:45 is not one.
        return (string) preg_replace_callback(
            '/(?<![\w:])[0-9A-Fa-f]{0,4}(?::[0-9A-Fa-f]{0,4}){2,7}(?![\w:])/',
            static fn(array $match): string => filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? self::HIDDEN : $match[0],
            $text
        );
    }
}
