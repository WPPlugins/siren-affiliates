=== Siren Affiliates - Affiliate & Partner Program Manager for WooCommerce ===
Contributors: alexstandiford, skagia
Tags: affiliate, referral, affiliate marketing, commission, partner program
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 3.6.256
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce affiliate plugin for affiliate, referral, partner & creator programs — commissions, royalties, and payouts. No code, no SaaS fees.

== Description ==

https://youtu.be/-o61dgt6DSk

**Siren lets you design multiple, specialized incentive programs from one WordPress site** — affiliate programs, revenue shares, royalties, performance bonuses, and more, all from your WordPress dashboard. Learn more at [sirenaffiliates.com](https://www.sirenaffiliates.com).

= Why Siren? =

* **Reward what matters.** Build programs around the metrics that drive your business, not just sales.
* **Automate performance and payouts.** Siren handles commission calculations and payments.
* **Reach new partner types.** Specialized programs fit creators, agencies, influencers, and educators.

= Flexible Program Types =

Siren gives you direct control over how programs are structured, so the software fits the partnership arrangement rather than the other way around. Start from one of 44 ready-made recipes, or build your own.

* **Affiliate Programs.** Track referrals through custom links, coupon codes, or landing pages, with flat-rate, percentage, tiered, or override commissions.
* **Referral Programs.** Turn existing customers into a growth channel with refer-a-friend rewards, store credit, and flat-bounty B2B referrals.
* **Partner & Reseller Programs.** Run invite-only partner programs, channel and reseller commissions, and marketplace vendor revenue shares — for example, a 70/30 vendor split.
* **Creator & Royalty Programs.** Pay creators and instructors a royalty on every sale of their product or course — the Udemy and Skillshare revenue model, rebuilt for WordPress.
* **Sales Commissions.** Pay a sales team with per-rep commissions, manager overrides, new-business vs. renewal rates, and monthly bonus pools.
* **Lead-Generation Bounties.** Pay a flat bounty for every qualified form submission with Gravity Forms or Ninja Forms — no sale required.
* **Loyalty & Rewards.** Reward repeat customers with store credit and milestone rewards that keep them coming back.

Every program can also credit the content that influenced a sale. Siren's **Blog Content Program** awards a commission when a customer *reads* a post, not only when they click a link — so you still capture buyers who arrive from AI assistants like ChatGPT and skip the affiliate link entirely.

= Start From a Recipe =

Not sure where to begin? Apply a complete, pre-configured program in a few clicks from the built-in recipe browser, then customize it. Popular starting points include the Basic Affiliate Program, Coupon-Based Influencer Program, Refer-a-Friend Program, Invite-Only Partner Program, and Customer Rewards Program — and 12 of the recipes run on the free Siren Lite tier.

= Partnerships That Collaborate, Not Compete =

Traditional affiliate tools credit a single partner per sale. Siren can split credit across every partner who contributed, using the attribution model you choose per program.

* **Shared Engagement Pool.** Rewards are divided evenly among all contributing partners.
* **Performance Weighted Pool.** Rewards are distributed based on relative engagement scores.
* **Top Score Wins.** The partner with the highest engagement score receives the entire reward.

= 10 Core Capabilities =

1. **Custom Program Builder.** Design incentive programs without writing code.
2. **Recipe Import.** Apply a complete program setup from a template in one click.
3. **Partner Dashboard.** Partners get their own login to track earnings and payments.
4. **Automatic Calculations.** Rewards are calculated from your program rules.
5. **Multi-Level Programs.** Tiered reward structures for long-term partner growth.
6. **Payout Manager.** Send rewards through PayPal or bank transfer.
7. **Reward Stacking.** Combine programs for layered reward arrangements.
8. **Performance Bonuses.** Pay bonuses based on last period's results.
9. **Product-Specific Programs.** Different reward rates per product or category.
10. **Coupon Attribution.** Credit partners through coupon codes, without link clicks.

= Deep Integrations =

Siren works seamlessly with the WordPress plugins you already use.

* **WooCommerce.** Automatic order tracking, product-based commissions, coupon attribution, and subscription support. See the [WooCommerce affiliate plugin guide](https://www.sirenaffiliates.com/integrations/woocommerce-affiliate-plugin).
* **Easy Digital Downloads.** Affiliate and partner programs built for digital products, licenses, and recurring revenue.
* **LifterLMS.** Share course revenue with instructors, experts, and partners from inside your LMS.
* **LearnDash.** Reward instructors and partners for course sales and enrollments.
* **Gravity Forms.** Turn any form into a collaborator signup, lead capture, or lightweight checkout flow.
* **NorthCommerce.** Support modern, high-AOV offers and creator-driven launches.

== Third-Party Services ==

This plugin connects to external services operated by Novatorius, LLC in the following situations:

= Contextual Help Documentation =

When you open the help panel inside the Siren admin screens, the plugin fetches documentation articles from [sirenaffiliates.com](https://www.sirenaffiliates.com/documentation). Only the requested article slug is sent. No personal data, site data, or tracking information is transmitted. Responses are cached locally for 24 hours.

= Recipe Import (Program Templates) =

When you import a program recipe from the Siren website, the plugin fetches the recipe configuration from the Siren Beacon service at `beacon.sirenaffiliates.com`. This sends only the recipe ID. After the recipe is applied, the plugin notifies Beacon that the recipe was consumed so it cannot be reused. No personal data or site data is transmitted.

These services are governed by the [Novatorius Terms of Service](https://www.sirenaffiliates.com/terms-and-conditions) and [Privacy Policy](https://www.sirenaffiliates.com/privacy-policy).

Siren Cloud is an optional paid service from Novatorius, LLC that runs your affiliate programs for you. The plugin's Siren Cloud screen explains it and links to its sign-in and sign-up pages. The plugin does not connect to Siren Cloud and sends it no data. Moving a store to Siren Cloud uses a separate plugin, the Siren Cloud Connector.

== Bundled Libraries ==

This plugin bundles the following third-party libraries, each shipped with its license text:

* [Opis JSON Schema](https://github.com/opis/json-schema), [Opis String](https://github.com/opis/string), and [Opis URI](https://github.com/opis/uri) — Apache-2.0
* [Select2](https://github.com/select2/select2) — MIT
* [Action Scheduler](https://github.com/woocommerce/action-scheduler) — GPLv3
* PHPNomad framework packages and Novatorius libraries — first-party code by the plugin author, distributed under this plugin's GPL license

== Build and Source Code ==

The compiled React admin bundles shipped with this plugin (everything under `frontend/`) are built from the human-readable TypeScript/React source code included in this plugin package under `frontend-source/`. Every shipped bundle's source is present — entry points live in `frontend-source/src/platform/wordpress/entries/`, one per compiled bundle.

To rebuild the compiled assets from the included source:

1. `cd frontend-source`
2. `npm install`
3. `npm run build:wordpress:lite`

The compiled output is written to `frontend-source/dist/wordpress-lite/`, mirroring the bundles shipped under `frontend/`. Build configuration is included in `frontend-source/vite.config.ts`, `frontend-source/package.json`, `frontend-source/tailwind.config.ts`, and `frontend-source/postcss.config.js`.

This plugin also bundles Select2 for specific extension admin screens. The upstream Select2 source is publicly available at https://github.com/select2/select2

== Installation ==

1. Go to Plugins > Add New in your WordPress admin and search for "Siren Affiliates", or download the plugin and upload the zip file.
2. Activate the plugin through the Plugins screen.
3. Navigate to **Siren** in the admin menu to create your first program.

= Minimum Requirements =

* PHP 8.2 or higher
* WordPress 6.4 or higher

== Frequently Asked Questions ==

= How do I create an affiliate program with Siren? =

Navigate to Siren in your WordPress admin menu and click "Add Program." Choose your commission structure, set the rules for how partners earn rewards, and publish. Partners can sign up through a registration form or be added manually.

= Can I run multiple affiliate programs at the same time? =

Yes. Create as many programs as you need, each with its own commission rates, attribution rules, and eligible partners.

= Does Siren work with WooCommerce? =

Yes. Siren integrates deeply with WooCommerce, including automatic order tracking, product-based commissions, coupon attribution, and full WooCommerce Subscriptions support for recurring commissions.

= Does Siren support recurring commissions for subscriptions? =

Yes, on Essentials and up. A WooCommerce Subscriptions renewal order, an Easy Digital Downloads Recurring Payments renewal, a later payment on a LifterLMS recurring access plan or a North Commerce subscription renewal order counts as a renewal, never as a new sale, and each program that includes Renewals pays on it. A renewal pays the partners who earned the first sale, as things stood then. Later clicks, coupons and lifetime links don't move the subscription to someone else, and neither does a refund of the first payment. Two programs that both pay renewals each pay, unless you put them in a program group, which pays only the sale's winner.

= What is a "collaborator" in Siren? =

Siren's term for any partner who earns rewards through your programs: affiliates, content creators, agency partners, resellers, and more.

= What attribution models does Siren support? =

Siren supports shared engagement pools that split rewards evenly, performance-weighted pools that distribute proportionally to contribution, and top-score-wins where a single partner takes the full reward.

= How does Siren handle tracking performance? =

Visitor tracking records a lightweight engagement event; commission calculation and attribution run in background jobs via Action Scheduler rather than during page loads.

= Can partners track their own earnings? =

Yes. Siren includes a partner dashboard where collaborators can log in to view their earnings, track referrals, and see payment status. They do not need WordPress admin access.

= How are payouts handled? =

Siren's Payout Manager lets you send rewards directly to partners. Approved commissions are compiled into payout records that you can fulfill through PayPal, bank transfer, or other methods.

= Is there a free WooCommerce affiliate plugin? =

Yes. Siren Lite is free and runs a complete WooCommerce affiliate program — unlimited affiliates, link and coupon tracking, automatic commission calculation, and a partner dashboard. Twelve of the built-in starter recipes work on the free tier. Paid tiers add scheduled distributions, overrides, and additional program types.

= What is a good affiliate plugin for beginners? =

Siren is built for non-developers. Pick a starter recipe such as the Basic Affiliate Program, apply it in a few clicks, and you have a working program with sensible defaults. No code, no separate SaaS account, and no per-affiliate fees.

= What is the best AffiliateWP alternative? =

Where a traditional affiliate plugin credits a single affiliate per sale, Siren can run multiple programs at once and split credit across every partner who contributed, using the attribution model you choose per program. It also covers referral, partner, creator, sales-commission, lead-generation, and loyalty programs from the same plugin.

= Does Siren support multi-level, tiered, or override commissions? =

Yes. Siren supports tiered programs where senior partners earn an override on the sales their recruits refer, VIP and standard rate tiers, and manager overrides for sales teams. You define the reporting lines and the rates.

= Can I run an affiliate program for digital products or Easy Digital Downloads? =

Yes. Siren integrates with Easy Digital Downloads for affiliate and partner programs built around digital products, licenses, and recurring revenue, including coupon attribution and per-product commission rates.

= Does Siren work with LearnDash and LifterLMS courses? =

Yes. Siren works with LearnDash and LifterLMS, so you can pay affiliates for course sales, share course revenue with instructors, and run instructor royalty or revenue-share programs from inside your LMS.

= Can affiliates be tracked with coupon codes instead of links? =

Yes. Each collaborator can be assigned a unique coupon code, and Siren credits the sale whenever that code is used at checkout — no link click required. This is ideal for influencers who share codes on Instagram, TikTok, or YouTube.

= Can I run a refer-a-friend program for my customers? =

Yes. Siren's referral programs give each customer a unique link or code and reward them, often in store credit, when a friend they refer makes a purchase. You can also run flat-bounty B2B referral programs.

= Does Siren require WooCommerce? =

No. WooCommerce is the deepest integration, but Siren also works with Easy Digital Downloads, North Commerce, LearnDash, LifterLMS, and form plugins like Gravity Forms and Ninja Forms — so you can track sales, course enrollments, or lead submissions.

== Screenshots ==

1. Programs list
2. Program editor: rates, attribution rules, engagement types
3. Collaborators list
4. Collaborator detail with earnings breakdown
5. Conversions with engagement history
6. Transactions across all programs
7. Obligations review queue
8. Fulfillments (payout batches)
9. Fulfillment detail
10. Recipe import
11. Partner dashboard
12. Partner rewards
13. Partner performance charts
14. Partner coupons
15. Partner profile
16. Add-program chooser: build from scratch or start from a recipe
17. Recipe browser: ready-made program setups filtered to your store
18. Recipe detail: goals, rewards, and compatibility at a glance
19. Recipe setup wizard with optional add-ons

== Changelog ==

= 3.6.256 =

* Fixed: Updating a paid edition in place no longer shows an error.
* New: When the Siren Cloud Connector moves a store to Siren Cloud, Siren Affiliates finishes the work it has queued, hands the store over, and stays installed with its data until the move is done.
* New: Siren Affiliates deactivates itself, and says why, when you activate it on a store that runs on Siren Cloud through the Siren Cloud Connector.
* New: Collaborators on Siren Plus and Pro can add the PayPal email they want to be paid at from the Profile page of their portal, and admins can set it from the collaborator's page.
* New: Conversions can be approved or rejected from their detail page.
* New: The obligations list shows the reward a pending conversion will produce, labelled Awaiting conversion approval, and has a filter for it. The reward can join a fulfillment once the conversion is approved.
* Improved: Siren Affiliates is smaller and loads less, because the code that runs a store on Siren Cloud ships only in the Siren Cloud Connector.
* Improved: A failed payout shows why and when it failed under its Failed badge on the fulfillment screen. The fulfillments list counts failed payouts, marks those fulfillments Needs attention, and can show only them.
* Improved: Cancelled and refunded transactions show their own status and can be filtered.
* Improved: Distributors list their distributions and the collaborators they cover.
* Improved: Detail screens show the collaborator, program, conversion and payout a record is linked to.
* Improved: Amounts are formatted the same way on every screen, in the currency of the record.
* Improved: Forms say what is missing before they can be saved, and controls are named for screen readers.
* Improved: The Logs screen shows each error's message and where it happened.
* Improved: A subscription renewal pays the collaborators who earned the original sale, through the programs that earned it. Later clicks and purchases don't move it to someone else, a program group pays it through one program, and a refund or rejection of the first payment doesn't stop it.
* Improved: The in-app help for conversion types and program groups, and the FAQ on recurring commissions, explain who a subscription renewal pays.
* Improved: Collaborator screens show collaborator groups only on Siren Plus and Pro, which include them.
* Improved: On the free plugin, a recipe that sets up automatic payouts says they need Siren Essentials.
* Improved: The REST API lists for collaborators, programs, program groups, opportunities and collaborator groups answer without a fields parameter.
* Fixed: Updating a paid edition from the Plugins screen downloads the update, however long ago Siren found it.
* Fixed: Programs that pay on renewals earn commission on each later payment of a LifterLMS recurring access plan, such as a monthly membership, and on each North Commerce subscription or payment plan renewal. Refunding one of those payments reverses only its renewal commission.
* Fixed: Programs set to approve commissions automatically approve them for LifterLMS recurring access plans. The sale is approved when its first payment succeeds, and each renewal when its own payment succeeds.
* Fixed: A LifterLMS sale on an access plan with a trial earns commission on the trial price, which is what its first payment took, so the first full charge after a free trial pays once, as a renewal.
* Fixed: Programs that pay on renewals earn commission on each WooCommerce Subscriptions renewal order and Easy Digital Downloads Recurring Payments renewal, which counts as a renewal and never as a new sale.
* Fixed: WooCommerce Subscriptions renewals earn commission on stores with WooCommerce Admin turned off.
* Fixed: A fixed payout typed in the program editor pays that amount, so typing 10 pays 10.00. Programs saved before this update keep the amount they stored, so open each fixed-payout program and check its amount.
* Fixed: Commission rates with a fraction, such as 12.5%, pay at the full rate.
* Fixed: Fixed-per-product programs pay for each unit sold, and transaction and order totals count the quantity of each line.
* Fixed: Fixed Per Lead programs made in the program editor credit leads.
* Fixed: A site visit counts once, however many programs the collaborator is in.
* Fixed: Engagements end on the expiry set on their program. An engagement already past it ends when the next conversion is recorded.
* Fixed: Emptying the Engagement Expiration field in the program editor removes the program's expiry, the same as entering 0, and recipe exports include every program's engagement expiry.
* Fixed: Signing up again for a program a collaborator is already in completes the sign-up and keeps them in the program.
* Fixed: A refund takes its reward out of a payout that has not been sent. A payout that is already processing or paid stays as it is.
* Fixed: A fulfillment becomes complete when all of its payouts are paid.
* Fixed: On Siren Plus and Pro, retrying a Stripe payout that Stripe refused sends a new request, so the retry goes through once the cause is fixed.
* Fixed: On Siren Essentials and up, store credit stays right when an order is cancelled, paid late, and cancelled again.
* Fixed: An order that reaches Siren twice at the same moment is recorded as one transaction, with one set of conversions.
* Fixed: A sale sent to the REST API with a currency is recorded in that currency.
* Fixed: The REST API accepts every obligation status when an obligation is created or updated.
* Fixed: Distributors save their split choice. The distributor editor offers metric choices when you set up rewards, and checks that a percentage is between 0 and 100 and that a schedule is made of date phrases it can read.
* Fixed: A distributor keeps one open distribution when sales and visits arrive together, and extra open distributions are merged into the oldest. A refund lowers only a distribution that is already open and stops at zero. A distribution is marked complete once each collaborator's reward is written.
* Fixed: A distributor's collaborator count leaves out trashed collaborators.
* Fixed: Earnings and activity totals on the collaborator reports count every reward and visit when many are recorded at once.
* Fixed: A collaborator's page lists that collaborator's own conversions and engagements.
* Fixed: The program and distributor editors keep a saved currency when opened, keep changes typed while the page loads, and keep the Update button available.
* Fixed: Lists keep their search while you sort, filter, or wait for them to load, and offer sorting only on columns that can be sorted.
* Security: Security hardening for headless event tracking, CSV exports and collaborator payout details.
* Changed: The Siren Cloud screen explains what Siren Cloud does for your store and links to sign in to Siren Cloud or create an account. Siren Affiliates no longer connects to Siren Cloud itself. To move a store to Siren Cloud, install the Siren Cloud Connector, which you get from Get the connector on Siren Cloud's Integrations screen.
* Changed: On the free plugin, a program that pays in a custom currency, such as points, is turned off with a notice that names it, because custom currencies come with Siren Essentials. Siren never pays its rewards in another currency instead. Switch the program to your store's currency and turn it back on, or upgrade.
* Changed: On Siren Pro, a headless site's browser sends referral visits to their own route, /track/visit. Every other event, site visits included, needs an administrator's or Siren Platform Manager's credentials.
* Changed: A tracking code belongs to one collaborator, and saving a code another collaborator holds is refused. If two collaborators already share a code, open one of them and save a different tracking code.
* Changed: REST API lists return at most 200 records per page, a bulk action accepts at most 500 ids, and a payout export accepts at most 10,000 payouts in one request. The fulfillment screen sends a longer selection in parts and still gives you one file.
* Changed: The REST API checks the type, length and range of the fields it is sent, and that every record a request names exists. A request that does not pass gets a 400 response that names the field.

= 3.5.5 =

* Improved: Maintenance and stability improvements.

= 3.5.4 =

* Improved: Pricing and upgrade screens now list the features included in Siren Plus and Siren Pro.

= 3.5.3 =

* Improved: Recipes that need a paid plan are now flagged before the setup wizard starts, with the required plan named and an upgrade link.
* Fixed: Applying a recipe that includes collaborator groups on Siren Essentials now explains that collaborator groups require Siren Plus or Siren Pro.

= 3.5.2 =

* New: Set up Stripe and PayPal automatic payouts directly from the payout method picker. Providers that still need credentials appear under "Needs setup" and open their settings in place (Plus and Pro).
* Improved: A payout method must have saved credentials before it can be assigned to a currency.
* Fixed: The "Send Signup Email" bulk action now reports how many emails were sent and shows a clear message when none could be sent.
* Fixed: Saving PayPal credentials now keeps your selected live or sandbox environment unless you change it.
* Fixed: Siren Cloud now delivers collaborator invitations, signup emails, password resets, and re-sent invitations reliably.

= 3.5.0 =

* New: PayPal Payouts joins Stripe as an automatic fulfillment method (Plus and Pro).
* New: Stripe Connect Express fulfillment. Collaborators connect their own Stripe account and receive payouts directly (Plus and Pro).
* New: Automatic fulfillment. Approved payouts can run through your configured fulfillment method without manual steps (Plus and Pro).
* New: Credit coupons. Issue store credit per currency with auto-apply, including Easy Digital Downloads and LifterLMS support (Essentials and up).
* Improved: Sale transactions now include each line item's quantity.
* Improved: PayPal payouts in currencies without decimal units, such as JPY, HUF, and TWD, now show a clear message instead of being rounded.
* Fixed: WooCommerce sales now record the full order contents even when order items are saved after the order is created, so commissions are credited correctly.
* Fixed: An error that could interrupt completed North Commerce checkouts.
* Fixed: Distribution pools now count each sale's revenue once.
* Fixed: List screens now show your latest changes right after you edit a record.

= 3.4.2 =

* New: Customer filters let programs and distributors reward only genuinely new customers (Plus).
* New: Lifetime commissions. A customer can stay linked to the collaborator who referred them, so later purchases credit the same collaborator.
* Fixed: Sale events sent through the event ingestion API are processed correctly again.
* Fixed: Headless event ingestion is available again on WordPress sites running Siren Pro.
* Security: Security hardening for Siren Cloud.

= 3.4.1 =

* Fixed: The collaborator dashboard is no longer hidden behind the portal sidebar.
* Fixed: An error that could stop Siren Lite from loading on some sites.

= 3.4.0 =

* New: Starter recipes. Browse a catalog of ready-made program setups, filtered to what works with your store, and launch a fully configured program in a few clicks.
* Fixed: Assigning a collaborator to a coupon works again on Easy Digital Downloads 3.x.
* Fixed: Ninja Forms integration labels now load from the plugin's own translations.

= 3.3.0 =

* New: Collaborator groups. Create reusable groups of collaborators and bind them to a program or distributor to control who is eligible (Plus).
* New: Hierarchical group structures and cascade payouts that credit peers up or down a chain, one layer at a time (Pro).
* New: Ninja Forms integration.
* New: Recipes can include collaborator groups and calculation types.
* Improved: Status changes made anywhere in Siren now appear in each record's activity feed.
* Improved: Integrations can register their own transaction sources (for developers).
* Improved: Updated the database layer for better compatibility and reliability.
* Fixed: Reports now group by type, respect the selected date range, and support comparison metrics, including standings.
* Fixed: Balances and earnings now update for obligations that Siren issues automatically.
* Fixed: Links from a conversion to its engagement now open correctly in the admin.
* Fixed: The collaborator dropdown is no longer empty when creating a new WooCommerce product.
* Fixed: An error that could occur when reading WooCommerce product categories.
* Fixed: Saving programs and other records now works on servers that block some REST API request types.
* Fixed: Manually crediting a collaborator for a transaction now completes reliably.
* Fixed: Calculation settings are migrated automatically when upgrading from an earlier 3.x version.

= 3.2.6 =

* Improved: Maintenance and stability improvements.

= 3.2.5 =

* Fixed: An issue that could stop Siren Lite from loading or showing its admin menu.

= 3.2.4 =

* Fixed: The collaborator selector on WooCommerce, Easy Digital Downloads, LifterLMS, and North Commerce screens.
* Improved: More reliable database setup when Siren Lite is installed.

= 3.2.3 =

* Fixed: Recipe exports now follow the recipe format, so they import cleanly.
* Improved: Maintenance and stability improvements.

= 3.2.2 =

* Improved: Maintenance and stability improvements.

== Upgrade Notice ==

= 3.6.256 =
Adds renewal commissions for LifterLMS and North Commerce and fixes paid edition update downloads. Moving to Siren Cloud uses the Siren Cloud Connector. After updating, check the amount on each fixed-payout program.

= 3.5.5 =
Adds Stripe and PayPal setup from the payout method picker, improves signup email reporting and Siren Cloud email delivery, and flags recipes that need a higher plan before the setup wizard starts.

= 3.5.0 =
Adds PayPal Payouts, Stripe Connect Express, automatic fulfillment, and credit coupons, and improves WooCommerce, North Commerce, and distribution pool accuracy.
