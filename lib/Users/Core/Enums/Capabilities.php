<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Granular capability slugs the SaaS gates features on.
 *
 * These are the vocabulary of the authorization layer: a feature (a screen, a
 * route, a domain action) requires a capability, and an org's session grants a
 * set of capabilities resolved from the entitlement authority
 * (auth.sirenaffiliates.com). Slugs are kebab-case and server-owned — the same
 * convention as the feature-flag slugs in {@see \Siren\Updates\Core\Models\Entitlements}.
 *
 * The authority may report either these granular slugs directly or a coarse
 * tier token ('essentials'/'plus'/'pro'); {@see \Siren\Users\Service\Services\CapabilityService}
 * expands a tier token into the granular capabilities it includes, so gating
 * code only ever checks a granular slug and works against either shape.
 *
 * @see \Siren\Users\Service\Services\CapabilityService
 */
class Capabilities
{
    use Enum;

    /** Essentials: group programs together (program groups). */
    public const ProgramGroups = 'program-groups';

    /** Essentials: distributor (multi-level) participants. */
    public const Distributors = 'distributors';

    /** Essentials: define custom payout currencies. */
    public const CustomCurrencies = 'custom-currencies';

    /** Essentials: collaborators own products sold through Stripe, Shopify, or another inbound source. */
    public const ProductOwnership = 'product-ownership';

    /** Plus: reusable collaborator groups. */
    public const CollaboratorGroups = 'collaborator-groups';

    /** Plus: Stripe Connect real-money payouts as a disbursement method. */
    public const StripePayouts = 'stripe-payouts';

    /** Plus: PayPal Payouts as a disbursement method. */
    public const PayPalPayouts = 'paypal-payouts';

    /** Plus: engagement/metric suppression filters (the program "Customer Filters" card). */
    public const CustomerSuppressionFilters = 'customer-suppression-filters';

    /**
     * Plus: link a customer to a collaborator for life, so the collaborator is
     * credited on the customer's later purchases. Recording customers is open
     * to every plan. Links already made keep crediting on a lower plan.
     */
    public const CustomerLinking = 'customer-linking';

    /**
     * Plus: make and duplicate custom notification rules. Every plan keeps
     * the 13 built-in notifications and can switch them off and reword
     * them. After a downgrade, custom rules keep their data but stop
     * sending, marked "needs Plus", until the org upgrades again.
     */
    public const NotificationRules = 'notification-rules';

    /**
     * Plus: any notification timing but "right away", such as a delay of
     * days.
     */
    public const NotificationTiming = 'notification-timing';

    /**
     * Plus: a notification audience narrower than everyone, by a
     * collaborator scope or a condition. The groups scope and condition also
     * need `collaborator-groups`, and the distributors scope `distributors`.
     */
    public const AudienceConditions = 'audience-conditions';

    /** Pro: POST /event/{slug} ingestion for headless frontends. */
    public const HeadlessEventIngestion = 'headless-event-ingestion';

    /**
     * Pro: ranked and parent-child collaborator group structures, and the
     * upline and downline cascade calculations that pay overrides along them.
     */
    public const ReportingLineOverrides = 'reporting-line-overrides';

    /**
     * Pro: the org's own trigger events, made on the Events screen. Pro holds
     * up to {@see \Siren\CustomEvents\Service\Services\CustomEventAllowance::PRO_LIMIT}
     * active ones at a time. Founder ruling, 2026-11-09.
     */
    public const CustomEvents = 'custom-events';

    /**
     * Plus: enrollers, the rules that add people to programs, distributors and
     * collaborator groups, or take them out, when something happens to them.
     */
    public const Enrollers = 'enrollers';

    /**
     * Full-Service: no limit on the org's own trigger events. No tier token
     * expands to it, so the entitlement authority reports it on its own for a
     * Full-Service org.
     */
    public const UnlimitedCustomEvents = 'unlimited-custom-events';
}
