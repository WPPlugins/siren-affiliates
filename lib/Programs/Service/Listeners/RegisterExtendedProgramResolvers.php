<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Models\Program;

class RegisterExtendedProgramResolvers implements CanHandle
{
    protected IncentiveResolverStorageService $incentiveResolverStorageService;
    protected IncentiveStorageService $incentiveStorageService;
    protected ProgramEngagementTypeDatastore $engagementTypeDatastore;
    protected ProgramTransactionCompilerDatastore $transactionCompilerDatastore;
    protected IncentiveConfigDatastore $incentiveConfigDatastore;
    protected TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore;
    protected TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore;
    protected ProgramTransactionDetailProductSkuDatastore $skuDatastore;
    protected TransactionDetailProductCategoryDatastore $categoryDatastore;
    protected ConfigDatastore $configs;
    protected EngagementExpiryService $engagementExpiry;

    public function __construct(
        IncentiveResolverStorageService $incentiveResolverStorageService,
        IncentiveStorageService $incentiveStorageService,
        ProgramEngagementTypeDatastore $engagementTypeDatastore,
        ProgramTransactionCompilerDatastore $transactionCompilerDatastore,
        IncentiveConfigDatastore $incentiveConfigDatastore,
        TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore,
        TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore,
        ProgramTransactionDetailProductSkuDatastore $skuDatastore,
        TransactionDetailProductCategoryDatastore $categoryDatastore,
        ConfigDatastore $configs,
        EngagementExpiryService $engagementExpiry
    ) {
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->engagementTypeDatastore = $engagementTypeDatastore;
        $this->transactionCompilerDatastore = $transactionCompilerDatastore;
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
        $this->lineItemTypesDatastore = $lineItemTypesDatastore;
        $this->ownershipDatastore = $ownershipDatastore;
        $this->skuDatastore = $skuDatastore;
        $this->categoryDatastore = $categoryDatastore;
        $this->configs = $configs;
        $this->engagementExpiry = $engagementExpiry;
    }

    /**
     * Registers extended program field resolvers for incentive configuration and related data.
     *
     * Adds resolvers for:
     * - incentiveResolverType: Enriched with human-readable name
     * - incentiveType: Enriched with human-readable name
     * - incentiveConfig: Combined incentive type and resolver configuration
     * - engagementTypes: Program's engagement type configurations
     * - transactionCompilers: Program's active transaction compilers
     *
     * @param ProgramResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addResolver('incentiveResolverType', function (Program $program) {
            $resolver = $this->incentiveResolverStorageService->get($program->getIncentiveResolverType());

            return [
                'id' => $program->getIncentiveResolverType(),
                'name' => $resolver ? $resolver::getName() : null
            ];
        });

        $event->addResolver('incentiveType', function (Program $program) {
            $incentive = $this->incentiveStorageService->get($program->getIncentiveType());

            return [
                'id' => $program->getIncentiveType(),
                'name' => $incentive ? $incentive::getName() : null
            ];
        });

        $event->addResolver('incentiveConfig', function (Program $program) {
            $incentiveType = $this->incentiveStorageService->get($program->getIncentiveType());
            $incentiveResolverType = $this->incentiveResolverStorageService->get($program->getIncentiveResolverType());

            return [
                'incentiveType' => $incentiveType ? [
                    'id' => $incentiveType::getId(),
                    'name' => $incentiveType::getName(),
                ] : null,
                'incentiveResolverType' => $incentiveResolverType ? [
                    'id' => $incentiveResolverType::getId(),
                    'name' => $incentiveResolverType::getName(),
                ] : null,
            ];
        });

        $event->addResolver('engagementTypes', function (Program $program) {
            $engagementTypes = $this->engagementTypeDatastore->getProgramEngagementTypes($program->getId());

            return array_map(function ($et) {
                $args = [];
                $argRows = $this->configs->andWhere([
                    ['column' => 'type', 'operator' => '=', 'value' => 'programEngagementTypeArg'],
                    ['column' => 'subtype', 'operator' => '=', 'value' => (string) $et->getId()],
                ]);
                foreach ($argRows as $row) {
                    /** @var Config $row */
                    $args[$row->getKey()] = $row->getValue();
                }

                return [
                    'id' => $et->getId(),
                    'type' => $et->getEngagementType(),
                    'calculationType' => $et->getCalculationType(),
                    // Cast to object so an engagement type with no args serializes
                    // as `{}` (JSON object) rather than `[]` (JSON array). The
                    // client schema types calculationArgs as a record/object, and
                    // an empty PHP array would otherwise encode to an array and
                    // fail validation on the program edit screen.
                    'calculationArgs' => (object) $args,
                ];
            }, $engagementTypes);
        });

        $event->addResolver('transactionCompilers', function (Program $program) {
            $compilers = $this->transactionCompilerDatastore->getProgramTransactionCompilers($program->getId());

            return array_map(fn($tc) => [
                'id' => $tc->getId(),
                'compiler' => $tc->getTransactionCompiler(),
            ], $compilers);
        });

        $event->addResolver('incentiveCalculation', function (Program $program) {
            $programId = $program->getId();
            $activeConversionTypes = $this->incentiveConfigDatastore->getConfig($programId, 'activeConversionTypes');

            return [
                'transactionPercent' => $this->incentiveConfigDatastore->getConfig($programId, 'transactionPercent'),
                'payoutPerTransaction' => $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerTransaction'),
                'payoutPerProduct' => $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerProduct'),
                'payoutPerLead' => $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerLead'),
                'activeConversionTypes' => $activeConversionTypes ? json_decode($activeConversionTypes, true) : null,
                'autoApprove' => $this->incentiveConfigDatastore->getConfig($programId, 'autoApprove'),
                'leadRequalificationDays' => $this->incentiveConfigDatastore->getConfig($programId, 'leadRequalificationDays'),
            ];
        });

        $event->addResolver('expirationDays', function (Program $program) {
            // The effective expiry, including one saved by the legacy program
            // screen, so the merchant sees what is enforced.
            $expirationTime = $this->engagementExpiry->getExpirationSeconds($program->getId());

            if ($expirationTime === null) {
                return null;
            }

            // Convert seconds to days
            return $expirationTime / 86400;
        });

        $event->addResolver('lineItemFilters', function (Program $program) {
            $programId = $program->getId();
            $type = 'program';

            $withTypes = $this->lineItemTypesDatastore->getLineItemTypes($programId, $type);
            $collaboratorOwned = $this->ownershipDatastore->getRequiresOwnership($programId, $type);
            $withSkus = $this->skuDatastore->getProductSkus($programId, $type);
            $inCategories = $this->categoryDatastore->getProductCategories($programId, $type);

            // Only return if there's at least one filter set
            if (empty($withTypes) && !$collaboratorOwned && empty($withSkus) && empty($inCategories)) {
                return null;
            }

            // Map singular types (stored in DB) to plural (expected by frontend)
            $typeMapping = [
                'product' => 'products',
                'subscription' => 'subscriptions',
            ];
            $normalizedTypes = !empty($withTypes)
                ? array_map(fn($t) => $typeMapping[$t] ?? $t, $withTypes)
                : null;

            return [
                'withTypes' => $normalizedTypes,
                'collaboratorOwned' => $collaboratorOwned,
                'withSkus' => $withSkus,
                'inCategories' => $inCategories ?: null,
            ];
        });
    }
}