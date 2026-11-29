<?php

namespace Siren\Core;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Commerce\Service\Initializer as CommerceService;
use Siren\Configs\Package as Configs;
use Siren\Collaborators\Package as Collaborators;
use Siren\Conversions\Package as Conversions;
use Siren\Coupons\Package as Coupons;
use Siren\Customers\Package as Customers;
use Siren\Products\Package as Products;
use Siren\Engagements\Package as Engagements;
use Siren\Fulfillments\Package as Fulfillments;
use Siren\Notes\Package as Notes;
use Siren\Incentives\Package as Incentives;
use Siren\Reporting\Package as Reporting;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Composition;
use Siren\Core\Packages\Services\PackageInitializers;
use Siren\Extensions\Service\Initializer as ExtensionService;
use Siren\Mappings\Package as Mappings;
use Siren\Obligations\Package as Obligations;
use Siren\Opportunities\Package as Opportunities;
use Siren\Transactions\Package as Transactions;
use Siren\Validations\Service\Initializer as ValidationService;
use Siren\Programs\Package as Programs;
use Siren\Components\Service\Initializer as ComponentService;
use Siren\Docs\Core\Initializer as DocsCore;
use Siren\Docs\Service\Initializer as DocsService;
use Siren\Jobs\Service\Initializer as JobService;
use Siren\Recipes\Core\Initializer as RecipeCore;
use Siren\Recipes\Service\Initializer as RecipeService;
use Siren\Utilities\Service\Initializer as UtilitiesService;
use Siren\Fields\Service\Initializer as FieldsService;
use Siren\Core\Support\ShippedCode;

class Loader implements CanSetContainer, Loadable
{
    /**
     * Program groups' domain key, as {@see \Siren\ProgramGroups\Package::DOMAIN}
     * declares it. Written out because Lite ships this class without
     * program groups, so naming their package class here would fail there.
     */
    private const PROGRAM_GROUPS = 'program-groups';

    /**
     * The Essentials domain's key, as {@see \Siren\Essentials\Package::DOMAIN}
     * declares it, written out for the same reason.
     */
    private const ESSENTIALS = 'essentials';

    /** The Metrics domain's key, written out for the same reason. */
    private const METRICS = 'metrics';

    /** The Distributions domain's key, written out for the same reason. */
    private const DISTRIBUTIONS = 'distributions';

    /** The Credits domain's key, written out for the same reason. */
    private const CREDITS = 'credits';

    /**
     * The durable queues' key, as {@see \Siren\WordPress\Queues\Package::DOMAIN}
     * declares it. Only the Siren Cloud connector chooses them, so the
     * editions ship neither the package nor the queues.
     */
    private const QUEUES = 'queues';

    /**
     * Connected mode's key, as {@see \Siren\WordPress\Connect\Package::DOMAIN}
     * declares it, written out for the same reason.
     */
    private const CONNECT = 'connect';

    use CanLoadInitializers;
    use HasSettableContainer;

