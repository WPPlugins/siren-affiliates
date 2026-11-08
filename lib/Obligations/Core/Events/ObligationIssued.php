<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

class ObligationIssued implements Event
{
    protected Obligation $obligation;
    protected ?int $conversionId;
    protected readonly ?int $transactionId;
    protected readonly ?int $programId;

    /**
     * @param Obligation $obligation The obligation that was issued.
     * @param int|null $conversionId The conversion that earned it, when one did.
     * @param int|null $transactionId The sale behind that conversion, when the issuer knows it.
     * @param int|null $programId The program that pays it, when the issuer knows it.
     */
    public function __construct(Obligation $obligation, ?int $conversionId = null, ?int $transactionId = null, ?int $programId = null)
    {
        $this->conversionId = $conversionId;
        $this->obligation = $obligation;
        $this->transactionId = $transactionId;
        $this->programId = $programId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getProgramId(): ?int
    {
        return $this->programId;
    }

    public function getConversionId(): ?int
    {
        return $this->conversionId;
    }

    public function getObligation(): Obligation
    {
        return $this->obligation;
    }

    public static function getId(): string
    {
        return 'obligation_issued';
    }
}