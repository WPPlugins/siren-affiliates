<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Reads the facts a trigger setting tests that its event doesn't carry, such
 * as the programs behind a reward.
 *
 * A trigger reads through this only when a rule's settings need the fact, so
 * a rule with no settings, and every trigger nobody uses, costs no query.
 * Every method reads the org's own records through tenant-scoped datastores.
 */
interface RuleTriggerFacts
{
    /**
     * The programs behind the conversions, through each conversion's
     * engagement, each once, in the order first found.
     *
     * @param list<int> $conversionIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function programIdsOfConversions(array $conversionIds): array;

    /**
     * The programs behind the rewards, through the conversions that hold
     * them and their engagements, each once, in the order first found.
     *
     * @param list<int> $obligationIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function programIdsOfObligations(array $obligationIds): array;

    /**
     * The programs the collaborator is in now.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function programIdsOfCollaborator(int $collaboratorId): array;

    /**
     * The Siren products the sale's lines sold, each followed to the product
     * it was merged into since, each once.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function productIdsOfTransaction(int $transactionId): array;

    /**
     * The products as they are now: each id followed to the product it was
     * merged into, each once, in the order given.
     *
     * @param list<int> $productIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function currentProductIds(array $productIds): array;

    /**
     * When the collaborator last earned a reward before the given time,
     * leaving out the given rewards, or null when they never did. Test sale
     * rewards and deleted rewards don't count.
     *
     * @param list<int> $exceptObligationIds The rewards of the happening being tested.
     * @throws DatastoreErrorException
     */
    public function lastRewardBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before): ?\DateTimeImmutable;

    /**
     * The given rewards' amounts, currencies and created times, for a
     * recheck that has only their ids ({@see RechecksRuleTriggerSettings}).
     * A reward the org doesn't have, or a deleted one, is left out.
     *
     * @param list<int> $obligationIds
     * @return list<array{id: int, amount: int, currency: string, createdAt: \DateTimeImmutable}>
     * @throws DatastoreErrorException
     */
    public function rewardsOf(array $obligationIds): array;
}