    /**
     * @param Composition $composition The build's choice of packages. The
     *     loader keeps each split domain's slot in the load order and loads
     *     there whatever packages of that domain the build chose.
     */
    public function __construct(Composition $composition)
    {
        $packages = new PackageInitializers($composition);

        $this->initializers = [
            new FieldsService(),
            ...$packages->forDomain(Collaborators::DOMAIN, PackageSlot::Core),
            // The lock datastore, before Collaborators: the code datastore
            // takes a lock on every write, on every tier. The loader composes
            // every layer, as the baseline records for its other initializers.
            // @phpstan-ignore phpnomad.stackElevator.coreDependsOnService
            new \Siren\Utilities\Service\LockInitializer(),
            ...$packages->forDomain(Collaborators::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Programs::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Programs::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Obligations::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Opportunities::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Conversions::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Engagements::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Fulfillments::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Transactions::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Mappings::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Configs::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Reporting::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Obligations::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Opportunities::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Conversions::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Engagements::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Fulfillments::DOMAIN, PackageSlot::Service),
            new ExtensionService(),
            ...$packages->forDomain(Transactions::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Mappings::DOMAIN, PackageSlot::Service),
            ...$packages->forDomain(Configs::DOMAIN, PackageSlot::Service),
            new CommerceService(),
            ...$packages->forDomain(Incentives::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Incentives::DOMAIN, PackageSlot::Service),
            new ValidationService(),
            // The parts every kind of store record shares, then Siren's own
            // coupon records, the first kind.
            // @phpstan-ignore phpnomad.stackElevator.coreDependsOnService
            new \Siren\StoreRecords\Service\Initializer(),
            // Rule triggers, which notifications and portal notices use.
            // @phpstan-ignore phpnomad.stackElevator.coreDependsOnService
            new \Siren\RuleTriggers\Service\Initializer(),
            ...$packages->forDomain(Coupons::DOMAIN, PackageSlot::Service),
            // A shopper's export and erasure, over every place Siren keeps
            // something about them.
            ...$packages->forDomain(Customers::DOMAIN, PackageSlot::Service),
            // Siren's own product records. Nothing reads or writes them yet.
            ...$packages->forDomain(Products::DOMAIN, PackageSlot::Service),
            new ComponentService(),
            new DocsCore(),
            new DocsService(),
            ...$packages->forDomain(Notes::DOMAIN, PackageSlot::Core),
            ...$packages->forDomain(Notes::DOMAIN, PackageSlot::Service),
            new JobService(),
            // Durable queues, where the build chose them. The connector's
            // outbox to Siren Cloud runs on them.
            ...$packages->forDomain(self::QUEUES, PackageSlot::Service),
            new RecipeCore(),
            new RecipeService(),
            // The moments announced once, such as a payout sent.
            // @phpstan-ignore phpnomad.stackElevator.coreDependsOnService
            new \Siren\Utilities\Service\MomentInitializer(),
            new UtilitiesService(),
            // The connection to Siren Cloud, where the build chose it. The
            // platform layer binds its storage and transport seams.
            ...$packages->forDomain(self::CONNECT, PackageSlot::Service),
        ];

        // Program groups, where the build chose them, open the Essentials
        // group below. Their engine loads after the Conversions engine,
        // whose stacking award strategy it replaces with the group-based one.
        array_push(
            $this->initializers,
            ...$packages->forDomain(self::PROGRAM_GROUPS, PackageSlot::Core),
            ...$packages->forDomain(self::PROGRAM_GROUPS, PackageSlot::Service),
            // Then the metrics that feed distributors, and distributors.
            ...$packages->forDomain(self::METRICS, PackageSlot::Core),
            ...$packages->forDomain(self::METRICS, PackageSlot::Service),
            ...$packages->forDomain(self::DISTRIBUTIONS, PackageSlot::Core),
            ...$packages->forDomain(self::DISTRIBUTIONS, PackageSlot::Service),
            // Then store credit.
            ...$packages->forDomain(self::CREDITS, PackageSlot::Core),
            ...$packages->forDomain(self::CREDITS, PackageSlot::Service),
            // The Essentials domain's own packages close the Essentials
            // group: its routes, then its contracts and engine.
            ...$packages->forDomain(self::ESSENTIALS, PackageSlot::Service),
            ...$packages->forDomain(self::ESSENTIALS, PackageSlot::Core)
        );

        foreach (static::getTierGatedInitializers() as $gate => $initializerClasses) {
            if (ShippedCode::has($gate)) {
                foreach ($initializerClasses as $initializerClass) {
                    $this->initializers[] = new $initializerClass();
                }
            }
        }

        array_push($this->initializers, ...$packages->forDomain(Reporting::DOMAIN, PackageSlot::Service));
    }

    /**
     * Initializers that load only when a tier's code ships in the build,
     * keyed by the class whose presence proves it. Class names rather than
     * instances, because a gated initializer may not exist in a build that
     * strips its tier.
     *
     * Program groups, metrics, distributions, store credit and the
     * Essentials domain itself are split into packages, so the build's
     * composition chooses them, and no Essentials gate is left here. Plus's own Core and Service initializers are
     * loaded by the generated plugin entry point. The Stripe Connect and
     * PayPal Payouts services ship in every build but only boot when the
     * Plus domain code is present. The legacy /stripe/webhook receiver is
     * WordPress-only: it has no org token, so it only works single-tenant,
     * and SaaS takes Stripe webhooks through the tokenized inbound endpoint.
     *
     * @return array<class-string, array<int, class-string>>
     */
    public static function getTierGatedInitializers(): array
    {
        return [
            \Siren\Plus\Core\Initializer::class => [
                \Siren\Extensions\Stripe\Service\Initializer::class,
                \Siren\Extensions\Stripe\WordPress\Initializer::class,
                \Siren\Extensions\PayPal\Service\Initializer::class,
            ],
        ];
    }

    /** @inheritDoc */
    public function load(): void
    {
        $this->loadInitializers();
    }
}
