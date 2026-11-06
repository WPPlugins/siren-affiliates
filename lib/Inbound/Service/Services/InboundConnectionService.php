<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\Inbound\Core\Datastores\InboundConnectionRecord\Interfaces\InboundConnectionRecordDatastore;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Models\InboundConnectionRecord;
use Siren\Properties\Core\Events\PropertyIntegrationConnected;
use Siren\Properties\Core\Events\PropertyIntegrationDisconnected;
use Siren\Properties\Core\Events\PropertyIntegrationSecretReplaced;

/**
 * Manages the inbound webhook connections of the current org's Properties.
 *
 * A Property has at most one connection per source and mode, stored as a row of
 * the inbound connections table ({@see InboundConnectionRecord}). A row holds:
 *
 * - `token`: random 32-hex identifier embedded in the connection's webhook
 *   URL. Generated server-side on first use and kept stable across secret
 *   rotations, so the URL pasted into the external platform keeps working.
 * - `signingSecret`: the platform-issued secret used to verify signatures.
 *
 * A source whose storefront records referral visits ({@see \Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits})
 * also gets two live-only values on its live row:
 *
 * - `storefrontKey`: random 32-hex identifier embedded in the public visit
 *   URL that the storefront snippet calls. It is public by design. It only
 *   names the connection, and it can do nothing but record a visit.
 * - `storefrontSecret`: server-only key that signs the visit tokens handed
 *   back to the storefront, so a later visit can only add to an opportunity
 *   this connection issued to that browser. It never leaves the server.
 *
 * The live and test connections never share a key, so a test token or secret
 * can never verify or route a live delivery, and the reverse. Every method
 * defaults to live mode.
 *
 * Methods take the Property they are for. When the caller does not name one,
 * {@see InboundPropertyResolver} picks the only one that fits, so code and
 * routes written before Properties keep working for an organization with a
 * single Property, and refuse to guess for one with several.
 *
 * The two secrets are sealed exactly as the settings table seals them, under
 * an address that names the source and the Property (`inbound`,
 * `{source}@property:{id}`, `signingSecret` and so on).
 *
 * All reads and writes run through the tenant-scoped datastore, so this
 * service always operates on the current org. Cross-tenant token resolution
 * (webhook receiving) is a platform concern.
 *
 * Disconnecting also deletes what the connection noted about its deliveries
 * ({@see InboundDeliveryReceiptService}).
 *
 * Connecting, replacing a signing secret and disconnecting are announced
 * after the write, so they show in the Property's activity. The events name
 * the source and mode only, never a token or secret.
 *
 * @see \Siren\SaaS\Auth\InboundTokenAuthMiddleware
 */
class InboundConnectionService
{
    /** The settings type the connections lived under before they moved to Properties. */
    public const CONFIG_TYPE = 'inbound';
    public const KEY_TOKEN = 'token';
    public const KEY_SIGNING_SECRET = 'signingSecret';
    public const KEY_TEST_TOKEN = 'testToken';
    public const KEY_TEST_SIGNING_SECRET = 'testSigningSecret';
    public const KEY_STOREFRONT_KEY = 'storefrontKey';
    public const KEY_STOREFRONT_SECRET = 'storefrontSecret';
    public const KEY_STOREFRONT_ISSUED_AT = 'storefrontIssuedAt';

    /** The query parameter referral links carry when the org has not chosen one. */
    public const DEFAULT_REFERRAL_PARAM = 'ref';

    public function __construct(
        protected InboundConnectionRecordDatastore $records,
        protected ConfigValueProtector $protector,
        protected InboundPropertyResolver $properties,
        protected ConfigDatastore $configs,
        protected ?EventStrategy $events = null,
        protected ?InboundDeliveryReceiptService $receipts = null
    ) {
    }

    /**
     * The settings keys that held endpoint tokens before the move, in every mode.
     *
     * @return list<string>
     */
    public static function tokenKeys(): array
    {
        return [self::KEY_TOKEN, self::KEY_TEST_TOKEN];
    }

