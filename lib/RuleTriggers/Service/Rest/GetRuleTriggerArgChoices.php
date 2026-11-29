<?php

namespace Siren\RuleTriggers\Service\Rest;

use Siren\RuleTriggers\Core\Interfaces\GuardsArgChoices;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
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
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Programs\Core\Models\Program;
use Siren\RuleTriggers\Core\Services\RuleTriggerArgs;

/**
 * GET /rule-triggers/{id}/args/{key}/choices: the choices for one setting
 * whose choices depend on the rule's other settings, such as the questions of
 * a chosen application form (Source 16397, "Settings whose choices depend on
 * another setting").
 *
 * The editor sends the other settings as it holds them, as `args`, a JSON
 * object in the query string. The answer is `{"choices": [{"value", "label",
 * "type"?}]}` from {@see \Siren\RuleTriggers\Core\Interfaces\ArgChoiceSource::choicesFor()}
 * of whoever declares the key ({@see RuleTriggerArgs::choiceSourceFor()}).
 *
 * Errors go through `setError()`, as its neighbors do, checked in this order:
 * 1. An id this build doesn't register: 404, "That trigger doesn't exist.".
 *    The id comes URL-encoded, as `rawurldecode()` reads it.
 * 2. `args` that isn't a JSON object: 400, "`args` must be a JSON object of
 *    the rule's other settings.". No `args` reads as `{}`.
 * 3. A key no definition of the trigger names, or one whose declarer gives
 *    no choices: 404, "That setting has no choices to look up.".
 * 4. `args` that {@see RuleTriggerArgs::check()} refuses, such as a program
 *    of another org: 400, the first problem's words. The source never sees
 *    a record the org doesn't have, so its tenancy doesn't rest on each
 *    source alone. The key being asked about is left out of the check, and
 *    out of what the source is handed: its `otherArgs` never hold a value
 *    for the key it answers, so a stale or another org's value there is
 *    neither checked nor seen.
 * 5. Any throwable from the check or the source, `\Error` included: logged
 *    at error with `triggerId`, `key` and `orgId` (from
 *    {@see \Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope}, null
 *    when built by hand), then 500, "Something went
 *    wrong reading this setting's choices.".
 *
 * Auth follows its neighbor, the engagement events route
 * (`GET /engagements/events`): staff read on programs. That is deliberate,
 * and wider than the notification editor's admin gate: the route serves
 * every consumer's editor, not only notifications', and the answer names
 * only records of the org that staff can already read. API keys can't call it: the
 * route is off the key allow list ({@see \Siren\SaaS\Auth\ApiKeyRoutes}),
 * so a key gets 401 `api_key_not_accepted`.
 */
/**
 * Two more rules:
 *
 * - A problem the settings check files under the asked key itself is
 *   dropped before the route decides, since the value being chosen isn't
 *   sent and can't be judged. So a required looked-up setting, such as an
 *   engagement rule's `type`, can list its choices before it has a value.
 *   A problem under any other key still answers 400 in the check's words,
 *   so a source still never sees a record the org doesn't have.
 * - A source that implements
 *   {@see \Siren\RuleTriggers\Core\Interfaces\GuardsArgChoices} and names
 *   a record class for the asked key adds a second guard:
 *   {@see getMiddleware()} then also asks for read on that class, after
 *   read on programs. A member the policies refuse it gets the route's
 *   usual 403, and the source is never asked. A key with no source, or a
 *   source that names nothing, keeps the one guard.
 * - The guard and the handler read what was asked one way. {@see asked()}
 *   reads the trigger id and the key from the request and decodes each
 *   once, and both {@see getMiddleware()} and {@see getResponse()} call it
 *   and nothing else. So an id sent encoded, such as `appr%6Fved`, names
 *   the same trigger to the guard as to the handler, and can't reach
 *   choices the guard never checked.
 */
class GetRuleTriggerArgChoices implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected RuleTriggerArgs $args,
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
        [$triggerId, $key] = $this->asked($request);

        try {
            return $this->answer($request, $triggerId, $key);
        } catch (\Throwable $e) {
            $this->logger->error(
                sprintf('Reading the choices of the "%s" setting of the "%s" rule trigger failed: %s', $key, $triggerId, $e->getMessage()),
                ['triggerId' => $triggerId, 'key' => $key, 'orgId' => $this->org?->currentOrgId(), 'exception' => $e]
            );

            return $this->response->setError("Something went wrong reading this setting's choices.", 500);
        }
    }

    protected function answer(Request $request, string $triggerId, string $key): Response
    {
        if (!$this->isRegistered($triggerId)) {
            return $this->response->setError("That trigger doesn't exist.", 404);
        }

        $otherArgs = $this->otherArgs($request->getParam('args'));

        if ($otherArgs === null) {
            return $this->response->setError("`args` must be a JSON object of the rule's other settings.", 400);
        }

        $source = $this->args->choiceSourceFor($triggerId, $key);

        if ($source === null) {
            return $this->response->setError('That setting has no choices to look up.', 404);
        }

        // The value being chosen is neither checked nor handed to the source.
        unset($otherArgs[$key]);
        $problems = $this->args->check($triggerId, $otherArgs);
        unset($problems[$key]);

        if ($problems !== []) {
            return $this->response->setError((string) reset($problems), 400);
        }

        return $this->response->setStatus(200)->setJson(['choices' => $source->choicesFor($key, $otherArgs)]);
    }

    /**
     * The trigger id and the setting key the request asks about, each
     * decoded once. The guard and the handler both read them here and
     * nowhere else, so the two can never disagree about which trigger and
     * setting a request names.
     *
     * @return array{0: string, 1: string}
     */
    protected function asked(Request $request): array
    {
        return [rawurldecode((string) $request->getParam('id')), rawurldecode((string) $request->getParam('key'))];
    }

    /**
     * Whether this build registers the trigger. {@see RuleTriggerArgs} answers
     * an id it doesn't register with the one error `triggerArgs` for any
     * settings that differ from what a rule stores, and a registered one
     * never uses that key for a key no definition names.
     */
    protected function isRegistered(string $triggerId): bool
    {
        return !array_key_exists('triggerArgs', $this->args->check($triggerId, ['probe' => true]));
    }

    /**
     * The settings the editor sent, or null when `args` isn't a JSON object.
     * No `args` is no settings.
     *
     * @return array<string, mixed>|null
     */
    protected function otherArgs(mixed $raw): ?array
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
        return '/rule-triggers/(?P<id>[\w:%-]+)/args/(?P<key>[\w-]+)/choices';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
            new class ($this) implements Middleware {
                public function __construct(private GetRuleTriggerArgChoices $route)
                {
                }

                public function process(Request $request): void
                {
                    $this->route->guardSource($request);
                }
            },
        ];
    }

    /**
     * Asks for read on the record class the asked key's source names, when
     * it names one. Read after the first guard has passed, from the same
     * {@see asked()} the handler uses.
     *
     * @internal Called by the route's second guard.
     * @throws \Siren\Vendor\PHPNomad\Rest\Exceptions\RestException When the member may not read those records.
     */
    public function guardSource(Request $request): void
    {
        [$triggerId, $key] = $this->asked($request);
        $source = $this->args->choiceSourceFor($triggerId, $key);
        $needs = $source instanceof GuardsArgChoices ? $source->choicesNeedReadOf($key) : null;

        if ($needs !== null) {
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, $needs)->process($request);
        }
    }
}
