<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Transactions\Core\Events\RevenueLinesSelected;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\ForeignCurrencyLines;
use Throwable;

/**
 * Leaves out of a distributor's pool the lines of a Stripe or Shopify order
 * that are in a currency the distributor does not pay in.
 *
 * A Stripe account can charge in many currencies, and a Shopify order is in
 * the shop's currency. Siren does not convert between currencies, so a
 * distributor that pays in dollars must not add a ¥10,000 line to its pool as
 * $10,000. A program's reward on such a line is worked out at face value and
 * held for an admin's review, sale by sale
 * ({@see \Siren\Obligations\Engine\Service\Listeners\HoldForeignCurrencyRewards}).
 * A pool's shares are paid out together when the distribution completes, so
 * there is no single reward to hold. The line is left out of the pool instead:
 *
 * - The lines a distributor can read at face value count
 *   ({@see ForeignCurrencyLines}).
 * - Every other line is left out. The transaction gets a note saying so, once
 *   per distributor, and nothing is converted.
 * - A refund takes the same lines back out, so the pool is left as it was.
 *
 * Program lines are left alone here. Orders forwarded by a connected
 * WordPress site and sales sent to the sale endpoint are pooled as WordPress
 * pools them, so their lines are left alone too.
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
        protected ForeignCurrencyLines $currencies,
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
        if (
            $event->getPayerType() !== RevenueLinesSelected::PAYER_DISTRIBUTOR
            || !$this->recordedByInboundSource($event->getTransaction())
        ) {
            return;
        }

        $kept = [];
        $leftOut = [];

        foreach ($event->getLines() as $line) {
            if ($this->currencies->isPayable($event->getPayerUnits(), $line)) {
                $kept[] = $line;

                continue;
            }

            $leftOut[strtoupper(trim($line->getUnits()))] = true;
        }

        if ($leftOut === []) {
            return;
        }

        $event->setLines($kept);

        $this->logger->info('Lines in a currency the distributor does not pay in were left out of its pool. Siren does not convert currencies.', [
            'transactionId' => $event->getTransaction()->getId(),
            'payerType' => $event->getPayerType(),
            'payerId' => $event->getPayerId(),
            'payerCurrency' => $this->currencies->payerCurrency($event->getPayerUnits()),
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
                // The order is remembered under the source's type, qualified by
                // the Property it came in through, so any Property counts.
                $found = $this->mappings->where([
                    ['type' => 'AND', 'clauses' => [
                        ['column' => 'localId', 'operator' => '=', 'value' => $id],
                        ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                    ]],
                    ForwardedBinding::anyPropertyGroup('externalType', $slug . '_order'),
                ], 1);

                if ($found !== []) {
                    return $this->inbound[$key] = true;
                }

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

        try {
            $this->notes->createNote(
                RegisterInboundNoteBlueprints::FOREIGN_CURRENCY_LINES_LEFT_OUT_OF_POOL,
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
