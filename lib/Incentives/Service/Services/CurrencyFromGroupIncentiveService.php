<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;

class CurrencyFromGroupIncentiveService
{
    protected CurrencyProviderService $currencyProviderService;
    protected ConfigDatastore         $config;
    protected ProgramDatastore $programs;
    protected LoggerStrategy $logger;

    public function __construct(CurrencyProviderService $currencyProviderService, ProgramDatastore $programs, LoggerStrategy $logger, ConfigDatastore $config)
    {
        $this->currencyProviderService = $currencyProviderService;
        $this->config = $config;
        $this->programs = $programs;
        $this->logger = $logger;
    }

    /**
     * Builds a currency object for the provided program.
     *
     * @param int $programId
     * @return Currency
     */
    public function buildCurrency(int $programId): Currency
    {
        try {
            /** @var Program $program */
            $program = $this->programs->find($programId);
            $units = $this->currencyProviderService->getCurrencyFromCode($program->getUnits());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        if (!isset($units)) {
            $units = $this->currencyProviderService->getDefaultCurrency();
        }

        return $units;
    }
}