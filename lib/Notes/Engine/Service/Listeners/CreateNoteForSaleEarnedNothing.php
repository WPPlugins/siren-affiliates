<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Events\SaleEarnedNothing;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Notes\Engine\Service\Support\NearMissNoteWriter;

/**
 * Says on a sale that earned nothing why it did not, when its visitor had an
 * engagement.
 *
 * The reason is the one sale ingestion already answers with. The note links
 * the sale, its opportunity, the engagements the reason rests on, and their
 * programs and collaborators, so it shows in the activity of each.
 *
 * @see SaleEarnedNothing
 * @see RegisterNearMissNoteBlueprints
 * @implements CanHandle<SaleEarnedNothing>
 */
class CreateNoteForSaleEarnedNothing implements CanHandle
{
    public const USED = 'sale_earned_nothing_engagement_used';
    public const ENDED = 'sale_earned_nothing_engagement_ended';
    public const NOT_AWARDED = 'sale_earned_nothing_not_awarded';
    public const LEFT_OUT = 'sale_earned_nothing_left_out_by_rule';

    public function __construct(protected NearMissNoteWriter $writer)
    {
    }

    /**
     * @param SaleEarnedNothing $event
     */
    public function handle(Event $event): void
    {
        $key = match ($event->getReason()) {
            SaleIngestion::REASON_ENGAGEMENT_USED => self::USED,
            SaleIngestion::REASON_ENGAGEMENT_ENDED => $event->wasLeftOutBySaleRule() ? self::LEFT_OUT : self::ENDED,
            SaleIngestion::REASON_NOT_AWARDED => self::NOT_AWARDED,
            default => null,
        };

        if ($key === null) {
            return;
        }

        $transactionId = $event->getTransaction()->getId();

        $sources = [
            ['sourceId' => $transactionId, 'sourceType' => 'transaction'],
            ['sourceId' => $event->getOpportunityId(), 'sourceType' => 'opportunity'],
        ];

        foreach ($event->getEngagements() as $engagement) {
            $sources[] = ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'];
            $sources[] = ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'];
            $sources[] = ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'];
        }

        $this->writer->write($key, 'transaction', $transactionId, $sources);
    }
}
