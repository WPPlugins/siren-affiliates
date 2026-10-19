<?php

namespace Siren\EngineActivity\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Exceptions\WaitingForRecordException;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\Queues\Core\Interfaces\QueueConsumer;
use Siren\Queues\Core\Models\QueuedItem;
use Siren\Queues\Core\Models\QueueOutcome;
use Siren\Queues\Core\Models\QueuePolicy;

/**
 * Replays the current org's paused events, oldest first, while the engine is open.
 *
 * The events wait in the org's durable queue ({@see PausedIngest::QUEUE}),
 * and the queue's drainer hands them here one at a time. They all share one
 * order key, so they replay in the order they arrived.
 *
 * The gate is asked again before every event. Replaying does engine work,
 * and that work is metered and reported to billing as it happens, exactly as
 * live work is. So an org that runs out of allowance part way through pauses
 * again and the rest waits, the same as live traffic would. Nothing is
 * counted toward usage until it is replayed.
 *
 * Each replay and the removal of its event run as one unit of work, so an
 * event is either processed and gone, or untouched and still waiting.
 *
 * A replay that fails holds back the events after it, so none overtakes it,
 * and is tried again on the next drain. After {@see MAX_ATTEMPTS} failures
 * it is marked failed and kept, and the rest replay.
 *
 * One kind of failure holds nothing back: an event that waits for a record
 * that does not exist yet ({@see WaitingForRecordException}), such as store
 * credit spent by a shopper not linked to a collaborator. Nothing after it
 * depends on it, so it is set aside and the rest replay. It is tried again
 * no sooner than {@see WAITING_RETRY_SECONDS} later, however many drains run
 * meanwhile, so its {@see MAX_ATTEMPTS} tries span about 25 minutes. After
 * the last one it is marked failed, with the reason, which names the order
 * and the credit, and logged as an error.
 *
 * An event refused on replay ({@see PausedIngestRefusedException}) would have
 * been a 4xx live, which its sender does not retry. It is dropped and logged.
 */
class PausedIngestConsumer implements QueueConsumer
{
    public const MAX_ATTEMPTS = 5;

    /** The least time between two tries of an event that waits for a record. */
    public const WAITING_RETRY_SECONDS = 300;

    public const BATCH = 500;

    public const TIME_BUDGET_SECONDS = 240;

    /** Longer than the time budget plus one slow replay, so the lock outlives the drain. */
    public const LOCK_SECONDS = 900;

    public function __construct(
        protected EngineGate $gate,
        protected PausedIngestReplayers $replayers,
        protected PausedIngestReplayScope $scope,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getQueueName(): string
    {
        return PausedIngest::QUEUE;
    }

    public function getPolicy(): QueuePolicy
    {
        return new QueuePolicy(
            baseDelaySeconds: self::WAITING_RETRY_SECONDS,
            maxDelaySeconds: self::WAITING_RETRY_SECONDS,
            batch: self::BATCH,
            timeBudgetSeconds: self::TIME_BUDGET_SECONDS,
            lockSeconds: self::LOCK_SECONDS,
            maxAttempts: self::MAX_ATTEMPTS,
        );
    }

    public function canDrain(): bool
    {
        return $this->gate->isOpen();
    }

    public function consume(QueuedItem $item): QueueOutcome
    {
        $event = PausedIngest::fromQueuedItem($item);
        $replayer = $this->replayers->forKind($event->getKind());

        if ($replayer === null) {
            return QueueOutcome::failed('Nothing replays events of kind "' . $event->getKind() . '".');
        }

        $this->scope->run($event, fn() => $replayer->replayPausedIngest($event));

        return QueueOutcome::done();
    }

    public function outcomeOfFailure(QueuedItem $item, \Throwable $failure): QueueOutcome
    {
        if ($failure instanceof PausedIngestRefusedException) {
            $this->logger->warning('A paused event was refused on replay and dropped: ' . $failure->getMessage(), $this->context($item));

            return QueueOutcome::discarded($failure->getMessage());
        }

        $this->logger->warning('A paused event failed to replay and will be tried again: ' . $failure->getMessage(), $this->context($item) + [
            'attempts' => $item->getAttempts() + 1,
        ]);

        // An event that waits for a record holds nothing else back, and is
        // not tried again before its wait is over.
        if (WaitingForRecordException::isIn($failure)) {
            return QueueOutcome::retry($failure->getMessage(), self::MAX_ATTEMPTS, holdsBack: false, delaySeconds: self::WAITING_RETRY_SECONDS);
        }

        // Tried again on the next drain, ahead of everything after it.
        return QueueOutcome::retry($failure->getMessage(), self::MAX_ATTEMPTS, holdsBack: true, delaySeconds: 0);
    }

    public function failed(QueuedItem $item, string $reason): void
    {
        $this->logger->error('A paused event could not be replayed and was set aside: ' . $reason, $this->context($item));
    }

    /**
     * @return array<string, mixed>
     */
    protected function context(QueuedItem $item): array
    {
        return [
            'pausedEventId' => $item->getId(),
            'kind' => $item->getKind(),
        ];
    }
}
