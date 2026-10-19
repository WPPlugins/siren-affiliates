<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Models\InboundConnection;

/**
 * Manages an org's inbound webhook connection settings.
 *
 * Backed by the org-scoped configs table (type 'inbound', subtype
 * {sourceSlug}). Two keys are stored per source and mode:
 *
 * - 'token' ('testToken' in test mode): random 32-hex identifier embedded in
 *   the org's webhook URL. Generated server-side on first configure and kept
 *   stable across secret rotations, so the URL pasted into the external
 *   platform keeps working.
 * - 'signingSecret' ('testSigningSecret' in test mode): the platform-issued
 *   secret used to verify signatures.
 *
 * A source whose storefront records referral visits ({@see \Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits})
 * also gets two live-only keys:
 *
 * - 'storefrontKey': random 32-hex identifier embedded in the public visit
 *   URL that the storefront snippet calls. It is public by design. It only
 *   names the org, and it can do nothing but record a visit.
 * - 'storefrontSecret': server-only key that signs the visit tokens handed
 *   back to the storefront, so a later visit can only add to an opportunity
 *   this org issued to that browser. It never leaves the server.
 *
 * The live and test connections never share a key, so a test token or secret
 * can never verify or route a live delivery, and the reverse. Every method
 * defaults to live mode, which is the only mode connections had before test
 * mode existed, so stored live connections keep working unchanged.
 *
 * All reads/writes run through the tenant-scoped ConfigDatastore, so this
 * service always operates on the current org. Cross-tenant token resolution
 * (webhook receiving) is a platform concern.
 *
 * @see \Siren\SaaS\Auth\InboundTokenAuthMiddleware
 */
class InboundConnectionService
{
    public const CONFIG_TYPE = 'inbound';
    public const KEY_TOKEN = 'token';
    public const KEY_SIGNING_SECRET = 'signingSecret';
    public const KEY_TEST_TOKEN = 'testToken';
    public const KEY_TEST_SIGNING_SECRET = 'testSigningSecret';
    public const KEY_STOREFRONT_KEY = 'storefrontKey';
    public const KEY_STOREFRONT_SECRET = 'storefrontSecret';

    /** The query parameter referral links carry when the org has not chosen one. */
    public const DEFAULT_REFERRAL_PARAM = 'ref';

    protected ConfigDatastore $configs;

    public function __construct(ConfigDatastore $configs)
    {
        $this->configs = $configs;
    }

    /**
     * The config keys that hold endpoint tokens, in every mode.
     *
     * @return list<string>
     */
    public static function tokenKeys(): array
    {
        return [self::KEY_TOKEN, self::KEY_TEST_TOKEN];
    }

    /**
     * Gets the current org's connection for the given source, if configured.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @return InboundConnection|null Null when the source has never been configured in this mode.
     */
    public function getConnection(string $sourceSlug, string $mode = InboundMode::LIVE): ?InboundConnection
    {
        $token = $this->configs->getConfigValue(self::CONFIG_TYPE, $sourceSlug, $this->tokenKey($mode));

        if (!is_string($token) || $token === '') {
            return null;
        }

        $secret = $this->configs->getConfigValue(self::CONFIG_TYPE, $sourceSlug, $this->secretKey($mode));

        return new InboundConnection($sourceSlug, $token, is_string($secret) ? $secret : '', $mode);
    }

    /**
     * Finds which of the current org's connections owns a webhook URL token.
     *
     * The live connection is checked first. The test connection is checked
     * only when the caller allows it, so a source without test mode can
     * never resolve a test token.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $token The token from the webhook URL.
     * @param bool $includeTest Whether the test connection may match.
     * @return InboundConnection|null Null when no connection owns the token.
     */
    public function getConnectionForToken(string $sourceSlug, string $token, bool $includeTest): ?InboundConnection
    {
        if ($token === '') {
            return null;
        }

        $live = $this->getConnection($sourceSlug);

        if ($live !== null && hash_equals($live->getToken(), $token)) {
            return $live;
        }

        if (!$includeTest) {
            return null;
        }

        $test = $this->getConnection($sourceSlug, InboundMode::TEST);

        if ($test !== null && hash_equals($test->getToken(), $token)) {
            return $test;
        }

        return null;
    }

    /**
     * Gets the current org's connection, minting the endpoint token if needed.
     *
     * Used by the dashboard status endpoint: the customer must paste the
     * webhook URL into the external platform BEFORE the platform reveals a
     * signing secret, so the URL (and therefore the token) has to exist
     * ahead of the secret. The connection counts as configured only once a
     * signing secret is stored.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @return InboundConnection
     * @throws DatastoreErrorException
     */
    public function getOrCreateConnection(string $sourceSlug, string $mode = InboundMode::LIVE): InboundConnection
    {
        $connection = $this->getConnection($sourceSlug, $mode);

        if ($connection !== null) {
            return $connection;
        }

        $token = bin2hex(random_bytes(16));
        $this->configs->setConfig(self::CONFIG_TYPE, $sourceSlug, $this->tokenKey($mode), $token);

        return new InboundConnection($sourceSlug, $token, '', $mode);
    }

