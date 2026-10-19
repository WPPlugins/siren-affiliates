<?php

namespace Siren\Users\Core\Interfaces;

/**
 * A registry choice that only some plans may pick.
 *
 * Implemented by strategies a merchant chooses by id, such as a collaborator
 * group structure or a calculation, when that strategy belongs to a paid tier.
 * The code ships everywhere, so the choice itself is what gets gated: a route
 * or a recipe check asks the chosen strategy for its capability and refuses
 * the choice when the session's plan does not grant it.
 *
 * @see \Siren\Users\Core\Enums\Capabilities
 * @see \Siren\Users\Service\Middleware\RequiresChosenCapabilitiesMiddleware
 */
interface RequiresCapability
{
    /**
     * The granular capability slug a session needs to choose this strategy.
     */
    public function getRequiredCapability(): string;
}
