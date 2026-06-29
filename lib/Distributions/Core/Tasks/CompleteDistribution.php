<?php

namespace Siren\Distributions\Core\Tasks;

use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Models\Distribution;

class CompleteDistribution implements Task, IsIdempotent
{
    public function __construct(
        public readonly Distribution $distribution,
    )
    {
    }
    public function idempotencyKey(): string
    {
        return $this->distribution::class . '__' . $this->distribution->getId() . '__complete';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 200;
    }

    /**
     * Retrieves the unique task identifier for distribution completion tasks.
     *
     * @return string The task ID 'siren_complete_distribution'.
     */
    public static function getId(): string
    {
        return 'siren_complete_distribution';
    }

    public function toPayload(): array
    {
        return ['distributionId' => $this->distribution->getId()];
    }

    public static function fromPayload(array $payload): static
    {
        /** @var Distribution $distribution */
        try {
            $distribution = InstanceProvider::get(DistributionDatastore::class)->find($payload['distributionId']);
        } catch (RecordNotFoundException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new TaskCreateFailedException('Distribution not found', 404, $e);
        } catch (DatastoreErrorException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new TaskCreateFailedException('Error retrieving distribution', 500, $e);
        } catch (DiException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new TaskCreateFailedException('Dependency injection error', 500, $e);
        }

        return new static($distribution);
    }
}
