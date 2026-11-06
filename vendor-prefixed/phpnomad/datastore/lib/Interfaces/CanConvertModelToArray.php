<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Interfaces;

/**
 * @template TModel of DataModel
 */
interface CanConvertModelToArray
{
    /**
     * @param TModel $model
     * @return array
     */
    public function toArray(DataModel $model): array;
}