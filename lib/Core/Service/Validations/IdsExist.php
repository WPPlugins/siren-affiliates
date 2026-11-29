<?php

namespace Siren\Core\Service\Validations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Core\Service\Services\ExistingRecords;

/**
 * Validates that all provided IDs exist in the datastore, inside the caller's
 * scope.
 *
 * The lookup is the shared {@see ExistingRecords} one, so this validation and
 * {@see \Siren\Core\Service\Middlewares\ReferencedRecordsMiddleware} cannot
 * disagree about what "exists" means. New routes should use the middleware.
 *
 * This is a local fix for the vendor PHPNomad\Framework\Validations\IdsExist
 * which has a hardcoded import for a non-existent model class.
 */
class IdsExist implements Validation
{
    protected DatastoreHasPrimaryKey $datastore;
    protected LoggerStrategy $logger;
    protected array $invalidIds = [];
    protected ExistingRecords $existingRecords;

    public function __construct(
        DatastoreHasPrimaryKey $datastore,
        LoggerStrategy $loggerStrategy,
        ?ExistingRecords $existingRecords = null
    ) {
        $this->existingRecords = $existingRecords ?? new ExistingRecords();
        $this->logger = $loggerStrategy;
        $this->datastore = $datastore;
    }

    /**
     * @inheritDoc
     * @throws RestException
     */
    public function isValid(string $key, Request $request): bool
    {
        try {
            $raw = Arr::wrap($request->getParam($key));
            $ids = $this->existingRecords->normalizeIds($raw);

            // A value that is not a positive whole number cannot be a record id.
            if ($ids === null) {
                $this->invalidIds = array_values($raw);

                return false;
            }

            $this->invalidIds = $this->existingRecords->missingIds($this->datastore, $ids);

            return empty($this->invalidIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong when validating IDs', [
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                'ids' => $request->getParam($key) /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            ], 500);
        }
    }

    /**
     * @inheritDoc
     */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "Key $key is invalid because some of the provided IDs cannot be found.";
    }

    /**
     * @inheritDoc
     */
    public function getContext(): array
    {
        return [
            'invalidIds' => $this->invalidIds
        ];
    }

    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return 'INVALID_IDS';
    }
}
