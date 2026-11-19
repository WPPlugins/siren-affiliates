<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Transactions\Core\Services\RefundLineReader;
use Siren\Transactions\Core\Models\TransactionDetail;
use Throwable;

/**
 * The names a note shows for a sale and a conversion, worked out each time
 * the note is shown.
 *
 * A sale reads by its order number in the store and its total, such as
 * `order #1043 ($120.00 USD)`. A sale whose id is not the number a customer
 * sees, such as a Stripe payment, reads by its total, such as `sale ($120.00 USD)`,
 * and its id is never shown. A conversion reads by that sale and its program,
 * such as `conversion for order #1043 ($120.00 USD) in Summer`.
 * A note stores none of this. It links the records, and their names are read
 * from them here, so a renamed program shows its new name.
 *
 * Each part that cannot be read is left out, and the record's number stands
 * in for an order number that is not known. Names start in lower case. The
 * note capitalizes one that begins a sentence
 * ({@see \Siren\Notes\Core\Support\NoteDisplayWords}).
 *
 * A page of notes names many sales, so {@see prime()} reads what the names need
 * in one batch for each table, and the names of that page read no more.
 */
class RecordNames
{
    /**
     * The sources whose ids a customer never sees. Stripe's are payments, such
     * as `pi_123`. A Shopify order is kept under its admin id, not the number
     * on its receipt, which Siren does not store.
     */
    protected const TYPE_PREFIXES_WITHOUT_ORDER_NUMBERS = ['stripe_', 'shopify_', 'medusa_'];

    /** A sale remembered under its subscription, and a test call to the API, whose id Siren made up. */
    protected const TYPE_SUFFIXES_WITHOUT_ORDER_NUMBERS = ['_subscription', '_api_test'];

    /**
     * The other types whose id is no order number: a test sale Siren made up,
     * a single payment on a course, a North Commerce order's internal id, which
     * is not its `order_number`, and a form's id joined to its entry's.
     *
     * The admin Transactions screens hold the same rule, in their `order-link`.
     */
    protected const OTHER_TYPES_WITHOUT_ORDER_NUMBERS = ['siren_test_sale', 'llms_transaction', 'ld_transaction', 'nc_order', 'gf_form', 'nf_form'];

    /** @var array<int, list<Mapping>> The ids the sales {@see prime()} read are recorded under, by sale. */
    protected array $references = [];

    /** @var array<int, list<TransactionDetail>> The lines of the sales {@see prime()} read, by sale. */
    protected array $lines = [];

