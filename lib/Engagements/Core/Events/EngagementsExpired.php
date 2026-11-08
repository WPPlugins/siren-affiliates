<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A conversion arrived after a program's attribution window, so Siren ended
 * the engagements it would have paid.
 *
 * The engagements matched the program and the visitor. Each was last active
 * longer ago than the program's engagement expiry, so none earns the
 * conversion. It fires once for the conversion and program, listing every
 * engagement that ended.
 *
 * @see \Siren\Collaborators\Engine\Service\Listeners\CancelExpiredEngagements Raises it.
 */
final class EngagementsExpired implements Event
{
    /**
     * @param list<Engagement> $engagements The engagements that ended, as they were before.
     * @param int $expirySeconds The program's attribution window.
     */
    public function __construct(
        public readonly Program $program,
        public readonly int $opportunityId,
        public readonly ?Transaction $transaction,
        public readonly array $engagements,
        public readonly int $expirySeconds
    ) {
    }

    public static function getId(): string
    {
        return 'engagements_expired';
    }
}
