<?php

namespace Siren\WordPress\Core\Services;

use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Auth\Interfaces\LoginUrlProvider;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Services\CollaboratorMappingService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use WP_User;

class WordPressCollaboratorService
{
    protected LoginUrlProvider $loginUrlProvider;
    protected MappingDatastore $mappingDatastore;
    protected EmailStrategy $emailStrategy;
    protected CanRender $render;
    protected CanResolvePaths $pathResolver;
    protected LoggerStrategy $logger;
    protected CollaboratorDatastore $collaborators;
    protected JwtService $jwt;
    protected CollaboratorMappingService $mappingService;

    public function __construct(
        CollaboratorDatastore $collaborators,
        LoggerStrategy        $loggerStrategy,
        CanResolvePaths       $pathResolver,
        CanRender             $render,
        EmailStrategy         $emailStrategy,
        MappingDatastore      $mappingDatastore,
        LoginUrlProvider      $loginUrlProvider,
        JwtService            $jwtStrategy,
        CollaboratorMappingService $mappingService
    )
    {
        $this->jwt = $jwtStrategy;
        $this->logger = $loggerStrategy;
        $this->pathResolver = $pathResolver;
        $this->render = $render;
        $this->mappingDatastore = $mappingDatastore;
        $this->loginUrlProvider = $loginUrlProvider;
        $this->emailStrategy = $emailStrategy;
        $this->collaborators = $collaborators;
        $this->mappingService = $mappingService;
    }

    /**
     * Sends a password reset email for multiple collaborators.
     *
     * @param mixed ...$ids The IDs of the collaborators to send the password reset email to.
     * @return void
     */
    public function sendRegistration(...$ids)
    {
        if(!get_option('users_can_register')){
            $this->logger->notice('Signup email skipped: WordPress user registration is disabled. Enable it in Settings > General > "Anyone can register".');
            return;
        }

        try {
            /** @var Collaborator[] $collaborators */
            $collaborators = $this->collaborators->findMultiple($ids);
            foreach ($collaborators as $collaborator) {
                $user = $this->getWpUserForCollaborator($collaborator);

                if (!$user) {
                    $this->sendAccountSetup($collaborator);
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Retrieves the WordPress user ID for the given collaborator.
     *
     * @param Collaborator $collaborator The collaborator object.
     * @return WP_User|null The WordPress user, or null if the user is not found.
     */
    public function getWpUserForCollaborator(Collaborator $collaborator): ?WP_User
    {
        try {
            $mapping = $this->getCollaboratorMapping($collaborator);

            if (!isset($mapping)) {
                $user = get_user_by('email', $collaborator->getEmail());
                if (!$user) {
                    return null;
                }

                $this->mappingService->mapCollaboratorToUser($collaborator, $user->ID);
            } else {
                $user = get_userdata($mapping->getExternalId());
            }

            return $user;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    /**
     * Retrieves the WordPress user ID for the given collaborator.
     *
     * @param User $user The collaborator object.
     * @return Collaborator|null The WordPress user, or null if the user is not found.
     */
    public function getCollaboratorForWpUser(User $user): ?Collaborator
    {
        try {
            $mapping = $this->getUserMapping($user);

            if (!isset($mapping)) {
                /** @var Collaborator $collaborator */
                $collaborator = $this->collaborators->findBy('email', $user->getEmail());

                $this->mappingService->mapCollaboratorToUser($collaborator, $user->getId());
            }else{
                $collaborator = $this->collaborators->find($mapping->getLocalId());
            }

            return $collaborator;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    private function getCollaboratorMapping(Collaborator $collaborator): ?Mapping
    {
        $id = $collaborator->getId();
        try {
            return $this->mappingDatastore->getByLocalId($id, 'collaborator', 'user');
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    private function getUserMapping(User $user): ?Mapping
    {
        $id = $user->getId();
        try {
            return $this->mappingDatastore->getByExternalId($id, 'user', 'collaborator');
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }


    protected function createRegistrationToken(Collaborator $collaborator): string
    {
        $now = new \DateTime();
        $builder = (new JwtPayloadBuilder())
            ->setSubject($collaborator->getId())
            ->setNotBefore($now)
            ->setIssuedAt($now)
            ->setIssuer('siren-wordpress-plugin')
            ->setExpirationTime((new \DateTime())->modify('+1 day'))
            ->set('action', 'register-account');

        return $this->jwt->encodeJwt($builder->build());
    }

    protected function sendAccountSetup(Collaborator $collaborator)
    {
        $registrationUrl = $this->loginUrlProvider->getRegistrationUrl();
        $registrationUrl = add_query_arg(['siren_collaborator_token' => $this->createRegistrationToken($collaborator)], $registrationUrl);

        try {
            $this->emailStrategy->send(
                [$collaborator->getEmail()],
                'Finish Setting Up Your Account',
                $this->render->render($this->pathResolver->getPath('wpl::public/templates/email/registration'), [
                    'registrationUrl' => $registrationUrl
                ]),
                ['Content-Type: text/html; charset=UTF-8']
            );
        } catch (EmailSendFailedException $e) {
            $this->logger->logException($e);
        } catch (TemplateNotFound $e) {
            $this->logger->logException($e);
        }
    }
}