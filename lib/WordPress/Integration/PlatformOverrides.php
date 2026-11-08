<?php

namespace Siren\WordPress\Integration;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Interfaces\PlatformUserLookup;
use Siren\WordPress\Core\Services\WordPressCollaboratorInviteSender;
use Siren\WordPress\Core\Services\WordPressPlatformUserLookup;

/**
 * Platform bindings that must survive Core's declared defaults.
 *
 * The WordPress integration loads BEFORE the Core loader, and container
 * bindings are last-write-wins — so any Core initializer that declares a
 * default for an interface WordPress implements would silently replace the
 * WordPress binding. This loadable loads last, after Core and after the tier
 * loaders, making the platform binding the final word. The SaaS does the
 * same thing by binding after its bootstrapper runs.
 *
 * A binding belongs here, not in Loader, only when Core declares a
 * competing default for the same interface.
 */
final class PlatformOverrides implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            // Core's Collaborators initializer binds the "no sender
            // configured" fallback; on WordPress the invite has a real
            // sender, and losing this binding turns every "Send Signup
            // Email" bulk action into a 502.
            WordPressCollaboratorInviteSender::class => CollaboratorInviteSender::class,

            // Core's Collaborators initializer gives the approved email no
            // links. On WordPress it links the account setup screen, or the
            // sign-in page for a collaborator who has an account.
            \Siren\WordPress\Core\Services\WordPressCollaboratorAccountLinks::class => \Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks::class,

            // Core's Collaborators initializer binds a lookup that finds
            // nobody. On WordPress a collaborator's user is a WordPress user,
            // and the mapping upgrade routine finds it by email.
            WordPressPlatformUserLookup::class => PlatformUserLookup::class,

            // The Notes engine binds a lookup that finds nobody. On
            // WordPress a member is a WordPress user, and a payout note
            // names the one who started the action by their address.
            \Siren\WordPress\Core\Services\WordPressMemberEmailLookup::class => \Siren\Notes\Core\Interfaces\MemberEmailLookup::class,

            // The Validations initializer binds "no token page". A WordPress
            // site has one: a visit that carries an action token is answered
            // with the result of that action.
            \Siren\WordPress\Core\Pages\WordPressTokenResultPage::class => \Siren\Validations\Core\Interfaces\TokenResultPage::class,

            // Core's Docs initializer caches documentation in the platform
            // cache. WordPress keeps it in transients, which persist without
            // an object cache plugin.
            \Siren\WordPress\Docs\Strategies\TransientDocumentationCache::class => \Siren\Docs\Core\Interfaces\DocumentationCache::class,

            // The framework's core binds its own logger, which logs a record
            // that was not found at CRITICAL. Siren's logs it at WARNING.
            \Siren\Core\Service\Strategies\Logger::class => \Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy::class,

            // Core's Configs initializer has no store currency. On WordPress
            // it is WooCommerce's, used when Siren's default currency
            // setting cannot be read, as on a site that reads from Cloud.
            \Siren\WordPress\Integration\Strategies\WooCommerceDefaultCurrency::class => \Siren\Configs\Core\Interfaces\PlatformDefaultCurrency::class,

            // Core's Customers initializer holds no store's orders. On
            // WordPress the store plugin's own orders name the customer of a
            // sale recorded before customer records.
            \Siren\WordPress\Integration\Customers\WordPressSaleCustomerFacts::class => \Siren\Customers\Core\Interfaces\SaleCustomerFacts::class,
            \Siren\WordPress\Integration\Commerce\WordPressHistoricalOrderRefunds::class => \Siren\Transactions\Core\Interfaces\HistoricalOrderRefunds::class,
            // Core's Coupons initializer has no store to ask. On WordPress
            // the store plugin's own orders name the coupon codes of a sale
            // recorded before coupon uses.
            \Siren\WordPress\Integration\Coupons\WordPressSaleCouponCodes::class => \Siren\Coupons\Core\Interfaces\SaleCouponCodes::class,
            \Siren\WordPress\Integration\Coupons\WordPressSaleOrderSummaries::class => \Siren\Coupons\Core\Interfaces\SaleOrderSummaries::class,
        ];
    }
}
