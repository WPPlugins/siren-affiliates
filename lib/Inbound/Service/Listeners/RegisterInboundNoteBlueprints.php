<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the notes Siren Cloud's commerce rules add to a transaction.
 *
 * @see \Siren\Inbound\Service\Listeners\LeaveOutForeignCurrencyLines
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterInboundNoteBlueprints implements CanHandle
{
    /**
     * Lines of the transaction were left out of a program's commission.
     * Siren Cloud no longer writes it, since a program now holds such a
     * reward for review instead. It stays so the notes written before still
     * read.
     */
    public const FOREIGN_CURRENCY_LINES_LEFT_OUT = 'foreign_currency_lines_left_out';

    /** Lines of the transaction were left out of a distributor's pool. */
    public const FOREIGN_CURRENCY_LINES_LEFT_OUT_OF_POOL = 'foreign_currency_lines_left_out_of_pool';

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addNote(
            self::FOREIGN_CURRENCY_LINES_LEFT_OUT,
            fn(array $data) => 'Transaction #{transactionId} is in a currency that program {programName} does not pay in, so it earned nothing on those lines. Siren does not convert currencies.'
        );
        $event->addNote(
            self::FOREIGN_CURRENCY_LINES_LEFT_OUT_OF_POOL,
            fn(array $data) => 'Transaction #{transactionId} is in a currency that distributor {distributorName} does not pay in, so those lines were left out of its pool. Siren does not convert currencies.'
        );
    }
}
