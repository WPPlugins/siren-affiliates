<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Interfaces\CustomCurrencyLookup;

class CurrencyFromGroupIncentiveService
{
    protected CurrencyProviderService $currencyProviderService;
    protected ConfigDatastore         $config;
    protected ProgramDatastore $programs;
    protected LoggerStrategy $logger;
    protected CustomCurrencyLookup $customCurrencies;

    public function __construct(CurrencyProviderService $currencyProviderService, ProgramDatastore $programs, LoggerStrategy $logger, ConfigDatastore $config, CustomCurrencyLookup $customCurrencies)
    {
        $this->customCurrencies = $customCurrencies;
        $this->currencyProviderService = $currencyProviderService;
        $this->config = $config;
        $this->programs = $programs;
        $this->logger = $logger;
    }

    /**
     * The currency the program pays in.
     *
     * On an edition without custom currencies, null when the program names a
     * currency this site doesn't know, such as a custom currency kept from a
     * paid edition. A reward is never issued in another currency in its
     * place, so the caller pays nothing. A program that names no currency
     * pays in the default one, and so does any program on an edition with
     * custom currencies, where deleting one turns its programs off.
     *
     * @param int $programId
     * @return Currency|null
     */
    public function buildCurrency(int $programId): ?Currency
    {
        try {
            /** @var Program $program */
            $program = $this->programs->find($programId);
            $code = $program->getUnits();

            if ($code !== '') {
                $units = $this->currencyProviderService->getCurrencyFromCode($code);

                if ($units === null && !$this->customCurrencies->supported()) {
                    $this->logger->warning('A program pays in a currency this site does not know, so it paid no reward.', [
                        'programId' => $programId,
                        'currency' => $code,
                    ]);

                    return null;
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        if (!isset($units)) {
            $units = $this->currencyProviderService->getDefaultCurrency();
        }

        return $units;
    }
}