<?php

namespace Siren\WordPress\Core\Pages;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Validations\Core\Interfaces\TokenResultPage;

/**
 * Shows the result of an action token on a WordPress site, in place of the
 * page the visitor asked for.
 *
 * @see \Siren\Validations\Service\Listeners\HandleValidation
 */
class WordPressTokenResultPage implements TokenResultPage
{
    public function __construct(
        protected CanResolvePaths $pathResolver,
        protected LoggerStrategy $logger
    ) {
    }

    public function canRespond(): bool
    {
        return true;
    }

    /** @inheritDoc */
    public function respond(int $status, array $payload): void
    {
        status_header($status);
        nocache_headers();

        // Include the template directly instead of echoing a rendered
        // string: every dynamic value is escaped at the point of output
        // inside the template (esc_html / esc_url), so nothing here is
        // echoed from a variable.
        $templateFile = $this->pathResolver->getPath('wpl::public/templates/jwt/index') . '.php';

        if (is_file($templateFile)) {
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
