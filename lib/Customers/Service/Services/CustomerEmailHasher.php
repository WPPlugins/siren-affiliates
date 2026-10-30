<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\CustomerEmailKeys;
use Siren\Customers\Core\Models\CustomerEmailHash;

/**
 * Turns a customer's email into the keyed hash Siren keeps, and finds the
 * hashes an email may already be stored under.
 *
 * The email is trimmed and lower-cased, nothing more. Removing dots or plus
 * tags would join people who use those differences on purpose. The email is
 * never stored or logged: it is hashed the moment it is read, and dropped.
 */
class CustomerEmailHasher
{
    public function __construct(protected CustomerEmailKeys $keys)
    {
    }

    /**
     * The email as it is hashed, or null when it isn't an email at all.
     */
    public static function normalize(string $email): ?string
    {
        $email = strtolower(trim($email));

        return $email !== '' && str_contains($email, '@') ? $email : null;
    }

    /**
     * The hash a new or changed identity keeps, under the current key.
     *
     * @throws DatastoreErrorException When the key could not be read.
     */
    public function hash(#[\SensitiveParameter] string $email): ?CustomerEmailHash
    {
        $normalized = self::normalize($email);

        if ($normalized === null) {
            return null;
        }

        $key = $this->keys->current();

        return new CustomerEmailHash($key->hash($normalized), $key->getId());
    }

    /**
     * Every hash this email may be stored under, one for each key, for a
     * lookup such as an erasure request.
     *
     * @return list<string>
     * @throws DatastoreErrorException
     */
    public function lookupHashes(#[\SensitiveParameter] string $email): array
    {
        $normalized = self::normalize($email);

        if ($normalized === null) {
            return [];
        }

        $keys = $this->keys->all();

        if ($keys === []) {
            // No email was ever hashed here.
            return [];
        }

        return array_values(array_unique(array_map(static fn($key): string => $key->hash($normalized), $keys)));
    }
}
