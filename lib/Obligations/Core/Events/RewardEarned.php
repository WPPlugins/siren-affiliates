<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

/**
 * A collaborator earned rewards: one sale, lead or renewal paid them in one
 * or more programs, or one completed distribution gave them a share of its
 * pool.
 *
 * It fires once per collaborator per sale, listing every reward that sale
 * gave them across programs, and once per collaborator per distribution.
 * A distribution that leaves a collaborator nothing raises nothing for
 * them.
 *
 * It carries ids, and the obligations as they stand once the work that
 * issued them is done. Each obligation holds the amount and its currency.
 * The program behind a sale's reward comes from its conversion, named in
 * {@see $conversionIds}, and a share's distributor from the distribution.
 * On Siren Cloud it also names the property of the store whose sale paid
 * the rewards, when they all came from one.
 *
 * @see \Siren\Obligations\Core\Services\RewardEarnedAnnouncer Raises it.
 * @see ObligationIssued The fact for each reward, raised once per obligation.
 */
final class RewardEarned implements Event
{
    /**
     * @param int $collaboratorId The collaborator who earned the rewards.
     * @param list<Obligation> $obligations The rewards, as they stand.
     * @param array<int, int> $conversionIds The conversion behind each sale's reward, keyed by obligation id. Empty for a distribution.
     * @param int|null $transactionId The sale's transaction, when it had one.
     * @param int|null $opportunityId The sale's opportunity, when it came from one.
     * @param int|null $distributionId The distribution that paid the share, for a distribution.
     * @param int|null $propertyId The property every reward belongs to, on a platform whose rewards carry one. Null when they belong to none, or to several.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $obligations,
        public readonly array $conversionIds = [],
        public readonly ?int $transactionId = null,
        public readonly ?int $opportunityId = null,
        public readonly ?int $distributionId = null,
        public readonly ?int $propertyId = null
    ) {
    }

    /**
     * @return list<int>
     */
    public function getObligationIds(): array
    {
        return array_map(static fn(Obligation $obligation): int => $obligation->getId(), $this->obligations);
    }

    public static function getId(): string
    {
        return 'reward_earned';
    }
}
