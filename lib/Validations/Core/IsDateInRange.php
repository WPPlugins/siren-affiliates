<?php

namespace Siren\Validations\Core;

use DateTimeImmutable;
use Exception;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is a date or date-time inside a sane range.
 *
 * Accepts `YYYY-MM-DD`, `YYYY-MM-DD HH:MM:SS` and ISO 8601 date-times. The
 * default range runs from the year 2000 to ten years from now, which rejects
 * the zero date, a Unix epoch default and a typo such as the year 20226,
 * while leaving room for a schedule set years ahead.
 */
class IsDateInRange implements Validation
{
    use AllowsNull;

    public const EARLIEST = '2000-01-01 00:00:00';
    public const YEARS_AHEAD = 10;

    protected DateTimeImmutable $earliest;
    protected DateTimeImmutable $latest;

    public function __construct(?DateTimeImmutable $earliest = null, ?DateTimeImmutable $latest = null)
    {
        $this->earliest = $earliest ?? new DateTimeImmutable(self::EARLIEST);
        $this->latest = $latest ?? (new DateTimeImmutable())->modify('+' . self::YEARS_AHEAD . ' years');
    }

    /**
     * Reads a date out of a string in one of the accepted formats.
     *
     * @param mixed $value
     */
    public static function parse($value): ?DateTimeImmutable
    {
        if (!is_string($value) || strlen($value) > 40) {
            return null;
        }

        $pattern = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

        if (preg_match($pattern, $value) !== 1) {
            return null;
        }

        // Reject a date the calendar does not have, such as 2026-02-31.
        [$year, $month, $day] = array_map('intval', explode('-', substr($value, 0, 10)));

        if (!checkdate($month, $day, $year)) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception $e) {
            return null;
        }
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $date = self::parse($request->getParam($key));

        return $date !== null && $date >= $this->earliest && $date <= $this->latest;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be a date between " . $this->earliest->format('Y-m-d')
            . ' and ' . $this->latest->format('Y-m-d') . ', written as YYYY-MM-DD or an ISO 8601 date-time.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['earliest' => $this->earliest->format('c'), 'latest' => $this->latest->format('c')];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_DATE';
    }
}
