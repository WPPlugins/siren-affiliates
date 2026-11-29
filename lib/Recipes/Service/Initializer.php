<?php

namespace Siren\Recipes\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\JsonSchema\Interfaces\JsonSchemaValidatorStrategy;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\OpisJsonSchema\Integration\Strategies\OpisJsonSchemaValidator;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Interfaces\RecipeImportBatchLimitProvider;
use Siren\Recipes\Core\Interfaces\RecipeSecretProvider;
use Siren\Recipes\Core\Interfaces\RecipeSourceStrategy;
use Siren\Recipes\Service\Listeners\AddCommerceToRecipeExport;
use Siren\Recipes\Service\Listeners\AddCommerceToRecipePreview;
use Siren\Recipes\Service\Listeners\AddMappingsToRecipePreview;
use Siren\Recipes\Service\Listeners\AddTrackingToRecipeExport;
use Siren\Recipes\Service\Listeners\AddTrackingToRecipePreview;
use Siren\Recipes\Service\Listeners\ApplyRecipeCommerceSettings;
use Siren\Recipes\Service\Listeners\ApplyRecipeTrackingSettings;
use Siren\Recipes\Service\Listeners\CreateRecipeAutofulfillers;
use Siren\Recipes\Service\Listeners\CreateRecipeCollaborators;
use Siren\Recipes\Service\Listeners\CreateRecipeCurrencies;
use Siren\Recipes\Service\Listeners\TakeRecipeDraftsLive;
use Siren\Distributions\Service\Listeners\CreateRecipeDistributors;
use Siren\Core\Support\ShippedCode;
use Siren\Recipes\Service\Listeners\CreateRecipeMappings;
use Siren\ProgramGroups\Service\Listeners\CreateRecipeProgramGroups;
use Siren\Recipes\Service\Listeners\ApplyRecipeOwnTriggers;
use Siren\Recipes\Service\Listeners\CreateRecipePrograms;
use Siren\Recipes\Service\Listeners\NotifyBeaconOfAppliedRecipe;
use Siren\Recipes\Service\Listeners\SkipRecipeEnrollers;
use Siren\Plus\Service\Enrollers\Listeners\CreateRecipeEnrollers;
use Siren\Recipes\Service\Listeners\RegisterRecipeImportJobExecutor;
use Siren\Recipes\Service\Providers\BeaconRecipeSourceStrategy;
use Siren\Recipes\Service\Providers\DefaultRecipeImportBatchLimitProvider;
use Siren\Recipes\Service\Providers\EnvironmentRecipeSecretProvider;
use Siren\Recipes\Service\Rest\ApplyRecipe;
use Siren\Recipes\Service\Rest\ExportRecipe;
use Siren\Recipes\Service\Rest\FetchRecipe;
use Siren\Recipes\Service\Rest\GetRecipeImport;
use Siren\Recipes\Service\Rest\ListRecipeCatalog;
use Siren\Recipes\Service\Rest\ListRecipeImports;
use Siren\Recipes\Service\Rest\PreviewRecipe;

