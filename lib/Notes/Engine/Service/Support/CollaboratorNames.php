<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Collaborators' names in a sentence, as the sale rule notes keep them.
 */
class CollaboratorNames
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The collaborators' names in a sentence, in the order given. One whose
     * record cannot be read is named by its number.
     *
     * @param list<int> $ids
     */
    public function inASentence(array $ids): string
    {
        $names = [];

        foreach ($ids as $id) {
            $names[$id] = 'collaborator #' . $id;
        }

        try {
            foreach ($this->collaborators->findMultiple($ids) as $collaborator) {
                if ($collaborator instanceof Collaborator && isset($names[$collaborator->getId()])) {
                    $names[$collaborator->getId()] = $this->nameOf($collaborator);
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        $names = array_values($names);
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names) . ' and ' . $last;
    }

    protected function nameOf(Collaborator $collaborator): string
    {
        $name = trim((string) $collaborator->getFullName());

        return $name !== '' ? $name : (string) ($collaborator->getEmail() ?? 'collaborator #' . $collaborator->getId());
    }
}
