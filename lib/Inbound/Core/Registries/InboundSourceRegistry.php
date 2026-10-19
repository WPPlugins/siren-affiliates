<?php

namespace Siren\Inbound\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * Registry for inbound webhook source strategies.
 *
 * Stores callables that return InboundSourceStrategy instances, keyed by
 * their slug (e.g., 'stripe'). Callables allow lazy instantiation so a
 * source's dependencies are only resolved when a request targets it.
 *
 * @see \Siren\Inbound\Core\Interfaces\InboundSourceStrategy
 * @see \Siren\Inbound\Core\Events\InboundSourceRegistryInitiated
 * @see \Siren\Inbound\Service\Services\InboundSourceProviderService
 */
class InboundSourceRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithSet;
    use WithGet;
}
