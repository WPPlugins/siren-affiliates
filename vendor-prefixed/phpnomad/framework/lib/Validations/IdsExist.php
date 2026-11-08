<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Validations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Program;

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
            $found = $this->datastore->findMultiple($request->getParam($key));
            $this->invalidIds = Arr::process($found)
                ->map(fn(Program $program) => $program->getId())
                ->diff($request->getParam($key))
                ->toArray();

            return empty($this->invalidIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong when validating IDs',[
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
            'invalidProgramIds' => $this->invalidIds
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