<?php

namespace Siren\Products\Service\Executors;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\ProductsImported;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Products\Service\Services\ProductImport;
use Siren\Utilities\Core\Models\UtilitiesAccess;

/**
 * Imports one integration's products a page at a time, keeping its place in
 * the job's payload and queueing itself again until the store has no more.
 *
 * Each pass reads {@see self::PAGE_SIZE} products and raises
 * {@see ProductsImported} with them. The last page carries the time the
 * import started, so the listings it didn't see are marked removed. An
 * integration that was turned off while the import ran ends it quietly.
 *
 * Payload shape:
 * ```
 * { integration: string, offset: int, startedAt: string, total: int }
 * ```
 */
class ProductImportJobExecutor implements JobExecutor
{
    public const TYPE = 'product_import';

    public const PAGE_SIZE = 100;

    public function __construct(
        protected ProductImport $import,
        protected EventStrategy $events
    ) {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return UtilitiesAccess::class;
    }

    /**
     * The payload of an import's first pass.
     *
     * @return array{integration: string, offset: int, startedAt: string, total: int}
     */
    public static function firstPass(string $integration, int $total): array
    {
        return [
            'integration' => $integration,
            'offset' => 0,
            'startedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            'total' => $total,
        ];
    }

    public function execute(Job $job, JobContext $context): void
    {
        $payload = $job->getPayload();
        $integration = (string) ($payload['integration'] ?? '');
        $offset = max(0, (int) ($payload['offset'] ?? 0));
        $total = (int) ($payload['total'] ?? 0);
        $startedAt = new DateTimeImmutable((string) ($payload['startedAt'] ?? 'now'));
        $source = $this->import->source($integration);

        if ($source === null) {
            return;
        }

        $page = $source->getProductRecords($offset, self::PAGE_SIZE);
        $isLast = count($page) < self::PAGE_SIZE;
        $this->events->broadcast(new ProductsImported(0, $integration, $page, $isLast ? $startedAt : null));

        $offset += count($page);
        $context->updateProgress([
            JobContext::KEY_TOTAL => max($total, $offset),
            JobContext::KEY_PROCESSED => $offset,
            JobContext::KEY_FAILED => 0,
        ]);

        if ($isLast) {
            $context->mergeResult(['imported' => $offset]);

            return;
        }

        $context->continueAs([...$payload, 'offset' => $offset]);
    }
}
