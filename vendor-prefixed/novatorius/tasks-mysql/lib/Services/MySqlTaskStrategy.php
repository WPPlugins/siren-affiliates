<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastore;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasEstimatedSeconds;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasResourceKey;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasLane;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasMaxAttempts;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasPriority;

/**
 * MySQL-backed TaskStrategy: dispatch() enqueues a durable row; TaskRunner
 * drains lanes with atomic claims (FOR UPDATE SKIP LOCKED), lease recovery,
 * and bounded retries.
 *
 * Idempotent tasks (IsIdempotent) are deduplicated at dispatch time: if the
 * task's key is already marked done, dispatch is a silent no-op. Run-time
 * locking/marking happens in TaskRunner.
 */
class MySqlTaskStrategy implements TaskStrategy
{
    public const DEFAULT_LANE = 'default';

    /**
     * Six attempts under the runner's exponential backoff (60/120/240/480/
     * 960s between tries) rides out ~30 minutes of transient infra failure
     * before a task fails permanently. The old 3-attempt/linear pairing
     * exhausted in ~3 minutes — shorter than a single GPU OOM episode
     * (observed live 2026-07-09). Tasks can declare their own budget via
     * {@see HasMaxAttempts}.
     */
    public const DEFAULT_MAX_ATTEMPTS = 6;

    /** @var array<string, array{class: class-string<Task>, handler: callable}> */
    protected array $handlers = [];

    public function __construct(
        protected TaskRecordDatastore $datastore,
        protected IdempotencyStore    $idempotencyStore,
        protected LoggerStrategy      $logger
    ) {}

    /** @inheritDoc */
    public function dispatch(object $task): void
    {
        if (!$task instanceof Task) {
            throw new TaskDispatchFailedException(
                \esc_html('MySqlTaskStrategy can only dispatch PHPNomad\Tasks\Interfaces\Task instances, got ' . get_class($task)
            ));
        }

        if ($task instanceof IsIdempotent && $this->idempotencyStore->isDone($task)) {
            $this->logger->debug('Task ' . $task::getId() . ' skipped at dispatch — idempotency key already done: ' . $task->idempotencyKey());
            return;
        }

        try {
            $this->datastore->create([
                'type' => $task::getId(),
                'lane' => $task instanceof HasLane ? $task->lane() : self::DEFAULT_LANE,
                'payload' => json_encode($task->toPayload()),
                'status' => 'pending',
                'attempts' => 0,
                'maxAttempts' => $task instanceof HasMaxAttempts ? max(1, $task->maxAttempts()) : self::DEFAULT_MAX_ATTEMPTS,
                'priority' => $task instanceof HasPriority ? $task->priority() : 0,
                'estimatedSeconds' => $task instanceof HasEstimatedSeconds ? $task->estimatedSeconds() : null,
                'resourceKey' => $task instanceof HasResourceKey ? $task->resourceKey() : null,
            ]);
        } catch (\Throwable $e) {
            throw new TaskDispatchFailedException(\esc_html('Failed to enqueue task ' . $task::getId() . ': ' . $e->getMessage()), 0, $e);
        }
    }

    /** @inheritDoc */
    public function attach(string $taskClass, callable $handler): void
    {
        /** @var class-string<Task> $taskClass */
        $this->handlers[$taskClass::getId()] = ['class' => $taskClass, 'handler' => $handler];
    }

    /**
     * @return array{class: class-string<Task>, handler: callable}|null
     */
    public function getHandlerFor(string $type): ?array
    {
        return $this->handlers[$type] ?? null;
    }

    /** @return string[] */
    public function getRegisteredTypes(): array
    {
        return array_keys($this->handlers);
    }
}
