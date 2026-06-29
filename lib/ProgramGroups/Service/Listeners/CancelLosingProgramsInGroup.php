<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Events\ProgramGroupConversionTriggered;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;

/**
 * @extends CanHandle<ProgramGroupConversionTriggered>
 */
class CancelLosingProgramsInGroup implements CanHandle
{
    protected EngagementDatastore $engagements;

    public function __construct(EngagementDatastore $engagements)
    {
        $this->engagements = $engagements;
    }

    public function handle(Event $event): void
    {
        if(!$event instanceof ProgramGroupConversionTriggered){
            return;
        }

        if(empty($event->getLosingPrograms())){
            return;
        }

        $losingEngagements = $this->engagements->andWhere([
            ['column' => 'programId', 'operator' => 'IN', 'value' => Arr::pluck($event->getLosingPrograms(), 'id')],
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $event->getOpportunityId()]
        ]);

        /** @var Engagement $losingEngagement */
        foreach($losingEngagements as $losingEngagement){
            $this->engagements->update($losingEngagement->getId(), [
                'status' => 'cancelled'
            ]);
        }
    }
}
