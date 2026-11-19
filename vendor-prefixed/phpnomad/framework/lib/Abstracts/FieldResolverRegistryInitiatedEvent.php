<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Abstracts;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;

abstract class FieldResolverRegistryInitiatedEvent implements Event
{
    /**
     * @var object&CanDelete&CanSet&CanGet
     */
    protected object $registry;

    public function __construct($registry)
    {
        $this->registry = $registry;
    }

    public function deleteResolver(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * @param string $field The field to listen for
     * @param callable $resolver The function used to resolve this field.
     * @return void
     */
    public function addResolver(string $field, callable $resolver): void
    {
        $this->registry->set($field, fn() => $resolver);
    }
}