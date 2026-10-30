<?php

namespace Siren\Inbound\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Org;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Webhooks\Service\Services\ConnectedSiteDirectory;

/**
 * Moves each org's inbound connections from the org to a Property.
 *
 * Before Properties owned them, an org had one connection per source, kept as
 * settings (type `inbound`, subtype the source slug). Now every connection
 * belongs to a Property ({@see InboundConnectionService}). This copies the old
 * settings into connections, keeping each value, so every webhook URL and
 * every pasted storefront snippet still resolves, and every visit token the
 * storefront secret signed still verifies.
 *
 * Which Property takes them:
 *
 * 1. The Property that already holds any of the org's connections, so a second
 *    run (or a source configured later through an old path) joins the first.
 * 2. Otherwise the org's only connected WordPress site, when it has exactly one.
 * 3. Otherwise a new Property, named after the org's primary site address
 *    when it has one, else after the org. It has no address of its own, so a
 *    connected site arriving later does not resolve to it by mistake.
 *
 * Every choice is logged with the org, the Property and the reason, because
 * an org with several sites may have wanted another one.
 *
 * It runs on every SaaS boot, after the column sync and under the same install
 * lock, across every org. It converges: an org it has moved is marked, and is
 * never moved again, so a connection an admin disables later does not come back
 * from the old settings. Those stay in place, unread, for one release so a
 * rollback finds them. An org whose settings it cannot open is logged and left
 * for the next boot, and a connection a Property already has is never written
 * twice.
 */
class MoveInboundConnectionsToProperties
{
    /** The setting that records an org has been moved. */
    public const DONE_TYPE = 'inboundMigration';
    public const DONE_SUBTYPE = 'properties';
    public const DONE_KEY = 'moved';