    /**
     * Gets a Property's connection for the given source, if configured.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return InboundConnection|null Null when the source has never been configured in this mode.
     * @throws PropertyRequiredException When several Properties could be meant.
     */
    public function getConnection(string $sourceSlug, string $mode = InboundMode::LIVE, ?int $propertyId = null): ?InboundConnection
    {
        $propertyId ??= $this->properties->forRead($sourceSlug);

        if ($propertyId === null) {
            return null;
        }

        $record = $this->find($propertyId, $sourceSlug, $mode);

        return $record === null ? null : $this->toConnection($record);
    }

    /**
     * Gets a Property's connection for a source's setup screen, without
     * starting setup.
     *
     * The Property is chosen as setup would choose it, so a screen that has
     * several to choose from asks, as it would when setup starts. Reading
     * never writes: an org with no Property gets none, and a source that was
     * never set up gets no connection.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return InboundConnection|null Null when setup has not started in this mode.
     * @throws DatastoreErrorException
     * @throws PropertyRequiredException When the choice of Property is the caller's.
     */
    public function viewConnection(string $sourceSlug, string $mode = InboundMode::LIVE, ?int $propertyId = null): ?InboundConnection
    {
        $propertyId ??= $this->properties->forSetupView($sourceSlug);

        if ($propertyId === null) {
            return null;
        }

        $record = $this->find($propertyId, $sourceSlug, $mode);

        return $record === null ? null : $this->toConnection($record);
    }

    /**
     * Finds which of the current org's connections owns a webhook URL token.
     *
     * The live connection matches always. The test connection matches only
     * when the caller allows it, so a source without test mode can never
     * resolve a test token.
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

        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([
            ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
            ['column' => 'token', 'operator' => '=', 'value' => $token],
        ], 1);

        $record = $rows[0] ?? null;

        if (!$record instanceof InboundConnectionRecord || !hash_equals($record->getToken(), $token)) {
            return null;
        }

        if ($record->getMode() === InboundMode::TEST && !$includeTest) {
            return null;
        }

        return $this->toConnection($record);
    }

    /**
     * Gets a Property's connection, minting the endpoint token if needed.
     *
     * Used when the merchant starts setting a source up: they must paste the
     * webhook URL into the external platform BEFORE the platform reveals a
     * signing secret, so the URL (and therefore the token) has to exist
     * ahead of the secret. The connection counts as configured only once a
     * signing secret is stored. Reading a setup screen uses
     * {@see viewConnection()}, which makes nothing.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return InboundConnection
     * @throws DatastoreErrorException
     * @throws PropertyRequiredException When the choice of Property is the caller's.
     */
    public function getOrCreateConnection(string $sourceSlug, string $mode = InboundMode::LIVE, ?int $propertyId = null): InboundConnection
    {
        $propertyId ??= $this->properties->forSetup($sourceSlug);

        return $this->toConnection($this->findOrCreate($propertyId, $sourceSlug, $mode));
    }

    /**
     * Configures (or rotates the secret of) a Property's connection.
     *
     * Generates the endpoint token on first configure; subsequent calls only
     * replace the signing secret so the webhook URL stays stable.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $signingSecret The signing secret issued by the external platform.
     * @param string $mode One of the InboundMode constants.
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return InboundConnection The resulting connection.
     * @throws DatastoreErrorException
     * @throws PropertyRequiredException When the choice of Property is the caller's.
     */
    public function configure(string $sourceSlug, string $signingSecret, string $mode = InboundMode::LIVE, ?int $propertyId = null): InboundConnection
    {
        $propertyId ??= $this->properties->forSetup($sourceSlug);
        $record = $this->findOrCreate($propertyId, $sourceSlug, $mode);
        $hadSecret = $record->getSealedSigningSecret() !== null && $record->getSealedSigningSecret() !== '';

        $this->records->update($record->getId(), [
            'signingSecret' => $this->protector->protect(
                self::CONFIG_TYPE,
                $this->address($sourceSlug, $propertyId),
                $this->secretKey($mode),
                $signingSecret
            ),
        ]);

        $this->events?->broadcast($hadSecret
            ? new PropertyIntegrationSecretReplaced($propertyId, $sourceSlug, $mode, ProductOwnerCatalogService::labelFor($sourceSlug))
            : new PropertyIntegrationConnected($propertyId, $sourceSlug, $mode, ProductOwnerCatalogService::labelFor($sourceSlug)));

        return new InboundConnection($sourceSlug, $record->getToken(), $signingSecret, $mode, $propertyId);
    }

