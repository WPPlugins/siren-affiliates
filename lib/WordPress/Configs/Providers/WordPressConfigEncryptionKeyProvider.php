<?php

namespace Siren\WordPress\Configs\Providers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Exceptions\ConfigEncryptionKeyException;
use Siren\Configs\Core\Interfaces\ConfigEncryptionKeyProvider;
use Siren\Configs\Core\Models\ConfigEncryptionKeyring;

/**
 * The keys that encrypt payout credentials on a WordPress site.
 *
 * The keys live outside the database, so a database dump or backup on its
 * own does not reveal a credential:
 *
 *  - A site owner may define SIREN_CONFIG_ENCRYPTION_KEYS in wp-config.php,
 *    written like Cloud's setting ("id:base64key", the active key first).
 *    Its first key then encrypts new values.
 *  - Every site also has a key derived from its LOGGED_IN_KEY and
 *    LOGGED_IN_SALT, which wp-config.php defines. It encrypts new values
 *    when the constant above is not set, and always reads the values it
 *    sealed, so adding the constant later loses nothing.
 *
 * When wp-config.php leaves those salts undefined or at their placeholder,
 * WordPress keeps generated ones in the database, and wp_salt() reads them.
 * The derived key then comes from there, so a full database dump holds both
 * the sealed value and what opens it. Such a site should define its salts,
 * or SIREN_CONFIG_ENCRYPTION_KEYS, in wp-config.php.
 *
 * The derived key's id is a short fingerprint of the key, so a value sealed
 * under salts that were later changed names a key this site no longer has,
 * and reads as unset instead of failing. The merchant saves the credential
 * again. The same happens on a staging copy with its own salts. A copy that
 * reuses the live site's wp-config.php reads the credentials as before.
 *
 * Nothing here logs or returns key material. Messages name key ids only.
 *
 * @see \Siren\WordPress\Configs\Services\WordPressConfigValueProtector
 */
class WordPressConfigEncryptionKeyProvider implements ConfigEncryptionKeyProvider
{
    /** The wp-config.php constant a site owner may set to supply their own keys. */
    public const CONSTANT = ConfigEncryptionKeyring::SETTING;

    /** Separates the derived key from any other use of the salts. */
    public const DERIVATION_INFO = 'siren-config-encryption-v1';

    /** Starts the id of the key derived from the salts. */
    public const DERIVED_ID_PREFIX = 'wp';

    /** The value wp-config-sample.php ships for every salt. */
    public const SALT_PLACEHOLDER = 'put your unique phrase here';

    protected ?ConfigEncryptionKeyring $keyring = null;

    protected bool $resolved = false;

    public function __construct(protected LoggerStrategy $logger)
    {
    }

    /** @inheritDoc */
    public function hasKeyring(): bool
    {
        return $this->resolve() !== null;
    }

    /** @inheritDoc */
    public function getKeyring(): ConfigEncryptionKeyring
    {
        $keyring = $this->resolve();

        if ($keyring === null) {
            throw new ConfigEncryptionKeyException(
                'No key is available to encrypt payout credentials. Define LOGGED_IN_KEY and LOGGED_IN_SALT in wp-config.php.'
            );
        }

        return $keyring;
    }

    /**
     * Builds the keyring once per request.
     */
    protected function resolve(): ?ConfigEncryptionKeyring
    {
        if ($this->resolved) {
            return $this->keyring;
        }

        $this->resolved = true;
        $derived = $this->derivedEntry();
        $configured = trim($this->configuredSpec());

        if ($configured !== '') {
            try {
                $this->keyring = ConfigEncryptionKeyring::fromString($derived === null ? $configured : $configured . ',' . $derived);

                return $this->keyring;
            } catch (ConfigEncryptionKeyException $e) {
                // The message names the constant and the entry, never a key.
                $this->logger->error(
                    self::CONSTANT . ' in wp-config.php could not be used, so Siren encrypts payout credentials with '
                    . 'the key derived from the site\'s salts instead. ' . $e->getMessage()
                );
            }
        }

        $this->keyring = $derived === null ? null : ConfigEncryptionKeyring::fromString($derived);

        return $this->keyring;
    }

    /**
     * The derived key as a keyring entry, or null when the site has no
     * salts to derive it from.
     */
    protected function derivedEntry(): ?string
    {
        $material = $this->saltMaterial();

        if ($material === null || $material === '') {
            return null;
        }

        $key = hash_hkdf('sha256', $material, ConfigEncryptionKeyring::KEY_BYTES, self::DERIVATION_INFO);
        $id = self::DERIVED_ID_PREFIX . substr(hash_hmac('sha256', self::DERIVATION_INFO . ':id', $key), 0, 12);

        return $id . ':' . base64_encode($key);
    }

    /**
     * The value of SIREN_CONFIG_ENCRYPTION_KEYS, or an empty string when the
     * site does not define it.
     */
    protected function configuredSpec(): string
    {
        if (!defined(self::CONSTANT)) {
            return '';
        }

        $value = constant(self::CONSTANT);

        return is_string($value) ? $value : '';
    }

    /**
     * The secret the derived key comes from: LOGGED_IN_KEY and
     * LOGGED_IN_SALT when wp-config.php sets both, otherwise what wp_salt()
     * returns for them.
     */
    protected function saltMaterial(): ?string
    {
        $key = $this->constantValue('LOGGED_IN_KEY');
        $salt = $this->constantValue('LOGGED_IN_SALT');

        if ($this->isUsableSalt($key) && $this->isUsableSalt($salt)) {
            return $key . $salt;
        }

        if (function_exists('wp_salt')) {
            $generated = (string) wp_salt('logged_in');

            return $generated !== '' ? $generated : null;
        }

        return null;
    }

    protected function constantValue(string $name): string
    {
        if (!defined($name)) {
            return '';
        }

        $value = constant($name);

        return is_string($value) ? $value : '';
    }

    /**
     * Whether a salt from wp-config.php is a real one: set, long enough to
     * be random, and not the sample file's placeholder.
     */
    protected function isUsableSalt(string $value): bool
    {
        return strlen($value) >= 32 && $value !== self::SALT_PLACEHOLDER;
    }
}
