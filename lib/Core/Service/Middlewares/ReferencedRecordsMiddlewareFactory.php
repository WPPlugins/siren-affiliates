<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Core\Events\ReferencedRecordRulesInitiated;
use Siren\Core\Service\Services\ExistingRecords;
use Siren\Core\Core\Models\ReferencedRecordRules;

/**
 * Builds the one check every write route uses for ids of other records, and
 * the guard every bulk route uses for its `ids` list.
 *
 * A controller injects this factory and adds the result to getMiddleware():
 *
 *     $this->references->forSubject(Program::class, [
 *         'collaboratorIds' => $this->collaboratorDatastore,
 *     ])
 *
 * @see ReferencedRecordsMiddleware
 * @see BulkIdsMiddleware
 */
class ReferencedRecordsMiddlewareFactory
{
    public function __construct(
        private readonly EventStrategy $events,
        private readonly ExistingRecords $existingRecords,
        private readonly ?LoggerStrategy $logger = null
    ) {
    }

    /**
     * @param class-string|string $subject What the route writes. Features that
     *        add params to the route recognise it by this.
     * @param array<string, DatastoreHasPrimaryKey|array{0: DatastoreHasPrimaryKey, 1: callable(mixed): array<mixed>}> $params
     *        Param name to the datastore its ids must exist in, or to a
     *        [datastore, extractor] pair when the param is not a plain id or
     *        list of ids.
     * @param string[] $required Params the route cannot run without.
     */
    public function forSubject(string $subject, array $params = [], array $required = []): ReferencedRecordsMiddleware
    {
        $rules = new ReferencedRecordRules($subject);

        foreach ($params as $param => $target) {
            $isRequired = in_array($param, $required, true);

            if (is_array($target)) {
                $rules->add($param, $target[0], $target[1], $isRequired);
                continue;
            }

            $rules->add($param, $target, null, $isRequired);
        }

        $this->events->broadcast(new ReferencedRecordRulesInitiated($rules));

        return new ReferencedRecordsMiddleware($rules, $this->existingRecords, $this->logger);
    }

    /**
     * The guard for a bulk route's id list.
     */
    public function forBulkIds(DatastoreHasPrimaryKey $datastore, string $param = 'ids'): BulkIdsMiddleware
    {
        return new BulkIdsMiddleware($datastore, $this->existingRecords, $param);
    }
}
