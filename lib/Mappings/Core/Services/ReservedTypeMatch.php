<?php

namespace Siren\Mappings\Core\Services;

/**
 * Whether a mapping type a request names could be a reserved one.
 *
 * The mappings table compares types under a collation that ignores case,
 * trailing spaces, accents and full-width forms, so `User`, `USER` and
 * `ｕｓｅｒ` all find the rows stored as `user`. A type is compared the way
 * Cloud stores types: trimmed and lower-cased byte by byte. A type holding
 * anything outside the characters stored types use (`a-z`, digits, `_ . / -`,
 * and the `@` and `:` of a Property qualifier) can't be told apart from a
 * reserved one by the database, so it counts as reserved too.
 */
final class ReservedTypeMatch
{
    public const STORED_TYPE_PATTERN = '/^[a-z0-9_.\/:@-]+$/';

    /**
     * @param string[] $reserved Reserved types, in their stored form.
     */
    public static function isReserved(string $type, array $reserved): bool
    {
        if ($reserved === []) {
            return false;
        }

        $canonical = strtolower(trim($type));

        if (preg_match(self::STORED_TYPE_PATTERN, $canonical) !== 1) {
            return true;
        }

        return in_array($canonical, $reserved, true);
    }
}
