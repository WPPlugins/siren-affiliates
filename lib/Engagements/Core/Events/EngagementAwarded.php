<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Models\Transaction;

class EngagementAwarded implements Event
{
    protected Engagement $engagement;
    protected Incentive $incentiveType;
    protected ?Transaction $transaction;
    protected IncentiveResolver $incentiveResolver;


    /**
     * @param Engagement $engagement
     * @param int $groupId
     * @param Transaction|null $transaction
     * @param Incentive $incentiveType
     */
    public function __construct(Engagement $engagement, ?Transaction $transaction, Incentive $incentiveType, IncentiveResolver $resolver)
    {
        $this->engagement = $engagement;
        $this->incentiveType = $incentiveType;
        $this->transaction = $transaction;
        $this->incentiveResolver = $resolver;
    }

    public function getIncentiveType(): Incentive
    {
        return $this->incentiveType;
    }

    public function getEngagement(): Engagement
    {
        return $this->engagement;
    }

    public function getIncentiveResolver(): IncentiveResolver
    {
        return $this->incentiveResolver;
    }

    /**
     * @return Transaction|null
     */
    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'Engagement_awarded';
    }
}