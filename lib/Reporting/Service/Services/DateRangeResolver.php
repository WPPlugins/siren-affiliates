<?php

namespace Siren\Reporting\Service\Services;

use DateTime;
use DateTimeImmutable;

/**
 * Resolves date range strings to actual start/end dates.
 *
 * Handles various date range formats:
 * - Preset strings: '7d', 'month', '6mo', 'previous:month'
 * - Explicit ranges: ['2026-01-01', '2026-02-01']
 * - Comparison mode: ['current' => 'month', 'previous' => 'previous:month']
 *
 * Supports `previous:` shifts on these base presets:
 *   - `month`, `this-month`, `year`, `this-year`: calendar arithmetic
 *   - `month-so-far`: last month up to the same point, see {@see samePointInPreviousMonth}
 *   - `Nd` (e.g. `7d`, `30d`): day-shift with +1 to step over today's inclusive day
 *   - `Nmo` (e.g. `3mo`, `6mo`): month-shift via calendar arithmetic
 * Other previous: presets throw `InvalidArgumentException`.
 */
class DateRangeResolver
{
    /**
     * The moment last month that matches now: the same day and time of day.
     *
     * When last month was too short to have this day, such as the 31st after
     * a 30-day month, that is the end of last month, so all of it counts. The
     * answer is the first moment outside the window.
     */
    public static function samePointInPreviousMonth(DateTimeImmutable $now): DateTimeImmutable
    {
        $start = $now->modify('first day of this month')->setTime(0, 0);
        $previousStart = $start->modify('-1 month');
        $day = (int) $now->format('j');

        if ($day > (int) $previousStart->format('t')) {
            return $start;
        }

        return $previousStart
            ->setDate((int) $previousStart->format('Y'), (int) $previousStart->format('n'), $day)
            ->setTime((int) $now->format('G'), (int) $now->format('i'), (int) $now->format('s'));
    }

    /**
     * Resolve a date range specification to start/end dates.
     *
     * @param string|array $dateRange
     * @return array{start: DateTime, end: DateTime}
     */
    public function resolve($dateRange): array
    {
        // Handle comparison mode - just resolve the 'current' range
        if (is_array($dateRange) && isset($dateRange['current'])) {
            return $this->resolve($dateRange['current']);
        }

        // Handle explicit array range: ['2026-01-01', '2026-02-01']
        if (is_array($dateRange) && count($dateRange) === 2 && isset($dateRange[0]) && is_string($dateRange[0])) {
            return [
                'start' => new DateTime($dateRange[0]),
                'end' => new DateTime($dateRange[1]),
            ];
        }

        // Handle preset string
        if (is_string($dateRange)) {
            return $this->resolvePreset($dateRange);
        }

        // Default: current month
        return $this->resolvePreset('month');
    }

