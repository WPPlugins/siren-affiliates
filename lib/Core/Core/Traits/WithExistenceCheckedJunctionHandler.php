<?php

namespace Siren\Core\Core\Traits;

use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;

/**
 * The framework's junction handler, with one rule added: a binding is only
 * written between two records that exist in the caller's scope.
 *
 * The framework's bind() writes the junction row for whatever two numbers it
 * is given. A bulk "add to program" with ids that were never collaborators
 * wrote a binding row for each one and announced each as a new program
 * member, which is where activity notes for nonexistent collaborators came
 * from. The same gap let an id from another organization be bound.
 *
 * Both sides are looked up through their own datastore's find(), so the check
 * carries the tenant and property scope of any other read. A missing side
 * raises {@see RecordNotFoundException} before anything is written.
 */
trait WithExistenceCheckedJunctionHandler
{
    use WithDatabaseJunctionHandler {
        bind as private bindWithoutExistenceCheck;
    }

    /**
     * @inheritDoc
     * @throws RecordNotFoundException When either record is missing or out of scope.
     */
    public function bind(string $resource, int $id, int $bindingId): void
    {
        $context = $this->getContextforResource($resource);

        $this->assertRecordExists($context, $id);
        $this->assertRecordExists($this->getOppositeContext($context), $bindingId);

        $this->bindWithoutExistenceCheck($resource, $id, $bindingId);
    }

    /**
     * @throws RecordNotFoundException
     */
    private function assertRecordExists(JunctionContextProvider $context, int $id): void
    {
        $datastore = $context->getDatastore();

        if ($id <= 0) {
            throw new RecordNotFoundException(\esc_html('The ' . $context->getResource() . ' to bind does not exist.'));
        }

        $datastore->find($id);
    }
}
