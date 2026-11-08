<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Composer\InstalledVersions;
use Siren\Vendor\PHPNomad\Asset\Interfaces\AssetStrategy as AssetStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Events\UserLoggedIn;
use Siren\Vendor\PHPNomad\Auth\Events\UserLoggedOut;
use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy as CurrentContextResolverStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy as CurrentUserResolverStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy as HashStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\LoginUrlProvider as LoginUrlProviderInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\PasswordResetStrategy as PasswordResetStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider as SecretProviderInterface;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CachePolicy as CoreCachePolicy;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasDefaultTtl;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\CanFormatLocalizedDate;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\CanFormatRelativeTime;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\ClockStrategy as CoreClockStrategy;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\HasLocale;
use Siren\Vendor\PHPNomad\Chrono\Interfaces\HasTimezone;
use Siren\Vendor\PHPNomad\Console\Interfaces\ConsoleStrategy as CoreConsoleStrategy;
use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy as CoreOutputStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;
use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder as CoreClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder as CoreQueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy as CoreQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableCreateStrategy as CoreTableCreateStrategyAlias;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableDeleteStrategy as CoreTableDeleteStrategyAlias;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy as CoreTableExistsStrategyAlias;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy as CoreTableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy as EmailStrategyInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\ActionBindingStrategy as CoreActionBindingStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy as CoreEventStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Framework\Events\PostVisited;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Framework\Interfaces\PageAuthorResolver;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters\DatabaseDateAdapter;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Auth\User;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Bindings\PostVisitedBinding;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Bindings\SiteVisitedBinding;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Cache\CachePolicy;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Cache\ObjectCacheStrategy;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Database\ClauseBuilder;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Database\QueryBuilder;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Providers\DatabaseProvider;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Providers\DefaultCacheTtlProvider;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Providers\SecretProvider;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Rest\Response;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Mutator\Interfaces\MutationStrategy as CoreMutationStrategy;
use Siren\Vendor\PHPNomad\Privacy\Interfaces\TrackingPermissionStrategy as TrackingPermissionStrategyInterface;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy as FetchStrategyInterface;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response as CoreResponse;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestStrategy as CoreRestStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy as TaskStrategyInterface;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Registries\WordPressTaskHandlerRegistry;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\ScreenResolverStrategy;
use Siren\Vendor\PHPNomad\Template\Strategies\PhpEngine;
use Siren\Vendor\PHPNomad\Translations\Interfaces\TranslationStrategy as CoreTranslationStrategyAlias;
use WP_User;

class WordPressInitializer implements CanSetContainer, HasLoadCondition, HasClassDefinitions, HasEventBindings, Loadable
{
    use HasSettableContainer;

    public const REQUIRED_WORDPRESS_VERSION = '6.3.0';

    /**
     * @return array
     */
    public function getClassDefinitions(): array
    {
        return [
            EventStrategy::class => CoreEventStrategy::class,
            Response::class => CoreResponse::class,
            MutationStrategy::class => CoreMutationStrategy::class,
            ActionBindingStrategy::class => CoreActionBindingStrategy::class,
            ObjectCacheStrategy::class => CacheStrategy::class,
            CachePolicy::class => CoreCachePolicy::class,
            QueryStrategy::class => CoreQueryStrategy::class,
            DefaultCacheTtlProvider::class => HasDefaultTtl::class,
            TableCreateStrategy::class => CoreTableCreateStrategyAlias::class,
            TableUpdateStrategy::class => CoreTableUpdateStrategy::class,
            TableDeleteStrategy::class => CoreTableDeleteStrategyAlias::class,
            TableExistsStrategy::class => CoreTableExistsStrategyAlias::class,
            TranslationStrategy::class => CoreTranslationStrategyAlias::class,
            QueryBuilder::class => CoreQueryBuilder::class,
            ClauseBuilder::class => CoreClauseBuilder::class,
            RestStrategy::class => CoreRestStrategy::class,
            ConsoleStrategy::class => CoreConsoleStrategy::class,
            ConsoleOutputStrategy::class => CoreOutputStrategy::class,
            CurrentContextResolverStrategy::class => CurrentContextResolverStrategyInterface::class,
            CurrentUserResolverStrategy::class => CurrentUserResolverStrategyInterface::class,
            PostAuthorResolver::class => PageAuthorResolver::class,
            DatabaseProvider::class => [HasDefaultTtl::class, HasGlobalDatabasePrefix::class, HasCollateProvider::class, HasCharsetProvider::class],
            DatabaseDateAdapter::class => [CanConvertToDatabaseDateString::class, CanConvertDatabaseStringToDateTime::class],
            AssetStrategy::class => AssetStrategyInterface::class,
            TrackingPermissionStrategy::class => TrackingPermissionStrategyInterface::class,
            PhpEngine::class => CanRender::class,
            AdminScreenResolver::class => ScreenResolverStrategy::class,
            HashStrategy::class => HashStrategyInterface::class,
            EmailStrategy::class => EmailStrategyInterface::class,
            SecretProvider::class => SecretProviderInterface::class,
            PasswordResetStrategy::class => PasswordResetStrategyInterface::class,
            LoginUrlProvider::class => LoginUrlProviderInterface::class,
            WordPressTaskStrategy::class => TaskStrategyInterface::class,
            WordPressObjectCacheIdempotencyStore::class => IdempotencyStore::class,
            WordPressTaskHandlerRegistry::class => WordPressTaskHandlerRegistry::class,
            FetchStrategy::class => FetchStrategyInterface::class,
            WordPressClockStrategy::class => [
                CoreClockStrategy::class,
                HasTimezone::class,
                HasLocale::class,
                CanFormatLocalizedDate::class,
                CanFormatRelativeTime::class
            ]
        ];
    }

    /**
     * Determines if this site meets the minimum criteria for this plugin to function.
     *
     * @return bool
     */
    public function shouldLoad(): bool
    {
        global $wp_version;

        return isset($wp_version) && version_compare($wp_version, static::REQUIRED_WORDPRESS_VERSION, '>=');
    }

    public function getEventBindings(): array
    {
        return [
            RecordDeleted::class => [
                ['action' => 'deleted_user', 'transformer' => fn(int $id) => new RecordDeleted(WP_User::class, ['id' => $id])]
            ],
            RecordCreated::class => [
                ['action' => 'user_register', 'transformer' => fn(int $id) => new RecordCreated(new User(new WP_User($id)))]
            ],
            SiteVisited::class => [
                ['action' => 'parse_request', 'transformer' => fn() => $this->container->get(SiteVisitedBinding::class)()]
            ],
            PostVisited::class => [
                ['action' => 'wp', 'transformer' => fn() => $this->container->get(PostVisitedBinding::class)()]
            ],
            UserPermissionsInitialized::class => [
                ['action' => 'set_current_user', 'transformer' => fn() => new UserPermissionsInitialized(new User(wp_get_current_user()))]
            ],
            UserLoggedIn::class => [
                ['action' => 'wp_login', 'transformer' => fn(string $userLogin, WP_User $user) => new UserLoggedIn(new User($user))]
            ],
            UserLoggedOut::class => [
                ['action' => 'wp_logout', 'transformer' => fn($id) => new UserLoggedOut(new User(new WP_User($id)))]
            ]
        ];
    }

    /**
     * Load Action Scheduler if it's installed via Composer.
     *
     * @return void
     */
    public function load(): void
    {
        if (class_exists(InstalledVersions::class)) {
            $path = InstalledVersions::getInstallPath('woocommerce/action-scheduler');

            if (is_string($path) && $path !== '') {
                $file = $path . '/action-scheduler.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
        }
    }
}
