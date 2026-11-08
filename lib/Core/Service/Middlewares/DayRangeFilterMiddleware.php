<?php

namespace Siren\Core\Service\Middlewares;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Interfaces\ListTimeZone;
use Throwable;

/**
 * Narrows a list to the records of `?from=` and `?to=`, both days included and
 * both counted in {@see ListTimeZone}. It adds its clauses to the `_filters`
 * the {@see FilterMiddleware} built, so it runs after that one.
 *
 * A day that isn't one is left out, as any filter a route doesn't know is.
 */
class DayRangeFilterMiddleware implements Middleware
{
    public const FROM = 'from';
    public const TO = 'to';

    public function __construct(
        protected ListTimeZone $zone,
        protected string $column = 'dateCreated',
    ) {
    }

    public function process(Request $request): void
    {
        $clauses = self::clauses($this->column, self::bounds($request, $this->zone->timeZone()));

        if ($clauses === []) {
            return;
        }

        $filters = $request->getParam('_filters') ?? [];
        $filters[] = ['type' => 'AND', 'clauses' => $clauses];
        $request->setParam('_filters', $filters);
    }

    /**
     * Where the asked days begin and end in UTC. The end is the moment after the last day.
     *
     * @return array{from: string|null, to: string|null}
     */
    public static function bounds(Request $request, string $timeZone): array
    {
        return self::boundsOf($request->getParam(self::FROM), $request->getParam(self::TO), $timeZone);
    }

    /**
     * @return array{from: string|null, to: string|null}
     */
    public static function boundsOf(mixed $from, mixed $to, string $timeZone): array
    {
        return [
            'from' => self::utc($from, $timeZone, 0),
            'to' => self::utc($to, $timeZone, 1),
        ];
    }

    /**
     * @param array{from: string|null, to: string|null} $bounds
     * @return list<array{column: string, operator: string, value: string}>
     */
    public static function clauses(string $column, array $bounds): array
    {
        $clauses = [];

        if ($bounds['from'] !== null) {
            $clauses[] = ['column' => $column, 'operator' => '>=', 'value' => $bounds['from']];
        }

        if ($bounds['to'] !== null) {
            $clauses[] = ['column' => $column, 'operator' => '<', 'value' => $bounds['to']];
        }

        return $clauses;
    }

    private static function utc(mixed $day, string $timeZone, int $addDays): ?string
    {
        if (!is_string($day) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            return null;
        }

        try {
            $zone = new DateTimeZone($timeZone);
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);

            if ($start === false || $start->format('Y-m-d') !== $day) {
                return null;
            }

            return $start->modify(sprintf('+%d day', $addDays))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }
}
