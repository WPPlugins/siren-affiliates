<?php

namespace Siren\Incentives\Service\IncentiveResolvers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\CanRenew;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

class OldestBindingWins implements IncentiveResolver, CanRenew
{
    protected EngagementDatastore $engagements;

    public function __construct(EngagementDatastore $engagementDatastore)
    {
        $this->engagements = $engagementDatastore;
    }

    /** @inheritDoc */
    public function getRewardAmount(Amount $rewardPool, Conversion $conversion, ?Transaction $transaction): Amount
    {
        /** @var Engagement $currentBinding */
        $currentBinding = $this->engagements->find($conversion->getEngagementId());

        $oldestBinding = $this->engagements->getOldestEngagement($currentBinding->getOpportunityId(),$currentBinding->getProgramId());

        if($currentBinding->getId() !== $oldestBinding->getId()){
            return new Amount(0, $rewardPool->getCurrency());
        }

        return $rewardPool;
    }
    /** @inheritDoc */
    public function getRenewalRewardAmount(Amount $rewardPool, Conversion $conversion, ?Transaction $transaction, array $engagements): Amount
    {
        /** @var Engagement $currentEngagement */
        $currentEngagement = Arr::find($engagements, fn(Engagement $engagement) => $engagement->getId() === $conversion->getEngagementId());
        $engagements = Arr::filter($engagements, fn(Engagement $engagement) => $engagement->getId() !== $conversion->getEngagementId());

        if(!$currentEngagement){
            return new Amount(0, $rewardPool->getCurrency());
        }

        /** @var Engagement $engagement */
        foreach ($engagements as $engagement) {
            if ($currentEngagement->getCreatedDate() > $engagement->getCreatedDate()) {
                return new Amount(0, $rewardPool->getCurrency());
            }
        }

        return $rewardPool;
    }

    public static function getId(): string
    {
        return 'oldestBindingWins';
    }

    public static function getName(): string
    {
        return 'Oldest engagement wins';
    }

    public static function getDescription(): string
    {
        return 'The first collaborator to engage receives the full reward.';
    }
}