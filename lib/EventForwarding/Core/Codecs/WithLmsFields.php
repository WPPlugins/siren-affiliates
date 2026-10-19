<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\LMS\Core\Models\Educator;

/**
 * Reads and writes the parts the course events share: a record named by id,
 * such as `{ "id": 7 }`, and the list of educators.
 *
 * An educator is `{ "id": 3, "collaboratorId": 12 }`. The id is the
 * platform's user id for the course author. collaboratorId is the
 * collaborator the site matched that user to, or null when it matched none.
 * Cloud reads the collaborator from its own records.
 *
 * The student and educator ids are user ids on the site. From a connected
 * site they are WordPress user ids, which Cloud looks up as `wordpress_user`
 * in the site's Property, never as a Cloud account (see
 * {@see ForwardedBinding::userType()}).
 *
 * @property CollaboratorDatastore $collaborators
 */
trait WithLmsFields
{
    /** The most educators one course event may name. */
    public const MAX_EDUCATORS = 100;

    /**
     * @return array{id: int}
     */
    protected function encodeRecord(int $id): array
    {
        return ['id' => $id];
    }

    /**
     * @throws InvalidEventPayloadException
     */
    protected function decodeRecordId(WirePayloadReader $reader, string $field): int
    {
        $record = $reader->object($field);
        $record->refuseUnknown(['id']);

        return $record->wholeNumber('id', 1);
    }

    /**
     * @param Educator[] $educators
     * @return array<int, array{id: int, collaboratorId: int|null}>
     */
    protected function encodeEducators(array $educators): array
    {
        return array_map(fn(Educator $educator) => [
            'id' => $educator->getId(),
            'collaboratorId' => $educator->getCollaborator()?->getId(),
        ], array_values($educators));
    }

    /**
     * @return Educator[]
     * @throws InvalidEventPayloadException
     * @throws EventReferenceNotFoundException When a named collaborator does not exist here.
     */
    protected function decodeEducators(WirePayloadReader $reader, string $field, ?int $propertyId = null): array
    {
        $educators = [];

        foreach ($reader->listOfObjects($field, self::MAX_EDUCATORS) as $educator) {
            $educator->refuseUnknown(['id', 'collaboratorId']);
            $id = $educator->wholeNumber('id', 1);
            $collaboratorId = $educator->nullableWholeNumber('collaboratorId', 1);

            $educators[] = new Educator(
                $id,
                $collaboratorId === null ? null : $this->findCollaborator($collaboratorId, $educator->pathOf('collaboratorId')),
                ForwardedBinding::userType($propertyId)
            );
        }

        return $educators;
    }

    /**
     * @throws EventReferenceNotFoundException
     */
    protected function findCollaborator(int $collaboratorId, string $path): Collaborator
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            $collaborator = null;
        }

        if (!$collaborator instanceof Collaborator) {
            throw new EventReferenceNotFoundException(\esc_html($path), "No collaborator with the id $collaboratorId exists.");
        }

        return $collaborator;
    }
}
