<?php

namespace Siren\Fulfillments\Service\Rest;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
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
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Service\Providers\PayoutsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for exporting payouts as CSV and marking them as paid.
 *
 * Endpoint: POST /payouts/export
 *
 * Request body:
 * - ids: Array of payout IDs to export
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

    protected PayoutsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PayoutDatastore $payoutDatastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected FloatToIntPriceAdapter $priceAdapter;
    protected DateFormatterService $dateFormatterService;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                              $response,
        PayoutsServiceConfigurationProvider   $config,
        PayoutDatastore                       $payoutDatastore,
        CollaboratorDatastore                 $collaboratorDatastore,
        FloatToIntPriceAdapter                $priceAdapter,
        DateFormatterService                  $dateFormatterService,
        EventStrategy                         $event,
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
        $this->dateFormatterService = $dateFormatterService;
        $this->event = $event;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Exports the specified payouts as CSV and optionally marks them as paid.
     *
     * @param Request $request The HTTP request containing payout IDs
     * @return Response Response with CSV data and export stats
     */
    public function getResponse(Request $request): Response
    {
        $ids = $request->getParam('ids');
        $markAsPaid = $request->getParam('markAsPaid') ?? true;

        $payouts = [];
        foreach ($ids as $id) {
            try {
                /** @var Payout $payout */
                $payout = $this->payoutDatastore->find((int) $id);
                $payouts[] = $payout;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent payouts
            }
        }

        if (empty($payouts)) {
            $this->response->setJson([
                'success' => true,
                'csv' => '',
                'filename' => 'payouts_export.csv',
                'exported' => 0,
                'marked' => 0,
            ])->setStatus(200);

            return $this->response;
        }

        // Build CSV
        $rows = $this->buildCsvRows($payouts);
        $csv = $this->formatCsvOutput($rows);

        // Mark as paid if requested
        $marked = 0;
        if ($markAsPaid) {
            $marked = $this->markPayoutsAsPaid($payouts);
        }

        // Generate filename
        $filename = 'payouts_export_' . gmdate('Y-m-d_His') . '.csv';

        $this->response->setJson([
            'success' => true,
            'csv' => $csv,
            'filename' => $filename,
            'exported' => count($payouts),
            'marked' => $marked,
        ])->setStatus(200);

        return $this->response;
    }

    /**
     * Builds CSV rows from payout data.
     *
     * @param Payout[] $payouts Array of payout models
     * @return array<array<string|int|float>> CSV rows
     */
    protected function buildCsvRows(array $payouts): array
    {
        $rows = [];

        // Header row
        $rows[] = [
            'Payout ID',
            'Collaborator Email',
            'Collaborator Name',
            'Collaborator ID',
            'Currency',
            'Value',
        ];

        // Data rows
        foreach ($payouts as $payout) {
            $rows[] = $this->buildPayoutRow($payout);
        }

        return $rows;
    }

    /**
     * Builds a single CSV row from a payout.
     *
     * @param Payout $payout The payout model
     * @return array<string|int|float> CSV row data
     */
    protected function buildPayoutRow(Payout $payout): array
    {
        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->find($payout->getCollaboratorId());
            return [
                $payout->getId(),
                $collaborator->getEmail(),
                $collaborator->getFullName(),
                $collaborator->getId(),
                $payout->getCurrency(),
                $this->priceAdapter->toFloat($payout->getValue()),
            ];
        } catch (RecordNotFoundException $e) {
            return [
                $payout->getId(),
                '<deleted>',
                '<deleted>',
                $payout->getCollaboratorId(),
                $payout->getCurrency(),
                $this->priceAdapter->toFloat($payout->getValue()),
            ];
        }
    }

    /**
     * Marks payouts as paid.
     *
     * @param Payout[] $payouts Array of payout models
     * @return int Number of payouts marked as paid
     */
    protected function markPayoutsAsPaid(array $payouts): int
    {
        $marked = 0;
        foreach ($payouts as $payout) {
            if ($payout->getStatus() !== 'paid') {
                try {
                    $this->payoutDatastore->update($payout->getId(), [
                        'status' => 'paid',
                        'datePaid' => $this->dateFormatterService->getDateStringOrNull(new DateTime()),
                    ]);
                    $this->event->broadcast(new PayoutPaid($payout));
                    $marked++;
                } catch (DatastoreErrorException $e) {
                    // Skip payouts that can't be updated
                }
            }
        }

        return $marked;
    }

    /**
     * Formats CSV rows as a string.
     *
     * @param array<array<string|int|float>> $rows CSV rows
     * @return string CSV output
     */
    protected function formatCsvOutput(array $rows): string
    {
        return Arr::process($rows)
            ->map(fn(array $row) => implode(',', array_map(fn($cell) => $this->escapeCsvCell($cell), $row)))
            ->setSeparator("\n")
            ->toString();
    }

    /**
     * Escapes a CSV cell value.
     *
     * @param mixed $value The cell value
     * @return string Escaped cell value
     */
    protected function escapeCsvCell($value): string
    {
        $str = (string) $value;
        // If contains comma, quote, or newline, wrap in quotes and escape quotes
        if (preg_match('/[,"\n\r]/', $str)) {
            return '"' . str_replace('"', '""', $str) . '"';
        }
        return $str;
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
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Payout::class),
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
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
            'markAsPaid' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Boolean)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
