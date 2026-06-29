<?php

namespace Siren\Core;

use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Core\Installers\VersionInstaller;
use Siren\Collaborators\Service\Installer as CollaboratorInstaller;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Configs\Service\Installer as ConfigInstaller;
use Siren\Conversions\Service\Installer as ConversionInstaller;
use Siren\Distributions\Service\Installer as DistributionInstaller;
use Siren\Engagements\Service\Installer as EngagementInstaller;
use Siren\Fulfillments\Service\Installer as FulfillmentInstaller;
use Siren\Mappings\Service\Installer as MappingInstaller;
use Siren\Metrics\Service\Installer as MetricInstaller;
use Siren\Notes\Service\Installer as NoteInstaller;
use Siren\Obligations\Service\Installer as ObligationInstaller;
use Siren\Opportunities\Service\Installer as OpportunityInstaller;
use Siren\ProgramGroups\Service\Installer as ProgramGroupInstaller;
use Siren\Programs\Service\Installer as ProgramInstaller;
use Siren\Utilities\Service\Installer as UtilitiesInstaller;
use Siren\Jobs\Service\Installer as JobsInstaller;
use Siren\Reporting\Service\Installer as ReportingInstaller;
use Siren\Transactions\Service\Installer as TransactionInstaller;

class Installer implements Loadable, CanSetContainer
{
    use HasSettableContainer;
    use CanLoadInitializers;

    public function __construct()
    {
        $this->initializers = [
            new VersionInstaller(),
            new CollaboratorInstaller(),
            new ConfigInstaller(),
            new ConversionInstaller(),
            new DistributionInstaller(),
            new EngagementInstaller(),
            new FulfillmentInstaller(),
            new MappingInstaller(),
            new MetricInstaller(),
            new NoteInstaller(),
            new ObligationInstaller(),
            new OpportunityInstaller(),
            new ProgramGroupInstaller(),
            new ProgramInstaller(),
            new JobsInstaller(),
            new UtilitiesInstaller(),
            new ReportingInstaller(),
            new TransactionInstaller(),
        ];
    }

    /** @inheritDoc */
    public function load(): void
    {
        $this->loadInitializers();
    }
}