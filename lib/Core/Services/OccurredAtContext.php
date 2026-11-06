<?php

namespace Siren\Core\Services;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * When the event being processed happened, for records that should carry
 * that time instead of the time they are written.
 *
 * A connected site queues an event and sends it later, sometimes minutes
 * later during a burst. The engine dates a transaction and an engagement by
 * this, so a sale made at 9:59 on the last day of a period stays in that
 * period. Outside {@see runAt()}, or when the time given is out of bounds,
 * {@see now()} is the current time, which is how every other path behaves.
 *
 * Bounds: a time more than {@see FUTURE_SKEW_SECONDS} ahead, or older than
 * the age {@see OccurredAtBounds} allows, is ignored and logged, and the
 * current time is used. A time up to the skew ahead is treated as now. The
 * age is {@see MAX_AGE_DAYS} everywhere except while the sandbox edition
 * replays a demo's history.
 *
 * Every other record is dated when it is written, unless the bounds say
 * {@see OccurredAtBounds::datesEveryRecord()}. Then {@see recordTime()} gives
 * the event time, and the org datastores date each new record by it.
 */
class OccurredAtContext
{
    /** How far ahead of this server's clock a sender's clock may run. */
    public const FUTURE_SKEW_SECONDS = 300;

    /** The oldest event time that is kept, unless {@see OccurredAtBounds} says otherwise. */
    public const MAX_AGE_DAYS = 30;

    protected ?DateTimeImmutable $occurredAt = null;

    /** The time the sender gave, unbounded, while an event is processed. */
    protected ?DateTimeImmutable $sent = null;

    /** How many runAt() calls are running. */
    protected int $depth = 0;

    /**
     * The time every new org record takes, while one is set. Static, because
     * the datastore handlers that read it are built in each handler's own
     * constructor and cannot take this context as a dependency.
     */
    protected static ?DateTimeImmutable $recordTime = null;

    protected OccurredAtBounds $bounds;

    public function __construct(protected LoggerStrategy $logger, ?OccurredAtBounds $bounds = null)
    {
        $this->bounds = $bounds ?? new OccurredAtBounds();
    }

    /**
     * Runs work with the event time set, then puts the previous one back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function runAt(?DateTimeInterface $occurredAt, callable $work): mixed
    {
        $previous = $this->occurredAt;
        $previousSent = $this->sent;
        $previousRecordTime = self::$recordTime;
        $this->occurredAt = $this->bounded($occurredAt);
        $this->sent = $occurredAt === null ? null : DateTimeImmutable::createFromInterface($occurredAt);
        self::$recordTime = $this->bounds->datesEveryRecord() ? $this->occurredAt : null;
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->occurredAt = $previous;
            $this->sent = $previousSent;
            self::$recordTime = $previousRecordTime;
            $this->depth--;
        }
    }

    /**
     * The time a new org record is dated by, or null to date it now.
     *
     * Null outside {@see runAt()}, for an event dated now, and in every
     * deployment whose bounds do not {@see OccurredAtBounds::datesEveryRecord()}.
     * In this server's time zone, as a record's default date is.
     */
    public static function recordTime(): ?DateTimeImmutable
    {
        return self::$recordTime?->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * The time a writer stamps on a record it dates itself, such as when a
     * customer was last seen: {@see recordTime()} while one is set, and the
     * current time otherwise, which is every deployment's normal case.
     */
    public static function recordNow(): DateTime
    {
        $at = self::recordTime();

        return $at === null ? new DateTime() : DateTime::createFromImmutable($at);
    }

    /**
     * The event time while one is set, otherwise the current time.
     */
    public function now(): DateTime
    {
        if ($this->occurredAt === null) {
            return new DateTime();
        }

        // In this server's time zone, as new DateTime() would be.
        return DateTime::createFromImmutable($this->occurredAt)->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * The time the sender gave for the event being processed, as it gave it,
     * even when it was out of bounds. Null outside an event, or when the
     * sender gave none.
     *
     * Two records of the same order come from the same sender's clock, so
     * they are compared by this, not by {@see now()}, which replaces a time
     * ahead of this server's with this server's.
     */
    public function sentAt(): ?DateTimeImmutable
    {
        return $this->sent;
    }

    /**
     * Whether an event is being processed, inside {@see runAt()}.
     */
    public function isDatingAnEvent(): bool
    {
        return $this->depth > 0;
    }

    /**
     * The event time while one is set, or null.
     */
    public function get(): ?DateTimeImmutable
    {
        return $this->occurredAt;
    }

    protected function bounded(?DateTimeInterface $occurredAt): ?DateTimeImmutable
    {
        if ($occurredAt === null) {
            return null;
        }

        $at = DateTimeImmutable::createFromInterface($occurredAt)->setTimezone(new DateTimeZone('UTC'));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $seconds = $at->getTimestamp() - $now->getTimestamp();

        if ($seconds > self::FUTURE_SKEW_SECONDS) {
            $this->logger->warning('An event time ahead of this server was ignored, and the current time was used.', [
                'occurredAt' => $at->format(DATE_ATOM),
            ]);

            return null;
        }

        if ($seconds > 0) {
            return null;
        }

        $maxAgeDays = $this->bounds->maxAgeDays();

        if ($seconds < -$maxAgeDays * 86400) {
            $this->logger->warning('An event time older than ' . $maxAgeDays . ' days was ignored, and the current time was used.', [
                'occurredAt' => $at->format(DATE_ATOM),
            ]);

            return null;
        }

        return $at;
    }
}
