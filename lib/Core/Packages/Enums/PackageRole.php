<?php

namespace Siren\Core\Packages\Enums;

/**
 * The job a package does for its domain.
 *
 * A role is not a layer. A package keeps the Core, Service and platform
 * layers inside it, the way a whole domain folder does.
 *
 * @see \Siren\Core\Packages\Interfaces\Package
 */
enum PackageRole: string
{
    /**
     * The domain's records, events and the contracts its storage and
     * services meet. Every other package of the domain depends on it, and
     * it depends on none of them.
     */
    case Contracts = 'contracts';

    /** The domain's tables and the storage that reads and writes them. */
    case Database = 'database';

    /** Storage that reads and writes the domain's records on Siren Cloud. */
    case Remote = 'remote';

    /**
     * The listeners and strategies that do the domain's commission and
     * payout work. Nothing outside the engine depends on it.
     */
    case Engine = 'engine';

    /** The domain's REST routes. */
    case Rest = 'rest';

    /** The domain's screens. */
    case Ui = 'ui';
}
