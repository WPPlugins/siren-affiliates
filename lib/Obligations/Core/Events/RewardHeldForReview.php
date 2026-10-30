<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

/**
 * The engine held a collaborator's rewards from one sale for an admin's
 * review, such as rewards paid on lines in a currency the program does not
 * pay in.
 *
 * The sale and its rewards are recorded. Each reward is a draft that carries
 * why it waits ({@see Obligation::getHoldReason()}), and a program's
 * auto-approve setting does not approve it. An admin approves or rejects the
 * reward's conversion, or the reward, to settle it.
 *
 * It fires once per collaborator per sale, listing every reward that sale
 * held for them across programs, after the sale's rewards are issued. A held
 * reward is not announced as earned ({@see RewardEarned}), since it may never
 * be owed.
 *
 * @see \Siren\Obligations\Core\Services\RewardEarnedAnnouncer Raises it.
 * @see \Siren\Obligations\Core\Enums\ObligationHoldReasons
 */
final class RewardHeldForReview implements Event
{
    /**
     * @param int $collaboratorId The collaborator whose rewards were held.
     * @param list<Obligation> $obligations The held rewards, as they stand.
     * @param array<int, int> $conversionIds The conversion behind each reward, keyed by obligation id.
     * @param int|null $transactionId The sale's transaction, when it had one.
     * @param int|null $opportunityId The sale's opportunity, when it came from one.
     * @param int|null $propertyId The property every reward belongs to, on a platform whose rewards carry one. Null when they belong to none, or to several.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $obligations,
        public readonly array $conversionIds = [],
        public readonly ?int $transactionId = null,
        public readonly ?int $opportunityId = null,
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
        return 'reward_held_for_review';
    }
}
