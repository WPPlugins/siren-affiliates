<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Interfaces;

interface HasJunctionContextProvider
{
    public function getJunctionContextProvider(): JunctionContextProvider;
}