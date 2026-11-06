<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Auth\Exceptions\AuthException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\PasswordResetStrategy as PasswordResetStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use WP_Error;
use WP_User;

class PasswordResetStrategy implements PasswordResetStrategyInterface
{
    public function getPasswordResetLink(User $user): string
    {
        $user = new WP_User($user->getId());
        $key = get_password_reset_key($user);

        if ($key instanceof WP_Error) {
            throw new AuthException(\esc_html('Could not generate password reset key: ' . $key->get_error_message()));
        }

        return add_query_arg(array(
            'action' => 'rp',
            'key' => $key,
            'login' => rawurlencode($user->user_login),
        ), wp_login_url());
    }
}