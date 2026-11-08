<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Traits;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Framework\Interfaces\CanResolveFields;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;

trait WithFieldResolver
{
    use WithGet;

    /**
     * @see CanResolveFields::resolve()
     */
    public function resolve(string $field, DataModel $model)
    {
        $item = $this->get($field);

        return $item($model);
    }
}