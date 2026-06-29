<?php
namespace Siren\Distributions\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Exceptions\DistributionScheduleFailed;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Distributions\Core\Models\Distribution;

class DistributionLocatorService
{
    protected DistributionDatastore $distributions;
    protected DistributorScheduleStorageService $distributorScheduleService;
    protected DateFormatterService $dateFormatter;

    public function __construct(DateFormatterService $dateFormatter, DistributionDatastore $distributions, DistributorScheduleStorageService $distributorScheduleService)
    {
        $this->dateFormatter = $dateFormatter;
        $this->distributions = $distributions;
        $this->distributorScheduleService = $distributorScheduleService;
    }

    /**
     * Gets the next date the distributor should trigger.
     *
     * @param Distributor $distributor
     * @return DateTime|null
     */
    protected function getNextDate(Distributor $distributor): ?DateTime
    {
        $modifiers = $this->distributorScheduleService->getSchedule($distributor->getId());

        if(!$modifiers){
            return null;
        }

        $dateTime = new DateTime();

        foreach($modifiers as $modifier){
            $dateTime->modify($modifier);
        }

        // If the provided date is in the past, bump to next year.
        if($dateTime < new DateTime()){
            $dateTime->modify('+1 year');
        }

        $dateTime->modify('midnight');

        return $dateTime;
    }

    protected function createNewDistribution(Distributor $distributor): Distribution
    {
        $nextTriggerDate = $this->getNextDate($distributor);

        if(!$nextTriggerDate){
            throw new DistributionScheduleFailed();
        }

        try {
            /** @var Distribution */
            return $this->distributions->create([
                'distributorId' => $distributor->getId(),
                'triggerDate' => $this->dateFormatter->getDateStringOrNull($nextTriggerDate),
                'value' => 0,
                'status' => 'draft'
            ]);
        }catch (DatastoreErrorException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new DistributionScheduleFailed("", 0, $e);
        }
    }

    /**
     * Retrieves the current draft distribution for a distributor or creates a new one if none exists.
     *
     * @param Distributor $distributor The distributor for which to locate or create a distribution.
     * @return Distribution The current distribution instance.
     * @throws DistributionScheduleFailed If distribution creation fails due to missing schedule configuration or datastore errors.
     */
    public function getOrCreateCurrentDistribution(Distributor $distributor): Distribution
    {
        try {
            $distribution = $this->distributions->getCurrentDistribution($distributor->getId());
        } catch (RecordNotFoundException $e) {
            $distribution = $this->createNewDistribution($distributor);
        }catch (DatastoreErrorException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new DistributionScheduleFailed("", 0, $e);
        }

        return $distribution;
    }
}