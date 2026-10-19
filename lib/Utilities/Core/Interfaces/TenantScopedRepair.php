<?php

namespace Siren\Utilities\Core\Interfaces;

/**
 * A repair that only reads and writes the calling org's own records.
 *
 * Every datastore it touches is tenant scoped, and it does no schema work.
 * Siren Cloud lets an org admin run only repairs that carry this marker. A
 * repair that acts on the shared database, such as installing tables, must
 * not implement it.
 *
 * @see \Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy
 */
interface TenantScopedRepair extends RepairAction
{
}
