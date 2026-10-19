<?php

namespace Siren\Core\Packages\Interfaces;

/**
 * A build that keeps no Siren records of its own, such as the Siren Cloud
 * connector. Its composition root chooses no database storage for them, so
 * the build reads and writes every record in Siren Cloud from the first
 * request, connected yet or not. Until it connects it sends Cloud nothing:
 * reads answer with nothing and log nothing, and writes are refused with a
 * message to connect first. It never falls back to tables the build does
 * not have.
 *
 * @see \Siren\CloudDatastores\Service\Services\RemoteOnlyDatastoresGate
 */
interface RemoteStorageOnly extends Composition
{
    /**
     * The bindings that make every datastore read Siren Cloud, which the
     * application makes before any loader asks for them: each concrete
     * class mapped to the abstract it answers for.
     *
     * @return array<class-string, class-string>
     */
    public function getRemoteStorageBindings(): array;
}
