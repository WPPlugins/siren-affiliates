<?php

namespace Siren\Engagements\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Events\EngagementCompleted;
use Siren\Engagements\Core\Models\Engagement;

/**
 * @extends CanHandle<EngagementCompleted>
 */
class EndOpportunityEngagements implements CanHandle
{
    protected EngagementDatastore $engagements;
    protected ProgramsFromConversionTypeService $programsFromConversionTypeService;

    public function __construct(EngagementDatastore $engagements, ProgramsFromConversionTypeService $programsFromConversionTypeService)
    {
        $this->programsFromConversionTypeService = $programsFromConversionTypeService;
        $this->engagements = $engagements;
    }

    /**
     * Transitions active engagements to 'pending' status when an engagement completes for a specific conversion type.
     *
     * This listener identifies programs associated with the conversion type from the event, then updates all active engagements matching the opportunity ID and those program IDs to 'pending' status.
     *
     * @param EngagementCompleted $event The event containing the opportunity ID and conversion type.
     * @return void
     *
     * @see ProgramsFromConversionTypeService::getProgramsForConversionType()
     */
    public function handle(Event $event): void
    {
        $programs = $this->programsFromConversionTypeService->getProgramsForConversionType($event->getConversionType());

        if (empty($programs)) {
            return;
        }

        /** @var Engagement[] $engagements */
        $engagements = $this->engagements->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $event->getOpportunityId()],
            ['column' => 'status', 'operator' => '=', 'value' => 'active'],
            ['column' => 'programId', 'operator' => 'IN', 'value' => Arr::pluck($programs, 'id')]
        ]);

        foreach($engagements as $engagement){
            $this->engagements->update($engagement->getId(), [
                'status' => 'pending'
            ]);
        }
    }
}