    public function __construct(
        // The handler's identity lookup is not tenant scoped, which is what a
        // move across every org needs. Everything else here runs in one org.
        protected ConfigDatastoreHandler $configHandler,
        protected TenantContextProvider $tenant,
        protected ConfigDatastore $configs,
        protected InboundConnectionService $connections,
        protected PropertyService $propertyService,
        protected ConnectedSiteDirectory $connectedSites,
        protected OrgDatastore $orgs,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return int How many connections were written, across every org.
     */
    public function up(): int
    {
        $written = 0;

        foreach ($this->sourcesByOrg() as $orgId => $slugs) {
            try {
                $this->tenant->setOrgId($orgId);
                $written += $this->moveOrg($orgId, $slugs);
            } catch (\Exception $e) {
                // One org must not stop the rest. The next boot tries again.
                $this->logger->logException($e);
            }
        }

        if ($written > 0) {
            $this->logger->info(sprintf('Moved %d inbound connections to Properties.', $written));
        }

        return $written;
    }

    /**
     * @param list<string> $slugs
     * @throws \Exception
     */
    protected function moveOrg(int $orgId, array $slugs): int
    {
        // The old settings stay in place for one release, so a connection an
        // admin disables afterwards must not be copied back from them. An org
        // that has been moved once is never moved again.
        if ($this->configs->getConfigValue(self::DONE_TYPE, self::DONE_SUBTYPE, self::DONE_KEY) === '1') {
            return 0;
        }

        $propertyId = null;
        $written = 0;

        foreach ($slugs as $slug) {
            $live = $this->liveValues($slug);
            $test = $this->testValues($slug);

            if ($live === null && $test === null) {
                continue;
            }

            $propertyId ??= $this->propertyFor($orgId);

            if ($live !== null && $this->copy($orgId, $propertyId, $slug, InboundMode::LIVE, $live)) {
                $written++;
            }

            if ($test !== null && $this->copy($orgId, $propertyId, $slug, InboundMode::TEST, $test)) {
                $written++;
            }
        }

        $this->configs->setConfig(self::DONE_TYPE, self::DONE_SUBTYPE, self::DONE_KEY, '1');

        return $written;
    }

    /**
     * Copies one connection, and logs it when the copy could not be made.
     *
     * A Property that already holds the connection, from an earlier boot, is
     * the normal case and says nothing. A webhook token or storefront key
     * that another connection already uses cannot be copied, because both are
     * unique across every org. That should never happen, and the connection
     * would stop working, so it is logged as an error for someone to follow up.
     *
     * @param array{token: string, signingSecret: ?string, storefrontKey: ?string, storefrontSecret: ?string, storefrontIssuedAt: ?int} $values
     * @throws \Exception
     */
    protected function copy(int $orgId, int $propertyId, string $slug, string $mode, array $values): bool
    {
        if ($this->connections->adopt($propertyId, $slug, $mode, $values)) {
            return true;
        }

        try {
            $held = $this->connections->getConnection($slug, $mode, $propertyId);
        } catch (\Exception) {
            // The row is there but its secret does not open. It was copied.
            return false;
        }

        if ($held === null || !hash_equals($held->getToken(), $values['token'])) {
            $this->logger->error(sprintf(
                'The %s %s connection of org %d was not moved to property %d, because another connection already uses its webhook token or storefront key. Its old settings are kept.',
                $mode,
                $slug,
                $orgId,
                $propertyId
            ));
        }

        return false;
    }

    /**
     * The values of a source's live connection, or null when it has none.
     *
     * @return array{token: string, signingSecret: ?string, storefrontKey: ?string, storefrontSecret: ?string, storefrontIssuedAt: ?int}|null
     */
    protected function liveValues(string $slug): ?array
    {
        $token = $this->text($slug, InboundConnectionService::KEY_TOKEN);
        $key = $this->text($slug, InboundConnectionService::KEY_STOREFRONT_KEY);

        if ($token === null && $key === null) {
            return null;
        }

        $issuedAt = $this->text($slug, 'storefrontIssuedAt');

        return [
            // A storefront key without a token cannot happen through the old
            // code, but a connection needs a token to exist.
            'token' => $token ?? bin2hex(random_bytes(16)),
            'signingSecret' => $this->text($slug, InboundConnectionService::KEY_SIGNING_SECRET),
            'storefrontKey' => $key,
            'storefrontSecret' => $this->text($slug, InboundConnectionService::KEY_STOREFRONT_SECRET),
            'storefrontIssuedAt' => $issuedAt !== null && is_numeric($issuedAt) ? (int) $issuedAt : null,
        ];
    }

    /**
     * @return array{token: string, signingSecret: ?string, storefrontKey: ?string, storefrontSecret: ?string, storefrontIssuedAt: ?int}|null
     */
    protected function testValues(string $slug): ?array
    {
        $token = $this->text($slug, InboundConnectionService::KEY_TEST_TOKEN);

        if ($token === null) {
            return null;
        }

        return [
            'token' => $token,
            'signingSecret' => $this->text($slug, InboundConnectionService::KEY_TEST_SIGNING_SECRET),
            'storefrontKey' => null,
            'storefrontSecret' => null,
            'storefrontIssuedAt' => null,
        ];
    }

    protected function text(string $slug, string $key): ?string
    {
        $value = $this->configs->getConfigValue(InboundConnectionService::CONFIG_TYPE, $slug, $key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The Property the org's connections go to, creating it when no existing one fits.
     *
     * @throws \Exception
     */
    protected function propertyFor(int $orgId): int
    {
        $holder = $this->propertyHoldingConnections();

        if ($holder !== null) {
            $this->logger->info(sprintf('Inbound connections of org %d join property %d, which already holds some.', $orgId, $holder));

            return $holder;
        }

        $connected = $this->connectedSiteIds();

        if (count($connected) === 1) {
            $this->logger->info(sprintf('Inbound connections of org %d go to property %d, its only connected WordPress site.', $orgId, $connected[0]));

            return $connected[0];
        }

        $primaryUrl = $this->primarySiteUrl();
        $name = $primaryUrl ?? $this->orgName($orgId);
        $created = $this->propertyService->create($name, '');

        $this->logger->info(sprintf(
            'Inbound connections of org %d go to new property %d named "%s", because the org has %d connected WordPress sites.',
            $orgId,
            $created->getId(),
            $name,
            count($connected)
        ));

        return $created->getId();
    }

    protected function propertyHoldingConnections(): ?int
    {
        $ids = [];

        foreach ($this->connections->allConnectionPropertyIds() as $id) {
            $ids[] = $id;
        }

        sort($ids);

        return $ids[0] ?? null;
    }

    /**
     * The org's Properties that stand for a connected WordPress site: the ones
     * whose connector grant stands, as the Properties screen lists them.
     *
     * @return int[]
     * @throws \Exception
     */
    protected function connectedSiteIds(): array
    {
        $ids = array_map(
            static fn(array $site): int => (int) $site['propertyId'],
            $this->connectedSites->list($this->tenant->getOrgId())
        );
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * The first active Property's address, which is where the org sells from.
     *
     * @throws \Exception
     */
    protected function primarySiteUrl(): ?string
    {
        $url = $this->propertyService->primarySiteUrl();

        return $url !== null && trim($url) !== '' ? trim($url) : null;
    }

    protected function orgName(int $orgId): string
    {
        $name = '';

        try {
            $org = $this->orgs->find($orgId);
            $name = $org instanceof Org ? trim($org->getName()) : '';
        } catch (RecordNotFoundException) {
            // An org that cannot be read still gets a Property, with the generic name.
        }

        return $name !== '' ? $name : 'My property';
    }

    /**
     * The inbound sources each org has settings for, by org id.
     *
     * @return array<int, list<string>>
     */
    protected function sourcesByOrg(): array
    {
        try {
            $rows = $this->configHandler->findIds([[
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'type', 'operator' => '=', 'value' => InboundConnectionService::CONFIG_TYPE],
                ],
            ]]);
        } catch (RecordNotFoundException) {
            // No org has any. This is every boot of an install that never had one.
            return [];
        } catch (\Exception $e) {
            // The table may not exist yet on a first install. Nothing to do.
            $this->logger->logException($e);

            return [];
        }

        $sources = [];

        foreach ($rows as $row) {
            $sources[(int) $row['orgId']][(string) $row['subtype']] = true;
        }

        ksort($sources);

        return array_map(fn(array $slugs): array => array_keys($slugs), $sources);
    }
}
