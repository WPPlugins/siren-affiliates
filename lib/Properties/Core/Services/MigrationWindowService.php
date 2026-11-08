<?php

namespace Siren\Properties\Core\Services;

use DateInterval;
use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastore;
use Siren\Properties\Core\Models\MigrationWindow;

/**
 * Opens, closes and answers for each connected site's migration window.
 *
 * Migration copies a site's records into the organization, so a connected
 * site's token may import only while its window is open:
 *
 *  - An organization admin first approving the site's connection opens it.
 *    That covers the merchant's migration runs before cutover and the run
 *    cutover starts. A later approval, such as a reconnect, changes nothing.
 *  - The site reporting that the migration its cutover ran finished closes
 *    it. A site that never reports it, such as one whose token was stolen,
 *    loses the window {@see LIFETIME_DAYS} days after it opened.
 *  - An organization admin reopens a closed window from Connected sites in
 *    Siren Cloud, for another {@see LIFETIME_DAYS} days.
 *
 * Cutover asks whether the window is open before it starts, so a closed
 * window stops a cutover rather than failing its migration.
 *
 * The window also remembers when its first batch landed. Analytics covers an
 * org's numbers from then, since an approved site that never sends a batch
 * brings nothing in.
 */
class MigrationWindowService
{
    /** How long a window stays open when the site never closes it. */
    public const LIFETIME_DAYS = 30;

    public function __construct(protected MigrationWindowDatastore $windows)
    {
    }

    /**
     * Opens the site's window, starting now. A window already open starts
     * again from now.
     *
     * @throws DatastoreErrorException
     */
    public function open(int $orgId, int $propertyId, ?DateTime $now = null): void
    {
        $now ??= new DateTime();
        $attributes = [
            'openedAt' => $now->format('Y-m-d H:i:s'),
            'closesAt' => (clone $now)->add(new DateInterval('P' . self::LIFETIME_DAYS . 'D'))->format('Y-m-d H:i:s'),
            'closedAt' => null,
            'importedAt' => null,
        ];

        $existing = $this->find($orgId, $propertyId);

        if ($existing === null) {
            try {
                $this->windows->create(['orgId' => $orgId, 'propertyId' => $propertyId] + $attributes);

                return;
            } catch (DuplicateEntryException $e) {
                $existing = $this->find($orgId, $propertyId) ?? throw $e;
            }
        }

        $this->update($existing->getId(), $attributes);
    }

    /**
     * Closes the site's window, because its migration after cutover
     * finished. Closing a closed window or none is not an error.
     *
     * @throws DatastoreErrorException
     */
    public function close(int $orgId, int $propertyId, ?DateTime $now = null): void
    {
        $existing = $this->find($orgId, $propertyId);

        if ($existing === null || $existing->getClosedAt() !== null) {
            return;
        }

        $this->update($existing->getId(), ['closedAt' => ($now ?? new DateTime())->format('Y-m-d H:i:s')]);
    }

    /**
     * Notes that a batch is landing in the site's window. Only the first of a
     * window is kept, so later batches cost one read. A site with no window
     * notes nothing.
     *
     * @throws DatastoreErrorException
     */
    public function noteImport(int $orgId, int $propertyId, ?DateTime $now = null): void
    {
        $existing = $this->find($orgId, $propertyId);

        if ($existing === null || $existing->getImportedAt() !== null) {
            return;
        }

        $this->update($existing->getId(), ['importedAt' => ($now ?? new DateTime())->format('Y-m-d H:i:s')]);
    }

    /**
     * Whether the site may import now.
     *
     * @throws DatastoreErrorException
     */
    public function isOpen(int $orgId, int $propertyId, ?DateTime $now = null): bool
    {
        return $this->find($orgId, $propertyId)?->isOpenAt($now ?? new DateTime()) ?? false;
    }

    /**
     * What the merchant chose for each of the store's currencies whose code
     * the org already had, keyed by the store's code. A choice outlives the
     * window: approving the site again keeps it.
     *
     * @return array<string, array{action: string, code?: string}>
     * @throws DatastoreErrorException
     */
    public function currencyResolutions(int $orgId, int $propertyId): array
    {
        return $this->find($orgId, $propertyId)?->getCurrencyResolutions() ?? [];
    }

    /**
     * Records the merchant's choices for the store's migration. A choice for
     * a code replaces the earlier one, and a code left out keeps its choice.
     *
     * @param array<string, array{action: string, code?: string}> $resolutions
     * @return array<string, array{action: string, code?: string}> Every choice now on record.
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException When the store has no migration window.
     */
    public function saveCurrencyResolutions(int $orgId, int $propertyId, array $resolutions): array
    {
        $existing = $this->find($orgId, $propertyId) ?? throw new RecordNotFoundException('This store has no migration window.');
        $merged = $resolutions + $existing->getCurrencyResolutions();
        ksort($merged);

        $this->windows->update($existing->getId(), ['currencyResolutions' => json_encode($merged)]);

        return $merged;
    }

    /**
     * @throws DatastoreErrorException
     */
    public function find(int $orgId, int $propertyId): ?MigrationWindow
    {
        /** @var array<int, mixed> $rows */
        $rows = $this->windows->andWhere([
            ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
        ], 1);

        $row = $rows[0] ?? null;

        return $row instanceof MigrationWindow ? $row : null;
    }

    /**
     * @param array<string, mixed> $attributes
     * @throws DatastoreErrorException
     */
    protected function update(int $id, array $attributes): void
    {
        try {
            $this->windows->update($id, $attributes);
        } catch (RecordNotFoundException $e) {
            // The row already holds these values.
        }
    }
}
