<?php

namespace Siren\Incentives\Service\IncentiveResolvers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\CanRenew;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Models\Transaction;

class NewestBindingWins implements IncentiveResolver, CanRenew
{
    protected EngagementDatastore $engagements;
    protected LoggerStrategy $logger;

    public function __construct(EngagementDatastore $bindingDatastore, LoggerStrategy $logger)
    {
        $this->engagements = $bindingDatastore;
        $this->logger = $logger;
    }

    /** @inheritDoc */
    public function getRewardAmount(Amount $rewardPool, Conversion $conversion, ?Transaction $transaction): Amount
    {
        try {
            /** @var Engagement $currentEngagement */
            $currentEngagement = $this->engagements->find($conversion->getEngagementId());

            $newestBinding = $this->engagements->getNewestBinding($currentEngagement->getOpportunityId(), $currentEngagement->getProgramId());
        } catch (RecordNotFoundException $e) {
            return new Amount(0, $rewardPool->getCurrency());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return new Amount(0, $rewardPool->getCurrency());
        }

        if ($currentEngagement->getId() !== $newestBinding->getId()) {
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
            if ($currentEngagement->getCreatedDate() < $engagement->getCreatedDate()) {
                return new Amount(0, $rewardPool->getCurrency());
            }
        }

        return $rewardPool;
    }

    public static function getId(): string
    {
        return 'newestBindingWins';
    }

    public static function getName(): string
    {
        return 'Newest engagement wins';
    }

    public static function getDescription(): string
    {
        return 'The last collaborator to engage receives the full reward.';
    }
}