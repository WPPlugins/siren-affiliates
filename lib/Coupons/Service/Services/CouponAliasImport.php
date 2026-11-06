<?php

namespace Siren\Coupons\Service\Services;

use Siren\Coupons\Core\Support\CreditCouponType;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\MergeSuggestionBackfill;

/**
 * Brings the coupon aliases Siren holds over to its coupon records, once,
 * for WordPress's upgrade routine and Siren Cloud's data migrator alike.
 *
 * Each coupon alias, in any spelling, becomes one Siren coupon with one
 * identity at the alias's exact scope, linked to the alias's collaborator
 * ({@see CouponAliasMirror}). Rows are never merged: when the same code sits
 * under two spellings, the merge suggestions offer it. It moves Siren's own
 * data, so it writes records directly and raises no store events. It leaves
 * the alias rows as they are, and running it again changes nothing.
 *
 * Store credit codes (`credit_coupon_{CURRENCY}`) become credit records,
 * marked by their currency.
 */
class CouponAliasImport
{
    /** How many aliases one read takes. */
    public const PAGE = 500;

    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected CouponAliasMirror $mirror,
        protected CreditCouponRecords $credits,
        protected StoreRecordKinds $kinds,
        protected MergeSuggestionBackfill $backfill,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Imports every coupon alias that has no coupon yet, then queues the
     * merge suggestion backfill. Returns the counts.
     *
     * @return array{aliases: int, imported: int}
     * @throws DatastoreErrorException
     */
    public function run(): array
    {
        $kind = $this->kinds->get(CouponRecordKind::KIND);

        if ($kind === null) {
            // This site reads its records from Siren Cloud, which imports them.
            return ['aliases' => 0, 'imported' => 0];
        }

        $aliases = 0;
        $imported = 0;

        foreach ($this->couponAliases() as $alias) {
            $aliases++;

            if ($this->mirror->import($alias->getType(), $alias->getCode(), $alias->getCollaboratorId())) {
                $imported++;
            }
        }

        foreach ($this->creditAliases() as [$alias, $credit]) {
            $aliases++;

            if ($this->credits->couponAt($credit, trim($alias->getCode())) === null) {
                $this->credits->hold($credit, $alias->getCode(), $alias->getCollaboratorId());
                $imported++;
            }
        }

        try {
            $this->backfill->start($kind);
        } catch (\Throwable $e) {
            $this->logger->warning('Siren imported its coupon codes but could not queue the search for possible duplicates.', ['reason' => $e->getMessage()]);
        }

        return ['aliases' => $aliases, 'imported' => $imported];
    }

    /**
     * The coupon aliases that have no coupon yet, or that no longer credit
     * the alias's collaborator. Zero means the import is complete.
     *
     * @return list<Alias>
     * @throws DatastoreErrorException
     */
    public function unmirrored(int $limit = 100): array
    {
        $left = [];

        foreach ($this->couponAliases() as $alias) {
            if (!$this->mirror->mirrors($alias->getType(), $alias->getCode(), $alias->getCollaboratorId())) {
                $left[] = $alias;

                if (count($left) >= $limit) {
                    return $left;
                }
            }
        }

        foreach ($this->creditAliases() as [$alias, $credit]) {
            if ($this->credits->couponAt($credit, trim($alias->getCode()))?->getHolderId() !== $alias->getCollaboratorId()) {
                $left[] = $alias;

                if (count($left) >= $limit) {
                    return $left;
                }
            }
        }

        return $left;
    }

    /**
     * Every coupon alias, in any spelling, a page at a time.
     *
     * @return \Generator<int, Alias>
     * @throws DatastoreErrorException
     */
    public function couponAliases(): \Generator
    {
        $offset = 0;

        do {
            $page = Rows::of($this->aliases->andWhere(
                [['column' => 'type', 'operator' => 'LIKE', 'value' => 'coupon%']],
                self::PAGE,
                $offset > 0 ? $offset : null,
                'code',
                'ASC'
            ), Alias::class);

            foreach ($page as $alias) {
                if (str_starts_with($alias->getType(), 'coupon') && trim($alias->getCode()) !== '') {
                    yield $alias;
                }
            }

            $offset += count($page);
        } while (count($page) === self::PAGE);
    }

    /**
     * Every store credit alias, in any namespace, a page at a time, with the
     * credit it names.
     *
     * @return \Generator<int, array{0: Alias, 1: CreditCouponType}>
     * @throws DatastoreErrorException
     */
    public function creditAliases(): \Generator
    {
        $offset = 0;

        do {
            $page = Rows::of($this->aliases->andWhere(
                [['column' => 'type', 'operator' => 'LIKE', 'value' => 'credit\\_coupon\\_%']],
                self::PAGE,
                $offset > 0 ? $offset : null,
                'code',
                'ASC'
            ), Alias::class);

            foreach ($page as $alias) {
                $credit = CreditCouponType::of($alias->getType());

                if ($credit !== null) {
                    yield [$alias, $credit];
                }
            }

            $offset += count($page);
        } while (count($page) === self::PAGE);
    }
}
