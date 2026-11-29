<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Events\CustomerDataErased;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Customers\Core\Exceptions\CustomerDataRequestFailedException;
use Siren\Customers\Core\Interfaces\CustomerDataRequests;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Customers\Core\Models\CustomerErasureReport;
use Siren\Customers\Core\Registries\CustomerDataSourceRegistry;
use Throwable;

/**
 * Export and erasure on a store that keeps its own Siren records, and on
 * Siren Cloud: every registered {@see CustomerDataSource}, in order.
 *
 * The subject is resolved once, before the first source runs. A source that
 * fails is reported and the rest still run, so the merchant can send the
 * request again and finish it. Erasing twice changes nothing the second time.
 *
 * The log gets counts and source ids only. It never gets an identifier.
 */
class LocalCustomerDataRequests implements CustomerDataRequests
{
    protected bool $loaded = false;

    public function __construct(
        protected CustomerSubjectResolver $subjects,
        protected CustomerEmailHasher $emails,
        protected CustomerDataSourceRegistry $registry,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /** @inheritDoc */
    public function export(array $references, array $opportunityIds = [], #[\SensitiveParameter] ?string $email = null): array
    {
        $subject = $this->subject($references, $opportunityIds, $email);

        if ($subject->isEmpty() && $subject->getEmail() === null) {
            return [];
        }

        $items = [];

        foreach ($this->sources() as $id => $source) {
            try {
                foreach ($source->export($subject) as $item) {
                    // Two sources may say the same thing, such as a partner
                    // link the older rows and the customer records both hold.
                    $items[$item->getGroupId() . "\0" . $item->getItemId()] ??= $item;
                }
            } catch (Throwable $e) {
                $this->logger->error('A customer data export could not read one of its sources.', ['source' => $id, 'error' => get_class($e)]);

                throw new CustomerDataRequestFailedException('Siren could not read all of this customer\'s records. Try again in a moment.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }
        }

        return array_values($items);
    }

    /** @inheritDoc */
    public function erase(array $references, array $opportunityIds = [], #[\SensitiveParameter] ?string $email = null): CustomerErasureReport
    {
        $subject = $this->subject($references, $opportunityIds, $email);

        if ($subject->isEmpty() && $subject->getEmail() === null) {
            return CustomerErasureReport::nothingFound();
        }

        $outcomes = [];

        foreach ($this->sources() as $id => $source) {
            try {
                $outcome = $source->erase($subject);
            } catch (Throwable $e) {
                $outcome = CustomerErasureOutcome::failure('Siren could not finish erasing this customer. Send the request again to finish it.');
            }

            if ($outcome->hasFailed()) {
                $this->logger->error('A customer data erasure could not finish one of its sources.', ['source' => $id]);
            }

            $outcomes[] = $outcome;
        }

        $report = CustomerErasureReport::fromOutcomes($outcomes);

        if ($report->isComplete() && $report->getRemoved() === 0 && $report->getRetained() === 0 && $subject->getOpportunityIds() === [] && $subject->getCustomerIds() === []) {
            return new CustomerErasureReport(false, 0, $report->getRetained(), $report->getMessages(), [], $report->isComplete());
        }

        $this->events->broadcast(new CustomerDataErased($report->getUnlinkedCollaboratorIds(), count($subject->getOpportunityIds())));

        $this->logger->info('A customer\'s data was erased.', [
            'opportunities' => count($subject->getOpportunityIds()),
            'customers' => count($subject->getCustomerIds()),
            'removed' => $report->getRemoved(),
            'retained' => $report->getRetained(),
            'complete' => $report->isComplete(),
        ]);

        return $report;
    }

    /** @inheritDoc */
    public function storage(): string
    {
        return self::STORED_LOCALLY;
    }

    /**
     * @param list<\Siren\Customers\Core\Models\CustomerReference> $references
     * @param list<int> $opportunityIds
     */
    protected function subject(array $references, array $opportunityIds, #[\SensitiveParameter] ?string $email): \Siren\Customers\Core\Models\CustomerDataSubject
    {
        try {
            $subject = $this->subjects->resolve($references, $opportunityIds, $email === null ? [] : $this->emails->lookupHashes($email));
            // A source that finds its records by the exact email, such as
            // application answers, reads it here. It is never stored.
            $subject->setEmail($email);

            return $subject;
        } catch (DatastoreErrorException $e) {
            $this->logger->error('A customer data request could not look up the customer.', ['error' => get_class($e)]);

            throw new CustomerDataRequestFailedException('Siren could not look up this customer. Try again in a moment.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * @return array<string, CustomerDataSource>
     */
    protected function sources(): array
    {
        if (!$this->loaded) {
            $this->events->broadcast(new CustomerDataSourceRegistryInitiated($this->registry));
            $this->loaded = true;
        }

        $sources = [];

        foreach ($this->registry->getKeys() as $key) {
            $source = $this->registry->get($key);

            if ($source instanceof CustomerDataSource) {
                $sources[$key] = $source;
            }
        }

        return $sources;
    }
}
