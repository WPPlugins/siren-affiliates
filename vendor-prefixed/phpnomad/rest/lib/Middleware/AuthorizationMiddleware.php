<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Middleware;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\Session as SessionInterface;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Models\Policies\SessionTypePolicy;
use Siren\Vendor\PHPNomad\Auth\Models\Policies\UserCanDoActionPolicy;
use Siren\Vendor\PHPNomad\Auth\Models\Session;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class AuthorizationMiddleware implements Middleware
{

    protected array $policies;
    protected ?string $errorMessage;
    protected Action $action;
    protected string $context;
    protected AuthPolicyEvaluatorService $authPolicyEvaluatorService;

    /**
     * Initializes a new instance of the class.
     *
     * @param string $context The context for the instance.
     * @param Action $action The action object for the instance.
     * @param array $policies The array of policies for the instance. Leave empty for no auth.
     * @param string|null $errorMessage The optional error message for the instance. Defaults to null.
     */
    public function __construct(AuthPolicyEvaluatorService $authPolicyEvaluatorService, string $context, Action $action, array $policies = [], ?string $errorMessage = null)
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->policies = $policies;
        $this->errorMessage = $errorMessage;
        $this->action = $action;
        $this->context = $context;
    }

    protected function getPolicies(): array
    {
        return array_merge([
            new SessionTypePolicy(SessionContexts::Rest),
            new UserCanDoActionPolicy()
        ], $this->policies);
    }

    protected function buildSession(): SessionInterface
    {
        return new Session($this->action, $this->context);
    }

    public function process(Request $request): void
    {
        if(!$request->getUser()){
            throw new AuthorizationException(\esc_html($this->errorMessage ?? "You don't have permission to do that."));
        }

        if (!$this->authPolicyEvaluatorService->evaluatePolicies($this->getPolicies(), $request->getUser(), $this->buildSession())) {
            throw new AuthorizationException(\esc_html($this->errorMessage ?? "You don't have permission to do that."));
        }
    }
}