<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Exception;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestStrategy as RestStrategyInterface;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\Novatorius\Kernel\Http\Request as SaaSRequest;

class RestStrategy implements RestStrategyInterface
{
    /** @var callable[] */
    protected array $routeGetters = [];

    /** @var array<string, Middleware[]> */
    protected array $globalMiddleware = [];

    /** @var array<int, array{controller: Controller, pattern: string, paramNames: string[]}> */
    protected array $resolvedRoutes = [];

    protected ?string $currentRequestPath = null;

    protected bool $routesResolved = false;

    protected HasRestNamespace $restNamespaceProvider;
    protected Response $response;
    protected LoggerStrategy $logger;

    public function __construct(
        HasRestNamespace $restNamespaceProvider,
        Response         $response,
        LoggerStrategy   $loggerStrategy
    ) {
        $this->restNamespaceProvider = $restNamespaceProvider;
        $this->response = $response;
        $this->logger = $loggerStrategy;
    }

    /** @inheritDoc */
    public function registerRoute(callable $controllerGetter): void
    {
        $this->routeGetters[] = $controllerGetter;
    }

    public function addGlobalMiddleware(string $pathPattern, Middleware $middleware): void
    {
        $this->globalMiddleware[$pathPattern][] = $middleware;
    }

    protected function resolveRoutes(): void
    {
        if ($this->routesResolved) {
            return;
        }

        $namespace = $this->restNamespaceProvider->getRestNamespace();

        foreach ($this->routeGetters as $getter) {
            $controller = $getter();
            $endpoint = '/' . $namespace . $controller->getEndpoint();
            $paramNames = [];
            $pattern = $this->buildPattern($endpoint, $paramNames);

            $this->resolvedRoutes[] = [
                'controller' => $controller,
                'pattern' => $pattern,
                'paramNames' => $paramNames,
            ];
        }

        $this->routesResolved = true;
    }

    protected function buildPattern(string $endpoint, array &$paramNames): string
    {
        $pattern = preg_replace_callback('/\{([\w-]+)}/', function ($matches) use (&$paramNames) {
            $paramNames[] = $matches[1];

            return '(?P<' . $matches[1] . '>[\w-]+)';
        }, $endpoint);

        return '#^' . $pattern . '$#';
    }

    /**
     * @param array|null $server Server params ($_SERVER shape); defaults to
     *   the real globals. Injectable so in-process tests don't have to
     *   mutate $_SERVER.
     */
    public function dispatch(?array $server = null): Response
    {
        $this->resolveRoutes();

        $server = $server ?? $_SERVER;
        $requestUri = $server['REQUEST_URI'] ?? '/';
        $requestPath = parse_url($requestUri, PHP_URL_PATH);
        $requestMethod = strtoupper($server['REQUEST_METHOD'] ?? 'GET');
        $this->currentRequestPath = $requestPath;

        $matchedController = null;
        $routeParams = [];
        $methodMatched = false;

        foreach ($this->resolvedRoutes as $route) {
            if (preg_match($route['pattern'], $requestPath, $matches)) {
                $methodMatched = true;

                if (strtoupper($route['controller']->getMethod()) !== $requestMethod) {
                    continue;
                }

                $matchedController = $route['controller'];

                foreach ($route['paramNames'] as $name) {
                    if (isset($matches[$name])) {
                        $routeParams[$name] = $matches[$name];
                    }
                }

                break;
            }
        }

        if (!$matchedController && !$methodMatched) {
            return $this->response->setStatus(404)->setJson([
                'error' => ['message' => 'Not found.'],
            ]);
        }

        if (!$matchedController && $methodMatched) {
            return $this->response->setStatus(405)->setJson([
                'error' => ['message' => 'Method not allowed.'],
            ]);
        }

        $request = SaaSRequest::fromGlobals();

        foreach ($routeParams as $name => $value) {
            $request->setParam($name, $value);
        }

        return $this->handleRequest($matchedController, $request);
    }

    protected function handleRequest(Controller $controller, Request $request): Response
    {
        try {
            return $this->wrapCallback($controller, $request);
        } catch (RestException $e) {
            return $this->response->setStatus($e->getCode())->setJson([
                'error' => [
                    'message' => $e->getMessage(),
                    'context' => $e->getContext(),
                ],
            ]);
        } catch (Exception $e) {
            $this->logger->logException($e);

            return $this->response->setStatus(500)->setJson([
                'error' => ['message' => 'An unexpected error occurred.'],
            ]);
        }
    }

    protected function wrapCallback(Controller $controller, Request $request): Response
    {
        $requestPath = $this->currentRequestPath ?? parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        foreach ($this->globalMiddleware as $pattern => $middlewares) {
            if (str_contains($requestPath, $pattern)) {
                Arr::each($middlewares, fn(Middleware $middleware) => $middleware->process($request));
            }
        }

        if ($controller instanceof HasMiddleware) {
            Arr::each(
                $controller->getMiddleware($request),
                fn(Middleware $middleware) => $middleware->process($request)
            );
        }

        $response = $controller->getResponse($request);

        if ($controller instanceof HasInterceptors) {
            Arr::each(
                $controller->getInterceptors($request, $response),
                fn(Interceptor $interceptor) => $interceptor->process($request, $response)
            );
        }

        return $response;
    }
}
