<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Events\RuleTriggerRecordReadersInitiated;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecords;
use Siren\RuleTriggers\Core\Registries\RuleTriggerRecordReaderRegistry;
use Siren\Utilities\Core\Traits\FillsPieceRegistryOnce;

/**
 * The record types trigger settings can name, from every module that adds
 * one.
 *
 * It is the one `RuleTriggerRecords` binding. It fills a
 * {@see \Siren\RuleTriggers\Core\Registries\RuleTriggerRecordReaderRegistry}
 * the first time it's asked, by broadcasting
 * {@see \Siren\RuleTriggers\Core\Events\RuleTriggerRecordReadersInitiated}
 * through the shared fill guard
 * ({@see \Siren\Utilities\Core\Traits\FillsPieceRegistryOnce}, with no core
 * ids, since the four built-in types need no reader).
 *
 * Contract:
 * - {@see supports()}: true for a type with a registered reader. Any other
 *   type is {@see StoredRuleTriggerRecords}'s to answer (`program`,
 *   `product`, and `distributor` and `property` where the build has them).
 * - {@see unknown()}: the registered reader's answer for its type. Any other
 *   type is {@see StoredRuleTriggerRecords}'s, which gives every id back for
 *   a type nobody looks up, so an id is never stored unchecked.
 * - A registered reader wins over a built-in type of the same name.
 * - A reader's {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException}
 *   reaches the caller.
 * - A handler that throws while the registry fills is logged once at error,
 *   "A module failed while registering its record readers, so no setting
 *   that names records can be checked.", with the exception, and the throw
 *   reaches the caller. Without the log, every save with a records setting
 *   would answer 500 with nothing to name the broken module. The next
 *   lookup fills again.
 * - An empty id list reads nothing and answers an empty list.
 */
class RegisteredRuleTriggerRecords implements RuleTriggerRecords
{
    use FillsPieceRegistryOnce;

    protected RuleTriggerRecordReaderRegistry $registry;

    public function __construct(
        protected StoredRuleTriggerRecords $stored,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
        $this->registry = new RuleTriggerRecordReaderRegistry();
    }

    /** @inheritDoc */
    public function supports(string $recordType): bool
    {
        return $this->filled()->get($recordType) !== null || $this->stored->supports($recordType);
    }

    /** @inheritDoc */
    public function unknown(string $recordType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $reader = $this->filled()->get($recordType);

        return $reader !== null ? $reader->unknown($ids) : $this->stored->unknown($recordType, $ids);
    }

    protected function filled(): RuleTriggerRecordReaderRegistry
    {
        $this->fillOnce();

        return $this->registry;
    }

    protected function fill(): void
    {
        $registry = new RuleTriggerRecordReaderRegistry();

        try {
            $this->events->broadcast(new RuleTriggerRecordReadersInitiated($registry));
        } catch (\Throwable $exception) {
            $this->logger->error(
                'A module failed while registering its record readers, so no setting that names records can be checked.',
                ['exception' => $exception]
            );

            throw $exception;
        }

        $this->registry = $registry;
    }

    protected function registryName(): string
    {
        return 'rule trigger record reader';
    }

    /** @return list<string> */
    protected function coreIds(): array
    {
        return [];
    }

    /** @return list<string> */
    protected function registeredIds(): array
    {
        return $this->registry->registered();
    }
}