    /** @var array<int, string|null> How the orders of the sales {@see prime()} read ended, by sale. */
    protected array $orderEnds = [];

    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDetailDatastore $details,
        protected EngagementDatastore $engagements,
        protected ProgramDatastore $programs,
        protected CurrencyProviderService $currencies,
        protected CurrencyAmountService $amounts,
        protected ConversionDatastore $conversions,
        protected TransactionDatastore $transactions,
        protected ?RefundLineReader $refundLines = null
    ) {
    }

    /**
     * Reads what the names of a page of notes need, in one batch for each
     * table. The conversions, sales, engagements and programs land in the
     * datastores' caches, so each later read of one is answered from there. A
     * read that fails is left out, and the name reads it on its own.
     *
     * @param array<string, list<int>> $idsByType The ids of the records the page links, by source type.
     */
    public function prime(array $idsByType): void
    {
        $this->references = [];
        $this->lines = [];
        $this->orderEnds = [];

        $transactionIds = $idsByType['transaction'] ?? [];
        $engagementIds = $idsByType['engagement'] ?? [];

        try {
            /** @var Conversion $conversion */
            foreach ($this->conversions->findMultiple(array_values(array_unique($idsByType['conversion'] ?? []))) as $conversion) {
                $engagementIds[] = $conversion->getEngagementId();

                if ($conversion->getTransactionId() !== null) {
                    $transactionIds[] = $conversion->getTransactionId();
                }
            }

            $programIds = [];

            /** @var Engagement $engagement */
            foreach ($this->engagements->findMultiple(array_values(array_unique($engagementIds))) as $engagement) {
                $programIds[] = $engagement->getProgramId();
            }

            $this->programs->findMultiple(array_values(array_unique($programIds)));
        } catch (DatastoreErrorException $e) {
            return;
        }

        $transactionIds = array_values(array_unique(array_filter($transactionIds, static fn(int $id): bool => $id > 0)));

        if ($transactionIds === []) {
            return;
        }

        try {
            $this->transactions->findMultiple($transactionIds);

            $references = array_fill_keys($transactionIds, []);

            /** @var Mapping $mapping */
            foreach ($this->mappings->andWhere([...$this->orderMappingConditions(), ['column' => 'localId', 'operator' => 'IN', 'value' => $transactionIds]]) as $mapping) {
                $references[$mapping->getLocalId()][] = $mapping;
            }

            $lines = array_fill_keys($transactionIds, []);

            /** @var TransactionDetail $line */
            foreach ($this->details->andWhere([['column' => 'transactionId', 'operator' => 'IN', 'value' => $transactionIds]]) as $line) {
                $lines[$line->getTransactionId()][] = $line;
            }
        } catch (DatastoreErrorException $e) {
            return;
        }

        $this->references = $references;
        $this->lines = $lines;
        $this->orderEnds = $this->orderEndsOf($lines);
    }

    /**
     * The name of a sale, such as `order #1043 ($120.00 USD)`, or
     * `sale ($120.00 USD)` when its id is no order number, or `transaction #5`
     * when neither its order number nor its total is known.
     */
    public function transactionName(int $transactionId): string
    {
        $lines = $this->linesOf($transactionId);
        // A lead has an id from the form it came from and no lines, so only
        // a sale with lines reads as an order.
        $references = $lines === [] ? [] : $this->referencesOf($transactionId);
        $order = $this->orderNumberAmong($references);
        $total = $this->totalOf($lines);

        if ($order === null && $references !== [] && $total !== null) {
            return 'sale (' . $total . ')';
        }

        $name = $order !== null ? 'order #' . $order : 'transaction #' . $transactionId;

        return $total === null ? $name : $name . ' (' . $total . ')';
    }

    /**
     * The name of a conversion, such as
     * `conversion for order #1043 ($120.00 USD) in Summer`.
     */
    public function conversionName(Conversion $conversion): string
    {
        $transactionId = $conversion->getTransactionId();
        $name = $transactionId !== null && $transactionId > 0
            ? 'conversion for ' . $this->transactionName($transactionId)
            : 'conversion #' . $conversion->getId();

        $program = $this->programNameOf($conversion->getEngagementId());

        return $program === null ? $name : $name . ' in ' . $program;
    }

    /**
     * The ids a sale is recorded under. Empty for a sale with none, such as one
     * entered by hand.
     *
     * @return list<Mapping>
     */
    protected function referencesOf(int $transactionId): array
    {
        try {
            /** @var list<Mapping> $rows */
            $rows = $this->references[$transactionId] ?? $this->mappings->andWhere([
                ...$this->orderMappingConditions(),
                ['column' => 'localId', 'operator' => '=', 'value' => $transactionId],
            ]);
        } catch (DatastoreErrorException $e) {
            return [];
        }

        return array_values(array_filter($rows, static fn(Mapping $mapping): bool => trim((string) $mapping->getExternalId()) !== ''));
    }

    /**
     * @return list<array{column: string, operator: string, value: string}>
     */
    protected function orderMappingConditions(): array
    {
        return [
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            // A migrated sale also has the migration's own row, which says
            // where it came from and not which order it is.
            ['column' => 'externalType', 'operator' => 'NOT LIKE', 'value' => 'wpmig:%'],
        ];
    }

    /**
     * The sale's number in the store it came from, or null when none of its
     * ids is an order number.
     *
     * @param list<Mapping> $references
     */
    protected function orderNumberAmong(array $references): ?string
    {
        $numbers = [];

        foreach ($references as $mapping) {
            if ($this->typeHasOrderNumbers($mapping->getExternalType())) {
                $numbers[$mapping->getExternalType() . "\0" . $mapping->getExternalId()] = trim((string) $mapping->getExternalId());
            }
        }

        if ($numbers === []) {
            return null;
        }

        // The rows come back in no set order, and a page reads them differently
        // from a single name, so the same sale always takes the same row.
        ksort($numbers, SORT_STRING);

        return reset($numbers);
    }

    protected function typeHasOrderNumbers(string $externalType): bool
    {
        $type = ForwardedBinding::unqualify($externalType);

        foreach (self::TYPE_PREFIXES_WITHOUT_ORDER_NUMBERS as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return false;
            }
        }

        foreach (self::TYPE_SUFFIXES_WITHOUT_ORDER_NUMBERS as $suffix) {
            if (str_ends_with($type, $suffix)) {
                return false;
            }
        }

        return !in_array($type, self::OTHER_TYPES_WITHOUT_ORDER_NUMBERS, true);
    }

    /**
     * How the sale's order ended, read from its newest refund line, or null
     * when no refund line says.
     *
     * @return string|null One of {@see \Siren\Commerce\Models\RefundDetails::KINDS}.
     */
    public function orderEndOf(int $transactionId): ?string
    {
        if (array_key_exists($transactionId, $this->orderEnds)) {
            return $this->orderEnds[$transactionId];
        }

        try {
            /** @var TransactionDetail[] $lines */
            $lines = $this->details->getDetailsForTransactionId($transactionId);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        return $this->orderEndsOf([$transactionId => array_values($lines)])[$transactionId];
    }

    /**
     * How each sale's order ended, reading all of them in one batch.
     *
     * @param array<int, list<TransactionDetail>> $linesBySale
     * @return array<int, string|null> By sale.
     */
    protected function orderEndsOf(array $linesBySale): array
    {
        $newest = [];

        foreach ($linesBySale as $transactionId => $lines) {
            foreach ($lines as $line) {
                if (RefundLines::isRefund($line->getType()) && (!isset($newest[$transactionId]) || $line->getId() > $newest[$transactionId]->getId())) {
                    $newest[$transactionId] = $line;
                }
            }
        }

        $described = $this->refundLines?->describe(array_values($newest)) ?? [];
        $ends = array_fill_keys(array_keys($linesBySale), null);

        foreach ($newest as $transactionId => $line) {
            $ends[$transactionId] = $described[$line->getId()]['kind'] ?? null;
        }

        return $ends;
    }

    /**
     * The sale's lines, leaving out what a refund gave back. Empty when they
     * cannot be read.
     *
     * @return list<TransactionDetail>
     */
    protected function linesOf(int $transactionId): array
    {
        try {
            /** @var TransactionDetail[] $lines */
            $lines = $this->lines[$transactionId] ?? $this->details->getDetailsForTransactionId($transactionId);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return [];
        }

        return array_values(array_filter($lines, static fn(TransactionDetail $line): bool => !RefundLines::isRefund($line->getType())));
    }

    /**
     * What the order came to before any refund, as a person reads it, or null
     * when it has no lines or is in more than one currency.
     *
     * @param list<TransactionDetail> $lines
     */
    protected function totalOf(array $lines): ?string
    {
        $totals = [];

        foreach ($lines as $line) {
            $currency = $line->getValue()->getCurrency()->getId();
            $totals[$currency] = MoneyMath::add($totals[$currency] ?? 0, MoneyMath::lineTotal($line->getValue()->getValue(), $line->getQuantity()));
        }

        if (count($totals) !== 1) {
            return null;
        }

        $units = (string) array_key_first($totals);

        try {
            $formatted = $this->amounts->format($totals[$units], $this->currencies->resolveCurrency($units));
        } catch (Throwable $e) {
            return null;
        }

        return trim($formatted . ' ' . strtoupper($units));
    }

    /**
     * The name of the program the conversion's engagement belongs to, or null.
     */
    protected function programNameOf(int $engagementId): ?string
    {
        if ($engagementId <= 0) {
            return null;
        }

        try {
            $engagement = $this->engagements->find($engagementId);
            $program = $engagement instanceof Engagement ? $this->programs->find($engagement->getProgramId()) : null;
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        if (!$program instanceof Program) {
            return null;
        }

        $name = trim($program->getName());

        return $name === '' ? null : $name;
    }
}
