<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

class ObligationCompleted implements Event
{
    protected Obligation $obligation;
    protected int $payoutId;

    public function __construct(Obligation $obligation, int $payoutId)
    {
        $this->obligation = $obligation;
        $this->payoutId = $payoutId;
    }

    public function getObligation(): Obligation
    {
        return $this->obligation;
    }

    public function getPayoutId(): int
    {
        return $this->payoutId;
    }

    public static function getId(): string
    {
        return 'obligation_completed';
    }
}
