<?php

namespace Siren\Configs\Core\Interfaces;

/**
 * Turns a setting's value into the form it is stored in, and back.
 *
 * The configs datastore handler runs every write through protect() and
 * every read through reveal(), so callers always see plain values and never
 * need to know how a setting is stored. Each platform binds its own: Cloud
 * encrypts the settings that hold credentials, WordPress stores them as they
 * are because they live in the merchant's own database.
 *
 * @see \Siren\Configs\Database\Service\Datastores\Config\ConfigDatabaseDatastoreHandler
 * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector
 * @see \Siren\Configs\Core\Services\PassthroughConfigValueProtector
 */
interface ConfigValueProtector
{
    /**
     * Returns the value to store for a setting.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param mixed $value The value a caller wants to save.
     * @return mixed The value to write to the database.
     * @throws \Siren\Configs\Core\Exceptions\ConfigValueProtectionException When the value cannot be stored safely.
     */
    public function protect(string $type, string $subtype, string $key, mixed $value): mixed;

    /**
     * Returns the readable value for a stored setting.
     *
     * A secret stored before encryption existed reads as it is, so rows
     * written by an older release keep working until they are encrypted,
     * unless the platform has stopped accepting plain text for secrets.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param mixed $stored The value read from the database.
     * @return mixed The value callers see.
     * @throws \Siren\Configs\Core\Exceptions\ConfigValueUnreadableException When a sealed value fails to open, or plain text is refused.
     */
    public function reveal(string $type, string $subtype, string $key, mixed $stored): mixed;

    /**
     * Whether a stored value should be written again in its protected form:
     * a secret still in plain text, or one sealed with a key that is no
     * longer the active one. Always false while the platform stores secrets
     * as they are.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param mixed $stored The value read from the database.
     * @return bool
     */
    public function needsProtection(string $type, string $subtype, string $key, mixed $stored): bool;

    /**
     * The id of the key that sealed a stored value, or null when the value
     * is not sealed.
     *
     * @param string $type
     * @param string $subtype
     * @param string $key
     * @param mixed $stored The value read from the database.
     * @return string|null
     * @throws \Siren\Configs\Core\Exceptions\ConfigValueUnreadableException When the value claims to be sealed and is malformed.
     */
    public function getSealingKeyId(string $type, string $subtype, string $key, mixed $stored): ?string;
}
