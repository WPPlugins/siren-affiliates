<?php

namespace Siren\Engagements\Core\Services;

use Siren\Engagements\Core\Interfaces\InstalledEdition as Edition;
use Siren\Engagements\Core\Models\TriggerDefinition;
use Siren\Engagements\Core\Models\TriggerIntegration;
use Siren\Engagements\Core\Models\TriggerRoute;
use Siren\Extensions\Core\Enums\Features;
use Siren\Translations\Core\Services\TranslationService;

/**
 * Every event a program can trigger on, on any setup, as data a person keeps.
 *
 * It lives in a package every edition ships, because a lower edition doesn't
 * ship a higher edition's strategy classes and so can't discover them. Nothing
 * here refers to those classes.
 *
 * `tests/Engagements/Core/Services/TriggerCatalogTest.php` holds this file
 * to the code. It fails when a strategy registers that is in neither list below,
 * when a name or description here differs from its strategy's, when an
 * integration's declared features stop matching what's listed here, and when a
 * bucket differs from the one reports count an event in.
 *
 * Adding a strategy means adding it here too: to {@see self::events()} once it
 * can really fire, or to {@see self::NOT_OFFERED} until then.
 */
class TriggerCatalog
{
    /**
     * Strategies that register only when an integration declares their feature,
     * and that no shipped integration declares and nothing shipped raises. They
     * can't be made to work on any setup, so they aren't offered. If an
     * integration does declare one on some install, it registers there and
     * shows as that install's own event.
     *
     * @var list<string>
     */
    public const NOT_OFFERED = [
        'activityCompleted',
        'appointmentBooked',
        'appointmentCanceled',
        'appointmentHeld',
        'appointmentNoShow',
        'dealCreated',
        'dealLost',
        'dealReopened',
        'dealStageChanged',
        'dealValueChanged',
        'dealValueSet',
        'dealWon',
        'leadQualified',
        'leadDisqualified',
        'priceSubmitted',
        'proposalSent',
        'quoteAccepted',
        'quoteCreated',
        'quoteDeclined',
        'quoteExpired',
        'quoteSent',
    ];

    /** The integrations a coupon event can come from. */
    protected const COUPON_INTEGRATIONS = ['wc', 'edd', 'llms', 'nc', 'stripe', 'shopify', 'medusa'];

    /** The integrations a course or lesson event can come from. */
    protected const COURSE_INTEGRATIONS = ['llms', 'ld'];

    /** The integrations a form event can come from. */
    protected const FORM_INTEGRATIONS = ['gf', 'nf'];

    /**
     * The integrations a sale can come from: everything with a sale transformer
     * or an inbound order mapping.
     */
    protected const SALE_INTEGRATIONS = ['wc', 'edd', 'llms', 'ld', 'nc', 'gf', 'nf', 'stripe', 'shopify', 'medusa'];

    public function __construct(protected TranslationService $translator)
    {
    }

    /**
     * @return array<string, TriggerIntegration> Keyed by id.
     */
    public function integrations(): array
    {
        $rows = [
            new TriggerIntegration('wc', 'WooCommerce', true, 'woocommerce'),
            new TriggerIntegration('edd', 'Easy Digital Downloads', true, 'easy-digital-downloads'),
            new TriggerIntegration('llms', 'LifterLMS', true, 'lifterlms'),
            new TriggerIntegration('ld', 'LearnDash', true, 'learndash'),
            new TriggerIntegration('nc', 'North Commerce', true, 'north-commerce'),
            new TriggerIntegration('gf', 'Gravity Forms', true, 'gravity-forms'),
            new TriggerIntegration('nf', 'Ninja Forms', true, 'ninja-forms'),
            new TriggerIntegration('wordpress-core', 'WordPress', true, 'wordpress'),
            new TriggerIntegration('stripe', 'Stripe', false, 'stripe'),
            new TriggerIntegration('shopify', 'Shopify', false, 'shopify'),
            new TriggerIntegration('medusa', 'Medusa', false, 'medusa'),
        ];

        $byId = [];
        foreach ($rows as $row) {
            $byId[$row->id] = $row;
        }

        return $byId;
    }

