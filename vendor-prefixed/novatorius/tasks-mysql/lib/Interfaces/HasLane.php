<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Interfaces;

/**
 * A task that runs in a specific worker lane (e.g. 'inference', 'transcribe').
 * Tasks without this interface run in the 'default' lane. Lanes let dedicated
 * worker processes drain expensive task types without starving cheap ones.
 */
interface HasLane
{
    public function lane(): string;
}
