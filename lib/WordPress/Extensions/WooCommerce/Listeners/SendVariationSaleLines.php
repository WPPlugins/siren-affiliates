<?php

namespace Siren\WordPress\Extensions\WooCommerce\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleLineVariationsIdentified;
use Siren\WordPress\Extensions\WooCommerce\Services\VariationOrderLines;

/**
 * Tells Siren which variation each earlier order line sold, once, so the
 * sales it recorded against the parent products move to their variations.
 *
 * Siren once kept a variation's sale line on its parent. Through WordPress
 * cron, a page of orders at a time, the store reads its orders with a line
 * that sold a variation and announces each one
 * ({@see SaleLineVariationsIdentified}). A WordPress install that keeps its
 * own records moves the lines itself. A store connected to Siren Cloud sends
 * the announcement there, after the move, and Cloud moves the lines it
 * holds. Orders with no recorded sale change nothing.
 *
 * It remembers the last order line it read, so a page that fails, a
 * database error among them, is read again an hour later, and it stops once
 * it has read every order. Each page names whole orders, so an order whose
 * lines span two pages is announced twice, which changes nothing. An order
 * that fails {@see self::MAX_ORDER_ATTEMPTS} times in a row is logged and
 * passed over, so one bad order never holds back the rest.
 *
 * Its saved place carries a generation. Starting over raises it, and a page
 * that started before saves nothing, so a restart is never undone.
 *
 * A store connected to Siren Cloud holds the pass until Cloud holds its
 * sales ({@see self::READY_FILTER}), and starts it over when a migration
 * run finishes, so lines a move brings over still on the parent move too.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class SendVariationSaleLines implements CanHandle
{
    public const CRON_HOOK = 'siren_send_variation_sale_lines';
    public const OPTION = 'siren_variation_sale_lines';
    /** Order lines read per page. */
    public const PAGE_SIZE = 200;
    public const NEXT_PAGE_SECONDS = 60;
    public const FAILURE_RETRY_SECONDS = 3600;

    /** How many times in a row one order may fail before it is passed over. */
    public const MAX_ORDER_ATTEMPTS = 3;

    /** How long the pass waits before asking again whether it may start. */
    public const NOT_READY_RETRY_SECONDS = 3600;

    /**
     * Whether the pass may send now. True on a WordPress install that keeps
     * its own records. The Siren Cloud connector answers false until Cloud
     * holds the store's sales.
     */
    public const READY_FILTER = 'siren_variation_sale_lines_ready';

    public function __construct(
        protected VariationOrderLines $orders,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        add_action(self::CRON_HOOK, [$this, 'run']);

        if (!$this->isDone()) {
            $this->schedule(self::NEXT_PAGE_SECONDS);
        }
    }

    /**
     * Sends one page of orders. Answers true once every order is read.
     */
    public function run(): bool
    {
        if ($this->isDone()) {
            return true;
        }

        try {
            if (apply_filters(self::READY_FILTER, true) !== true) {
                $this->schedule(self::NOT_READY_RETRY_SECONDS);

                return false;
            }

            $progress = $this->progress();
            $after = $progress['after'];
            $page = $this->orders->pageAfter($after, self::PAGE_SIZE);

            $skipped = $progress['skipped'];

            foreach ($this->orders->linesOf($page['orderIds']) as $orderId => $lines) {
                if (in_array($orderId, $skipped, true)) {
                    continue;
                }

                try {
                    $this->events->broadcast(new SaleLineVariationsIdentified('wc_order', (string) $orderId, $lines));
                } catch (\Throwable $e) {
                    $failures = $progress['failingOrder'] === $orderId ? $progress['failures'] + 1 : 1;

                    if ($failures < self::MAX_ORDER_ATTEMPTS) {
                        // The page is read again later, from the same place.
                        $this->save($progress['generation'], $after, false, $orderId, $failures, $skipped);

                        throw $e;
                    }

                    // Remembered until the page is done, so it is never
                    // tried again while a later order on the page fails.
                    $skipped[] = $orderId;
                    $this->logger->error('Siren passed over an order whose variations it could not record after ' . self::MAX_ORDER_ATTEMPTS . ' tries.', [
                        'orderId' => $orderId,
                        'error' => get_class($e),
                    ]);
                }
            }

            $done = $page['lastLineId'] === null;
            $this->save($progress['generation'], $page['lastLineId'] ?? $after, $done);

            if (!$done) {
                $this->schedule(self::NEXT_PAGE_SECONDS);
            }

            return $done;
        } catch (\Throwable $e) {
            $this->logger->error('Siren could not read which variations earlier orders sold, so it will try again later.', [
                'error' => get_class($e),
                'reason' => $e->getMessage(),
            ]);
            $this->schedule(self::FAILURE_RETRY_SECONDS);

            return false;
        }
    }

    public function isDone(): bool
    {
        return $this->progress()['done'];
    }

    /**
     * Starts the pass over from the first order, under a new generation, so
     * a page already running can't save its older place over the restart.
     */
    public static function startOver(): void
    {
        update_option(self::OPTION, [
            'generation' => self::fresh()['generation'] + 1,
            'after' => 0,
            'done' => false,
            'failingOrder' => null,
            'failures' => 0,
            'skipped' => [],
        ], false);
    }

    /**
     * @return array{generation: int, after: int, done: bool, failingOrder: int|null, failures: int, skipped: list<int>}
     */
    protected function progress(): array
    {
        return self::stored();
    }

    /**
     * The saved place as the database holds it now, past this request's own
     * cache of the option, so a restart another request made since this one
     * first read it is seen.
     *
     * @return array{generation: int, after: int, done: bool, failingOrder: int|null, failures: int, skipped: list<int>}
     */
    protected static function fresh(): array
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::OPTION, 'options');
        }

        return self::stored();
    }

    /**
     * @return array{generation: int, after: int, done: bool, failingOrder: int|null, failures: int, skipped: list<int>}
     */
    protected static function stored(): array
    {
        $saved = get_option(self::OPTION, []);
        $saved = is_array($saved) ? $saved : [];
        $failingOrder = $saved['failingOrder'] ?? null;

        return [
            'generation' => max(0, (int) ($saved['generation'] ?? 0)),
            'after' => max(0, (int) ($saved['after'] ?? 0)),
            'done' => ($saved['done'] ?? false) === true,
            'failingOrder' => is_numeric($failingOrder) ? (int) $failingOrder : null,
            'failures' => max(0, (int) ($saved['failures'] ?? 0)),
            'skipped' => array_values(array_map('intval', array_filter(is_array($saved['skipped'] ?? null) ? $saved['skipped'] : [], 'is_numeric'))),
        ];
    }

    /**
     * Saves the place a page reached, unless the pass started over since the
     * page began.
     *
     * @param list<int> $skipped Orders of the page at this place already passed over.
     */
    protected function save(int $generation, int $after, bool $done, ?int $failingOrder = null, int $failures = 0, array $skipped = []): void
    {
        if (self::fresh()['generation'] !== $generation) {
            return;
        }

        update_option(self::OPTION, [
            'generation' => $generation,
            'after' => $after,
            'done' => $done,
            'failingOrder' => $failingOrder,
            'failures' => $failures,
            'skipped' => $skipped,
        ], false);
    }

    protected function schedule(int $delay): void
    {
        if (function_exists('wp_schedule_single_event') && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + $delay, self::CRON_HOOK);
        }
    }
}
