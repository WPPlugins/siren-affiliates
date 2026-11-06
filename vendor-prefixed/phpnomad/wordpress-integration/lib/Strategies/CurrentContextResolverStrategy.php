<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy as CurrentContextResolverStrategyInterface;

class CurrentContextResolverStrategy implements CurrentContextResolverStrategyInterface
{
    public function getCurrentContext(): string
    {
        global $wp;
        $contextChecks = [
            SessionContexts::Rest => fn() => !empty($wp->query_vars['rest_route']),
            SessionContexts::Ajax => fn() => defined('DOING_AJAX') && DOING_AJAX,
            SessionContexts::CommandLine => fn() => defined('WP_CLI') && WP_CLI,
            SessionContexts::XmlRpc => fn() => defined('XMLRPC_REQUEST') && XMLRPC_REQUEST,
            SessionContexts::CronJob => fn() => defined('DOING_CRON') && DOING_CRON,
            SessionContexts::Admin => fn() => is_admin()
        ];

        foreach ($contextChecks as $context => $check) {
            if ($check()) {
                return $context;
            }
        }

        return SessionContexts::Web;
    }
}