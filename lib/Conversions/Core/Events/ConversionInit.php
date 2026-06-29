<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Models\Transaction;

class ConversionInit implements Event
{
    protected array $conversions;
    protected Incentive $incentiveType;
    protected ?Transaction $transaction;
    protected IncentiveResolver $incentiveResolver;
    protected Program $program;
    protected int $opportunityId;
    protected string $conversionType;


    /**
     * @param Transaction|null $transaction
     * @param Program $program
     * @param int $opportunityId
     * @param string $conversionType
     */
    public function __construct(?Transaction $transaction, Program $program, int $opportunityId, string $conversionType)
    {
        $this->transaction = $transaction;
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

    /**
     * @return Transaction|null
     */
    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    /**
     * Returns the unique event identifier for this conversion initialization event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_init';
    }
}