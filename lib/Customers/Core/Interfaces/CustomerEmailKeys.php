<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Models\CustomerEmailKey;

/**
 * The keys customer emails are hashed under: one per Siren Cloud
 * organization, or one per site that keeps its own records.
 *
 * Different organizations hold different keys, so the same person has a
 * different hash in each, and no hash can be matched across merchants.
 *
 * Every key that ever hashed an email is kept, so a hash made under an older
 * key still matches while identities move to the current one.
 */
interface CustomerEmailKeys
{
    /**
     * The key new hashes are made under. The first call makes one.
     *
     * @throws DatastoreErrorException When the key could not be read or saved.
     */
    public function current(): CustomerEmailKey;

    /**
     * Every key that may have made a stored hash, the current one first.
     *
     * @return list<CustomerEmailKey>
     * @throws DatastoreErrorException
     * @throws \Siren\Configs\Core\Exceptions\ConfigValueUnreadableException When a stored key secret will not decrypt.
     */
    public function all(): array;

    /**
     * Makes a new key the current one, and keeps the old ones for matching.
     * Nothing calls this yet. A rotation also needs the identities' hashes
     * remade under the new key, which a later change adds.
     *
     * @throws DatastoreErrorException
     */
    public function rotate(): CustomerEmailKey;
}
