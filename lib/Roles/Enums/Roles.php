<?php

namespace Siren\Roles\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class Roles
{
    use Enum;

    public const Collaborator = 'collaborator';
    public const PlatformManager = 'platform_manager';
    public const FulfillmentManager = 'fulfillment_manager';
    public const ProgramManager = 'program_manager';
    public const CreativeManager = 'creative_manager';
    public const GoalManager = 'goal_manager';
}