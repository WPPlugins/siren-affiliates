<?php

namespace Siren\Core\Packages\Services;

use LogicException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Composition;

/**
 * Reads a build's composition for the loaders: the initializers its
 * packages load at one slot, for one domain or for every domain.
 */
final class PackageInitializers
{
    public function __construct(private readonly Composition $composition)
    {
    }

    /**
     * The initializers one domain's packages load at a slot, in the order
     * the composition lists the packages.
     *
     * @return list<object>
     */
    public function forDomain(string $domain, PackageSlot $slot): array
    {
        $initializers = [];

        foreach ($this->composition->getPackages() as $package) {
            if ($package->getDomain() === $domain) {
                array_push($initializers, ...$package->getInitializers($slot));
            }
        }

        return $initializers;
    }

    /**
     * The installers one domain's packages run when the plugin activates or
     * Cloud installs its schema.
     *
     * @return list<CanSetContainer&Loadable>
     * @throws LogicException When a package hands over something an
     *     installer list cannot load.
     */
    public function installersFor(string $domain): array
    {
        $installers = [];

        foreach ($this->forDomain($domain, PackageSlot::Install) as $installer) {
            if (!$installer instanceof Loadable || !$installer instanceof CanSetContainer) {
                throw new LogicException(\esc_html(get_class($installer) . ' runs at install time, so it must be loadable with a container.'));
            }

            $installers[] = $installer;
        }

        return $installers;
    }

    /**
     * A list of initializers with each split domain's own initializer
     * replaced by the initializers all of that domain's chosen packages load
     * at the same slot.
     *
     * An edition's own initializers, such as the Plus ones the generated
     * plugin entry passes to the application, name a split domain by its
     * contracts package's initializer for a slot, or by its database
     * package's installer. Each of those stands for the whole slot, so the
     * other packages of the domain load there too, in composition order. A
     * slot expands once, where it first appears.
     *
     * @param array<array-key, object> $initializers
     * @return list<object>
     */
    public function expand(array $initializers): array
    {
        $slotOf = [];

        foreach ($this->composition->getPackages() as $package) {
            foreach (PackageSlot::cases() as $slot) {
                foreach ($package->getInitializers($slot) as $initializer) {
                    $slotOf[get_class($initializer)] ??= [$package->getDomain(), $slot];
                }
            }
        }

        $expanded = [];
        $done = [];

        foreach ($initializers as $initializer) {
            $found = $slotOf[get_class($initializer)] ?? null;

            if ($found === null) {
                $expanded[] = $initializer;
                continue;
            }

            [$domain, $slot] = $found;
            $key = $domain . '/' . $slot->value;

            if (isset($done[$key])) {
                continue;
            }

            $done[$key] = true;
            array_push($expanded, ...$this->forDomain($domain, $slot));
        }

        return $expanded;
    }

    /**
     * The initializers every package loads at a slot, in the order the
     * composition lists the packages.
     *
     * @return list<object>
     */
    public function forSlot(PackageSlot $slot): array
    {
        $initializers = [];

        foreach ($this->composition->getPackages() as $package) {
            array_push($initializers, ...$package->getInitializers($slot));
        }

        return $initializers;
    }
}
