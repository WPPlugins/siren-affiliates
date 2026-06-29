<?php

namespace Siren\Reporting\Service\Services;

use DateTime;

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
 *   - `Nd` (e.g. `7d`, `30d`): day-shift with +1 to step over today's inclusive day
 *   - `Nmo` (e.g. `3mo`, `6mo`): month-shift via calendar arithmetic
 * Other previous: presets throw `InvalidArgumentException`.
 */
class DateRangeResolver
{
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
        $now = new DateTime();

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
                $start = new DateTime('first day of this month');
                $start->setTime(0, 0, 0);
                $end = new DateTime('last day of this month');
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
}