    /**
     * @return array<string, TriggerDefinition> Keyed by id, in the order the list shows them.
     */
    public function events(): array
    {
        $rows = [
            new TriggerDefinition(
                id: 'referredSiteVisit',
                name: $this->translator->translate('Site Visited'),
                description: $this->translator->translate('Triggers an engagement when a collaborator can be associated with a site visit.'),
                plan: Edition::LITE,
                feature: null,
                needsSale: false,
                integrations: [],
                integrationNeed: null,
                howItHappens: $this->translator->translate('Siren records it when someone arrives on a site through a collaborator\'s referral link.'),
                howItHappensOnCloud: $this->translator->translate('Siren records it when someone arrives through a collaborator\'s referral link, on a connected site or a store with the tracking script, or when your server sends the visit.'),
                routes: [$this->siteVisitedRoute(), $this->browserVisitRoute(), $this->trackingScriptRoute()],
                activityType: 'site_visit',
                firesWith: [
                    TriggerDefinition::ANY_EDITION => $this->translator->translate('A visit through a referral link'),
                    Edition::PRO => $this->translator->translate('A visit through a referral link, or a visit your own code sends'),
                    Edition::CLOUD => $this->translator->translate('The tracking script, a connected WordPress site or a visit your server sends'),
                ]
            ),
            new TriggerDefinition(
                id: 'manual',
                name: $this->translator->translate('Manual Attribution'),
                description: $this->translator->translate('Triggers an engagement when a manager manually attributes a transaction to a collaborator.'),
                plan: Edition::LITE,
                feature: null,
                needsSale: false,
                integrations: [],
                integrationNeed: null,
                howItHappens: $this->translator->translate('Only a manager triggers it. On the Transactions screen, select the sales and choose Credit Collaborator. Code has no route for this event.'),
                howItHappensOnCloud: $this->translator->translate('Only a manager triggers it. On the Transactions screen, select the sales and choose Credit Collaborator. Code has no route for this event.'),
                routes: [],
                activityType: 'site_visit'
            ),
            new TriggerDefinition(
                id: 'boundCouponUsed',
                name: $this->translator->translate('Coupon code used'),
                description: $this->translator->translate('Triggers an engagement when a collaborator can be associated with a coupon code'),
                plan: Edition::LITE,
                feature: Features::Coupons,
                needsSale: false,
                integrations: self::COUPON_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a store that takes coupons'),
                howItHappens: $this->translator->translate('Only a store plugin on this site produces it, when a shopper uses a code bound to a collaborator. Code has no route for this event, and the sale route takes no coupon.'),
                howItHappensOnCloud: $this->translator->translate('A connected Stripe or Shopify store produces it from an order that carries a bound code, and a connected WordPress site forwards it from its store plugin. Your own code has no route for this event, and the sale route takes no coupon.'),
                routes: [$this->connectedStoreRoute(
                    'connected-store-coupon',
                    $this->translator->translate('An order from a connected store'),
                    $this->translator->translate('Connect Stripe or Shopify. An order that carries a code bound to a collaborator raises this event through that connection\'s webhook.')
                )],
                activityType: 'coupon_use'
            ),
            new TriggerDefinition(
                id: 'boundPostUsed',
                name: $this->translator->translate('Blog Post Visited'),
                description: $this->translator->translate('Triggers an engagement when someone visits a website written by the collaborator.'),
                plan: Edition::ESSENTIALS,
                feature: Features::Posts,
                needsSale: false,
                integrations: ['wordpress-core'],
                integrationNeed: $this->translator->translate('a connected WordPress site'),
                howItHappens: $this->translator->translate('Only WordPress produces it, when someone visits a post a collaborator wrote. Code has no route for this event.'),
                howItHappensOnCloud: $this->translator->translate('Only a connected WordPress site produces it, by forwarding the visit to Siren Cloud. Your own code has no route for this event.'),
                routes: [],
                activityType: 'content_view'
            ),
            new TriggerDefinition(
                id: 'collaboratorProductSold',
                name: $this->translator->translate('Collaborator Product Sold'),
                description: $this->translator->translate('Triggers an engagement when someone purchases a product owned by one or more collaborators.'),
                plan: Edition::ESSENTIALS,
                feature: Features::Products,
                needsSale: true,
                integrations: self::SALE_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a plugin that records sales'),
                howItHappens: $this->translator->translate('A store or form plugin on this site produces it from a sale that names a product a collaborator owns.'),
                howItHappensOnCloud: $this->translator->translate('A connected store or your own server produces it from a sale that names a product a collaborator owns.'),
                routes: [
                    new TriggerRoute(
                        'ingest-sale-product',
                        TriggerRoute::INGEST,
                        [Edition::PRO, Edition::CLOUD],
                        $this->translator->translate('Send the sale from your server'),
                        $this->translator->translate('Name the product in each item\'s externalId, the same id you gave the product\'s owners. trackingId is the Siren opportunity id.'),
                        'sale',
                        [
                            'source' => 'my-shop',
                            'externalId' => 'order-10542',
                            'total' => 149.99,
                            'trackingId' => 87,
                            'currency' => 'USD',
                            'items' => [
                                ['externalId' => 'sku-001', 'name' => 'Annual Plan', 'quantity' => 1, 'amount' => 149.99],
                            ],
                        ]
                    ),
                    $this->connectedStoreRoute(
                        'connected-store-product',
                        $this->translator->translate('An order from a connected store'),
                        $this->translator->translate('Connect Stripe or Shopify. An order for a product a collaborator owns raises this event through that connection\'s webhook.')
                    ),
                ],
                activityType: 'product_sale',
                firesWith: $this->saleRouteNeeds()
            ),
            new TriggerDefinition(
                id: 'collaboratorFormSubmitted',
                name: $this->translator->translate('Collaborator Form Submitted'),
                description: $this->translator->translate('Triggers an engagement when a collaborator can be associated with a form submission'),
                plan: Edition::ESSENTIALS,
                feature: Features::Forms,
                needsSale: false,
                integrations: self::FORM_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a form plugin'),
                howItHappens: $this->translator->translate('Only a form plugin on this site produces it. Code has no route for this event.'),
                howItHappensOnCloud: $this->translator->translate('Only a connected WordPress site with a form plugin produces it, by forwarding the submission to Siren Cloud. Your own code has no route for this event.'),
                routes: [],
                activityType: 'form_submission'
            ),
            new TriggerDefinition(
                id: 'courseCompleted',
                name: $this->translator->translate('Course Completed'),
                description: $this->translator->translate('Triggers an engagement for the course creator when a student completes their course.'),
                plan: Edition::ESSENTIALS,
                feature: Features::Courses,
                needsSale: false,
                integrations: self::COURSE_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a course plugin'),
                howItHappens: $this->translator->translate('Only a course plugin on this site produces it. Code has no route for this event.'),
                howItHappensOnCloud: $this->translator->translate('Only a connected WordPress site with a course plugin produces it, by forwarding the completion to Siren Cloud. Your own code has no route for this event.'),
                routes: [],
                activityType: 'content_view'
            ),
            new TriggerDefinition(
                id: 'lessonCompleted',
                name: $this->translator->translate('Lesson Completed'),
                description: $this->translator->translate('Triggers an engagement for the course creator when a student completes a lesson.'),
                plan: Edition::ESSENTIALS,
                feature: Features::Lessons,
                needsSale: false,
                integrations: self::COURSE_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a course plugin'),
                howItHappens: $this->translator->translate('Only a course plugin on this site produces it. Code has no route for this event.'),
                howItHappensOnCloud: $this->translator->translate('Only a connected WordPress site with a course plugin produces it, by forwarding the completion to Siren Cloud. Your own code has no route for this event.'),
                routes: [],
                activityType: 'content_view'
            ),
            new TriggerDefinition(
                id: 'opportunityBoundToCollaborator',
                name: $this->translator->translate('Opportunity Bound To Collaborator'),
                description: $this->translator->translate('Triggers an engagement when an opportunity bound to a collaborator generates a sale, even without a tracking click or coupon.'),
                plan: Edition::PLUS,
                feature: Features::Products,
                needsSale: true,
                integrations: self::SALE_INTEGRATIONS,
                integrationNeed: $this->translator->translate('a plugin that records sales'),
                howItHappens: $this->translator->translate('A store or form plugin on this site produces it from a sale on an opportunity bound to a collaborator.'),
                howItHappensOnCloud: $this->translator->translate('A connected store or your own server produces it from a sale on an opportunity bound to a collaborator.'),
                routes: [
                    new TriggerRoute(
                        'ingest-sale-bound',
                        TriggerRoute::INGEST,
                        [Edition::PRO, Edition::CLOUD],
                        $this->translator->translate('Send the sale from your server'),
                        $this->translator->translate('trackingId is the id of an opportunity already bound to a collaborator.'),
                        'sale',
                        ['source' => 'my-shop', 'externalId' => 'order-10543', 'total' => 149.99, 'trackingId' => 87]
                    ),
                ],
                activityType: null,
                firesWith: $this->saleRouteNeeds()
            ),
        ];

        $byId = [];
        foreach ($rows as $row) {
            $byId[$row->id] = $row;
        }

        return $byId;
    }

