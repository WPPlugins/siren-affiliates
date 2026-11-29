<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Reads what the sale and activity triggers need that their events don't
 * carry: a sale's customer record and totals, what a collaborator earned
 * and sold before an event, and the distributor behind a pay period.
 *
 * It sits beside {@see RuleTriggerFacts} and adds no method to it, so
 * nothing that implements that interface elsewhere breaks. Every method
 * reads the org's own records through tenant-scoped datastores, so another
 * org's sale, reward or pay period is never found.
 *
 * **Which rewards count.** The three "before" reads count every reward
 * that, when the read runs, is not deleted, not from a test sale, worth
 * more than nothing, and not held for review
 * ({@see \Siren\Obligations\Core\Models\Obligation::isHeldForReview()}).
 * That is what {@see \Siren\Obligations\Core\Events\RewardEarned}
 * announces, with one difference. A held reward is never announced, and
 * releasing it announces nothing either, yet from its release on it counts
 * here as earned. So a reward can count as "before" without any event
 * having told a consumer of it.
 */
interface RuleTriggerActivityFacts
{
    /**
     * Siren's customer record for the sale, the one `RecordSaleCustomer`
     * linked the transaction to, or null when the sale names no customer.
     *
     * @throws DatastoreErrorException
     */
    public function customerIdOfTransaction(int $transactionId): ?int;

    /**
     * The sale's line totals by currency code in capitals, each in minor
     * units, as `minimumAmount` counts money. A line's value is its unit
     * price, so each line counts {@see \Siren\Commerce\Helpers\MoneyMath::lineTotal()}
     * of its value and quantity, the sum every other total in Siren uses. A
     * sale with no lines gives an empty map.
     *
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    public function saleTotals(int $transactionId): array;

    /**
     * Whether the collaborator had a reward that counts before the given
     * time, leaving out the given rewards and the rewards the interface
     * leaves out. It reads newest first in pages and stops at the first
     * reward that counts. A page where none counts leads to the next page,
     * so a page limit never turns a yes into a no (KB 589, D6).
     *
     * @param list<int> $exceptObligationIds The rewards of the event being tested.
     * @throws DatastoreErrorException
     */
    public function earnedBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before): bool;

    /**
     * How many sales paid the collaborator before the given time: the
     * distinct transactions behind their rewards, leaving out the given
     * rewards and the rewards the interface leaves out. A sale that paid
     * them two rewards is one sale. A distribution's share is no sale.
     *
     * It counts no further than `$stopAt`, so a collaborator far past a
     * milestone costs a bounded read. It reads newest first in pages and
     * never stops short of `$stopAt` because of a page limit (KB 589, D6).
     *
     * @param list<int> $exceptObligationIds The rewards of the event being tested.
     * @param int $stopAt At least 1. The answer is never above it.
     * @throws DatastoreErrorException
     */
    public function salesBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before, int $stopAt): int;

    /**
     * What the collaborator earned in one currency before the given time, in
     * minor units: the sum of their rewards in that currency, leaving out
     * the given rewards and the rewards the interface leaves out. Shares of
     * a distribution count. It sums no further than `$stopAt`, under the
     * same paging rule as {@see salesBefore()}.
     *
     * @param list<int> $exceptObligationIds
     * @param int $stopAt At least 1. The answer is never above it.
     * @throws DatastoreErrorException
     */
    public function earningsBefore(int $collaboratorId, string $currency, array $exceptObligationIds, \DateTimeInterface $before, int $stopAt): int;

    /**
     * The distributor each pay period belongs to, by distribution id. A
     * distribution the org doesn't have, and every id on a build without
     * distributors, is left out.
     *
     * @param list<int> $distributionIds
     * @return array<int, int>
     * @throws DatastoreErrorException
     */
    public function distributorIdsOfDistributions(array $distributionIds): array;
}
