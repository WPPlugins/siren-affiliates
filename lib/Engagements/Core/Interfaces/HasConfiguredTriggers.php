<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\ConfiguredTrigger;

/**
 * A trigger strategy that stands for several triggers a merchant set up,
 * such as one strategy for every event an org added for itself.
 *
 * The strategy registers once, under its own id, and listens for every one
 * of them. Programs, distributors and the Events screen see each configured
 * trigger under its own id instead, and never the strategy's.
 *
 * It is read while a request runs, when the organization is known. The
 * registry is filled before that, so the strategy can't list its triggers
 * when it registers.
 */
interface HasConfiguredTriggers
{
    /**
     * The triggers set up here.
     *
     * @param bool $includeArchived Whether to list triggers that no longer fire as well.
     * @return list<ConfiguredTrigger>
     */
    public function getConfiguredTriggers(bool $includeArchived = false): array;

    /**
     * The id of the configured trigger an event fired, or null when it fired none.
     */
    public function configuredTriggerIdFor(Event $event): ?string;
}