    /**
     * Gets a Property's public storefront key for a source, if one was minted.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return string|null
     * @throws PropertyRequiredException When several Properties could be meant.
     */
    public function getStorefrontKey(string $sourceSlug, ?int $propertyId = null): ?string
    {
        $record = $this->liveRecordForRead($sourceSlug, $propertyId);
        $key = $record?->getStorefrontKey();

        return $key !== null && $key !== '' ? $key : null;
    }

    /**
     * Gets a Property's storefront key for a source, minting it and its signing secret if needed.
     *
     * Like the webhook token, the key is minted when the merchant starts
     * setting the source up, so the snippet the merchant copies already
     * carries it. It stays stable until the live connection is disabled.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return string The storefront key.
     * @throws DatastoreErrorException
     * @throws PropertyRequiredException When the choice of Property is the caller's.
     */
    public function getOrCreateStorefrontKey(string $sourceSlug, ?int $propertyId = null): string
    {
        $propertyId ??= $this->properties->forSetup($sourceSlug);
        $record = $this->findOrCreate($propertyId, $sourceSlug, InboundMode::LIVE);

        $key = $record->getStorefrontKey();
        $hasKey = $key !== null && $key !== '';
        $hasSecret = $record->getSealedStorefrontSecret() !== null && $record->getSealedStorefrontSecret() !== '';

        if ($hasKey && $hasSecret) {
            return (string) $key;
        }

        $key = $hasKey ? (string) $key : bin2hex(random_bytes(16));

        $this->records->update($record->getId(), [
            'storefrontKey' => $key,
            'storefrontSecret' => $this->protector->protect(
                self::CONFIG_TYPE,
                $this->address($sourceSlug, $propertyId),
                self::KEY_STOREFRONT_SECRET,
                bin2hex(random_bytes(32))
            ),
            'storefrontIssuedAt' => $record->getStorefrontIssuedAt() ?? time(),
        ]);

        // Two first views at the same moment can both mint. Show the key that
        // was stored last, which is the one the visit URL resolves.
        return $this->getStorefrontKey($sourceSlug, $propertyId) ?? $key;
    }

    /**
     * When a Property's storefront key for a source was first handed out, as Unix time.
     *
     * The hosted tracker token is dated by it, so the merchant's snippet is the
     * same on every page load. A key minted before this was recorded gets the
     * time of the first read.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return int
     * @throws PropertyRequiredException When several Properties could be meant.
     */
    public function getStorefrontIssuedAt(string $sourceSlug, ?int $propertyId = null): int
    {
        $record = $this->liveRecordForRead($sourceSlug, $propertyId);

        if ($record === null) {
            return time();
        }

        $issuedAt = $record->getStorefrontIssuedAt();

        if ($issuedAt !== null && $issuedAt > 0) {
            return $issuedAt;
        }

        $issuedAt = time();
        $this->records->update($record->getId(), ['storefrontIssuedAt' => $issuedAt]);

        // Two first reads at the same moment can both write. Return the time
        // that was stored last, so every response carries the stored value.
        $stored = $this->liveRecordForRead($sourceSlug, $record->getPropertyId())?->getStorefrontIssuedAt();

        return $stored !== null && $stored > 0 ? $stored : $issuedAt;
    }

