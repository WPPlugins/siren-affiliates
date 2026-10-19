<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * Storage for event codecs, keyed by slug.
 *
 * Holds callables that build each codec, so a codec is only made when it is
 * first used.
 *
 * @see \Siren\EventForwarding\Core\Interfaces\EventCodec
 * @see \Siren\EventForwarding\Core\Events\EventCodecRegistryInitiated
 */
class EventCodecRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithSet;
    use WithGet;
}
