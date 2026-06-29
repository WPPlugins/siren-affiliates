<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Course;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

class CourseAdminService
{
    protected CanRender $render;
    protected CollaboratorDatastore $collaborators;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected CanResolveUrls $urlResolver;

    public function __construct(CanResolveUrls $urlResolver, CanRender $render, CollaboratorDatastore $collaborators, MappingDatastore $mappings, LoggerStrategy $loggerStrategy)
    {
        $this->urlResolver = $urlResolver;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
        $this->collaborators = $collaborators;
        $this->render = $render;
    }

    protected function handleSave($postId)
    {
        try {
            $course = new LLMS_Course($postId);
            $instructor = Arr::first($course->get_instructors());
            $instructorId = Arr::get($instructor, 'id');

            if (!$instructorId) {
                return;
            }

            $this->mappings->deleteWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $postId],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'llms_product'],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]);

            /** @var Collaborator $collaborator */
            try {
                $mapping = $this->mappings->getByExternalId($instructorId, 'user', 'collaborator');
                $collaborator = $this->collaborators->find($mapping->getLocalId());
            } catch (RecordNotFoundException $e) {
                return;
            }

            // Create new alias
            $this->mappings->create([
                'externalId' => $postId,
                'externalType' => 'llms_product',
                'localType' => 'collaborator',
                'localId' => $collaborator->getId()
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_action('save_post_course', fn($postId) => $this->handleSave($postId));
    }
}