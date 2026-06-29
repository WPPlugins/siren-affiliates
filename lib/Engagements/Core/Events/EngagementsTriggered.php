<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Models\Engagement;

class EngagementsTriggered implements Event
{
    /**
     * @var Engagement[]
     */
    protected array $engagements;
    protected string $strategyId;

    /**
     * @param array $engagements The engagements
     * @param string $strategyId The strategy used to trigger these events
     */
    public function __construct(array $engagements, string $strategyId)
    {
        $this->engagements = $engagements;
        $this->strategyId = $strategyId;
    }

    /**
     * @return Engagement[]
     */
    public function getEngagements(): array
    {
        return $this->engagements;
    }

    public function getTriggerStrategyId(): string
    {
        return $this->strategyId;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'engagements_triggered';
    }
}