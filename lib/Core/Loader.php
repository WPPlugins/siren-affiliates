<?php

namespace Siren\Core;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Collaborators\Core\Initializer as CollaboratorCore;
use Siren\Collaborators\Service\Initializer as CollaboratorService;
use Siren\Commerce\Service\Initializer as CommerceService;
use Siren\Configs\Core\Initializer as ConfigCore;
use Siren\Configs\Service\Initializer as ConfigService;
use Siren\Conversions\Core\Initializer as ConversionCore;
use Siren\Conversions\Service\Initializer as ConversionService;
use Siren\Distributions\Core\Initializer as DistributionCore;
use Siren\Distributions\Service\Initializer as DistributionService;
use Siren\Engagements\Core\Initializer as EngagementCore;
use Siren\Engagements\Service\Initializer as EngagementService;
use Siren\Extensions\Service\Initializer as ExtensionService;
use Siren\Fulfillments\Core\Initializer as FulfillmentCore;
use Siren\Fulfillments\Service\Initializer as FulfillmentService;
use Siren\Mappings\Core\Initializer as MappingCore;
use Siren\Mappings\Service\Initializer as MappingService;
use Siren\Metrics\Core\Initializer as MetricCore;
use Siren\Metrics\Service\Initializer as MetricService;
use Siren\Obligations\Core\Initializer as ObligationCore;
use Siren\Obligations\Service\Initializer as ObligationService;
use Siren\Opportunities\Core\Initializer as OpportunityCore;
use Siren\Opportunities\Service\Initializer as OpportunityService;
use Siren\Reporting\Core\Initializer as ReportingCore;
use Siren\Reporting\Service\Initializer as ReportingService;
use Siren\Transactions\Core\Initializer as TransactionCore;
use Siren\Transactions\Service\Initializer as TransactionService;
use Siren\Incentives\Service\Initializer as IncentiveService;
use Siren\Incentives\Core\Initializer as IncentiveCore;
use Siren\Validations\Service\Initializer as ValidationService;
use Siren\ProgramGroups\Core\Initializer as ProgramGroupCore;
use Siren\ProgramGroups\Service\Initializer as ProgramGroupService;
use Siren\Programs\Core\Initializer as ProgramCore;
use Siren\Programs\Service\Initializer as ProgramService;
use Siren\Components\Service\Initializer as ComponentService;
use Siren\Docs\Core\Initializer as DocsCore;
use Siren\Docs\Service\Initializer as DocsService;
use Siren\Notes\Core\Initializer as NotesCore;
use Siren\Notes\Service\Initializer as NotesService;
use Siren\Jobs\Service\Initializer as JobService;
use Siren\Recipes\Core\Initializer as RecipeCore;
use Siren\Recipes\Service\Initializer as RecipeService;
use Siren\Utilities\Service\Initializer as UtilitiesService;
use Siren\Essentials\Core\Initializer as EssentialsInitializer;
use Siren\Fields\Service\Initializer as FieldsService;

class Loader implements CanSetContainer, Loadable
{
    use CanLoadInitializers;
    use HasSettableContainer;

    public function __construct()
    {
        $this->initializers = [
            new FieldsService(),
            new CollaboratorCore(),
            new CollaboratorService(),
            new ProgramCore(),
            new ProgramService(),
            new ProgramGroupCore(),
            new ObligationCore(),
            new OpportunityCore(),
            new ConversionCore(),
            new EngagementCore(),
            new FulfillmentCore(),
            new TransactionCore(),
            new MappingCore(),
            new ConfigCore(),
            new ReportingCore(),
            new ObligationService(),
            new OpportunityService(),
            new ConversionService(),
            // ProgramGroupService must come AFTER ConversionService to override the
            // StackingConversionAwardStrategy with GroupBasedConversionAwardStrategy
            new ProgramGroupService(),
            new MetricCore(),
            new MetricService(),
            new DistributionCore(),
            new DistributionService(),
            new EngagementService(),
            new FulfillmentService(),
            new ExtensionService(),
            new TransactionService(),
            new MappingService(),
            new ConfigService(),
            new CommerceService(),
            new IncentiveCore(),
            new IncentiveService(),
            new ValidationService(),
            new ComponentService(),
            new DocsCore(),
            new DocsService(),
            new NotesCore(),
            new NotesService(),
            new JobService(),
            new RecipeCore(),
            new RecipeService(),
            new UtilitiesService(),
        ];

        // Essentials tier business logic (premium incentive types, engagement triggers)
        if (class_exists(EssentialsInitializer::class)) {
            $this->initializers[] = new EssentialsInitializer();
        }

        $this->initializers[] = new ReportingService();
    }

    /** @inheritDoc */
    public function load(): void
    {
        $this->loadInitializers();
    }
}