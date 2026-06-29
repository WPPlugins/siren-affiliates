<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Models\Transaction;

class ConversionsAwarded implements Event
{
    protected array $conversions;
    protected Incentive $incentiveType;
    protected ?Transaction $transaction;
    protected IncentiveResolver $incentiveResolver;
    protected Program $program;
    protected int $opportunityId;
    protected string $conversionType;


    /**
     * @param Conversion[] $conversions
     * @param Transaction|null $transaction
     * @param Incentive $incentiveType
     * @param IncentiveResolver $resolver
     * @param Program $program
     * @param int $opportunityId
     * @param string $conversionType
     */
    public function __construct(array $conversions, ?Transaction $transaction, Incentive $incentiveType, IncentiveResolver $resolver, Program $program, int $opportunityId, string $conversionType)
    {
        $this->conversions = $conversions;
        $this->incentiveType = $incentiveType;
        $this->transaction = $transaction;
        $this->incentiveResolver = $resolver;
        $this->program = $program;
        $this->opportunityId = $opportunityId;
        $this->conversionType = $conversionType;
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getConversionType(): string
    {
        return $this->conversionType;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getIncentiveType(): Incentive
    {
        return $this->incentiveType;
    }

    /**
     * @return Conversion[]
     */
    public function getConversions(): array
    {
        return $this->conversions;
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
        return 'conversions_awarded';
    }
}