<?php

namespace Siren\Core\Support;

use Throwable;

/**
 * Recognizes the database refusing a row because of a UNIQUE index.
 *
 * A datastore looks for an existing row before it inserts and throws
 * DuplicateEntryException when it finds one. Two inserts at the same moment
 * both pass that look, and the database refuses the second. The driver
 * reports that as a generic datastore failure, with its own text on the
 * exception (WordPress) or on a chained one (PDO). This reads the whole chain.
 *
 * An insert that loses such a race is an expected outcome. The caller reads
 * the row the other request wrote and carries on with it.
 */
final class DuplicateKeyError
{
    /**
     * @param string|null $indexName When given, only a violation of this index matches.
     */
    public static function matches(Throwable $error, ?string $indexName = null): bool
    {
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            $message = $cause->getMessage();

            if (stripos($message, 'Duplicate entry') === false) {
                continue;
            }

            if ($indexName === null || stripos($message, $indexName) !== false) {
                return true;
            }
        }

        return false;
    }
}
