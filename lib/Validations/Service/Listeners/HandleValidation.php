<?php

namespace Siren\Validations\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Exceptions\InvalidSignatureException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\TokenExpiredException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * @extends CanHandle<SiteVisited>
 */
class HandleValidation implements CanHandle
{
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected JwtService $jwt;
    protected CanResolvePaths $pathResolver;
    protected HttpRequestContext $request;

    public function __construct(
        EventStrategy       $event,
        LoggerStrategy      $loggerStrategy,
        JwtService          $jwt,
        CanResolvePaths     $pathResolver,
        HttpRequestContext  $request
    )
    {
        $this->jwt = $jwt;
        $this->logger = $loggerStrategy;
        $this->event = $event;
        $this->pathResolver = $pathResolver;
        $this->request = $request;
    }

    public function handle(Event $event): void
    {
        $token = $this->request->getParam('siren-token');
        if ($token) {
            $props = $this->resolveProps($token);

            status_header($props['status']);
            nocache_headers();

            // Include the template directly instead of echoing a rendered
            // string: every dynamic value is escaped at the point of output
            // inside the template (esc_html / esc_url), so nothing here is
            // echoed from a variable.
            $templateFile = $this->pathResolver->getPath('wpl::public/templates/jwt/index') . '.php';

            if (is_file($templateFile)) {
                $status = $props['status'];
                $payload = $props['payload'] ?? [];
                include $templateFile;
            } else {
                $this->logger->logException(
                    new TemplateNotFound('The JWT validation template could not be found.'),
                    '',
                    ['template' => $templateFile]
                );
            }

            exit();
        }
    }

    /**
     * Decode the token, broadcast the resulting action, and resolve the
     * response props.
     *
     * Defaults to status 400 so an InvalidSignatureException (which logs
     * but sets no status) still produces a well-formed error response.
     *
     * @return array{status: int, payload?: array<string, mixed>}
     */
    public function resolveProps(string $token): array
    {
        $props = ['status' => 400];

        try {
            $props['payload'] = $this->jwt->decodeJwt($token);

            $event = new TokenActionSubmitted($props['payload'], 200);
            $this->event->broadcast($event);

            $props['status'] = $event->getStatus();
        } catch (InvalidSignatureException $e) {
            $this->logger->warning('Someone tried to use an invalid token');
        } catch (TokenExpiredException $e) {
            $props['status'] = 400;
        } catch (JwtException $e) {
            $this->logger->logException($e);
            $props['status'] = 500;
        }

        return $props;
    }
}