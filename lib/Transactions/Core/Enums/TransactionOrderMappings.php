<?php

namespace Siren\Transactions\Core\Enums;

/**
 * Which of a transaction's mappings name the order it was recorded for.
 *
 * A sale is mapped to its order, such as `wc_order` 1043, or
 * `wc_order@property:5` for a connected site's. It can carry two more rows
 * under the same local type that name no order:
 *
 * - the migration's own row, `wpmig:property:{id}`, which says where a moved
 *   sale came from;
 * - the own-purchase mark, `own_purchase`, whose external id is the
 *   collaborator who bought it (docs/architecture/enrollers-own-purchases.md,
 *   section 12).
 *
 * The rows of one transaction come back in primary-key order, by external id,
 * so a reader that takes the first of them takes a mark whenever its id sorts
 * first. Every reader that wants the sale's order asks with
 * {@see self::conditions()}, or filters its rows with
 * {@see self::namesAnOrder()} where the query must stay as it is, so the
 * order is the sale's source on every screen, note, refund and forwarded
 * event.
 */
final class TransactionOrderMappings
{
    /** The local type a transaction's mappings are held under. */
    public const LOCAL_TYPE = 'transaction';

    /** The external type of the mark a sale carries for each collaborator who bought it. */
    public const OWN_PURCHASE = 'own_purchase';

    /** The external types of the migration's own rows, as a LIKE pattern. */
    public const MIGRATION_PATTERN = 'wpmig:%';

    /**
     * The conditions that keep a transaction's order mappings and leave out
     * the rows that name no order. Add the transaction's id, or ids, to them.
     *
     * @return list<array{column: string, operator: string, value: string}>
     */
    public static function conditions(): array
    {
        return [
            ['column' => 'localType', 'operator' => '=', 'value' => self::LOCAL_TYPE],
            ['column' => 'externalType', 'operator' => 'NOT LIKE', 'value' => self::MIGRATION_PATTERN],
            ['column' => 'externalType', 'operator' => '!=', 'value' => self::OWN_PURCHASE],
        ];
    }

    /**
     * Whether a mapping of this external type names the sale's order, for a
     * reader that cannot add {@see self::conditions()} to its query.
     */
    public static function namesAnOrder(string $externalType): bool
    {
        return $externalType !== self::OWN_PURCHASE && !str_starts_with($externalType, 'wpmig:');
    }
}
