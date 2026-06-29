<?php

namespace Siren\Core\Service\Validations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

/**
 * Validates that all provided IDs exist in the datastore.
 *
 * This is a local fix for the vendor PHPNomad\Framework\Validations\IdsExist
 * which has a hardcoded import for a non-existent model class.
 */
class IdsExist implements Validation
{
    protected DatastoreHasPrimaryKey $datastore;
    protected LoggerStrategy $logger;
    protected array $invalidIds = [];

    public function __construct(DatastoreHasPrimaryKey $datastore, LoggerStrategy $loggerStrategy)
    {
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
            $ids = Arr::wrap($request->getParam($key));
            $found = $this->datastore->findMultiple($ids);
            $foundIds = Arr::process($found)
                ->map(fn(HasSingleIntIdentity $model) => $model->getId())
                ->toArray();
            $this->invalidIds = Arr::diff($ids, $foundIds);

            return empty($this->invalidIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong when validating IDs', [
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                'ids' => $request->getParam($key)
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
