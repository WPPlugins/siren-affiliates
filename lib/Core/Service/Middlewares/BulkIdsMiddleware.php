<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Service\Services\ExistingRecords;

/**
 * Guards the `ids` list of a bulk route before the action runs.
 *
 * It does three things, in this order:
 *
 *  1. Refuses a list that is not made of positive whole numbers (400).
 *  2. Refuses a list longer than {@see MAX_IDS} (400).
 *  3. Replaces the list with the ids that exist in the caller's scope, so the
 *     action behind the route never sees an id from another organization or
 *     one that was never a record. Nothing is written, logged as a note, or
 *     broadcast for those ids.
 *
 * The cap comes from what the admin UI can send. A list screen selects rows
 * from one page, and the largest page is
 * {@see PageSizeMiddleware::MAX_PAGE_SIZE} rows. The fulfillment screen can
 * select every payout in one batch, which is why the cap sits above a single
 * page, and that screen sends a longer selection in several requests.
 */
class BulkIdsMiddleware implements Middleware
{
    /** The most ids one bulk request may carry. */
    public const MAX_IDS = 500;

    public function __construct(
        private readonly DatastoreHasPrimaryKey $datastore,
        private readonly ExistingRecords $existingRecords,
        private readonly string $param = 'ids',
        private readonly int $maxIds = self::MAX_IDS
    ) {
    }

    /**
     * @inheritDoc
     * @throws RestException When the list is malformed, too long, or cannot be checked.
     */
    public function process(Request $request): void
    {
        $raw = $request->getParam($this->param);

        if (!is_array($raw)) {
            throw new RestException(\esc_html("{$this->param} must be a list of record ids."), ['param' => $this->param], 400); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        if (count($raw) > $this->maxIds) {
            throw new RestException(
                \esc_html("{$this->param} can hold at most {$this->maxIds} ids per request. Send the rest in another request."),
                ['param' => $this->param, 'max' => $this->maxIds, 'received' => count($raw)], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                400
            );
        }

        $ids = $this->existingRecords->normalizeIds($raw);

        if ($ids === null) {
            throw new RestException(
                \esc_html("{$this->param} must contain only positive whole numbers."),
                ['param' => $this->param], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                400
            );
        }

        try {
            $request->setParam($this->param, $this->existingRecords->existingIds($this->datastore, $ids));
        } catch (DatastoreErrorException $e) {
            throw new RestException('Something went wrong when checking the selected records.', [], 500);
        }
    }
}