    /**
     * What a sale event takes on the editions where a merchant's server can send
     * the sale, so no store has to.
     *
     * @return array<string, string>
     */
    protected function saleRouteNeeds(): array
    {
        return [
            Edition::PRO => $this->translator->translate('A sale your server sends'),
            Edition::CLOUD => $this->translator->translate('A connected store or a sale your server sends'),
        ];
    }

    protected function siteVisitedRoute(): TriggerRoute
    {
        return new TriggerRoute(
            'ingest-site-visited',
            TriggerRoute::INGEST,
            [Edition::PRO, Edition::CLOUD],
            $this->translator->translate('Send the visit from your server'),
            $this->translator->translate('collaboratorId is a collaborator\'s id or an alias, such as tracking:summer-sale.'),
            'site-visited',
            ['collaboratorId' => 42]
        );
    }

    protected function browserVisitRoute(): TriggerRoute
    {
        return new TriggerRoute(
            'browser-visit',
            TriggerRoute::BROWSER,
            [Edition::PRO],
            $this->translator->translate('Record the visit from a visitor\'s browser'),
            $this->translator->translate('A headless storefront posts this with no credentials, and sends the stored opportunity id back in the X-Siren-OID header for a returning visitor.'),
            null,
            ['collaboratorId' => 'tracking:summer-sale']
        );
    }

    protected function trackingScriptRoute(): TriggerRoute
    {
        return new TriggerRoute(
            'tracking-script',
            TriggerRoute::SETUP,
            [Edition::CLOUD],
            $this->translator->translate('Add the tracking script to a store'),
            $this->translator->translate('A store\'s Tracking tab under Properties gives one line of script. It records referral visits from the visitor\'s browser.')
        );
    }

    protected function connectedStoreRoute(string $key, string $label, string $summary): TriggerRoute
    {
        return new TriggerRoute($key, TriggerRoute::SETUP, [Edition::CLOUD], $label, $summary);
    }
}
