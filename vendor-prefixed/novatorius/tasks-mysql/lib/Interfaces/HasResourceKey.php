<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Interfaces;

/**
 * A task that names the resource it will contend for — for inference work, the
 * model. The strategy stamps it on the queue row (the `resourceKey` column) so
 * a scheduler can build a per-resource work histogram over the pending window
 * (Σ estimatedSeconds grouped by resourceKey) and batch/route accordingly.
 * Tasks without this interface — or returning null — leave the column NULL and
 * are simply absent from the histogram.
 */
interface HasResourceKey
{
    public function resourceKey(): ?string;
}
