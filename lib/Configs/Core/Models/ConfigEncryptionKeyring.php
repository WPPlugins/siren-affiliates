<?php

namespace Siren\Configs\Core\Models;

use Siren\Configs\Core\Exceptions\ConfigEncryptionKeyException;

/**
 * The keys that encrypt secret settings, each named by a short id.
 *
 * The first key encrypts every new value. The others only decrypt, so a key
 * can be rotated without losing what it sealed: put the new key first, keep
 * the old one after it, re-encrypt, then drop the old one.
 *
 * Written as one value, a comma-separated list of `id:base64key` entries:
 *
 *     SIREN_CONFIG_ENCRYPTION_KEYS="2026-10:base64key,2026-01:base64key"
 *
 * Each key is 32 random bytes. The id is stored next to every value it
 * seals, so it must be unique and should never be reused for a new key.
 *
 * The key bytes never live on the object. They sit in a private static
 * vault, keyed by a random handle, so var_dump, print_r, var_export, an
 * array cast, and serialize all see only the handle and the ids. The vault
 * entry is wiped when the keyring is destroyed.
 */
final class ConfigEncryptionKeyring
{
    /** Name of the setting the keys are read from, used in messages. */
    public const SETTING = 'SIREN_CONFIG_ENCRYPTION_KEYS';

    public const KEY_BYTES = 32;

    /** Ids are stored in every sealed value, so they are short and plain. */
    public const ID_PATTERN = '/\A[A-Za-z0-9_-]{1,16}\z/';

    /**
     * Fewest different byte values a key may hold. Random 32-byte keys hold
     * about 30 on average, and the odds of fewer than 16 are about 3.2e-17.
     */
    public const MIN_DISTINCT_BYTES = 16;

    /** @var array<string, array<string, string>> Key bytes by handle, then by id. */
    private static array $vault = [];

    private string $handle;

    /** @var list<string> Key ids, the active one first. */
    private array $ids;

    /**
     * @param array<string, string> $keys Raw key bytes by id, the active key first.
     */
    private function __construct(#[\SensitiveParameter] array $keys)
    {
        $this->handle = bin2hex(random_bytes(16));
        $this->ids = array_map('strval', array_keys($keys));
        self::$vault[$this->handle] = $keys;
    }

    /**
     * Parses the keyring from its written form.
     *
     * @param string $spec Comma-separated `id:base64key` entries, the active key first.
     * @return self
     * @throws ConfigEncryptionKeyException When the value is empty, or any entry is malformed or not a usable key.
     */
    public static function fromString(#[\SensitiveParameter] string $spec): self
    {
        if (trim($spec) === '') {
            throw new ConfigEncryptionKeyException(
                \esc_html(self::SETTING . ' is not set. See saas/.env.example for how to generate a key.'
            ));
        }

        $keys = [];

        foreach (explode(',', $spec) as $position => $entry) {
            $entry = trim($entry);
            $number = $position + 1;
            $separator = strpos($entry, ':');

            if ($separator === false) {
                throw new ConfigEncryptionKeyException(\esc_html(self::SETTING . " entry {$number} must be written as id:base64key."));
            }

            $id = substr($entry, 0, $separator);
            $encoded = substr($entry, $separator + 1);

            if (!preg_match(self::ID_PATTERN, $id)) {
                throw new ConfigEncryptionKeyException(
                    \esc_html(self::SETTING . " entry {$number} has an id that is not 1 to 16 letters, digits, dashes, or underscores."
                ));
            }

            if (array_key_exists($id, $keys)) {
                throw new ConfigEncryptionKeyException(\esc_html(self::SETTING . " lists the key id \"{$id}\" more than once."));
            }

            $key = base64_decode($encoded, true);

            if (!is_string($key) || strlen($key) !== self::KEY_BYTES) {
                throw new ConfigEncryptionKeyException(
                    \esc_html(self::SETTING . " key \"{$id}\" must be " . self::KEY_BYTES . ' random bytes, base64 encoded.'
                ));
            }

            if (self::isDegenerate($key)) {
                throw new ConfigEncryptionKeyException(
                    \esc_html(self::SETTING . " key \"{$id}\" is not random. Generate one with random_bytes(" . self::KEY_BYTES . ').'
                ));
            }

            foreach ($keys as $otherId => $otherKey) {
                if (hash_equals($otherKey, $key)) {
                    throw new ConfigEncryptionKeyException(
                        \esc_html(self::SETTING . " uses the same key under the ids \"{$otherId}\" and \"{$id}\". Each id needs its own key."
                    ));
                }
            }

            $keys[$id] = $key;
        }

        return new self($keys);
    }

    /**
     * A key that is plainly not random: too few different byte values (an
     * all-zero key, one byte repeated, a short pattern repeated), or bytes
     * that climb or fall by a fixed step.
     */
    private static function isDegenerate(#[\SensitiveParameter] string $key): bool
    {
        $bytes = array_values(unpack('C*', $key) ?: []);

        if (count(array_unique($bytes)) < self::MIN_DISTINCT_BYTES) {
            return true;
        }

        $step = ($bytes[1] - $bytes[0] + 256) % 256;

        for ($i = 2, $count = count($bytes); $i < $count; $i++) {
            if (($bytes[$i] - $bytes[$i - 1] + 256) % 256 !== $step) {
                return false;
            }
        }

        return true;
    }

    /**
     * The id of the key that encrypts new values.
     */
    public function getActiveKeyId(): string
    {
        return $this->ids[0];
    }

    /**
     * The key that encrypts new values.
     */
    public function getActiveKey(): string
    {
        return self::$vault[$this->handle][$this->getActiveKeyId()];
    }

    /**
     * The key with the given id, or null when it is not configured.
     */
    public function getKey(string $id): ?string
    {
        return self::$vault[$this->handle][$id] ?? null;
    }

    /**
     * Every configured key id, the active one first.
     *
     * @return list<string>
     */
    public function getKeyIds(): array
    {
        return $this->ids;
    }

    /**
     * Keeps key bytes out of var_dump, print_r, and error reports.
     *
     * @return array{active: string, keyIds: list<string>}
     */
    public function __debugInfo(): array
    {
        return ['active' => $this->getActiveKeyId(), 'keyIds' => $this->getKeyIds()];
    }

    /**
     * Keeps key bytes out of anything that serializes this object, such as a
     * cache.
     *
     * @return array<string, never>
     */
    public function __serialize(): array
    {
        throw new \LogicException('The settings encryption keyring cannot be serialized.');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('The settings encryption keyring cannot be unserialized.');
    }

    /**
     * Gives a copy its own vault entry, so destroying either copy leaves the
     * other's keys in place.
     */
    public function __clone()
    {
        $keys = self::$vault[$this->handle] ?? [];
        $this->handle = bin2hex(random_bytes(16));
        self::$vault[$this->handle] = $keys;
    }

    /**
     * Wipes the key bytes when the keyring goes away.
     */
    public function __destruct()
    {
        if (!isset(self::$vault[$this->handle])) {
            return;
        }

        foreach (self::$vault[$this->handle] as &$key) {
            sodium_memzero($key);
        }
        unset($key);

        unset(self::$vault[$this->handle]);
    }
}
