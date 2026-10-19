<?php

namespace Siren\EngineActivity\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A slice of engine activity was counted against the current period.
 *
 * Broadcast after the counter row is written, inside whatever tenant context
 * the work ran under. Deliberately platform-neutral: it carries only the
 * meter facts — listeners that need the org (SaaS threshold notifications)
 * read it from the tenant context they share with the recorder.
 */
final class EngineActivityRecorded implements Event
{
    public function __construct(
        public readonly string $activityType,
        public readonly int $count,
        public readonly string $periodValue,
    ) {
    }

    public function getActivityType(): string
    {
        return $this->activityType;
    }

    public function getCount(): int
    {
        return $this->count;
    }

    public function getPeriodValue(): string
    {
        return $this->periodValue;
    }

    public static function getId(): string
    {
        return 'engine_activity_recorded';
    }
}
