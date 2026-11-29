<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Interfaces;

/**
 * A task that can predict its own wall-cost. The strategy stamps the value on
 * the queue row at dispatch (the `estimatedSeconds` column), so a scheduler can
 * sort, filter, pack, and finish-align pending work without re-deriving cost.
 * Tasks without this interface — or that return null — leave the column NULL.
 */
interface HasEstimatedSeconds
{
    /**
     * @return float|null Predicted wall-seconds, or null when unknown (e.g. the
     *         cost model had no data for this task's stage/model at dispatch).
     */
    public function estimatedSeconds(): ?float;
}
