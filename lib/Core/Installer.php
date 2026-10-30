<?php

namespace Siren\Core;

use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Core\Installers\VersionInstaller;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Configs\Package as Configs;
use Siren\Collaborators\Package as Collaborators;
use Siren\Conversions\Package as Conversions;
use Siren\Coupons\Package as Coupons;
use Siren\Customers\Package as Customers;
use Siren\Products\Package as Products;
use Siren\Engagements\Package as Engagements;
use Siren\Fulfillments\Package as Fulfillments;
use Siren\Notes\Package as Notes;
use Siren\Reporting\Package as Reporting;
use Siren\Core\Packages\Interfaces\Composition;
use Siren\Core\Packages\Services\PackageInitializers;
use Siren\Mappings\Package as Mappings;
use Siren\Obligations\Package as Obligations;
use Siren\Opportunities\Package as Opportunities;
use Siren\Programs\Package as Programs;
use Siren\Utilities\Service\Installer as UtilitiesInstaller;
use Siren\Jobs\Service\Installer as JobsInstaller;
use Siren\Transactions\Package as Transactions;

class Installer implements Loadable, CanSetContainer
{
    /**
     * Program groups' domain key, as {@see \Siren\ProgramGroups\Package::DOMAIN}
     * declares it. Written out because Lite ships this class without
     * program groups, so naming their package class here would fail there.
     */
    private const PROGRAM_GROUPS = 'program-groups';

    /** The Metrics domain's key, written out for the same reason. */
    private const METRICS = 'metrics';

    /** The Distributions domain's key, written out for the same reason. */
    private const DISTRIBUTIONS = 'distributions';

    /** The Credits domain's key, written out for the same reason. */
    private const CREDITS = 'credits';

    /** The Essentials domain's key, written out for the same reason. */
    private const ESSENTIALS = 'essentials';

    /**
     * Connected mode's key, as {@see \Siren\WordPress\Connect\Package::DOMAIN}
     * declares it. Only the Siren Cloud connector chooses it.
     */
    private const CONNECT = 'connect';

    /** The durable queues' key. Only the Siren Cloud connector chooses them. */
    private const QUEUES = 'queues';

    use HasSettableContainer;
    use CanLoadInitializers;

    /**
     * @param Composition $composition The build's choice of packages. A
     *     split domain's tables come from the database package the build
     *     chose, in that domain's place in the install order.
     */
    public function __construct(Composition $composition)
    {
        $packages = new PackageInitializers($composition);

        $this->initializers = [
            // Before the version is stored, so it can tell a fresh install.
            ...$packages->installersFor(self::CONNECT),
            new VersionInstaller(),
            ...$packages->installersFor(Collaborators::DOMAIN),
            ...$packages->installersFor(Configs::DOMAIN),
            ...$packages->installersFor(Conversions::DOMAIN),
            ...$packages->installersFor(Engagements::DOMAIN),
            ...$packages->installersFor(Fulfillments::DOMAIN),
            ...$packages->installersFor(Mappings::DOMAIN),
            ...$packages->installersFor(Notes::DOMAIN),
            ...$packages->installersFor(Obligations::DOMAIN),
            ...$packages->installersFor(Opportunities::DOMAIN),
            ...$packages->installersFor(Programs::DOMAIN),
            new JobsInstaller(),
            ...$packages->installersFor(Coupons::DOMAIN),
            ...$packages->installersFor(Customers::DOMAIN),
            ...$packages->installersFor(Products::DOMAIN),
            ...$packages->installersFor(self::QUEUES),
            new UtilitiesInstaller(),
            ...$packages->installersFor(Reporting::DOMAIN),
            ...$packages->installersFor(Transactions::DOMAIN),
        ];

        // The paid domains' tables, where the build chose them. Lite's
        // composition root lists none of them.
        array_push(
            $this->initializers,
            ...$packages->installersFor(self::PROGRAM_GROUPS),
            ...$packages->installersFor(self::METRICS),
            ...$packages->installersFor(self::DISTRIBUTIONS)
        );

        // Store credit's tables, where the build chose them.
        array_push($this->initializers, ...$packages->installersFor(self::CREDITS));

        // The Essentials domain's own tables, custom currencies and automatic
        // payout settings, where the build chose them, close the group.
        array_push($this->initializers, ...$packages->installersFor(self::ESSENTIALS));
    }

    /** @inheritDoc */
    public function load(): void
    {
        $this->loadInitializers();
    }
}