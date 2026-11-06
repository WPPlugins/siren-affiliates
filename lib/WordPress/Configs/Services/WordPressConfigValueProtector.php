<?php

namespace Siren\WordPress\Configs\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Exceptions\ConfigValueUnreadableException;
use Siren\Configs\Core\Interfaces\ConfigEncryptionStage;
use Siren\Configs\Core\Services\ProtectedConfigKeys;
use Siren\Configs\Service\Services\EncryptingConfigValueProtector;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\WordPress\Configs\Providers\WordPressConfigEncryptionKeyProvider;

/**
 * Encrypts the payout credentials a WordPress site stores: the Stripe secret
 * key, the Stripe webhook signing secret, and the PayPal client secret.
 *
 * It seals them the way Siren Cloud does ({@see EncryptingConfigValueProtector}),
 * with keys that live in wp-config.php rather than the database
 * ({@see WordPressConfigEncryptionKeyProvider}). Every other setting is stored
 * as it is, as before.
 *
 * Two things differ from Cloud:
 *
 *  - A site is one tenant, so every value is bound to the same fixed org id.
 *  - A stored credential that cannot be opened, because the site's salts
 *    changed or the database was copied to a site with its own wp-config.php,
 *    reads as unset. The payout settings then show it as not configured, and
 *    the merchant saves it again. The failure is logged by setting and key id.
 *
 * Plain text written by an older release still reads, and is encrypted by
 * {@see \Siren\WordPress\Configs\UpgradeRoutines\EncryptStoredPayoutCredentials}
 * on upgrade, or the next time the merchant saves it.
 */
class WordPressConfigValueProtector extends EncryptingConfigValueProtector
{
    /**
     * The settings a WordPress site encrypts, each as type, subtype and key.
     * Every one is also in {@see ProtectedConfigKeys::KEYS}.
     *
     * The customer email hashing keys are left out on purpose: a site whose
     * salts change would lose them and could no longer match returning
     * customers, while a payout credential can simply be entered again.
     */
    public const SEALED = [
        ['stripe', 'api', 'secret_key'],
        ['stripe', 'webhook', 'signing_secret'],
        ['paypal', 'api', 'client_secret'],
    ];

    /** @var array<string, true> Settings whose unreadable value was already logged in this request. */
    protected array $reported = [];

    public function __construct(
        WordPressConfigEncryptionKeyProvider $keys,
        ProtectedConfigKeys $protectedKeys,
        LoggerStrategy $logger
    ) {
        parent::__construct($keys, $protectedKeys, self::singleSite(), self::stageFor($keys), $logger);
    }

    /** @inheritDoc */
    public function protect(string $type, string $subtype, string $key, mixed $value): mixed
    {
        if (!self::seals($type, $subtype, $key)) {
            return $value;
        }

        return parent::protect($type, $subtype, $key, $value);
    }

    /** @inheritDoc */
    public function reveal(string $type, string $subtype, string $key, mixed $stored): mixed
    {
        if (!self::seals($type, $subtype, $key)) {
            return $stored;
        }

        try {
            return parent::reveal($type, $subtype, $key, $stored);
        } catch (ConfigValueUnreadableException $e) {
            $this->reportUnreadable($type, $subtype, $key, $e);

            return null;
        }
    }

    /** @inheritDoc */
    public function needsProtection(string $type, string $subtype, string $key, mixed $stored): bool
    {
        if (!self::seals($type, $subtype, $key)) {
            return false;
        }

        try {
            if (!parent::needsProtection($type, $subtype, $key, $stored)) {
                return false;
            }

            // A value sealed with a key this site no longer has would be
            // due for resealing, but it cannot be opened to reseal it.
            if (parent::getSealingKeyId($type, $subtype, $key, $stored) !== null) {
                parent::reveal($type, $subtype, $key, $stored);
            }

            return true;
        } catch (ConfigValueUnreadableException $e) {
            // Nothing can be resealed from a value that does not open.
            return false;
        }
    }

    /** @inheritDoc */
    public function getSealingKeyId(string $type, string $subtype, string $key, mixed $stored): ?string
    {
        if (!self::seals($type, $subtype, $key)) {
            return null;
        }

        return parent::getSealingKeyId($type, $subtype, $key, $stored);
    }

    /**
     * Whether a WordPress site encrypts the setting, ignoring letter case and
     * surrounding spaces as the settings table does.
     */
    public static function seals(string $type, string $subtype, string $key): bool
    {
        $address = [ProtectedConfigKeys::normalize($type), ProtectedConfigKeys::normalize($subtype), ProtectedConfigKeys::normalize($key)];

        foreach (self::SEALED as $sealed) {
            if ($address === $sealed) {
                return true;
            }
        }

        return false;
    }

    /**
     * Logs an unreadable credential once per request. The message names the
     * setting and the reason, never the value.
     */
    protected function reportUnreadable(string $type, string $subtype, string $key, ConfigValueUnreadableException $e): void
    {
        $address = "{$type}/{$subtype}/{$key}";

        if (isset($this->reported[$address])) {
            return;
        }

        $this->reported[$address] = true;
        $this->logger->error(
            "The stored {$address} payout credential could not be decrypted with this site's keys, so it is treated as "
            . 'not set. This happens when the salts in wp-config.php change or the database is copied to another site. '
            . 'Save the credential again in the payout settings. (' . (new \ReflectionClass($e))->getShortName() . ')'
        );
    }

    /**
     * A WordPress site is one tenant. Its values are bound to org 0.
     */
    protected static function singleSite(): TenantContextProvider
    {
        return new class implements TenantContextProvider {
            public function getOrgId(): int
            {
                return 0;
            }

            public function setOrgId(int $orgId): void
            {
                // A WordPress site has one tenant, so there is nothing to switch.
            }

            public function clearOrgId(): void
            {
                // A WordPress site has one tenant, so there is nothing to clear.
            }
        };
    }

    /**
     * Encrypts whenever the site has a key, and always reads plain text an
     * older release wrote.
     */
    protected static function stageFor(WordPressConfigEncryptionKeyProvider $keys): ConfigEncryptionStage
    {
        return new class($keys) implements ConfigEncryptionStage {
            public function __construct(private WordPressConfigEncryptionKeyProvider $keys)
            {
            }

            public function isEnabled(): bool
            {
                return $this->keys->hasKeyring();
            }

            public function refusesPlainText(): bool
            {
                return false;
            }
        };
    }
}
