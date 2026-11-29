<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

class RenewedConversionsAwarded implements Event, HasTransaction
{
    protected array $renewedConversions;
    protected array $engagements;
    protected Transaction $transaction;
    protected Incentive $incentiveType;
    protected IncentiveResolver $resolverType;
    protected Program $program;
    protected string $conversionType;
    protected readonly ?Transaction $originalTransaction;

    /**
     * @param Conversion[] $conversions
     * @param Engagement[] $engagements
     * @param Transaction $transaction
     * @param Incentive $incentiveType
     * @param IncentiveResolver $resolverType
     * @param Program $program
     * @param string $conversionType
     * @param Transaction|null $originalTransaction The sale this renews, which a distributor's sale rules judge.
     */
    public function __construct(
        array             $conversions,
        array             $engagements,
        Transaction       $transaction,
        Incentive         $incentiveType,
        IncentiveResolver $resolverType,
        Program           $program,
        string            $conversionType,
        ?Transaction      $originalTransaction = null
    )
    {
        $this->originalTransaction = $originalTransaction;
        $this->renewedConversions = $conversions;
        $this->engagements = $engagements;
        $this->transaction = $transaction;
        $this->incentiveType = $incentiveType;
        $this->resolverType = $resolverType;
        $this->program = $program;
        $this->conversionType = $conversionType;
    }

    public function getConversions() : array
    {
        return $this->renewedConversions;
    }

    public function getEngagements() : array
    {
        return $this->engagements;
    }

    public function getTransaction() : Transaction
    {
        return $this->transaction;
    }

    public function getIncentiveType() : Incentive
    {
        return $this->incentiveType;
    }

    public function getResolverType() : IncentiveResolver
    {
        return $this->resolverType;
    }

    public function getProgram() : Program
    {
        return $this->program;
    }

    public function getConversionType() : string
    {
        return $this->conversionType;
    }

    /**
     * The sale this renews, when the renewal knew it.
     */
    public function getOriginalTransaction(): ?Transaction
    {
        return $this->originalTransaction;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'renewed_conversions_awarded';
    }
}