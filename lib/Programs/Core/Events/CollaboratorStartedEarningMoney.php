<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\MoneyCause;

/**
 * A collaborator's answer in one org turned from "pays her no money" to
 * "pays her money" ({@see \Siren\Programs\Core\Interfaces\CollaboratorMoneyReader::paysMoney()}).
 *
 * {@see \Siren\Programs\Core\Services\MoneyFlips} raises it for each flip,
 * never while the answer stays yes, and never for a flip back to no. The
 * answer before the change is read before the change is written, never from
 * a cache. Siren raises nothing else here: whether to email her an account
 * invite is the listener's business (Notifications Upgrades), and so is
 * whether she already has an account.
 *
 * **Delivery is at least once.** Each flip is claimed first
 * ({@see \Siren\Programs\Core\Interfaces\MoneyFlipClaims}). When raising it
 * fails or the worker dies before the claim is marked raised, the sweep
 * raises it again later, with the same `claimId`. So a listener that sends
 * anything keys its work by {@see idempotencyKey()} and does nothing for a
 * key it has already seen. Two different flips of the same person, after her
 * answer went back to no in between, carry different claim ids and both count.
 *
 * `orgId` is in the payload, though most events leave the org to the tenant
 * context, because a listener queues its work (an email job) to run later and
 * outside any request, and the invite names the org it is for.
 *
 * `cause` names the record the money came through: the program or
 * distributor that started paying or that she joined, or the collaborator
 * group she joined or that was bound to a money program or distributor.
 *
 * @see docs/architecture/portal-money-orgs.md
 */
final class CollaboratorStartedEarningMoney implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly int $collaboratorId,
        public readonly MoneyCause $cause,
        public readonly int $claimId,
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_started_earning_money';
    }

    /**
     * The same for every delivery of one flip, and different for the next
     * flip of the same person: `money-flip:{orgId}:{collaboratorId}:{claimId}`.
     */
    public function idempotencyKey(): string
    {
        return 'money-flip:' . $this->orgId . ':' . $this->collaboratorId . ':' . $this->claimId;
    }
}
