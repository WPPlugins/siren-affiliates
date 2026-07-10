<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Services\MappingSetService;

/**
 * Syncs LearnDash course authors with Siren collaborator mappings.
 *
 * When a LearnDash course is saved, the course post author is looked up in the
 * user-to-collaborator mapping table and linked to the course. This enables
 * instructor royalty programs where the course creator earns commissions on sales.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Services\CourseAdminService
 */
class CourseAdminService
{
    protected CollaboratorDatastore $collaborators;
    protected MappingDatastore $mappings;
    protected MappingSetService $mappingSet;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorDatastore $collaborators,
        MappingDatastore      $mappings,
        MappingSetService     $mappingSet,
        LoggerStrategy        $loggerStrategy
    ) {
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
        $this->mappingSet = $mappingSet;
        $this->collaborators = $collaborators;
    }

    /**
     * Syncs the course author as the linked collaborator for the given course.
     *
     * @param int $postId The LearnDash course post ID.
     * @return void
     */
    protected function handleSave(int $postId): void
    {
        try {
            $course = get_post($postId);

            if (!$course || $course->post_type !== 'sfwd-courses') {
                return;
            }

            $authorId = (int) $course->post_author;

            if (!$authorId) {
                return;
            }

            $newMapping = [];
            try {
                $mapping = $this->mappings->getByExternalId($authorId, 'user', 'collaborator');
                $newMapping = [[
                    'externalId' => $postId,
                    'externalType' => 'ld_course',
                    'localType' => 'collaborator',
                    'localId' => $mapping->getLocalId(),
                ]];
            } catch (RecordNotFoundException $e) {
                // Course author is not (or no longer is) a Siren collaborator — fall through to
                // replaceSet([]) below, which clears any prior mapping for this course.
            }

            $this->mappingSet->replaceSet(
                [
                    ['column' => 'externalId', 'operator' => '=', 'value' => $postId],
                    ['column' => 'externalType', 'operator' => '=', 'value' => 'ld_course'],
                    ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ],
                $newMapping
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init(): void
    {
        add_action('save_post_sfwd-courses', fn(int $postId) => $this->handleSave($postId));
    }
}
