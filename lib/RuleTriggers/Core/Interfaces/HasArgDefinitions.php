<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\RuleTriggers\Core\Models\ArgDefinition;
use Siren\Core\Core\Interfaces\HasRequiredArgs;

/**
 * A piece that takes arguments the merchant fills in, such as a timing's
 * delay or a condition's number of days.
 *
 * It extends {@see HasRequiredArgs} so the existing registry interceptor
 * still lists the required keys. {@see getRequiredArgs()} returns the keys of
 * the definitions marked required, in their order.
 */
interface HasArgDefinitions extends HasRequiredArgs
{
    /**
     * Every argument the piece takes, in the order the editor shows them.
     *
     * @return list<ArgDefinition>
     */
    public function getArgDefinitions(): array;
}