    /**
     * Resolve a preset string to start/end dates.
     *
     * @param string $preset
     * @return array{start: DateTime, end: DateTime}
     */
    protected function resolvePreset(string $preset): array
    {
        $now = $this->now();

        // Handle previous:X format
        if (str_starts_with($preset, 'previous:')) {
            $basePreset = substr($preset, 9); // Remove 'previous:' prefix

            // Calendar-aware shifts: 'previous:month' = the previous calendar
            // month, 'previous:year' = the previous calendar year. We never fall
            // back to a seconds-based shift — months have variable length, and
            // a generic shift overshoots boundaries and produces overlapping
            // ranges. Unsupported presets throw below.
            if ($basePreset === 'month' || $basePreset === 'this-month') {
                return $this->resolvePreset('last-month');
            }
            if ($basePreset === 'year' || $basePreset === 'this-year') {
                return $this->resolvePreset('last-year');
            }
            if ($basePreset === 'month-so-far') {
                return $this->previousMonthSoFar($now);
            }

            // For day-count or month-count windows, shift by the same amount
            // backwards using calendar arithmetic (no overlap with the current
            // window's start).
            $range = $this->resolvePreset($basePreset);
            $start = clone $range['start'];
            $end = clone $range['end'];

            if (preg_match('/^(\d+)d$/', $basePreset, $matches)) {
                // +1 because Nd windows include today (a 7d window spans 8
                // inclusive days from today back to N days ago); shifting by N
                // would overlap the boundary day. Month-shifts below use
                // calendar arithmetic that already produces non-overlapping
                // windows, so they shift by exactly N.
                $days = (int) $matches[1] + 1;
                $start->modify('-' . $days . ' days');
                $end->modify('-' . $days . ' days');
                return ['start' => $start, 'end' => $end];
            }

            if (preg_match('/^(\d+)mo$/', $basePreset, $matches)) {
                $months = (int) $matches[1];
                $start->modify('-' . $months . ' months');
                $end->modify('-' . $months . ' months');
                return ['start' => $start, 'end' => $end];
            }

            // Any other preset is unsupported under previous: — fail explicitly
            // rather than fall back to a seconds-based shift that would risk
            // off-by-one overlap or skip across variable-length periods.
            throw new \InvalidArgumentException(\esc_html("Unsupported previous: preset: {$basePreset}"));
        }

        // Handle day-based ranges
        if (preg_match('/^(\d+)d$/', $preset, $matches)) {
            $days = (int) $matches[1];
            $end = clone $now;
            $end->setTime(23, 59, 59);
            $start = clone $end;
            $start->modify('-' . $days . ' days');
            $start->setTime(0, 0, 0);

            return ['start' => $start, 'end' => $end];
        }

        // Handle month-based ranges
        if (preg_match('/^(\d+)mo$/', $preset, $matches)) {
            $months = (int) $matches[1];
            $end = clone $now;
            $end->setTime(23, 59, 59);
            $start = clone $end;
            $start->modify('-' . $months . ' months');
            $start->setTime(0, 0, 0);

            return ['start' => $start, 'end' => $end];
        }

        // Handle named presets
        switch ($preset) {
            case 'month':
            case 'this-month':
                $start = (clone $now)->modify('first day of this month');
                $start->setTime(0, 0, 0);
                $end = (clone $now)->modify('last day of this month');
                $end->setTime(23, 59, 59);
                return ['start' => $start, 'end' => $end];

            case 'last-month':
                $start = new DateTime('first day of last month');
                $start->setTime(0, 0, 0);
                $end = new DateTime('last day of last month');
                $end->setTime(23, 59, 59);
                return ['start' => $start, 'end' => $end];

            case 'year':
            case 'this-year':
                $start = new DateTime('first day of January this year');
                $start->setTime(0, 0, 0);
                $end = new DateTime('last day of December this year');
                $end->setTime(23, 59, 59);
                return ['start' => $start, 'end' => $end];

            case 'last-year':
                $start = new DateTime('first day of January last year');
                $start->setTime(0, 0, 0);
                $end = new DateTime('last day of December last year');
                $end->setTime(23, 59, 59);
                return ['start' => $start, 'end' => $end];

            default:
                // Default to current month
                $start = new DateTime('first day of this month');
                $start->setTime(0, 0, 0);
                $end = new DateTime('last day of this month');
                $end->setTime(23, 59, 59);
                return ['start' => $start, 'end' => $end];
        }
    }

    /**
     * Last month from its first moment up to the same point.
     *
     * The end is inclusive, as on every other range here. A query over daily
     * rows reads the whole of the point's day, because those rows hold no time.
     *
     * @return array{start: DateTime, end: DateTime}
     */
    protected function previousMonthSoFar(DateTime $now): array
    {
        $current = DateTimeImmutable::createFromMutable($now);
        $start = $current->modify('first day of this month')->setTime(0, 0);
        $point = self::samePointInPreviousMonth($current);

        return [
            'start' => DateTime::createFromImmutable($start->modify('-1 month')),
            'end' => DateTime::createFromImmutable($point < $start ? $point : $start->modify('-1 second')),
        ];
    }

    /** The current time, on the server's clock, which is the clock rows are stored on. */
    protected function now(): DateTime
    {
        return new DateTime();
    }
}
