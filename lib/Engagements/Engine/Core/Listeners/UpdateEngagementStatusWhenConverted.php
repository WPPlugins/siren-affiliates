<?php

namespace Siren\Engagements\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;

/**
 * @extends CanHandle<ConversionsAwarded>
 */
class UpdateEngagementStatusWhenConverted implements CanHandle
{
    protected EngagementDatastore $engagements;

    public function __construct(EngagementDatastore $engagements)
    {
        $this->engagements = $engagements;
    }

    protected function markEngagementsAsComplete(Engagement ...$engagementsToUpdate)
    {
        foreach ($engagementsToUpdate as $engagement) {
            $this->engagements->update($engagement->getId(), ['status' => 'complete']);
        }
    }

    /**
     * Updates active engagements to 'complete' status when conversions are awarded for a specific opportunity and program.
     *
     * @param ConversionsAwarded $event The event containing the opportunity ID and program for which conversions were awarded.
     * @return void
     *
     * @see EngagementDatastore::andWhere()
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ConversionsAwarded) {
            return;
        }

        /**
         * @var Engagement[] $engagementsToUpdate
         */
        $engagementsToUpdate = $this->engagements->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $event->getOpportunityId()],
            ['column' => 'programId', 'operator' => '=', 'value' => $event->getProgram()->getId()],
            ['column' => 'status', 'operator' => '=', 'value' => 'active']
        ]);

        $this->markEngagementsAsComplete(...$engagementsToUpdate);
    }
}