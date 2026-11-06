<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;

interface CanResolveFields extends CanGet
{
    /**
     * @param string $field The field to resolve
     * @param DataModel $model The collaborator to resolve against
     * @return mixed
     */
    public function resolve(string $field, DataModel $model);
}