    /**
     * Gets the server-only secret that signs a Property's storefront visit tokens.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return string|null Null when no storefront key was minted.
     * @throws PropertyRequiredException When several Properties could be meant.
     */
    public function getStorefrontSecret(string $sourceSlug, ?int $propertyId = null): ?string
    {
        $record = $this->liveRecordForRead($sourceSlug, $propertyId);

        if ($record === null || $record->getSealedStorefrontSecret() === null) {
            return null;
        }

        $secret = $this->protector->reveal(
            self::CONFIG_TYPE,
            $this->address($sourceSlug, $record->getPropertyId()),
            self::KEY_STOREFRONT_SECRET,
            $record->getSealedStorefrontSecret()
        );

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
     * Disables a Property's connection for the given source and mode.
     *
     * Deletes the row, with its token and signing secret. The webhook URL for
     * that mode immediately stops resolving (404), and a later re-configure
     * issues a fresh token (and therefore a new URL). The other mode's
     * connection is left alone.
     *
     * Disabling the live connection also deletes the storefront key and its
     * secret, so the storefront visit URL stops resolving too, and earlier
     * visit tokens stop verifying. Reconnecting issues a new key, so the
     * merchant pastes a fresh snippet.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $mode One of the InboundMode constants.
     * @param int|null $propertyId The Property, or null for the one the request or the organization makes clear.
     * @return void
     * @throws PropertyRequiredException When several Properties could be meant.
     */
    public function disable(string $sourceSlug, string $mode = InboundMode::LIVE, ?int $propertyId = null): void
    {
        $propertyId ??= $this->properties->forRead($sourceSlug);

        if ($propertyId === null) {
            return;
        }

        $record = $this->find($propertyId, $sourceSlug, $mode);

        if ($record !== null) {
            $this->records->delete($record->getId());
            $this->receipts?->forget($record->getId());

            // A row with no signing secret was only ever a setup screen's
            // webhook URL, so nothing was connected.
            if ($record->getSealedSigningSecret() !== null && $record->getSealedSigningSecret() !== '') {
                $this->events?->broadcast(new PropertyIntegrationDisconnected($propertyId, $sourceSlug, $mode, ProductOwnerCatalogService::labelFor($sourceSlug)));
            }
        }
    }

    /**
     * Every connection a Property has, live and test, in the order they were made.
     *
     * @param int $propertyId The Property.
     * @return list<InboundConnection>
     * @throws DatastoreErrorException
     */
    public function connectionsOf(int $propertyId): array
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere(
            [['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]],
            null,
            null,
            'id',
            'ASC'
        );

        return array_values(array_map(fn(InboundConnectionRecord $row): InboundConnection => $this->toConnection($row), $rows));
    }

    /**
     * The Properties that are connected to a source, in id order.
     *
     * A Property is connected when its live connection has a signing secret.
     * Anything that decides who earns, or reads live data, asks this. A test
     * connection never counts here. {@see activePropertyIds()} answers what a
     * store can do, test mode included.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function connectedPropertyIds(string $sourceSlug): array
    {
        return $this->propertyIdsWithSecret($sourceSlug, [InboundMode::LIVE]);
    }

    /**
     * The Properties whose live or test connection to a source has a signing secret, in id order.
     *
     * A merchant trying Siren on a store in test mode can set up the programs
     * they are testing, so a test connection counts for what a store can do:
     * the recipes that fit it and the screens its records show on. It never
     * counts for who earns or for live deliveries, which ask
     * {@see connectedPropertyIds()}.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function activePropertyIds(string $sourceSlug): array
    {
        return $this->propertyIdsWithSecret($sourceSlug, [InboundMode::LIVE, InboundMode::TEST]);
    }

    /**
     * @param list<string> $modes The InboundMode constants that count.
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function propertyIdsWithSecret(string $sourceSlug, array $modes): array
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([
            ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
        ]);

        $ids = [];

        foreach ($rows as $row) {
            if (in_array($row->getMode(), $modes, true) && $row->getSealedSigningSecret() !== null && $row->getSealedSigningSecret() !== '') {
                $ids[] = $row->getPropertyId();
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * The Properties that hold a connection of any source, in id order.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function allConnectionPropertyIds(): array
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([]);
        $ids = array_values(array_unique(array_map(fn(InboundConnectionRecord $row): int => $row->getPropertyId(), $rows)));
        sort($ids);

        return $ids;
    }

    /**
     * Whether any Property of the org is connected to a source, live.
     *
     * @throws DatastoreErrorException
     */
    public function isConnectedAnywhere(string $sourceSlug): bool
    {
        return $this->connectedPropertyIds($sourceSlug) !== [];
    }

    /**
     * Whether any Property of the org has a live or test connection to a source with a signing secret.
     *
     * @throws DatastoreErrorException
     */
    public function isActiveAnywhere(string $sourceSlug): bool
    {
        return $this->activePropertyIds($sourceSlug) !== [];
    }

    /**
     * The Property a source's live connection is on: the one named, else the
     * only one that fits the request. Null when the source has no connection there.
     *
     * @throws PropertyRequiredException When several Properties could be meant.
     * @throws DatastoreErrorException
     */
    public function propertyOf(string $sourceSlug, ?int $propertyId = null): ?int
    {
        return $this->liveRecordForRead($sourceSlug, $propertyId)?->getPropertyId();
    }

    /**
     * The public storefront key of each source a Property has set up, by source slug.
     *
     * @return array<string, string>
     * @throws DatastoreErrorException
     */
    public function storefrontKeysOf(int $propertyId): array
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'mode', 'operator' => '=', 'value' => InboundMode::LIVE],
        ]);

        $keys = [];

        foreach ($rows as $row) {
            $key = $row->getStorefrontKey();

            if ($key !== null && $key !== '') {
                $keys[$row->getSourceSlug()] = $key;
            }
        }

        ksort($keys);

        return $keys;
    }

    /**
     * Moves a Property's connection for a source to another Property of the org.
     *
     * Not used by the dashboard yet. The startup move and the tests use it to
     * put a connection where the merchant says it belongs, keeping its URL.
     * The secrets are sealed under the Property they belong to, so they are
     * opened and sealed again for the new one.
     *
     * @throws DatastoreErrorException
     */
    public function moveToProperty(string $sourceSlug, int $fromPropertyId, int $toPropertyId): void
    {
        foreach ([InboundMode::LIVE, InboundMode::TEST] as $mode) {
            $record = $this->find($fromPropertyId, $sourceSlug, $mode);

            if ($record === null) {
                continue;
            }

            $this->records->update($record->getId(), [
                'propertyId' => $toPropertyId,
                'signingSecret' => $this->resealed($record->getSealedSigningSecret(), $sourceSlug, $fromPropertyId, $toPropertyId, $this->secretKey($mode)),
                'storefrontSecret' => $this->resealed($record->getSealedStorefrontSecret(), $sourceSlug, $fromPropertyId, $toPropertyId, self::KEY_STOREFRONT_SECRET),
            ]);
        }
    }

    /**
     * Writes a connection copied from the settings it used to live in.
     *
     * Keeps the token and the storefront key as they were, so every webhook
     * URL and storefront snippet already in use still resolves. It does
     * nothing when the Property already has the connection, which makes the
     * startup move safe to repeat.
     *
     * @param array{token: string, signingSecret: ?string, storefrontKey: ?string, storefrontSecret: ?string, storefrontIssuedAt: ?int} $values The plain values.
     * @return bool Whether a row was written.
     * @throws DatastoreErrorException
     */
    public function adopt(int $propertyId, string $sourceSlug, string $mode, array $values): bool
    {
        if ($this->find($propertyId, $sourceSlug, $mode) !== null) {
            return false;
        }

        $address = $this->address($sourceSlug, $propertyId);

        try {
            $this->records->create([
                'propertyId' => $propertyId,
                'sourceSlug' => $sourceSlug,
                'mode' => $mode,
                'token' => $values['token'],
                'signingSecret' => $values['signingSecret'] === null || $values['signingSecret'] === ''
                    ? null
                    : $this->protector->protect(self::CONFIG_TYPE, $address, $this->secretKey($mode), $values['signingSecret']),
                'storefrontKey' => $values['storefrontKey'],
                'storefrontSecret' => $values['storefrontSecret'] === null || $values['storefrontSecret'] === ''
                    ? null
                    : $this->protector->protect(self::CONFIG_TYPE, $address, self::KEY_STOREFRONT_SECRET, $values['storefrontSecret']),
                'storefrontIssuedAt' => $values['storefrontIssuedAt'],
            ]);
        } catch (DuplicateEntryException) {
            return false;
        } catch (DatastoreErrorException $e) {
            // The database refuses a token or storefront key another row
            // already holds, or a second copy of this connection. The driver
            // reports both as a generic failure.
            if (DuplicateKeyError::matches($e)) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /**
     * @param string $mode One of the InboundMode constants.
     * @return string The key that holds the mode's signing secret in the sealed address.
     */
    protected function secretKey(string $mode): string
    {
        return $mode === InboundMode::TEST ? self::KEY_TEST_SIGNING_SECRET : self::KEY_SIGNING_SECRET;
    }

    /**
     * The sealed address of a Property's connection to a source.
     */
    protected function address(string $sourceSlug, int $propertyId): string
    {
        return $sourceSlug . '@property:' . $propertyId;
    }

    /**
     * @throws PropertyRequiredException
     */
    protected function liveRecordForRead(string $sourceSlug, ?int $propertyId): ?InboundConnectionRecord
    {
        $propertyId ??= $this->properties->forRead($sourceSlug);

        return $propertyId === null ? null : $this->find($propertyId, $sourceSlug, InboundMode::LIVE);
    }

    protected function find(int $propertyId, string $sourceSlug, string $mode): ?InboundConnectionRecord
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
            ['column' => 'mode', 'operator' => '=', 'value' => $mode],
        ], 1);

        return $rows[0] ?? null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findOrCreate(int $propertyId, string $sourceSlug, string $mode): InboundConnectionRecord
    {
        $existing = $this->find($propertyId, $sourceSlug, $mode);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $created = $this->records->create([
                'propertyId' => $propertyId,
                'sourceSlug' => $sourceSlug,
                'mode' => $mode,
                'token' => bin2hex(random_bytes(16)),
            ]);
        } catch (DatastoreErrorException $e) {
            // Two first views at the same moment can both create, and the
            // database refuses the second through the unique index. The one
            // that stored first wins, and this call reads it.
            if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                throw $e;
            }

            $existing = $this->find($propertyId, $sourceSlug, $mode);

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }

        /** @var InboundConnectionRecord $created */
        return $created;
    }

    protected function toConnection(InboundConnectionRecord $record): InboundConnection
    {
        $secret = '';

        if ($record->getSealedSigningSecret() !== null) {
            $revealed = $this->protector->reveal(
                self::CONFIG_TYPE,
                $this->address($record->getSourceSlug(), $record->getPropertyId()),
                $this->secretKey($record->getMode()),
                $record->getSealedSigningSecret()
            );
            $secret = is_string($revealed) ? $revealed : '';
        }

        return new InboundConnection($record->getSourceSlug(), $record->getToken(), $secret, $record->getMode(), $record->getPropertyId(), $record->getId());
    }

    protected function resealed(?string $sealed, string $sourceSlug, int $from, int $to, string $key): ?string
    {
        if ($sealed === null || $sealed === '') {
            return null;
        }

        $plain = $this->protector->reveal(self::CONFIG_TYPE, $this->address($sourceSlug, $from), $key, $sealed);

        return $this->protector->protect(self::CONFIG_TYPE, $this->address($sourceSlug, $to), $key, $plain);
    }
}