    /**
     * Configures (or rotates the secret of) the current org's connection.
     *
     * Generates the endpoint token on first configure; subsequent calls only
     * replace the signing secret so the webhook URL stays stable.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $signingSecret The signing secret issued by the external platform.
     * @param string $mode One of the InboundMode constants.
     * @return InboundConnection The resulting connection.
     * @throws DatastoreErrorException
     */
    public function configure(string $sourceSlug, string $signingSecret, string $mode = InboundMode::LIVE): InboundConnection
    {
        $token = $this->configs->getConfigValue(self::CONFIG_TYPE, $sourceSlug, $this->tokenKey($mode));

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(16));
            $this->configs->setConfig(self::CONFIG_TYPE, $sourceSlug, $this->tokenKey($mode), $token);
        }

        $this->configs->setConfig(self::CONFIG_TYPE, $sourceSlug, $this->secretKey($mode), $signingSecret);

        return new InboundConnection($sourceSlug, $token, $signingSecret, $mode);
    }

    /**
     * Gets the current org's public storefront key for a source, if one was minted.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @return string|null
     */
    public function getStorefrontKey(string $sourceSlug): ?string
    {
        $key = $this->configs->getConfigValue(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_KEY);

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * Gets the current org's storefront key for a source, minting it and its signing secret if needed.
     *
     * Like the webhook token, the key is minted when the dashboard first
     * shows the setup screen, so the snippet the merchant copies already
     * carries it. It stays stable until the live connection is disabled.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @return string The storefront key.
     * @throws DatastoreErrorException
     */
    public function getOrCreateStorefrontKey(string $sourceSlug): string
    {
        $key = $this->getStorefrontKey($sourceSlug);

        if ($key !== null && $this->getStorefrontSecret($sourceSlug) !== null) {
            return $key;
        }

        $key = $key ?? bin2hex(random_bytes(16));
        $this->configs->setConfig(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_SECRET, bin2hex(random_bytes(32)));
        $this->configs->setConfig(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_KEY, $key);

        // Two first views at the same moment can both mint. Show the key that
        // was stored last, which is the one the visit URL resolves.
        return $this->getStorefrontKey($sourceSlug) ?? $key;
    }

    /**
     * Gets the server-only secret that signs the current org's storefront visit tokens.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @return string|null Null when no storefront key was minted.
     */
    public function getStorefrontSecret(string $sourceSlug): ?string
    {
        $secret = $this->configs->getConfigValue(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_SECRET);

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /**
     * The query parameter the current org's referral links carry the tracking code in.
     *
     * The storefront snippet reads the code from this parameter, so it must
     * match the links the org's collaborators share.
     *
     * @return string
     * @see \Siren\Engagements\Core\Locators\CollaboratorFromUrl
     */
    public function getReferralParam(): string
    {
        $param = $this->configs->getConfigValue('collaborator', 'urlReference', 'key', self::DEFAULT_REFERRAL_PARAM);

        return is_string($param) && trim($param) !== '' ? trim($param) : self::DEFAULT_REFERRAL_PARAM;
    }

    /**
     * Disables the current org's connection for the given source and mode.
     *
     * Deletes both the token and the signing secret. The org's webhook URL
     * for that mode immediately stops resolving (404), and a later
     * re-configure issues a fresh token (and therefore a new URL). The other
     * mode's connection is left alone.
     *
     * Disabling the live connection also deletes the storefront key and its
     * secret, so the storefront visit URL stops resolving too, and earlier
     * visit tokens stop verifying. Reconnecting issues a new key, so the
     * merchant pastes a fresh snippet.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @return void
     */
    public function disable(string $sourceSlug, string $mode = InboundMode::LIVE): void
    {
        $this->configs->deleteConfig(self::CONFIG_TYPE, $sourceSlug, $this->tokenKey($mode));
        $this->configs->deleteConfig(self::CONFIG_TYPE, $sourceSlug, $this->secretKey($mode));

        if ($mode === InboundMode::LIVE) {
            $this->configs->deleteConfig(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_KEY);
            $this->configs->deleteConfig(self::CONFIG_TYPE, $sourceSlug, self::KEY_STOREFRONT_SECRET);
        }
    }

    /**
     * @param string $mode One of the InboundMode constants.
     * @return string The config key holding the mode's endpoint token.
     */
    protected function tokenKey(string $mode): string
    {
        return $mode === InboundMode::TEST ? self::KEY_TEST_TOKEN : self::KEY_TOKEN;
    }

    /**
     * @param string $mode One of the InboundMode constants.
     * @return string The config key holding the mode's signing secret.
     */
    protected function secretKey(string $mode): string
    {
        return $mode === InboundMode::TEST ? self::KEY_TEST_SIGNING_SECRET : self::KEY_SIGNING_SECRET;
    }
}
