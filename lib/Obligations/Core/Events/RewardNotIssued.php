<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A conversion was awarded and Siren created no reward for it.
 *
 * The conversion stays recorded. This says why it has no obligation, for the
 * activity notes. It fires only when an engagement matched and earned the
 * conversion, so it is a near miss and never routine.
 *
 * @see \Siren\Obligations\Core\Enums\RewardNotIssuedReasons
 * @see \Siren\Obligations\Core\Services\RewardNotIssuedAnnouncer Raises it, once for each conversion and reason.
 */
final class RewardNotIssued implements Event
{
    /**
     * @param string $reason One of {@see \Siren\Obligations\Core\Enums\RewardNotIssuedReasons}.
     * @param string|null $status The status of the program, collaborator or engagement the reason names, when it names one.
     */
    public function __construct(
        public readonly int $conversionId,
        public readonly int $engagementId,
        public readonly int $programId,
        public readonly int $collaboratorId,
        public readonly ?int $transactionId,
        public readonly string $reason,
        public readonly ?string $status = null
    ) {
    }

    public static function getId(): string
    {
        return 'reward_not_issued';
    }
}
