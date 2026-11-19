<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Engagements\Core\Services\ConfiguredTriggers;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

/**
 * Persists program engagement-type configurations when a program is
 * created or updated via REST.
 *
 * Expected request shape:
 *
 *   "engagementTypes": {
 *     "referredSiteVisit": {
 *       "calculationType": "fixed",
 *       "calculationArgs": { "value": 100 }
 *     },
 *     "manual": { "calculationType": "fixed", "calculationArgs": { "value": 50 } }
 *   }
 *
 * Calculation args are stored as rows in `wp_siren_configs` keyed
 * (type='programEngagementTypeArg', subtype=<programEngagementType.id>,
 * configKey=<argName>, value=<argValue>) — NOT serialized into a JSON
 * column on the programEngagementTypes row.
 *
 * Validation rejects: missing `calculationType`, unregistered calc id,
 * missing required args declared by the calc's `getRequiredArgs()`.
 *
 * The list replaces what the program held, with one exception. A trigger
 * the program already holds that isn't registered here, such as a coupon
 * trigger while no store integration with coupons is connected, can't be
 * offered by the editor or named by the request. It is kept as stored, with
 * its amount, unless the request lists it in `removedEngagementTypes`:
 *
 *   "removedEngagementTypes": ["boundCouponUsed"]
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveEngagementTypes implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    public function __construct(
        protected ProgramEngagementTypeDatastore        $datastore,
        protected ConfigDatastore                       $configs,
        protected EngagementCalculationStrategyProviderService $calculations,
        protected LoggerStrategy                        $logger,
        protected EngagementTriggerStrategyProviderService $triggers
    ) {}

    /**
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        /** @var ProgramActionEvent $event */
        $engagementTypes = $event->getRequest()->getParam('engagementTypes');

        if ($engagementTypes === null) {
            return;
        }

        if (!is_array($engagementTypes)) {
            return;
        }

        $programId = $event->getProgramId();

        try {
            $kept = $this->clearExistingRows($programId, $this->removedTypes($event->getRequest()));

            foreach ($engagementTypes as $type => $config) {
                if (!is_string($type) || empty($type) || !is_array($config)) {
                    continue;
                }

                // Already held and left as it was.
                if (in_array($type, $kept, true)) {
                    continue;
                }

                $calcType = $config['calculationType'] ?? null;
                $args = $config['calculationArgs'] ?? [];

                $this->validateCalculation($type, $calcType, is_array($args) ? $args : []);

                /** @var ProgramEngagementType $row */
                $row = $this->datastore->create([
                    'programId' => $programId,
                    'engagementType' => $type,
                    'calculationType' => $calcType,
                ]);

                $this->writeArgs($row->getId(), is_array($args) ? $args : []);
            }
        } catch (DatastoreErrorException $e) {
            // The datastore wraps the real failure (e.g. a raw PDO error such
            // as "Unknown column 'calculationType'" or a constraint violation)
            // as the previous exception, while its own message is the generic
            // "Failed to execute query." Log the previous message so the actual
            // cause is recorded rather than an indistinguishable generic entry.
            // The client response stays generic so no raw SQL is leaked.
            $cause = $e->getPrevious();
            $detail = $cause !== null ? $cause->getMessage() : $e->getMessage();

            $this->logger->logException($e, sprintf(
                'Failed to save engagement types for program %d: %s',
                $programId,
                $detail
            ), ['programId' => $programId]);

            throw new RestException("Something went wrong when saving engagement types");
        }
    }

    /**
     * Deletes the program's rows and their args, except the ones the save
     * keeps as they are.
     *
     * @param string[] $removed The held triggers the request removes on purpose.
     * @return string[] The triggers kept.
     * @throws DatastoreErrorException
     */
    private function clearExistingRows(int $programId, array $removed): array
    {
        $existing = $this->datastore->andWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
        ]);

        $kept = [];
        $replaced = [];
        $available = null;
        foreach ($existing as $row) {
            /** @var ProgramEngagementType $row */
            $type = $row->getEngagementType();
            $available ??= ConfiguredTriggers::keys($this->triggers->getAll(), true);

            if (!in_array($type, $available, true) && !in_array($type, $removed, true)) {
                $kept[] = $type;
            } else {
                $replaced[] = $row;
            }
        }

        foreach ($replaced as $row) {
            $this->configs->deleteWhere([
                ['column' => 'type', 'operator' => '=', 'value' => 'programEngagementTypeArg'],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $row->getId()],
            ]);
        }

        if ($kept === []) {
            $this->datastore->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
        } else {
            foreach ($replaced as $row) {
                $this->datastore->delete($row->getId());
            }
        }

        return $kept;
    }

    /**
     * The held triggers this request removes on purpose.
     *
     * @return string[]
     */
    private function removedTypes(Request $request): array
    {
        $removed = $request->getParam('removedEngagementTypes');

        return is_array($removed) ? array_values(array_filter($removed, 'is_string')) : [];
    }

    /**
     * @throws RestException
     */
    private function validateCalculation(string $engagementType, ?string $calcType, array $args): void
    {
        if ($calcType === null || $calcType === '') {
            throw new RestException(\esc_html(sprintf(
                "Engagement type '%s' is missing 'calculationType'.",
                $engagementType
            )));
        }

        $calc = $this->calculations->get($calcType);
        if ($calc === null) {
            throw new RestException(\esc_html(sprintf(
                "Engagement type '%s' references unregistered calculationType '%s'.",
                $engagementType,
                $calcType
            )));
        }

        foreach ($calc->getRequiredArgs() as $required) {
            if (!array_key_exists($required, $args)) {
                throw new RestException(\esc_html(sprintf(
                    "Engagement type '%s' is missing required calculation arg '%s' for calculationType '%s'.",
                    $engagementType,
                    $required,
                    $calcType
                )));
            }
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    private function writeArgs(int $programEngagementTypeId, array $args): void
    {
        foreach ($args as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $this->configs->setConfig(
                'programEngagementTypeArg',
                (string) $programEngagementTypeId,
                $key,
                (string) $value
            );
        }
    }
}