/**
 * Service layer initializer for the Recipes domain.
 *
 * Registers REST controllers and event listeners for recipe application,
 * fetching, preview, and export.
 *
 * Import execution is driven by the Jobs framework: the
 * {@see \Siren\Recipes\Service\Executors\RecipeImportJobExecutor} is
 * registered with the job registry via
 * {@see RegisterRecipeImportJobExecutor} and runs under the shared
 * {@see \Siren\Jobs\Core\Tasks\JobTask} handler. The Recipes domain
 * no longer owns a task class or task handler of its own.
 *
 * RecipeApplyRequested listeners are ordered so that programs are
 * created first, then program groups (which reference created programs),
 * then distributors.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners
{
    use HasSettableContainer;

    /** @return array<class-string, class-string> */
    public function getClassDefinitions(): array
    {
        return [
            \Siren\Recipes\Service\Providers\UnavailableRecipeSignupHandoff::class => \Siren\Recipes\Core\Interfaces\RecipeSignupHandoff::class,
            \Siren\Recipes\Service\Providers\NoRecipeOwnTriggers::class => \Siren\Recipes\Core\Interfaces\RecipeOwnTriggers::class,
            BeaconRecipeSourceStrategy::class => RecipeSourceStrategy::class,
            DefaultRecipeImportBatchLimitProvider::class => RecipeImportBatchLimitProvider::class,
            EnvironmentRecipeSecretProvider::class => RecipeSecretProvider::class,
            OpisJsonSchemaValidator::class => JsonSchemaValidatorStrategy::class,
            \Siren\Recipes\Service\Services\RecipeVariableTypeProviderService::class => \Siren\Recipes\Core\Interfaces\RecipeVariableTypeProvider::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            ApplyRecipe::class,
            FetchRecipe::class,
            PreviewRecipe::class,
            ExportRecipe::class,
            ListRecipeCatalog::class,
            // Literal route first so /imports doesn't greedy-match /imports/{jobId}.
            ListRecipeImports::class,
            GetRecipeImport::class,
        ];
    }

    /**
     * Returns event listeners for the Recipes domain.
     *
     * RecipeApplyRequested handlers are registered in dependency order:
     * 1. ApplyRecipeCommerceSettings / ApplyRecipeTrackingSettings - site-wide singletons
     * 2. CreateRecipeCurrencies - creates currencies first (programs reference currency codes)
     * 3. CreateRecipeAutofulfillers - creates autofulfiller mappings (needs currencies to exist)
     *    ApplyRecipeOwnTriggers - makes or finds the org's own events, so programs and distributors can name them (Siren Cloud only, a stand-in elsewhere)
     * 4. CreateRecipePrograms - creates programs (references currency codes)
     * 5. CreateRecipeProgramGroups - creates groups and binds programs (needs program IDs)
     * 6. CreateRecipeDistributors - creates distributors
     * 7. CreateRecipeCollaborators - creates collaborators (reference programs/distributors)
     *
     * Steps 2, 3, 5 and 6 create custom currencies, automatic payouts,
     * program groups and distributors, which are Essentials features that
     * Lite does not ship. They register here, only where they ship, because
     * their place in this order matters when one broadcast runs every
     * stanza.
     * 8. CreateRecipeMappings - creates cross-system mappings (reference all prior)
     * 9. TakeRecipeDraftsLive - takes each program the import drafted live once it is ready
     * 10. NotifyBeaconOfAppliedRecipe - tells Beacon the recipe was consumed
     * 11. CreateNotesForAppliedRecipe - notes the recipe and what it created (after every record exists)
     * 12. SkipRecipeEnrollers - reports the recipe's enrollers skipped, only on a build without
     *     enrollers. Where they ship, the enrollers initializer registers CreateRecipeEnrollers
     *     instead, after Plus makes collaborator groups. The import job gives enrollers a batch
     *     of their own, last, so this place in the list matters only to one broadcast.
     *
     * @return array<class-string, class-string[]>
     */
    public function getListeners(): array
    {
        return [
            RecipeApplyRequested::class => [
                ApplyRecipeCommerceSettings::class,
                ApplyRecipeTrackingSettings::class,
                ...ShippedCode::only([
                    CreateRecipeCurrencies::class,
                    CreateRecipeAutofulfillers::class,
                ]),
                // The org's own events, before the programs and distributors
                // that name them. Only Siren Cloud makes any.
                ApplyRecipeOwnTriggers::class,
                CreateRecipePrograms::class,
                ...ShippedCode::only([
                    CreateRecipeProgramGroups::class,
                    CreateRecipeDistributors::class,
                ]),
                CreateRecipeCollaborators::class,
                CreateRecipeMappings::class,
                TakeRecipeDraftsLive::class,
                NotifyBeaconOfAppliedRecipe::class,
                // Notes what the import created once every record is in place.
                \Siren\Recipes\Service\Listeners\CreateNotesForAppliedRecipe::class,
                // A build without enrollers still applies a recipe that
                // carries them, and says it skipped each one.
                ...(ShippedCode::has(CreateRecipeEnrollers::class) ? [] : [SkipRecipeEnrollers::class]),
            ],
            JobExecutorRegistryInitiated::class => [
                RegisterRecipeImportJobExecutor::class,
            ],
            RecipeExportRequested::class => [
                AddTrackingToRecipeExport::class,
                AddCommerceToRecipeExport::class,
            ],
            // The variables stanza, on every edition.
            \Siren\Recipes\Service\Events\RecipeValidationRequested::class => [
                \Siren\Recipes\Service\Listeners\ValidateRecipeVariables::class,
            ],
            RecipePreviewRequested::class => [
                AddTrackingToRecipePreview::class,
                AddCommerceToRecipePreview::class,
                AddMappingsToRecipePreview::class,
                // A build without enrollers says in the preview that it will skip them.
                ...(ShippedCode::has(CreateRecipeEnrollers::class) ? [] : [SkipRecipeEnrollers::class]),
            ],
        ];
    }
}
