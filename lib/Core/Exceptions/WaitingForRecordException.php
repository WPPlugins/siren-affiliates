<?php

namespace Siren\Core\Exceptions;

use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;

/**
 * An event cannot be recorded until a record it names exists, such as an
 * order's shopper who is not linked to a collaborator yet.
 *
 * Nothing was recorded, and the event can be tried again later. Code that
 * replays events in order, such as the paused event drainer, keeps trying
 * it without holding back the events behind it.
 *
 * A listener fails the running unit of work with this as the reason. The
 * forwarded event ingestion answers such a failure with a 500 whose context
 * names {@see REASON}, so {@see isIn()} finds it on either.
 *
 * What must be kept even though the unit was undone, such as a note that
 * the event was seen, is passed as $afterUndo. Code that undoes the unit
 * runs it afterwards, with {@see recordAfterUndo()}.
 */
class WaitingForRecordException extends \RuntimeException
{
    /** The `reason` a REST answer carries for an event that waits for a record. */
    public const REASON = 'waiting_for_record';

    /**
     * @param (callable(): void)|null $afterUndo Writes what is kept once the unit is undone.
     */
    public function __construct(string $message, protected $afterUndo = null)
    {
        parent::__construct($message);
    }

    /**
     * Writes what is kept once the unit was undone. Does nothing when there is nothing to keep.
     */
    public function recordAfterUndo(): void
    {
        if (is_callable($this->afterUndo)) {
            ($this->afterUndo)();
        }
    }

    /**
     * The waiting failure in the exception or anything it wraps, or null.
     */
    public static function findIn(\Throwable $e): ?\Throwable
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof self) {
                return $current;
            }

            if ($current instanceof RestException && ($current->getContext()['reason'] ?? null) === self::REASON) {
                return $current;
            }
        }

        return null;
    }

    /**
     * Whether the exception, or anything it wraps, says the event waits for a record.
     */
    public static function isIn(\Throwable $e): bool
    {
        return self::findIn($e) !== null;
    }
}
