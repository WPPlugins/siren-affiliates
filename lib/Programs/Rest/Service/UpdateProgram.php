<?php

namespace Siren\Programs\Rest\Service;

use Siren\Validations\Core\IsStoredAmount;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Service\Rest\Services\ValidatesProgramFields;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Rest\Validations\KeysAreAny;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Programs\Rest\Service\Services\ProgramFromRequestService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Events\EngagementTypeValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Programs\Rest\Service\Services\ChosenPostConversionActions;
use Siren\Programs\Core\Events\ProgramSettingsChanged;
use Siren\Programs\Service\Services\ProgramSettingsSnapshot;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

class UpdateProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    //TODO: REFACTOR THIS AND CREATENEWPROGRAM SO THE CODE IS NOT REPEATED.
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ValidatesProgramFields;

    protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware;
    protected ChosenPostConversionActions $chosenActions;
    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected HasSession $currentSessionProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected IncentiveStorageService $incentiveStorageService;
    protected IncentiveResolverStorageService $incentiveResolverStorageService;
    protected CurrencyProviderService $currencyProviderService;
    protected ProgramFromRequestService $programFromRequestService;
    protected EngagementTriggerStrategyProviderService $engagementStrategyProviderService;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected CollaboratorDatastore $collaborators;
    protected ProgramSettingsSnapshot $settings;

    /**
     * The program's settings as they were before the save, read for the edit note.
     *
     * @var array<string, string>|null
     */
    protected ?array $settingsBefore = null;

    public function __construct(
        Response                                 $response,
        ProgramsServiceConfigurationProvider     $config,
        ProgramDatastore                         $programDatastore,
        ProgramAdapter                           $adapter,
        LoggerStrategy                           $logger,
        IncentiveStorageService                  $incentiveStorageService,
        IncentiveResolverStorageService          $incentiveResolverStorageService,
        CurrencyProviderService                  $currencyProviderService,
        ProgramFromRequestService                $programFromRequestService,
        EngagementTriggerStrategyProviderService $engagementStrategyProviderService,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        CollaboratorDatastore $collaborators,
        RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        ChosenPostConversionActions $chosenActions,
        ProgramSettingsSnapshot $settings
    )
    {
        $this->settings = $settings;
        $this->chosenActions = $chosenActions;
        $this->capabilityMiddleware = $capabilityMiddleware;
        $this->references = $references;
        $this->collaborators = $collaborators;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->programFromRequestService = $programFromRequestService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->engagementStrategyProviderService = $engagementStrategyProviderService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $programDatastore;
        $this->adapter = $adapter;
        $this->currencyProviderService = $currencyProviderService;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveValidations(string $incentiveType): array
    {
        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverValidations(string $incentiveResolverType): array
    {
        $event = new IncentiveResolverValidationsInitiated($incentiveResolverType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * The currency the program being updated already pays in, or null when
     * the program cannot be read. The amount is then checked as money in
     * hundredths, and the update itself answers 404.
     */
    protected function currentUnits(Request $request): ?string
    {
        $id = IsWholeNumber::parse($request->getParam('id'));

        if ($id === null) {
            return null;
        }

        try {
            /** @var ProgramDatastore $datastore */
            $datastore = $this->datastore;
            /** @var Program $program */
            $program = $datastore->find($id);

            return $program->getUnits();
        } catch (DatastoreErrorException $e) {
            return null;
        }
    }

    /**
     * Builds the request-aware validation for the incentiveResolverType field.
     *
     * The strict registry check (IsAny of the registered resolver ids) rejects
     * programs persisted with a legacy/migrated resolver id such as 'percentage'
     * or 'flatRate' — even when the caller never touched the field and merely
     * echoed the stored value back, which froze editing on those programs. There
     * is no safe 1:1 mapping from those legacy ids to a modern winner-selection
     * resolver (mapping one would silently change payout behaviour), so instead
     * the current stored value is permitted as-is. Any value that DIFFERS from
     * the stored one must still be a registered resolver id.
     *
     * @param Request $request
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverTypeValidations(Request $request): array
    {
        $allowed = $this->incentiveResolverStorageService->getKeys();

        /** @var ProgramDatastore $datastore */
        $datastore = $this->datastore;

        try {
            // This runs while the middleware list is built, before the id is
            // validated, so the id may be anything the route pattern allows.
            $id = IsWholeNumber::parse($request->getParam('id'));

            if ($id !== null) {
                /** @var Program $program */
                $program = $datastore->find($id);
                $current = $program->getIncentiveResolverType();

                if ($current !== '' && !in_array($current, $allowed, true)) {
                    $allowed[] = $current;
                }
            }
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            // RecordExistsMiddleware surfaces the 404; fall back to strict keys.
        }

        return [
            'incentiveResolverType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($allowed)),
        ];
    }

    /**
     * @return ValidationSet[]
     */
    protected function getEngagementTypeResolverValidations(array $engagementTypes): array
    {
        $event = new EngagementTypeValidationsInitiated($engagementTypes, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        // A fixed payout is in the currency the request names, or, when the
        // request leaves the currency alone, the one the program already has.
        $payoutLimit = fn(int $minimum) => (new IsStoredAmount(
            $this->currencyProviderService,
            fn(Request $request) => self::textOrEmpty($request->getParam('units')) ?: $this->currentUnits($request),
            $minimum
        ))->nullable();

        return array_merge($this->programFieldValidations(false, fn() => $this->engagementStrategyProviderService->getKeys(), $payoutLimit), [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'incentiveType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->incentiveStorageService->getKeys())),
            // incentiveResolverType is validated request-aware in getMiddleware so
            // an unchanged legacy id (e.g. 'percentage', 'flatRate') can round-trip.
            // @see \Siren\Programs\Rest\Service\UpdateProgram::getIncentiveResolverTypeValidations
            'units' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->currencyProviderService->getCurrencyIdentifiers())),
            //TODO: UPDATE THIS VALIDATION TO CHECK FROM A REGISTRY OF STATUSES.
            'status' => (new ValidationSet())->addValidation(fn() => new IsOneOf(['active', 'inactive', 'draft', 'deleted'])),
        ]);
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->programFromRequestService->getProgramAttributes($request);
    }

    /**
     * Override UpdateController::getResponse to return the updated record in the response body.
     * The base trait only sets status 200 without a body, which causes frontend JSON parse errors.
     *
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        try {
            // What the program was, so the edit note can say what changed.
            $this->settingsBefore = $this->settings->take((int) $request->getParam('id'));

            $attributes = $this->buildAttributes($request);

            // Updating a record when there's nothing to update throws an exception.
            // This ensures that the request continues even if nothing updates.
            if (!empty($attributes)) {
                $this->datastore->update($request->getParam('id'), $this->buildAttributes($request));
            }

            // Fetch and return the updated record
            $record = $this->datastore->find($request->getParam('id'));
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response
                ->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response
                ->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            // Customer filters belong to Plus. Saving a program stays open to
            // every plan, so the gate applies only when the request sets them.
            ...$this->capabilityMiddleware->whenFieldFilled($request, 'engagementFilters', Capabilities::CustomerSuppressionFilters),
            // An action from a higher plan, such as binding the winning
            // collaborator to the customer for life, is refused when this
            // save turns it on. One the program already runs is not, so a
            // program that moved down a plan can still be saved.
            $this->capabilityMiddleware->forChoices(fn(Request $request): array => $this->chosenActions->newlyChosen($request, (int) $request->getParam('id'))),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Program::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Program::class, [
                'collaboratorIds' => $this->collaborators,
            ]),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this->getIncentiveResolverTypeValidations($request)),
            new ValidationMiddleware($this->getIncentiveValidations(self::textOrEmpty($request->getParam('incentiveType')))),
            new ValidationMiddleware($this->getIncentiveResolverValidations(self::textOrEmpty($request->getParam('incentiveResolverType')))),
            new ValidationMiddleware($this->getEngagementTypeResolverValidations(is_array($request->getParam('engagementTypes')) ? $request->getParam('engagementTypes') : []))
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Update, $request, $response), $this->event)),
            // After those listeners, so the program is read as it now is.
            new OnSuccess(new EventInterceptor(fn() => $this->settingsChanged((int) $request->getParam('id')), $this->event)),
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor
        ];
    }

    /**
     * What the save changed. When the program could not be read before or
     * after, there is nothing to compare, and the event holds two empty lists.
     */
    protected function settingsChanged(int $programId): ProgramSettingsChanged
    {
        $before = $this->settingsBefore;
        $this->settingsBefore = null;
        $after = $before === null ? null : $this->settings->take($programId);

        return $before === null || $after === null
            ? new ProgramSettingsChanged($programId, [], [])
            : new ProgramSettingsChanged($programId, $before, $after);
    }
}