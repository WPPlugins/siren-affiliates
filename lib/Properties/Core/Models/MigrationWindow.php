<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * When one connected site may migrate its data into Siren Cloud.
 *
 * A window opens when an organization admin approves the site's connection,
 * and it closes when the site reports that its migration after cutover
 * finished, or when it runs out, whichever comes first. A site whose window
 * is closed cannot import, so a stolen token cannot copy records into the
 * organization long after the merchant moved. Approving the site again opens
 * a new window.
 *
 * SaaS-only, like {@see Property}.
 */
final class MigrationWindow implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(
        int $id,
        protected int $orgId,
        protected int $propertyId,
        protected DateTime $openedAt,
        protected DateTime $closesAt,
        protected ?DateTime $closedAt = null,
        /** @var array<string, array{action: string, code?: string}> */
        protected array $currencyResolutions = [],
        protected ?DateTime $importedAt = null,
    ) {
        $this->id = $id;
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    /** When an admin last approved the site, which opened this window. */
    public function getOpenedAt(): DateTime
    {
        return $this->openedAt;
    }

    /** When the window runs out if the site never reports its cutover migration finished. */
    public function getClosesAt(): DateTime
    {
        return $this->closesAt;
    }

    /** When the site reported its migration after cutover finished, or null. */
    public function getClosedAt(): ?DateTime
    {
        return $this->closedAt;
    }

    /**
     * What the merchant chose for each of the store's currencies whose code
     * the org already had, keyed by the store's code: `{action: join}` or
     * `{action: rename, code: NEW}`.
     *
     * @return array<string, array{action: string, code?: string}>
     */
    public function getCurrencyResolutions(): array
    {
        return $this->currencyResolutions;
    }

    /**
     * When this window's first batch landed, or null while the site has sent
     * none. Opening the window again clears it.
     */
    public function getImportedAt(): ?DateTime
    {
        return $this->importedAt;
    }

    /** Whether the site may import now. */
    public function isOpenAt(DateTime $now): bool
    {
        return $this->closedAt === null && $now < $this->closesAt;
    }
}
