<?php

namespace Siren\Reporting\Core\Interfaces;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The sums and counts behind the dashboard's program summary, each worked
 * out in the database for the current organization.
 *
 * Every read is scoped the way the organization's own lists are, so a member
 * limited to some Properties only counts those. Each window runs from its
 * start up to, but not including, its end.
 *
 * Amounts are in each currency's stored units, keyed by the currency code
 * the record carries. A sale line with no code reads as the organization's
 * own currency, and its key is ''. Test sales and the rewards they produce
 * are left out of every number.
 */
interface ProgramSummaryQueries
{
    /**
     * Revenue of the sales credited to collaborators by a conversion made in
     * the window that was not rejected. A sale credited to several
     * collaborators counts once.
     *
     * @return array<string, int> Revenue by currency code.
     * @throws DatastoreErrorException
     */
    public function referredRevenue(DateTimeInterface $start, DateTimeInterface $end): array;

    /**
     * Revenue of every sale recorded in the window, credited or not, leaving
     * out sales that failed or were cancelled.
     *
     * @return array<string, int> Revenue by currency code.
     * @throws DatastoreErrorException
     */
    public function storeRevenue(DateTimeInterface $start, DateTimeInterface $end): array;

    /**
     * How many conversions that were not rejected were made in the window,
     * by month and conversion type.
     *
     * @return list<array{period: string, type: string, count: int}> The period is the month as 'YYYY-MM'.
     * @throws DatastoreErrorException
     */
    public function conversionCounts(DateTimeInterface $start, DateTimeInterface $end): array;

    /**
     * Rewards that are approved and not paid yet.
     *
     * @return array<string, int> The total by currency code.
     * @throws DatastoreErrorException
     */
    public function owedRewards(): array;

    /**
     * Rewards the engine held for an admin's review.
     *
     * @return array{totals: array<string, int>, count: int}
     * @throws DatastoreErrorException
     */
    public function heldRewards(): array;

    /**
     * Rewards made in the window that were not rejected, cancelled or
     * deleted, by month and currency.
     *
     * @return list<array{period: string, currency: string, total: int}>
     * @throws DatastoreErrorException
     */
    public function earnedRewards(DateTimeInterface $start, DateTimeInterface $end): array;

    /**
     * Active collaborators, counted by the month each one joined.
     *
     * @return array<string, int> The count by month, as 'YYYY-MM'.
     * @throws DatastoreErrorException
     */
    public function activeCollaboratorsByJoinMonth(): array;

    /**
     * How many active collaborators joined in the window.
     *
     * @throws DatastoreErrorException
     */
    public function activeCollaboratorsJoined(DateTimeInterface $start, DateTimeInterface $end): int;

    /**
     * The collaborators credited with the most revenue in the window, in one
     * currency, then the most conversions.
     *
     * Revenue counts lines in the given currency and lines with no currency.
     *
     * @return list<array{collaboratorId: int, conversions: int, revenue: int, otherCurrencies: bool}>
     * @throws DatastoreErrorException
     */
    public function topCollaborators(DateTimeInterface $start, DateTimeInterface $end, string $currency, int $limit): array;

    /**
     * What each of the collaborators earned in the window, counted as
     * {@see earnedRewards()} counts it.
     *
     * @param list<int> $collaboratorIds
     * @return array<int, array<string, int>> The total by currency code, by collaborator id.
     * @throws DatastoreErrorException
     */
    public function earningsOf(array $collaboratorIds, DateTimeInterface $start, DateTimeInterface $end): array;

    /**
     * How many payouts failed when they were sent and still wait.
     *
     * @throws DatastoreErrorException
     */
    public function failedPayoutCount(): int;
}
