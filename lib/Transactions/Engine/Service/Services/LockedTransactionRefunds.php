<?php

namespace Siren\Transactions\Engine\Service\Services;

use Siren\Transactions\Core\Exceptions\TransactionRefundBusyException;
use Siren\Transactions\Core\Interfaces\TransactionRefundLock;
use Siren\Utilities\Service\Services\LockService;

/**
 * Holds a transaction through its refund with the shared lock table.
 *
 * The lock lives as long as recording a refund and replacing a sale's
 * rewards take, with room to spare. A request that finds the transaction
 * held waits for it a few times, then gives up with an exception, so the
 * delivery fails and the platform sends it again.
 *
 * @see LockService
 */
class LockedTransactionRefunds implements TransactionRefundLock
{
    /** How long the lock lasts, in seconds, should its holder die. */
    public const TTL_SECONDS = 120;

    /** How many times a held transaction is tried. */
    public const ATTEMPTS = 40;

    /** How long to wait between tries, in microseconds. */
    public const WAIT_MICROSECONDS = 250000;

    /** @var array<int, true> The transactions this request holds. */
    protected array $held = [];

    public function __construct(protected LockService $locks)
    {
    }

    /** @inheritDoc */
    public function run(int $transactionId, callable $work): mixed
    {
        if (isset($this->held[$transactionId])) {
            return $work();
        }

        $key = 'transaction-refund:' . $transactionId;
        $token = null;

        for ($attempt = 0; $attempt < self::ATTEMPTS && $token === null; $attempt++) {
            $token = $this->locks->acquire($key, self::TTL_SECONDS);

            if ($token === null) {
                usleep(self::WAIT_MICROSECONDS);
            }
        }

        if ($token === null) {
            throw new TransactionRefundBusyException(\esc_html(sprintf('Transaction %d is busy with another refund. Send this one again.', $transactionId)));
        }

        $this->held[$transactionId] = true;

        try {
            return $work();
        } finally {
            unset($this->held[$transactionId]);
            $this->locks->release($key, $token);
        }
    }
}
