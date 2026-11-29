<?php

namespace Siren\RuleTriggers\Core\Interfaces\Provides;

/**
 * A marker a {@see \Siren\RuleTriggers\Core\Interfaces\RuleTrigger} implements when
 * every subject it gives carries this. An org-level happening with no person, such as a broken store connection. Only rules for the team fit it.
 *
 * Consumers read the markers to decide which triggers they offer, so no list
 * of triggers per consumer is kept.
 */
interface ProvidesTeamOnly
{
}
