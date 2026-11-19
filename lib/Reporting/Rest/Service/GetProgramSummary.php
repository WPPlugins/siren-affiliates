<?php

namespace Siren\Reporting\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Organizations\Core\Models\OrgWideRecords;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Reporting\Service\Services\ProgramSummaryService;

/**
 * GET /reporting/program-summary: the dashboard's numbers for this calendar
 * month, compared with the same days of last month.
 *
 * For people who read the whole organization's records. A collaborator, who
 * reads only their own, is refused. Each section needs a read of its own
 * records, and a section the person cannot read is left out of the answer:
 *
 *  - `sales` and `conversions`: conversions. Referred revenue, the store's
 *    revenue, and the conversions credited to collaborators.
 *  - `rewards`: rewards. Owed, held for review, and earned.
 *  - `collaborators`: collaborators. Active ones, and who joined.
 *  - `topCollaborators`: conversions and collaborators. The five who brought
 *    in the most revenue. Their earnings are null without a read of rewards.
 *  - `payouts`: payouts. How many failed.
 *  - `connections`: inbound connections. Idle connections a check found
 *    broken ({@see \Siren\Reporting\Service\Services\ConnectionHealthService::problems()}).
 *
 * Every returned number is worked out in the database and kept to the
 * organization and the Properties the person may read. Sections whose source
 * rows have no Property key are left out for a property-limited person. See
 * {@see ProgramSummaryService}.
 */
class GetProgramSummary implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The record a person must read for each section. */
    protected const SECTION_RECORDS = [
        ProgramSummaryService::SALES => Conversion::class,
        ProgramSummaryService::REWARDS => Obligation::class,
        ProgramSummaryService::COLLABORATORS => Collaborator::class,
        ProgramSummaryService::PAYOUTS => Payout::class,
        ProgramSummaryService::CONNECTIONS => InboundConnection::class,
    ];

    public function __construct(
        protected Response $response,
        protected ProgramSummaryService $summary,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected PropertyContextProvider $propertyContext,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService
    ) {
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        $user = $request->getUser();
        $sections = [];

        foreach (self::SECTION_RECORDS as $section => $record) {
            if ($user !== null && $user->canDoAction(new Action(ActionTypes::Read, $record))) {
                $sections[] = $section;
            }
        }

        if ($this->propertyContext->getAccessiblePropertyIds() !== null) {
            // Collaborators and payouts carry no Property, so their counts are
            // organization-wide. A member limited to some Properties gets only
            // the sections read from rows stamped with a Property. Viewing one
            // Property is a filter, so it does not change the sections a
            // member with every Property gets.
            $sections = array_values(array_diff($sections, [
                ProgramSummaryService::COLLABORATORS,
                ProgramSummaryService::PAYOUTS,
            ]));
        }

        return $this->response->setJson($this->summary->summarize($sections))->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/reporting/program-summary';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, OrgWideRecords::class),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
