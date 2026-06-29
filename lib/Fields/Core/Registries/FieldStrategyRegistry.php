<?php

namespace Siren\Fields\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * Protected storage for field-output strategy declarations, keyed by response
 * field name. Values resolve to `FieldStrategy` instances — the registry
 * stores factories lazily and materialises the instance on first lookup.
 *
 * External consumers go through the `FieldStrategyResolver` interface rather
 * than touching this directly.
 */
class FieldStrategyRegistry implements CanSet, CanGet, CanDelete
{
    use WithSet;
    use WithGet;
    use WithDelete;
}
