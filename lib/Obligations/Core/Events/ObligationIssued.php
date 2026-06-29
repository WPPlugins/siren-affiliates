<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

class ObligationIssued implements Event
{
    protected Obligation $obligation;
    protected ?int $conversionId;

    public function __construct(Obligation $obligation, ?int $conversionId = null)
    {
        $this->conversionId = $conversionId;
        $this->obligation = $obligation;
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