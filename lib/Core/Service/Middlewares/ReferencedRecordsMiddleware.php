<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Service\Services\ExistingRecords;
use Siren\Core\Core\Models\ReferencedRecordRules;

/**
 * Refuses a write that names a record the caller cannot act on.
 *
 * Every param listed in the rules is read before the controller runs. Each id
 * in it must be a positive whole number and must resolve to a record in the
 * caller's scope: their organization on the SaaS, and their properties where
 * the table is property-anchored. One bad id answers 400 and nothing is
 * written. An id from another organization gets the same answer as an id that
 * was never a record, so the response does not reveal which it was.
 *
 * An optional param that is absent, null, an empty string, 0, or an empty list
 * is left alone. Those are how the admin UI clears a binding. A required
 * param with one of those values is refused.
 *
 * A lookup that fails answers 500 with no detail. When a logger is given, the
 * failure is logged with the param being checked, so its cause is not lost.
 *
 * Build one through {@see ReferencedRecordsMiddlewareFactory}.
 */
class ReferencedRecordsMiddleware implements Middleware
{
    /**
     * The most ids one param may carry. A program or a distributor can be
     * bound to a long list of collaborators in one save, so this sits well
     * above the bulk cap. It exists so no route accepts an unbounded list.
     */
    public const MAX_IDS_PER_PARAM = 5000;

    public function __construct(
        private readonly ReferencedRecordRules $rules,
        private readonly ExistingRecords $existingRecords,
        private readonly ?LoggerStrategy $logger = null
    ) {
    }

    /**
     * @inheritDoc
     * @throws RestException When a param names a record that is missing or out of scope.
     */
    public function process(Request $request): void
    {
        foreach ($this->rules->all() as $param => $rule) {
            $value = $request->hasParam($param) ? $request->getParam($param) : null;

            if ($this->isCleared($value)) {
                if ($rule['required']) {
                    throw new RestException(\esc_html("{$param} is required."), ['param' => $param], 400); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                }

                continue;
            }

            $raw = $rule['extract'] !== null ? ($rule['extract'])($value) : (is_array($value) ? $value : [$value]);

            if (count($raw) > self::MAX_IDS_PER_PARAM) {
                throw new RestException(
                    \esc_html("{$param} can hold at most " . self::MAX_IDS_PER_PARAM . ' ids per request.'),
                    ['param' => $param, 'max' => self::MAX_IDS_PER_PARAM, 'received' => count($raw)], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    400
                );
            }

            $ids = $this->existingRecords->normalizeIds($raw);

            if ($ids === null) {
                throw new RestException(
                    \esc_html("{$param} must be a record id, or a list of record ids."),
                    ['param' => $param], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    400
                );
            }

            try {
                $missing = $this->existingRecords->missingIds($rule['datastore'], $ids);
            } catch (DatastoreErrorException $e) {
                $this->logger?->logException($e, "Could not check the records {$param} names.", ['param' => $param]);

                throw new RestException('Something went wrong when checking the referenced records.', [], 500);
            }

            if ($missing !== []) {
                throw new RestException(
                    \esc_html("{$param} refers to a record that does not exist."),
                    ['param' => $param, 'invalidIds' => $missing], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    400
                );
            }
        }
    }

    private function isCleared(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [] || $value === 0 || $value === '0';
    }
}
