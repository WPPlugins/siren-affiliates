<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Notes\Core\Services\HistoricalWriteScope;
use Siren\Obligations\Core\Events\RewardNotIssued;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Throwable;

/**
 * Announces that a conversion got no reward, once for each conversion and
 * reason.
 *
 * The same conversion can be looked at again, such as when its renewal is
 * worked out, and it would meet the same reason each time. The moment ledger
 * remembers `reward-not-issued:{conversion}:{reason}`, so the first look
 * raises the event and the rest raise nothing. A conversion that meets a
 * different reason later is announced again.
 *
 * While a historical write is under way nothing is announced and no moment
 * is used up. A test sale's moments are forgotten when it is deleted.
 *
 * Announcing never changes whether a reward is issued, and a fault in it is
 * logged and goes no further.
 */
class RewardNotIssuedAnnouncer
{
    public function __construct(
        protected MomentLedger $moments,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ?HistoricalWriteScope $historical = null
    ) {
    }

    /**
     * @param string $reason One of {@see \Siren\Obligations\Core\Enums\RewardNotIssuedReasons}.
     * @param string|null $status The status the reason names, when it names one.
     */
    public function announce(Conversion $conversion, Engagement $engagement, string $reason, ?string $status = null): void
    {
        try {
            if ($this->historical?->isActive()) {
                return;
            }

            if (!$this->moments->first(self::key($conversion->getId(), $reason))) {
                return;
            }

            $this->events->broadcast(new RewardNotIssued(
                $conversion->getId(),
                $engagement->getId(),
                $engagement->getProgramId(),
                $engagement->getCollaboratorId(),
                $conversion->getTransactionId(),
                $reason,
                $status
            ));
        } catch (Throwable $e) {
            $this->logger->error('Could not announce a conversion with no reward: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    public static function key(int $conversionId, string $reason): string
    {
        return 'reward-not-issued:' . $conversionId . ':' . $reason;
    }
}
