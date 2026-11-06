<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

class ProgramGroupConversionTriggered implements Event, HasTransaction
{
    protected Program $winningProgram;
    protected array $losingPrograms;
    protected int $opportunityId;
    protected ?Transaction $transaction;

    public function __construct(
        Program $winningProgram,
        array $losingPrograms,
        int $opportunityId,
        ?Transaction $transaction
    )
    {
        $this->winningProgram = $winningProgram;
        $this->losingPrograms = $losingPrograms;
        $this->opportunityId = $opportunityId;
        $this->transaction = $transaction;
    }

    /**
     * @return Program
     */
    public function getWinningProgram(): Program
    {
        return $this->winningProgram;
    }

    /**
     * @return Program[]
     */
    public function getLosingPrograms(): array
    {
        return $this->losingPrograms;
    }

    /**
     * @return int
     */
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
     * Returns the unique event identifier for this program group conversion trigger event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'program_group_conversion_triggered';
    }
}
