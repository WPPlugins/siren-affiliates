<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Configs\Core\Interfaces\CustomCurrencyLookup;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * Programs that pay in a currency an edition without custom currencies
 * doesn't know.
 *
 * A store that ran Essentials may have programs that pay in a custom
 * currency, such as points. The free plugin has no custom currencies, and it
 * never pays a reward in another currency in its place. So it turns those
 * programs off, the way deleting a custom currency does on Essentials, and
 * tells the admin which ones and why.
 *
 * On an edition with custom currencies, a program's currency is the
 * currency's own business, so this finds nothing there.
 */
class ProgramsInUnknownCurrencies
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected CurrencyProviderService $currencies,
        protected CustomCurrencyLookup $customCurrencies,
        protected LoggerStrategy $logger,
    ) {
    }

    /**
     * Every program, on or off, that pays in a currency this site doesn't know.
     *
     * @return list<Program>
     */
    public function find(): array
    {
        if ($this->customCurrencies->supported()) {
            return [];
        }

        try {
            /** @var Program[] $programs */
            $programs = $this->programs->andWhere([]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        return array_values(array_filter(
            $programs,
            fn(Program $program): bool => $program->getUnits() !== ''
                && $this->currencies->getCurrencyFromCode($program->getUnits()) === null
        ));
    }

    /**
     * The programs that are off because they pay in a currency this site
     * doesn't know: the ones {@see deactivate()} turned off, and any that
     * were already off. Drafts and programs in the trash are left out.
     *
     * @return list<Program>
     */
    public function turnedOff(): array
    {
        return array_values(array_filter(
            $this->find(),
            fn(Program $program): bool => $program->getStatus() === 'inactive'
        ));
    }

    /**
     * Turns off each such program that is active. A draft or a program in
     * the trash stays as it is, so turning one off never pulls it out of
     * the trash.
     *
     * @return list<Program> The programs it turned off.
     */
    public function deactivate(): array
    {
        $deactivated = [];

        foreach ($this->find() as $program) {
            if ($program->getStatus() !== 'active') {
                continue;
            }

            try {
                $this->programs->update($program->getId(), ['status' => 'inactive']);
                $deactivated[] = $program;
                $this->logger->warning('Turned off a program that pays in a currency this edition does not have.', [
                    'programId' => $program->getId(),
                    'currency' => $program->getUnits(),
                ]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $deactivated;
    }
}
