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
    protected readonly ?int $programGroupId;
    protected readonly ?string $programGroupName;
    protected readonly ?string $sorterId;
    /** @var array<int, list<int>> */
    protected readonly array $activeLoserEngagementIds;

    /**
     * @param Program[] $losingPrograms The other programs in the group, each once.
     * @param int|null $programGroupId The group that picked the winner.
     * @param string|null $programGroupName The group's name, a business name and not personal data.
     * @param string|null $sorterId The id of the rule the group orders its programs by.
     * @param array<int, list<int>> $activeLoserEngagementIds The ids of the engagements each losing program held, still active, on the opportunity when the winner was chosen, by program id. They are read before the losing engagements are cancelled, so a program whose engagement was already spent or had ended is not among them.
     */
    public function __construct(
        Program $winningProgram,
        array $losingPrograms,
        int $opportunityId,
        ?Transaction $transaction,
        ?int $programGroupId = null,
        ?string $programGroupName = null,
        ?string $sorterId = null,
        array $activeLoserEngagementIds = []
    )
    {
        $this->activeLoserEngagementIds = $activeLoserEngagementIds;
        $this->programGroupId = $programGroupId;
        $this->programGroupName = $programGroupName;
        $this->sorterId = $sorterId;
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

    public function getProgramGroupId(): ?int
    {
        return $this->programGroupId;
    }

    public function getProgramGroupName(): ?string
    {
        return $this->programGroupName;
    }

    /**
     * @return array<int, list<int>> The active engagement ids of each losing program, by program id.
     */
    public function getActiveLoserEngagementIds(): array
    {
        return $this->activeLoserEngagementIds;
    }

    public function getSorterId(): ?string
    {
        return $this->sorterId;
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
