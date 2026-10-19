<?php

namespace Siren\Recipes\Service\Rest;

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
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Providers\BeaconRecipeCatalogStrategy;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;
use Siren\Recipes\Service\Services\StoreCapabilityService;
use Siren\Users\Service\Services\CapabilityService;

/**
 * GET /recipes/catalog — the recipe browser's data source.
 *
 * Proxies Beacon's public recipe catalog (keeping the browser on a single
 * origin and out of CORS), then annotates each recipe with whether it `fits`
 * the current store and returns the store's active integrations + capabilities.
 *
 * `fits` is the same check the apply endpoint runs: a recipe fits when its
 * payload passes {@see RecipeSchemaValidator} against this install's live
 * registries (engagement triggers, incentive types, etc.) and against the
 * capabilities this site's plan covers. When a plan is what's missing,
 * `requiredPlan` names the tier that would clear it. So `fits` exactly
 * predicts whether "Use this recipe" will succeed — the browser disables apply
 * and shows `unmetRequirements` for recipes that need an inactive capability,
 * instead of letting the merchant hit a validation error. Optional filter query
 * params (type/goal/requiredFeatures/integrations/tier/q/limit) are passed
 * through to Beacon; the browser fetches the full catalog and facets locally so
 * it can show live per-facet counts.
 *
 * @see \Siren\Recipes\Service\Providers\BeaconRecipeCatalogStrategy
 * @see \Siren\Recipes\Service\Services\StoreCapabilityService
 * @see \Siren\Recipes\Service\Services\RecipeSchemaValidator
 */
class ListRecipeCatalog implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const FILTER_KEYS = ['type', 'goal', 'requiredFeatures', 'integrations', 'tier', 'q', 'limit'];

    public function __construct(
        protected Response                            $response,
        protected RecipesServiceConfigurationProvider $config,
        protected BeaconRecipeCatalogStrategy         $catalog,
        protected StoreCapabilityService              $storeCapabilities,
        protected RecipeSchemaValidator               $validator,
        protected CapabilityService                   $capabilities,
        protected LoggerStrategy                       $logger,
        AuthPolicyEvaluatorService                    $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                $currentContextResolverStrategy
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /**
     * Fetch the catalog from Beacon, annotate each recipe with store fit, and
     * return it with the store's active integrations and capabilities. Returns
     * a 502 when Beacon can't be reached.
     *
     * @param Request $request Optional facet filters are read from query params.
     * @return Response JSON: { success, recipes, store: { integrations, capabilities } }.
     */
    public function getResponse(Request $request): Response
    {
        try {
            $recipes = $this->catalog->fetchCatalog($this->readFilters($request));
        } catch (RecipeFetchException $e) {
            $this->logger->logException($e);

            return $this->response->setError(
                'Could not load recipes from Beacon. Check the connection and try again.',
                502
            );
        }

        $annotated = array_map([$this, 'annotateRecipe'], $recipes);

        return $this->response->setJson([
            'success' => true,
            'recipes' => $annotated,
            'store' => [
                'integrations' => $this->storeCapabilities->getActiveIntegrations(),
                'capabilities' => $this->storeCapabilities->getCapabilities(),
            ],
        ])->setStatus(200);
    }

    /**
     * Annotate a catalog recipe with `fits` (does its payload validate against
     * this install's registries — i.e. will apply succeed) and, when it doesn't,
     * `unmetRequirements` (the plain-English capabilities the recipe needs but
     * the store lacks). Serializes the opaque payload to a JSON string last so
     * the global response interceptors can't re-key its nested program maps.
     *
     * @param array<string, mixed> $recipe
     * @return array<string, mixed>
     */
    private function annotateRecipe(array $recipe): array
    {
        $payload = $recipe['payload'] ?? null;

        $errors = is_array($payload) ? $this->validatePayload($payload) : [];
        $recipe['fits'] = $errors === [];

        // Both codes explain a gap the merchant can act on: MISSING_CAPABILITY
        // names an extension to activate, PLAN_UPGRADE_REQUIRED names the plan
        // that covers the feature. Anything else is a malformed recipe, which
        // is not the browser's story to tell.
        $explained = ['MISSING_CAPABILITY', 'PLAN_UPGRADE_REQUIRED'];

        $unmet = [];
        foreach ($errors as $error) {
            if (in_array($error['code'] ?? '', $explained, true) && isset($error['humanMessage'])) {
                $unmet[] = (string) $error['humanMessage'];
            }
        }
        if ($unmet !== []) {
            $recipe['unmetRequirements'] = array_values(array_unique($unmet));
        }

        // The single plan that clears every plan gap this recipe hits, so the
        // browser can lock the card and point at one upgrade instead of
        // re-deriving the answer from the catalog's declared tier.
        $plans = [];
        foreach ($errors as $error) {
            if (($error['code'] ?? '') === 'PLAN_UPGRADE_REQUIRED') {
                $plans[] = isset($error['plan']) ? (string) $error['plan'] : null;
            }
        }
        $requiredPlan = $this->capabilities->highestTier($plans);
        if ($requiredPlan !== null) {
            $recipe['requiredPlan'] = $requiredPlan;
        }

        if (isset($recipe['payload'])) {
            $recipe['payload'] = json_encode($recipe['payload']);
        }

        return $recipe;
    }

    /**
     * Run the recipe validator, treating any internal failure as "no blocking
     * errors" so a validator hiccup never hides an otherwise-browsable recipe.
     *
     * @param array<mixed> $payload
     * @return array<int, array<string, mixed>>
     */
    private function validatePayload(array $payload): array
    {
        try {
            return $this->validator->validate($payload);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * Collect the pass-through filter params actually present on the request.
     *
     * @return array<string, string>
     */
    private function readFilters(Request $request): array
    {
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            $value = $request->getParam($key);
            if (is_string($value) && $value !== '') {
                $filters[$key] = $value;
            }
        }

        return $filters;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/catalog';
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, RecipeAccess::class),
        ];
    }
}
