<?php

namespace Siren\Notes\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Notes\Service\Services\RecordChainBuilder;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Transactions\Core\Models\Transaction;

/**
 * GET endpoint for the chain behind an engagement, conversion, obligation or
 * transaction: the opportunity, the engagements that competed for it, and
 * what each led to.
 *
 * Endpoint: GET /notes/chain
 *
 * Query parameters:
 * - recordType: engagement, conversion, obligation or transaction.
 * - recordId: The id of that record.
 *
 * The response is built by {@see RecordChainBuilder}, which describes its
 * shape, its caps and how it decides which path won. It carries ids and
 * display data only, and the reason on a losing path is the newest near-miss
 * note linked to it.
 *
 * Who may call it
 *  - The caller needs the read permission of the record type the screen shows,
 *    and of notes, since the reasons are notes. The chain also draws on
 *    engagements, conversions, obligations, transactions, payouts and the
 *    opportunity.
 *    Without engagement, conversion or opportunity read it answers an empty
 *    chain. Without transaction, obligation or payout read it leaves those out.
 *  - A collaborator session is refused. The chain shows the other
 *    collaborators who competed for the sale, which a collaborator never sees.
 *  - A record outside the current org, or one that does not exist, answers 404.
 */
class GetRecordChain implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** @var array<string, class-string> The model whose read permission guards each record type. */
    protected const MODELS = [
        RecordChainBuilder::TYPE_ENGAGEMENT => Engagement::class,
        RecordChainBuilder::TYPE_CONVERSION => Conversion::class,
        RecordChainBuilder::TYPE_OBLIGATION => Obligation::class,
        RecordChainBuilder::TYPE_TRANSACTION => Transaction::class,
    ];

    protected CurrentContextResolverStrategy $currentContextResolver;

    public function __construct(
        protected NotesServiceConfigurationProvider $config,
        protected Response $response,
        protected RecordChainBuilder $builder,
        protected LoggerStrategy $logger,
        protected OwnerAccessMiddlewareFactory $ownerAccess,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $chain = $this->builder->build((string) $request->getParam('recordType'), (int) $request->getParam('recordId'), $this->readableTypes($request));

            $this->response->setJson($chain)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
        }

        return $this->response;
    }

    /**
     * The record types the caller may read, of those the chain draws on. The
     * chain leaves out what they may not read.
     *
     * @return list<string>
     */
    protected function readableTypes(Request $request): array
    {
        $models = [...self::MODELS, 'payout' => Payout::class, 'opportunity' => Opportunity::class];
        $readable = [];

        foreach ($models as $type => $model) {
            try {
                $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, $model)->process($request);
                $readable[] = $type;
            } catch (AuthorizationException $e) {
                // The caller may not read this type.
            }
        }

        return $readable;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/chain';
    }

    public function getMiddleware(Request $request): array
    {
        $model = self::MODELS[(string) $request->getParam('recordType')] ?? Engagement::class;

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, $model),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Note::class),
            new ValidationMiddleware($this),
            // A collaborator session never sees who else competed for a sale.
            $this->ownerAccess->orgWideOnly(),
        ];
    }

    /**
     * @return array<string, ValidationSet>
     */
    public function getValidations(): array
    {
        return [
            'recordType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(RecordChainBuilder::TYPES)),
            'recordId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
