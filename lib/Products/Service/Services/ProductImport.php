<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Products\Core\Interfaces\HasProductRecords;
use Siren\Products\Service\Executors\ProductImportJobExecutor;

/**
 * Starts an import of the store's products: one job for each active
 * integration that can list them ({@see HasProductRecords}).
 *
 * The job reads the store a page at a time and raises
 * {@see \Siren\Commerce\Events\ProductsImported} for each page, so the
 * products land the way a store save lands them: recorded at once on a
 * WordPress edition, and forwarded to Siren Cloud from a connected site. It
 * is a one-time local read, during an upgrade or when a merchant asks for a
 * resync. Siren never reads a store to answer a request.
 */
class ProductImport
{
    public function __construct(
        protected ExtensionRegistryService $extensions,
        protected JobService $jobs,
        protected TaskStrategy $tasks,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Queues an import for each integration that can list its products, or
     * for one, leaving out any whose import is already running.
     *
     * @return list<string> The ids of the jobs it queued.
     */
    public function start(?string $integration = null): array
    {
        $started = [];

        foreach ($this->sources() as $source) {
            if ($integration !== null && $source->getProductIntegration() !== $integration) {
                continue;
            }

            $jobId = $this->startOne($source);

            if ($jobId !== null) {
                $started[] = $jobId;
            }
        }

        return $started;
    }

    /**
     * The active integrations that can list their products.
     *
     * @return list<HasProductRecords>
     */
    public function sources(): array
    {
        $sources = [];

        foreach ($this->extensions->getExtensions() as $extension) {
            if ($extension->getIsActive() && $extension instanceof HasProductRecords) {
                $sources[] = $extension;
            }
        }

        return $sources;
    }

    /**
     * The active integration that lists this integration's products, or null.
     */
    public function source(string $integration): ?HasProductRecords
    {
        foreach ($this->sources() as $source) {
            if ($source->getProductIntegration() === $integration) {
                return $source;
            }
        }

        return null;
    }

    protected function startOne(HasProductRecords $source): ?string
    {
        $integration = $source->getProductIntegration();

        try {
            if ($this->jobs->hasLiveJobOfType(ProductImportJobExecutor::TYPE, $integration)) {
                return null;
            }

            $total = $source->countProductRecords();
            $job = $this->jobs->enqueue(
                ProductImportJobExecutor::TYPE,
                ProductImportJobExecutor::firstPass($integration, $total),
                $integration,
                [JobContext::KEY_TOTAL => $total, JobContext::KEY_PROCESSED => 0, JobContext::KEY_FAILED => 0]
            );
            $this->tasks->dispatch(new JobTask($job->getJobId()));

            return $job->getJobId();
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not start importing the store\'s ' . $integration . ' products: ' . $e->getMessage());

            return null;
        }
    }
}
