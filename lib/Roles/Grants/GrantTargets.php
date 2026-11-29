<?php

namespace Siren\Roles\Grants;

use Siren\ApiKeys\Core\Models\ApiKey;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorApplications;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Models\CustomCurrency;
use Siren\Connect\Core\Models\LocalDataAccess;
use Siren\Connect\Core\Models\SaasConnection;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Credits\Core\Models\CreditEntry;
use Siren\Credits\Core\Models\CreditHold;
use Siren\CustomEvents\Core\Models\CustomEventType;
use Siren\Customers\Core\Models\CustomerDataAccess;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Extensions\PayPal\Core\Models\PayPalReceiver;
use Siren\Extensions\Stripe\Core\Models\ConnectOnboarding;
use Siren\Fulfillments\Core\Models\Autofulfiller;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutCredentials;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Metrics\Core\Models\Metric;
use Siren\Notes\Core\Models\AnyHandwrittenNote;
use Siren\Notes\Core\Models\DeletedNoteText;
use Siren\Notes\Core\Models\Note;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Core\Models\OrgWideRecords;
use Siren\Plus\Core\Groups\Models\CollaboratorGroup;
use Siren\Plus\Core\Enrollers\Models\Enroller;
use Siren\Products\Core\Models\Product;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Webhooks\Core\Models\WebhookSubscription;

/**
 * Every target an action check can name, each with a stable string key.
 *
 * These are the columns of the per-role grant table ({@see RoleGrants}). An
 * action check names its target by PHP class, which is an internal detail and
 * changes when a class moves. Anything outside PHP, such as the dashboard,
 * reads a grant by the key here instead, so a key never changes once it ships.
 *
 * A new target the code checks goes in this list with a new key, and
 * {@see \Siren\Tests\Roles\Grants\RoleGrantTableTest} fails until it does.
 */
final class GrantTargets
{
    /**
     * Each target and its key. Keys are lowercase words joined by
     * underscores, and no two targets share one.
     *
     * @var array<string, string>
     */
    public const KEYS = [
        PlatformManagerGrant::ROUTE => 'route',
        Alias::class => 'alias',
        ApiKey::class => 'api_key',
        AnyHandwrittenNote::class => 'any_handwritten_note',
        Autofulfiller::class => 'autofulfiller',
        Collaborator::class => 'collaborator',
        CollaboratorApplications::class => 'collaborator_application',
        CollaboratorGroup::class => 'collaborator_group',
        CollaboratorsPrograms::class => 'collaborator_program',
        ConnectOnboarding::class => 'stripe_connect_onboarding',
        Conversion::class => 'conversion',
        CreditEntry::class => 'credit_entry',
        CreditHold::class => 'credit_hold',
        Currency::class => 'currency',
        CustomCurrency::class => 'custom_currency',
        CustomEventType::class => 'custom_event_type',
        CustomerDataAccess::class => 'customer_data_access',
        DeletedNoteText::class => 'deleted_note_text',
        Distribution::class => 'distribution',
        Distributor::class => 'distributor',
        Engagement::class => 'engagement',
        Enroller::class => 'enroller',
        Fulfillment::class => 'fulfillment',
        InboundConnection::class => 'inbound_connection',
        LocalDataAccess::class => 'local_data_access',
        Mapping::class => 'mapping',
        Metric::class => 'metric',
        Note::class => 'note',
        Obligation::class => 'obligation',
        Opportunity::class => 'opportunity',
        Org::class => 'org',
        OrgWideRecords::class => 'org_wide_records',
        Payout::class => 'payout',
        PayoutCredentials::class => 'payout_credentials',
        PayPalReceiver::class => 'paypal_receiver',
        Product::class => 'product',
        Program::class => 'program',
        ProgramGroup::class => 'program_group',
        RecipeAccess::class => 'recipe_access',
        SaasConnection::class => 'saas_connection',
        Transaction::class => 'transaction',
        UtilitiesAccess::class => 'utilities_access',
        WebhookSubscription::class => 'webhook_subscription',
    ];

    /** The stable key for a target, or null for a target this list does not know. */
    public static function keyFor(string $target): ?string
    {
        return self::KEYS[$target] ?? null;
    }

    /**
     * Every target this list knows.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::KEYS);
    }
}
