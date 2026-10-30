<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\Conversion;

/**
 * A collaborator's rewards were approved, by one approval action: a
 * dashboard edit, a bulk approval or approval when the sale completes.
 *
 * It fires once per collaborator per action, listing every conversion the
 * action approved for them, so a bulk approval of fifty conversions for one
 * collaborator raises one event. A conversion that was approved before,
 * even one moved back to pending since, is not announced again.
 *
 * It carries ids, and the conversions as they stand after the change. Each
 * conversion names its obligation, which holds the amount, and the program
 * comes from its engagement. On Siren Cloud it also names the property of
 * the store whose sales the rewards pay for, when they all came from one.
 *
 * @see \Siren\Conversions\Core\Services\RewardApprovedAnnouncer Raises it.
 * @see ConversionApproved The fact for each conversion, raised every time one is approved.
 */
final class RewardApproved implements Event
{
    /**
     * @param int $collaboratorId The collaborator whose rewards were approved.
     * @param list<Conversion> $conversions The conversions approved, as they stand after the change.
     * @param list<int> $programIds The programs the conversions belong to, each once.
     * @param int|null $propertyId The property every reward belongs to, on a platform whose rewards carry one. Null when they belong to none, or to several.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $conversions,
        public readonly array $programIds,
        public readonly ?int $propertyId = null
    ) {
    }

    /**
     * @return list<int>
     */
    public function getConversionIds(): array
    {
        return array_map(static fn(Conversion $conversion): int => $conversion->getId(), $this->conversions);
    }

    /**
     * The obligations that hold the approved amounts, each once.
     *
     * @return list<int>
     */
    public function getObligationIds(): array
    {
        $ids = [];

        foreach ($this->conversions as $conversion) {
            $obligationId = $conversion->getObligationId();

            if ($obligationId !== null && $obligationId > 0) {
                $ids[$obligationId] = $obligationId;
            }
        }

        return array_values($ids);
    }

    public static function getId(): string
    {
        return 'reward_approved';
    }
}
