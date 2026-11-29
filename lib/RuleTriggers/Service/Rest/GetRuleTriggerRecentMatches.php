<?php

namespace Siren\RuleTriggers\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Programs\Core\Models\Program;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Services\RuleTriggerArgs;
use Siren\RuleTriggers\Service\Services\RecentRuleTriggerMatches;

/**
 * GET /rule-triggers/{id}/recent-matches: how many of the trigger's
 * happenings in the last 30 days a rule's settings would have matched
 * (RB3-B6, the editor's match count).
 *
 * The editor sends the settings as `args`, a JSON object in the query
 * string. No `args` reads as `{}`. The answer is `{"days", "count",
 * "capped", "noun"}` from {@see RecentRuleTriggerMatches::count()}, with
 * `count` and `noun` null and `capped` false when no source serves the
 * trigger, so the editor shows no count.
 *
 * Errors go through `setError()`, checked in this order:
 * 1. An id this build doesn't register: 404, "That trigger doesn't exist.".
 *    The id comes URL-encoded, as `rawurldecode()` reads it.
 * 2. `args` that isn't a JSON object: 400, "`args` must be a JSON object of
 *    the rule's settings.".
 * 3. `args` that {@see RuleTriggerArgs::check()} refuses, such as a program
 *    of another org: 400, the first problem's words. Nothing is counted, so
 *    a count never reads with a record the org doesn't have.
 * 4. Any throwable from the check or the count, `\Error` included: logged at
 *    error with `triggerId` and `orgId` (from {@see RuleTriggerOrgScope},
 *    null when built by hand), then 500, "Something went wrong counting
 *    recent matches.".
 *
 * Auth is the choices route's ({@see GetRuleTriggerArgChoices}): staff read
 * on programs. API keys can't call it, since it is off the key allow list.
 *
 * Contract (RB3-B6): GetRuleTriggerRecentMatchesTest.
 */
class GetRuleTriggerRecentMatches implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected RuleTriggerStorageService $triggers,
        protected RuleTriggerArgs $args,
        protected RecentRuleTriggerMatches $matches,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?RuleTriggerOrgScope $org = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $triggerId = rawurldecode((string) $request->getParam('id'));

        try {
            return $this->answer($request, $triggerId);
        } catch (\Throwable $e) {
            $this->logger->error(
                sprintf('Counting the recent matches of the "%s" rule trigger failed: %s', $triggerId, $e->getMessage()),
                ['triggerId' => $triggerId, 'orgId' => $this->org?->currentOrgId(), 'exception' => $e]
            );

            return $this->response->setError('Something went wrong counting recent matches.', 500);
        }
    }

    protected function answer(Request $request, string $triggerId): Response
    {
        if ($this->triggers->get($triggerId) === null) {
            return $this->response->setError("That trigger doesn't exist.", 404);
        }

        $args = $this->argsOf($request->getParam('args'));

        if ($args === null) {
            return $this->response->setError("`args` must be a JSON object of the rule's settings.", 400);
        }

        $problems = $this->args->check($triggerId, $args);

        if ($problems !== []) {
            return $this->response->setError((string) reset($problems), 400);
        }

        $count = $this->matches->count($triggerId, $args);

        return $this->response->setStatus(200)->setJson($count === null
            ? ['days' => RecentRuleTriggerMatches::DAYS, 'count' => null, 'capped' => false, 'noun' => null]
            : $count->toArray());
    }

    /**
     * The settings the editor sent, or null when `args` isn't a JSON object.
     * No `args` is no settings.
     *
     * @return array<string, mixed>|null
     */
    protected function argsOf(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        if (!is_string($raw) || !(json_decode($raw) instanceof \stdClass)) {
            return null;
        }

        return (array) json_decode($raw, true);
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return '/rule-triggers/(?P<id>[\w:%-]+)/recent-matches';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class)];
    }
}
