<?php

namespace Siren\Core\Support;

/**
 * Compares email addresses exactly, apart from the letter case of A to Z.
 *
 * Siren Cloud's tables compare text under utf8mb4_unicode_ci. That collation
 * treats accented letters, full-width letters and trailing spaces as equal to
 * the plain address, so 'kate@example.test' spelled with an accented e
 * finds the row for 'kate@example.test'. Unicode case rules fold some letters
 * onto ASCII ones as well: the Kelvin sign lower-cases to k. Code that picks
 * a record by address narrows the rows in SQL, then keeps only the ones this
 * class calls the same.
 *
 * An address holding any byte outside printable ASCII, a space included,
 * compares as '' and matches nothing, not even itself.
 */
final class ExactEmailAddress
{
    /**
     * An address as the comparison sees it: lower-cased byte by byte, so only
     * A to Z change. '' when it holds any byte outside printable ASCII.
     */
    public static function comparable(string $email): string
    {
        if ($email === '' || preg_match('/[^\x21-\x7e]/', $email) === 1) {
            return '';
        }

        return strtolower($email);
    }

    /**
     * Whether two addresses are the same mailbox name, ignoring only the
     * letter case of A to Z. An address that compares as '' is never the
     * same as anything.
     */
    public static function same(string $a, string $b): bool
    {
        $comparable = self::comparable($a);

        return $comparable !== '' && $comparable === self::comparable($b);
    }
}
