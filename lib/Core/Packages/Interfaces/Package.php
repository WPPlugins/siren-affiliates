<?php

namespace Siren\Core\Packages\Interfaces;

use Siren\Core\Packages\Enums\PackageRole;
use Siren\Core\Packages\Enums\PackageSlot;

/**
 * One role of one domain, which a build includes or leaves out as a whole.
 *
 * A domain splits into packages by role: its models and contracts, database
 * storage, remote storage on Siren Cloud, engine, REST routes and screens.
 * Each package lives in its own folder inside the domain and declares
 * itself with one class that implements this interface. A build chooses its
 * packages in its composition root ({@see Composition}), and the loaders ask
 * the chosen packages for their initializers slot by slot.
 *
 * A package depends only on its own domain's contracts package and on other
 * domains' contracts. Nothing outside the engine depends on an engine
 * package. See docs/architecture/package-split.md.
 */
interface Package
{
    /**
     * The domain the package belongs to, such as `conversions`.
     */
    public function getDomain(): string;

    public function getRole(): PackageRole;

    /**
     * The initializers the package loads at a slot, in load order. Empty
     * when the package loads nothing there.
     *
     * @return list<object>
     */
    public function getInitializers(PackageSlot $slot): array;
}
