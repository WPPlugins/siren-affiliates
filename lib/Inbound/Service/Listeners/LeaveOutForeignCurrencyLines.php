<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Configs\Core\Datastores\CustomCurrency\Interfaces\CustomCurrencyDatastore;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Transactions\Core\Events\RevenueLinesSelected;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Throwable;

/**
 * Leaves out the lines of a Stripe or Shopify order that are in a currency
 * the program or distributor does not pay in.
 *
 * A Stripe account can charge in many currencies, and a Shopify order is in
 * the shop's currency. Siren does not convert between currencies, so a 10%
 * program that pays in dollars must not pay 10% of a yen amount as if it
 * were dollars: a ¥10,000 order would pay $1,000. The engine has no rule for
 * this, because a WooCommerce or EDD store sells in its one store currency
 * and WordPress pays every line at face value. So Siren Cloud adds the rule
 * here, for the orders its own commerce sources record:
 *
 * - A line with no currency counts, as it always did. It reads as the org's
 *   currency.
 * - A line in the payer's own currency counts.
 * - A payer that pays in a custom currency, such as points, pays on lines in
 *   the org's currency, which is what its rate was set against.
 * - Every other line is left out. The transaction gets a note saying so, once
 *   per program or distributor, and nothing is converted.
 *
 * Orders forwarded by a connected WordPress site and sales sent to the sale
 * endpoint are paid as WordPress pays them, so their lines are left alone.
 *
 * @see \Siren\Transactions\Core\Events\RevenueLinesSelected
 * @implements CanHandle<RevenueLinesSelected>
 */
class LeaveOutForeignCurrencyLines implements CanHandle
{
    /**
     * Whether each transaction was recorded by an inbound source, keyed by
     * org and transaction. A worker serves many orgs in one process.
     *
     * @var array<string, bool>
     */
    protected array $inbound = [];

    /** @var array<string, true> The notes written, keyed by org, transaction and payer, so a payer is noted once per transaction. */
    protected array $noted = [];

    public function __construct(
        protected InboundSourceProviderService $sources,
        protected MappingDatastore $mappings,
        protected CurrencyProviderService $currencies,
        protected CustomCurrencyDatastore $customCurrencies,
        protected NoteCreateService $notes,
        protected TenantContextProvider $tenant,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RevenueLinesSelected $event
     */
    public function handle(Event $event): void
    {
        if (!$this->recordedByInboundSource($event->getTransaction())) {
            return;
        }

        $orgCurrency = strtoupper((string) $this->currencies->getDefaultCurrency()?->getId());
        $payerCurrency = strtoupper(trim($event->getPayerUnits()));

        // A payer whose units name no currency pays in the org's currency,
        // as its obligations are issued in it.
        if ($payerCurrency === '' || $this->currencies->getCurrencyFromCode($payerCurrency) === null) {
            $payerCurrency = $orgCurrency;
        }

        // A custom currency's rate was set against the org's own currency.
        $payable = $this->isCustomCurrency($payerCurrency) ? $orgCurrency : $payerCurrency;

        $kept = [];
        $leftOut = [];

        foreach ($event->getLines() as $line) {
            $units = strtoupper(trim($line->getUnits()));

            if ($units === '' || $units === $payerCurrency || $units === $payable) {
                $kept[] = $line;

                continue;
            }

            $leftOut[$units] = true;
        }

        if ($leftOut === []) {
            return;
        }

        $event->setLines($kept);

        $this->logger->info('Lines in a currency the payer does not pay in were left out. Siren does not convert currencies.', [
            'transactionId' => $event->getTransaction()->getId(),
            'payerType' => $event->getPayerType(),
            'payerId' => $event->getPayerId(),
            'payerCurrency' => $payerCurrency,
            'lineCurrencies' => array_keys($leftOut),
        ]);

        if (!$event->isReversal()) {
            $this->note($event);
        }
    }

    /**
     * Whether one of Siren Cloud's own commerce sources recorded the transaction.
     */
    protected function recordedByInboundSource(Transaction $transaction): bool
    {
        $id = $transaction->getId();
        $key = $this->tenant->getOrgId() . ':' . $id;

        if (array_key_exists($key, $this->inbound)) {
            return $this->inbound[$key];
        }

        foreach ($this->sources->getSlugs() as $slug) {
            try {
                $this->mappings->getByLocalId($id, 'transaction', $slug . '_order');

                return $this->inbound[$key] = true;
            } catch (RecordNotFoundException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                // Unknown. Pay as WordPress pays rather than refuse a sale
                // on a failed read, and ask again next time.
                $this->logger->logException($e);

                return false;
            }
        }

        return $this->inbound[$key] = false;
    }

    protected function isCustomCurrency(string $code): bool
    {
        if ($code === '') {
            return false;
        }

        try {
            $this->customCurrencies->find($code);

            return true;
        } catch (Throwable $e) {
            // Not one of the org's own currencies, or the table is not there.
            return false;
        }
    }

    /**
     * Adds a note to the transaction, once per payer.
     */
    protected function note(RevenueLinesSelected $event): void
    {
        $transactionId = $event->getTransaction()->getId();
        $key = $this->tenant->getOrgId() . ':' . $transactionId . ':' . $event->getPayerType() . ':' . $event->getPayerId();

        if (isset($this->noted[$key])) {
            return;
        }

        $this->noted[$key] = true;
        $program = $event->getPayerType() === RevenueLinesSelected::PAYER_PROGRAM;

        try {
            $this->notes->createNote(
                $program
                    ? RegisterInboundNoteBlueprints::FOREIGN_CURRENCY_LINES_LEFT_OUT
                    : RegisterInboundNoteBlueprints::FOREIGN_CURRENCY_LINES_LEFT_OUT_OF_POOL,
                'transaction',
                $transactionId,
                [
                    ['sourceId' => $transactionId, 'sourceType' => 'transaction'],
                    ['sourceId' => $event->getPayerId(), 'sourceType' => $event->getPayerType()],
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
