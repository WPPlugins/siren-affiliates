<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

/**
 * The store's order lines that sold a variation, read straight from
 * WooCommerce's order item tables.
 *
 * Only orders count: refunds and subscriptions keep order items too, and
 * are left out. The order's type is read from WooCommerce's own order table
 * when it keeps orders there, or from the posts table when it doesn't.
 *
 * A database error is thrown, never read as "no more orders".
 */
class VariationOrderLines
{
    /** The order type a sale is recorded from. */
    public const ORDER_TYPE = 'shop_order';

    /**
     * The next order lines that sold a variation, after the given order line,
     * lowest first: the orders they belong to, and the last line read, to
     * start the next page after.
     *
     * @return array{orderIds: list<int>, lastLineId: int|null}
     * @throws \RuntimeException When the database answered with an error.
     */
    public function pageAfter(int $afterLineId, int $limit): array
    {
        $wpdb = $this->db();

        if ($wpdb === null) {
            return ['orderIds' => [], 'lastLineId' => null];
        }

        [$ordersTable, $idColumn, $typeColumn] = $this->ordersTable($wpdb);

        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results((string) $wpdb->prepare(
            // WooCommerce's own tables, which no Siren datastore covers.
            // @phpstan-ignore phpnomad.database.rawSql
            "SELECT items.order_item_id, items.order_id
            FROM %i items
            INNER JOIN %i variation
                ON variation.order_item_id = items.order_item_id AND variation.meta_key = '_variation_id'
            INNER JOIN %i orders
                ON orders.%i = items.order_id AND orders.%i = %s
            WHERE items.order_item_type = 'line_item'
                AND variation.meta_value NOT IN ('', '0')
                AND items.order_item_id > %d
            ORDER BY items.order_item_id ASC
            LIMIT %d",
            $wpdb->prefix . 'woocommerce_order_items',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            $ordersTable,
            $idColumn,
            $typeColumn,
            self::ORDER_TYPE,
            $afterLineId,
            max(1, $limit)
        ));
        // phpcs:enable
        $this->failOnError($wpdb);

        $orderIds = [];
        $lastLineId = null;

        foreach (is_array($rows) ? $rows : [] as $row) {
            $row = (array) $row;
            $orderIds[(int) (is_scalar($row['order_id'] ?? null) ? $row['order_id'] : 0)] = true;
            $lastLineId = (int) (is_scalar($row['order_item_id'] ?? null) ? $row['order_item_id'] : 0);
        }

        unset($orderIds[0]);

        return ['orderIds' => array_keys($orderIds), 'lastLineId' => $lastLineId];
    }

    /**
     * Each order's lines that sold a variation: the order line, its parent
     * product, the variation and the line's name.
     *
     * @param list<int> $orderIds
     * @return array<int, list<array{lineId: string, productId: string, variationId: string, name: string}>> By order id.
     * @throws \RuntimeException When the database answered with an error.
     */
    public function linesOf(array $orderIds): array
    {
        $wpdb = $this->db();
        $orderIds = array_values(array_filter(array_map('intval', $orderIds), fn(int $id) => $id > 0));

        if ($orderIds === [] || $wpdb === null) {
            return [];
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results((string) $wpdb->prepare(
            // @phpstan-ignore phpnomad.database.rawSql
            "SELECT items.order_item_id, items.order_id, items.order_item_name, product.meta_value AS product_id, variation.meta_value AS variation_id
            FROM %i items
            INNER JOIN %i variation
                ON variation.order_item_id = items.order_item_id AND variation.meta_key = '_variation_id'
            INNER JOIN %i product
                ON product.order_item_id = items.order_item_id AND product.meta_key = '_product_id'
            WHERE items.order_item_type = 'line_item'
                AND variation.meta_value NOT IN ('', '0')
                AND items.order_id IN (" . implode(', ', array_fill(0, count($orderIds), '%d')) . ")
            ORDER BY items.order_id ASC, items.order_item_id ASC",
            $wpdb->prefix . 'woocommerce_order_items',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            ...$orderIds
        ));
        // phpcs:enable
        $this->failOnError($wpdb);

        $lines = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $row = (array) $row;
            $text = fn(string $column): string => is_scalar($row[$column] ?? null) ? (string) $row[$column] : '';
            $lines[(int) $text('order_id')][] = [
                'lineId' => $text('order_item_id'),
                'productId' => $text('product_id'),
                'variationId' => $text('variation_id'),
                'name' => $text('order_item_name'),
            ];
        }

        return $lines;
    }

    /**
     * The table that says each order's type, its id column and its type
     * column: WooCommerce's own order table when it keeps orders there, or
     * the posts table.
     *
     * @param \wpdb $wpdb
     * @return array{0: string, 1: string, 2: string}
     */
    protected function ordersTable(object $wpdb): array
    {
        return $this->usesOrderTables()
            ? [$wpdb->prefix . 'wc_orders', 'id', 'type']
            : [$wpdb->posts, 'ID', 'post_type'];
    }

    /**
     * Whether WooCommerce keeps its orders in its own order tables.
     */
    protected function usesOrderTables(): bool
    {
        $util = '\Automattic\WooCommerce\Utilities\OrderUtil';

        return class_exists($util) && is_callable([$util, 'custom_orders_table_usage_is_enabled'])
            && call_user_func([$util, 'custom_orders_table_usage_is_enabled']) === true;
    }

    /**
     * @param \wpdb $wpdb
     * @throws \RuntimeException
     */
    protected function failOnError(object $wpdb): void
    {
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException(\esc_html('WooCommerce\'s order items could not be read: ' . $wpdb->last_error));
        }
    }

    /**
     * WordPress's own database connection, or null outside WordPress.
     *
     * @return \wpdb|null
     */
    protected function db(): ?object
    {
        // The order items live in WooCommerce's own tables, and this class
        // is the WordPress side of reading them.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        return $wpdb ?? null;
    }
}
