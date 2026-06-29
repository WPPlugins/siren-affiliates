<?php

namespace Siren\Collaborators\Service\Rest\Middleware;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Interfaces\AliasGenerator;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;

class MutateCreateCollaboratorArguments implements Middleware
{
    protected ConfigDatastore $configDatastore;
    protected CollaboratorAliasGenerateService $idGenerator;
    protected LoggerStrategy $logger;

    public function __construct(AliasGenerator $idGenerator, ConfigDatastore $configs)
    {
        $this->idGenerator = $idGenerator;
        $this->configDatastore = $configs;
    }

    /**
     * Prepares the generator by setting the minimum length.
     */
    protected function prepareGenerator(): void
    {
        $this->idGenerator->setMinimumLength($this->getTrackingIdMinimumLength());
    }

    /**
     * Retrieves the minimum length for a collaborator ID from the config datastore.
     *
     * @return int The minimum length for a collaborator ID, or null if it should not be set
     */
    protected function getTrackingIdMinimumLength(): ?int
    {
        return $this
            ->configDatastore
            ->getConfigValue('collaborators','config','minimumTrackingIdLength');
    }

    /**
     * Generates a unique tracking ID and assigns it to the request parameter.
     *
     * Only generates a new tracking ID if one was not provided in the request.
     * This allows users to specify their own referral codes.
     *
     * @param Request $request The HTTP request to mutate with the generated tracking ID.
     * @return void
     * @throws RestException When the unique ID generation fails.
     */
    public function process(Request $request): void
    {
        // Skip generation if user provided a tracking ID
        if ($request->hasParam('trackingId') && !empty($request->getParam('trackingId'))) {
            return;
        }

        $this->prepareGenerator();
        try {
            $uniqueId = $this->idGenerator->generateUniqueAlias('tracking');
        } catch (DatastoreErrorException $e) {
            throw new RestException('Something went wrong when generating a unique ID.',[],500);
        }

        $request->setParam('trackingId', $uniqueId);
    }
}