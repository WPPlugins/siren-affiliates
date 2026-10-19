<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Services\PayoutBulkActionService;
use Siren\Fulfillments\Service\Providers\PayoutsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Services\CsvWriter;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Services\OwnerScopeService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for exporting payouts as CSV and marking them as paid.
 *
 * Endpoint: POST /payouts/export
 *
 * Request body:
 * - ids: Array of payout IDs to export. Positive whole numbers, at most 10,000.
 *   A longer list is refused with a 400 before anything is read or changed.
 * - markAsPaid: Boolean whether to mark payouts as paid (default: true)
 *
 * Response:
 * - success: boolean
 * - csv: string containing CSV data
 * - filename: suggested filename
 * - exported: number of payouts exported
 * - marked: number of payouts marked as paid
 *
 * Examples:
 * - POST /payouts/export {"ids": [1, 2, 3]}
 * - POST /payouts/export {"ids": [1, 2, 3], "markAsPaid": false}
 */
class ExportPayouts implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** Payouts loaded, written and marked at a time. */
    protected const BATCH_SIZE = 500;

    protected const CSV_HEADER = [
        'Payout ID',
        'Collaborator Email',
        'Collaborator Name',
        'Collaborator ID',
        'Currency',
        'Value',
    ];

    protected PayoutsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PayoutDatastore $payoutDatastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected FloatToIntPriceAdapter $priceAdapter;
    protected PayoutBulkActionService $bulkActionService;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                              $response,
        PayoutsServiceConfigurationProvider   $config,
        PayoutDatastore                       $payoutDatastore,
        CollaboratorDatastore                 $collaboratorDatastore,
        FloatToIntPriceAdapter                $priceAdapter,
        PayoutBulkActionService               $bulkActionService,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->payoutDatastore = $payoutDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->priceAdapter = $priceAdapter;
        $this->bulkActionService = $bulkActionService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Exports the specified payouts as CSV and optionally marks them as paid.
     *
     * The caller gets one file however many payouts it names, up to
     * {@see Limits::MAX_EXPORT_IDS}. The work is done a batch at a time so
     * memory does not grow with the selection: each batch is loaded with one
     * query for its payouts and one for their collaborators, written to a
     * temporary stream, and dropped. Only the CSV text and the list of ids
     * live for the whole request.
     *
     * Nothing is marked as paid until the whole file is built, so a failure
     * while building it leaves every payout as it was.
     *
     * @param Request $request The HTTP request containing payout IDs
     * @return Response Response with CSV data and export stats
     */
    public function getResponse(Request $request): Response
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->getParam('ids'))));
        $markAsPaid = $this->shouldMarkAsPaid($request);
        $ownerScope = new OwnerScopeService($this->collaboratorDatastore);
        $user = $request->getUser();
        $writer = new CsvWriter();

        // Spills to disk past two megabytes, so a large export does not sit
        // in memory twice while it is being built.
        $csv = fopen('php://temp/maxmemory:2097152', 'w+');
        if ($csv === false) {
            $this->response->setError('Something went wrong when preparing the export.', 500);

            return $this->response;
        }

        fwrite($csv, $writer->row(self::CSV_HEADER));

        $exportedIds = [];
        $heldIds = [];

        try {
            foreach (array_chunk($ids, self::BATCH_SIZE) as $batch) {
                $payouts = [];

                foreach ($this->loadPayouts($batch) as $payout) {
                    // A collaborator session exports only its own payouts. Someone
                    // else's id is skipped exactly like an id that does not exist.
                    if ($user === null || !$ownerScope->ownsRecordOf($user, $payout->getCollaboratorId())) {
                        continue;
                    }

                    // A store credit payout a store's migration brought
                    // waits for an org admin to approve the store's imported
                    // store credit. It is never exported for payment or
                    // marked paid before.
                    if ($payout->getHeldForProperty() !== null) {
                        $heldIds[] = $payout->getId();
                        continue;
                    }

                    $payouts[] = $payout;
                }

                $collaborators = $this->loadCollaborators($payouts);

                foreach ($payouts as $payout) {
                    fwrite($csv, "\n" . $writer->row(
                        $this->buildPayoutRow($payout, $collaborators[$payout->getCollaboratorId()] ?? null)
                    ));
                    $exportedIds[] = $payout->getId();
                }
            }
        } catch (DatastoreErrorException $e) {
            fclose($csv);
            $this->response->setError('Something went wrong when building the export. No payout was changed.', 500);

            return $this->response;
        }

        if ($exportedIds === []) {
            fclose($csv);
            $this->response->setJson([
                'success' => true,
                'csv' => '',
                'filename' => 'payouts_export.csv',
                'exported' => 0,
                'marked' => 0,
            ] + $this->heldNotice($heldIds))->setStatus(200);

            return $this->response;
        }

        rewind($csv);
        $contents = (string) stream_get_contents($csv);
        fclose($csv);

        // Mark as paid if requested. The status write, datePaid stamp, per-record
        // already-paid guard, and PayoutPaid broadcast are owned by
        // PayoutBulkActionService so this side-effect matches the bulk endpoint.
        $marked = 0;
        if ($markAsPaid) {
            foreach (array_chunk($exportedIds, self::BATCH_SIZE) as $batch) {
                $marked += $this->bulkActionService->apply('markPaid', $batch);
            }
        }

        $this->response->setJson([
            'success' => true,
            'csv' => $contents,
            'filename' => 'payouts_export_' . gmdate('Y-m-d_His') . '.csv',
            'exported' => count($exportedIds),
            'marked' => $marked,
        ] + $this->heldNotice($heldIds))->setStatus(200);

        return $this->response;
    }

    /**
     * Which payouts were left out because they are held, and why.
     *
     * @param int[] $heldIds
     * @return array<string, mixed>
     */
    protected function heldNotice(array $heldIds): array
    {
        if ($heldIds === []) {
            return [];
        }

        return [
            'held' => $heldIds,
            'heldReason' => 'These payouts came with a store\'s migration and wait for an org admin to approve that store\'s imported store credit under Connected sites, so they were not exported or marked paid.',
        ];
    }

    /**
     * Loads one batch of payouts with a single query, in the order the ids
     * were given. Ids that match nothing in the caller's organization are
     * left out.
     *
     * @param int[] $ids
     * @return Payout[]
     * @throws DatastoreErrorException
     */
    protected function loadPayouts(array $ids): array
    {
        try {
            /** @var Payout[] $found */
            $found = $this->payoutDatastore->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
            ]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $byId = [];
        foreach ($found as $payout) {
            $byId[$payout->getId()] = $payout;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    /**
     * Loads the collaborators one batch of payouts belongs to, with a single
     * query, keyed by collaborator id.
     *
     * @param Payout[] $payouts
     * @return array<int, Collaborator>
     * @throws DatastoreErrorException
     */
    protected function loadCollaborators(array $payouts): array
    {
        $ids = array_values(array_unique(array_map(fn(Payout $payout) => $payout->getCollaboratorId(), $payouts)));

        if ($ids === []) {
            return [];
        }

        try {
            /** @var Collaborator[] $found */
            $found = $this->collaboratorDatastore->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
            ]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $byId = [];
        foreach ($found as $collaborator) {
            $byId[(int) $collaborator->getId()] = $collaborator;
        }

        return $byId;
    }

    /**
     * Whether this request marks the exported payouts as paid. Defaults to
     * true, and the middleware and the handler must agree on the answer.
     */
    protected function shouldMarkAsPaid(Request $request): bool
    {
        return (bool) ($request->getParam('markAsPaid') ?? true);
    }

    /**
     * Builds a single CSV row from a payout.
     *
     * The shared writer neutralizes any cell a spreadsheet would run as a
     * formula. Collaborator names and emails come from outside the org.
     *
     * @param Payout $payout The payout model
     * @param Collaborator|null $collaborator Its collaborator, or null when that record is gone
     * @return array<string|int|float|null> CSV row data
     */
    protected function buildPayoutRow(Payout $payout, ?Collaborator $collaborator): array
    {
        if ($collaborator === null) {
            return [
                $payout->getId(),
                '<deleted>',
                '<deleted>',
                $payout->getCollaboratorId(),
                $payout->getCurrency(),
                $this->priceAdapter->toFloat($payout->getValue()),
            ];
        }

        return [
            $payout->getId(),
            $collaborator->getEmail(),
            $collaborator->getFullName(),
            $collaborator->getId(),
            $payout->getCurrency(),
            $this->priceAdapter->toFloat($payout->getValue()),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/export';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        // The export marks its payouts as paid unless told not to, so the
        // default call is a write and needs the Update grant. Read alone only
        // covers an export that changes nothing.
        $action = $this->shouldMarkAsPaid($request) ? ActionTypes::Update : ActionTypes::Read;

        return [
            $this->createAuthMiddlewareFromCurrentContext($action, Payout::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the ExportPayouts endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            // One export is one file, so the list is capped where the file
            // would stop being something a person opens.
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => IsListOf::ofIds(Limits::MAX_EXPORT_IDS)),
            'markAsPaid' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Boolean)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
