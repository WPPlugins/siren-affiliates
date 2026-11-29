<?php

namespace Siren\RuleTriggers\Core\Interfaces\Provides;

/**
 * A marker a {@see \Siren\RuleTriggers\Core\Interfaces\RuleTrigger} implements when
 * every subject it gives carries this. Its subjects name Siren's customer record (`customerId`), for a buyer who may not be a collaborator yet.
 *
 * Consumers read the markers to decide which triggers they offer, so no list
 * of triggers per consumer is kept.
 */
interface ProvidesCustomer
{
}
