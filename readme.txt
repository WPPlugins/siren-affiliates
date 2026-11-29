=== Siren Affiliates - Affiliate & Partner Program Manager for WooCommerce ===
Contributors: alexstandiford, skagia
Tags: affiliate, referral, affiliate marketing, commission, partner program
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 3.6.270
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

Siren Cloud is an optional paid service from Novatorius, LLC that runs your programs for you. The plugin's Siren Cloud screen explains it and links to its sign-in and sign-up pages. The plugin does not connect to Siren Cloud and sends it no data. Moving a store to Siren Cloud uses a separate plugin, the Siren Cloud Connector.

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

`frontend-source/lite-paid-sources.json` lists the source files of Siren's paid editions that this plugin leaves out. Their code is not in this plugin, as source or compiled, and the commands above rebuild every bundle from the included source alone.

This plugin also bundles Select2 for specific extension admin screens. The upstream Select2 source is publicly available at https://github.com/select2/select2

The chart on record screens is compiled into those bundles from these npm packages, at the versions in `frontend-source/package-lock.json`: [dagre](https://github.com/dagrejs/dagre) and [graphlib](https://github.com/dagrejs/graphlib), both MIT, and [d3-shape](https://github.com/d3/d3-shape) and [d3-path](https://github.com/d3/d3-path), both ISC. Their license text is in `THIRD-PARTY-LICENSES.txt`.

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
20. Program groups: decide which program wins when several could credit a sale
21. Distributors: share a bonus pool among collaborators on a schedule
22. Siren Cloud: move the commission and payout work off your store

== Changelog ==

= 3.6.270 =

* New: Choose or make a program group in a program's Basics, and a collaborator group in Who can earn, without leaving the program or distributor. A picked group shows what it does and what else uses it.
* New: Enrollers, application forms, a collaborator's record and the bulk Add to group action can each make a new collaborator group in place.
* Improved: The lists of program groups and collaborator groups show what uses each group, with a filter for groups nothing uses yet.
* Improved: Changing a collaborator group that other programs use can save a copy for one program only. Siren makes the copy in the background, and the program keeps paying through the original group until the copy is ready.
* Improved: A new condition set, or one whose conditions you change, finds who matches within moments of saving, so "Starts matching" and "Stops matching" rules no longer wait for the next daily check.
* Changed: Program groups and Collaborator groups have left the main menu. Open them with the Program Groups button on the Programs list and the Groups button on the Collaborators list. Links to a group still work.
* Changed: WooCommerce orders from a customer linked to a collaborator now credit that collaborator however the order reaches Siren, as classic checkout orders paid at checkout already did. This includes block checkout orders from a new browser, orders paid after checkout, orders your staff confirm, take by hand or import, orders created through the REST API, and old orders you mark processing or completed now, even ones placed before the link existed. Siren never records an order twice. None of this changes how a site connected to Siren Cloud credits its sales.
* Changed: On the orders that change, a collaborator can lose credit. In a program where only the newest engagement earns, the linked collaborator now earns instead of a collaborator who referred the visit or whose coupon was used at the cart. In a program that skips customers already attributed to a collaborator, an engagement made at the sale, such as a product owner's, is now skipped on a linked customer's order.
* Changed: On a store that keeps its own records, with customer links or without, orders your staff confirm, take by hand or import no longer credit whoever referred the staff member's own browser. A payment a gateway confirms in a background task no longer credits whoever referred the browser of the visitor who started the task, unless that visitor is the signed-in customer. When Siren has tied one tracked visit to the customer's account, the collaborator who referred that visit or whose coupon was used there earns instead. Otherwise only the customer's linked collaborators and the owner of a product in the order earn.
* Changed: A subscription renewal pays whoever the subscription's first order paid. Subscriptions whose first order Siren recorded before this update renew as before. For a subscription started after it, a collaborator who gains or loses the first order under these changes gains or loses every renewal too.
* Changed: On a store that keeps its own records, each buyer of a WooCommerce order Siren records, named by their account or billing email, becomes a customer, including buyers of orders taken by hand or imported. A customer's page lists those orders from this update on.
* Changed: In Siren Cloud, if your own code or an outside tool saves a collaborator, program or distributor and sends null for its programs, distributors, groups or collaborators, Siren now leaves that list as it is, as on WordPress. Before, null removed everyone on the list, or refused the save for a collaborator's programs. To remove them all, send an empty list.
* Fixed: Choosing a program group in a program's Basics now saves.
* Fixed: Adding a program to a program group moves it out of the group it was in, and the screen says so before you save.
* Fixed: Moving a store to Siren Cloud now finishes when two programs, program groups, collaborator groups or distributors share a name. Each one moves with its own settings and members, and a move that stopped on this finishes when you run it again.
* Fixed: Returning to the Siren Cloud setup wizard keeps your latest saved progress.
* Fixed: A store that runs the Siren Cloud Connector and never ran another Siren plugin keeps its PHP error log free of Siren database errors when its scheduled tasks run.
* Fixed: Moving a store with activity notes to Siren Cloud completes, and each note arrives linked to the same collaborators, programs and other records it named on the store. A handwritten note keeps its newest text and its earlier versions, and a member or customer of your store that it mentions is named in words.
* Fixed: A collaborator group's screen lists the programs using the group that are not in the Trash, and shows a program again when you restore it. The lists of programs and distributors using a group no longer stay on a loading message.
* Fixed: On WordPress, switching a program or distributor from a collaborator group to collaborators you pick now removes the group, as it does in Siren Cloud. People who were in it only through the group leave it, and the people you picked stay.
* Fixed: On WordPress, emptying a collaborator group's description and saving now clears it, as in Siren Cloud, and a program group save that sends no list of programs is refused instead of ending in an error.
* Fixed: In Siren Cloud, while a store is still moving over, its own site keeps running its scheduled distributions, releasing rewards when their hold period ends and reminding collaborators about waiting payouts. Siren Cloud takes these over once the move finishes.
* Fixed: In Siren Cloud, when your site takes a collaborator out of a program, distributor or group, or removes a coupon code or custom field, after a move's first copy, the change carries over when the move finishes. The move's report lists what it removed, and what it kept and why.
* Security: Security hardening for collaborator memberships and background jobs.

= 3.6.269 =

* Changed: If your own code or an outside tool sends refunds to Siren, it must now include each refund's id from your store, as refundId, or Siren won't record the refund. Stores that use Siren's built-in integrations need to do nothing, and a refund sent twice is recorded once.
* New: A distributor can pay each collaborator a bonus on their own sales in the programs or program groups you choose, once they meet the conditions you set, such as a minimum number of sales. In Siren Cloud, collaborators follow their progress under Pools and bonuses in their portal.
* New: Add Program and Add Distributor walk you through setup one step at a time, with a note on what each step does and a flowchart of what you have built so far. You can save a program half set up as a draft and finish it later with Continue setup. A draft earns nothing and sends no announcements.
* New: Three more staff roles on WordPress and in Siren Cloud. A Program Manager runs programs, collaborators and applications. A Payout Manager approves and sends payouts and manages the Stripe and PayPal keys. A Viewer can look around but can't change anything.
* New: A recipe can add a bonus to a program you already run. When you import it, Siren asks which of your programs to use, with a search to find it.
* Improved: The flowcharts on program, program group, event and distributor screens show which bonuses each program's sales feed, what each one pays, who keeps it and its conditions, in plain words.
* Improved: A distributor's screen opens with what it pays, to whom, when and on what condition. On program and distributor screens the flowchart sits behind a toggle, so the settings come first.
* Improved: The collaborator portal keeps Profile, sign out and a Dark mode switch in an account menu at the bottom of the sidebar, as the admin dashboard does. In Siren Cloud, the menu also holds Email preferences and Linked emails.
* Improved: Older activity notes no longer store the email address of the member who made the change. They read the same as before.
* Improved: Draft programs now appear at the top of the programs list, ahead of active and inactive programs, whichever column you sort by.
* Improved: Program and distributor screens leave out a field that doesn't apply, such as the month on a schedule that runs every week or month, and the auto-approve line on a program that rewards leads.
* Improved: A distributor's schedule step says that on the day you choose, Siren records what each collaborator is owed, and money moves only when you run a payout. A program's fixed reward field is labelled Reward amount.
* Improved: On program and distributor screens, each closed card shows its main setting first in large type, such as "20% of each sale", with the details in small labels. Click anywhere on a card to change it.
* Improved: The help tips for each way of giving credit, and for each way a distributor splits its pool, show a small example chart of who gets what.
* Improved: Saving a program with many collaborators picked or removed is much faster. The activity notes and emails for the new collaborators now follow a moment later.
* Improved: On a store connected to Siren Cloud, the Siren log records one warning when Siren Cloud stops answering and one note when it answers again, instead of a warning for every page read in between.
* Improved: Approval requests and the emails sent to admins now also go to Platform Managers and Program Managers. In Siren Cloud, a manager who works on some stores only gets the emails about those stores.
* Improved: On program and distributor screens, a step you still need to fill in turns yellow on the flowchart with a short prompt, such as "Choose which parts of a sale count", in place of the "Before you can save" box. Pressing Save takes you to the first yellow step.
* Improved: Importing a recipe now walks you through it one step at a time, and its review step says what each new distributor pays, when, and on what condition before anything is created.
* Improved: On program and distributor screens, the Continue, Create and Update buttons stay easy to read while a step still needs an answer, screen readers no longer call them unavailable, and pressing one takes you to that step.
* Fixed: A distributor's screen and flowchart name every collaborator you picked, even on stores with more than 200 collaborators.
* Fixed: Saving a program or distributor keeps a reward that needs an integration that isn't connected, such as a coupon reward while your store is disconnected, along with its amount. The screen marks it "Kept as is" and lets you remove it.
* Fixed: Removing collaborators from a program on the program screen now adds the same "removed from program" activity note that removing them from the collaborator list does.
* Fixed: Merging customers and choosing a property for products on a WordPress site now show the questions to answer instead of ending in an error.
* Fixed: Gravity Forms entries from visitors who are not logged in now raise a lead for the referring collaborator.
* Fixed: On WordPress, a collaborator whose account is deactivated or waiting for approval can view their portal but not change it, as in Siren Cloud.
* Fixed: A program that pays only on the products a collaborator owns, such as a royalty or a vendor split, now pays the owners you set in Siren on every sale, from a Medusa store or any store connected to Siren Cloud as from WooCommerce, Easy Digital Downloads, North Commerce, LifterLMS, LearnDash, Gravity Forms, Stripe and Shopify. A variation with no owner of its own pays its parent product's owners.
* Fixed: On WordPress, when a collaborator, a Siren staff member or an administrator signs in, a referral visit tied to their own account stops counting, so their own purchases don't earn a referral reward.
* Fixed: A store that runs the Siren Cloud Connector keeps its checkout, its Siren Cloud screen, the updates Siren Cloud sends it and WP-CLI working after it updates to this version.
* Fixed: A distributor now pays each person's share once when two runs of the same distribution overlap, and a distribution that was interrupted finishes without repeating a share.
* Security: Security hardening for reports.
* New: In Siren Cloud, collaborators get a My organizations screen with what they earned and were paid in each organization, in its own currency, monthly charts, their top programs, and any payout that failed or needs their payout details. Organizations they have left stay under Past with what each still owes them.
* New: In Siren Cloud, collaborators get an earnings statement of every reward and payout across their organizations, by month, which they can narrow to one organization or program and download as a CSV file. It stays theirs after an organization removes them.
* New: In Siren Cloud, the collaborator portal opens on one dashboard across every organization a collaborator works with, showing visits, conversions, orders, earnings and revenue over time, with filters for dates, organizations, programs, coupon codes and links.
* New: In Siren Cloud, collaborators choose which emails they get from each organization, down to a single email, and every email from an organization carries a one-click unsubscribe for that organization.
* New: In Siren Cloud, Pro and Full-Service organizations can add their own events on the Events screen, such as "Posted a comment", and count them in programs and distributors like a site visit. Your site sends each event to Siren with an API key, and recipes carry these events too.
* New: In Siren Cloud, the product tour points at the sidebar link or menu item that opens each page before it goes there, so you learn the way yourself.
* New: In Siren Cloud, How you earn in the collaborator portal shows each team program a collaborator can earn from, such as one that pays them when someone below them on their team makes a sale, with that program's rate.
* Improved: In Siren Cloud, the activity feed names the member behind every change in your organization, such as generating payouts or changing payout settings, members, billing or stores, and says "the system" when Siren made the change.
* Improved: In Siren Cloud, the product tour waits a moment longer before saying a screen is loading, so a list that arrives just after the page opens shows without a loading card first.
* Improved: In Siren Cloud, Switch organization shows a count beside each organization where something needs you, such as applications waiting for your review or payouts you can retry.
* Improved: In Siren Cloud, picking a role for a member shows what that role does, with a help tip that lists what it can and can't do.
* Improved: In Siren Cloud, each screen offers only the actions your role can take. A Viewer sees every screen without buttons to change anything, a Program Manager sees payouts without the buttons that send money, and a Payout Manager sees programs read only.
* Improved: In Siren Cloud, a collaborator who has not set up a login yet, such as one who came over when a store moved to Siren Cloud, is emailed a link to set one up when they try to sign in, reset their password, or apply again.
* Improved: In Siren Cloud, admins get an email 7 days and 1 day before a free trial ends.
* Improved: In Siren Cloud, Platform Managers can review and approve collaborator applications.
* Improved: In Siren Cloud, the product tour's example payouts include one waiting for its collaborator to set up PayPal, and the tour's highlight and card stay in place as the page loads, at any window size.
* Fixed: In Siren Cloud, pressing Escape in the email editor now closes the merge tag list and keeps it closed as you keep typing.
* Fixed: In Siren Cloud, analytics screens fill in on their own instead of staying blank.
* Security: Security hardening for email address confirmation in Siren Cloud.

= 3.6.268 =

* New: In Siren Cloud, the dashboard shows analytics. Pick a tile, such as attributed revenue, conversions, rewards earned, active collaborators or engagements, to chart it, and see revenue by program, program group, collaborator group, property and collaborator. Choose the date range, what to compare it with, and the currency and property, and export any table or the whole report as CSV.
* New: In Siren Cloud, Fulfillments, Collaborators and Applications have their own analytics pages, and so does each program, collaborator, collaborator group and distributor. Open them with the Analytics button beside Activity. Click a number or a point on a chart to open the records behind it, and export a set of collaborators as CSV.
* New: In Siren Cloud, analytics reach back through the sales and records already in your account. While Siren fills in that history, a card whose dates reach further back says so. Set the time zone analytics count days in under Settings, Organization.
* Improved: In Siren Cloud, Stripe and Shopify sales that nobody referred now show on the Transactions screen. They earn no rewards.
* Improved: In Siren Cloud, the menu shows how many payouts failed beside Fulfillments. The count opens a list of those payouts with the reason each one failed.
* Improved: In Siren Cloud, an application form's screen has Copy link, Embed and Open buttons at the top, beside Activity.
* Improved: In Siren Cloud, each metric opens on its own screen with its distributor's leaderboard for that period and its row marked. Credit a metric takes an optional number of points, shows only when an active distributor counts manual credits, and names any distributor a credit didn't reach.
* Fixed: The Top collaborators card on the Siren Cloud dashboard keeps counting a conversion after it is approved.
* New: Managers can write notes in the activity of a collaborator, program, conversion, reward, payout or sale. Add note opens an editor with a live preview, and typing a brace searches for a record by type, name or ID to link it. Authors can edit or delete their notes at any time. An edited note shows Edited, which opens every earlier version with who wrote it and when. A deleted note leaves a line in the activity, and administrators and platform managers can still read what it said. Notes stay in Siren and send no email.
* New: Rejecting a conversion, one at a time or in bulk, lets you add a short reason. It shows with the rejection in the conversion's activity.
* New: An Events screen lists the events your setup can trigger and the ones it could, with what each one needs. Opening an event shows what uses it, which integrations produce it and how it's triggered.
* New: Program, Program Group and Distributor screens chart the events each record uses and what else uses them. Everything that can pay on the same sale meets at one card, and each event card links to that event's screen.
* New: A distributor's screen shows its leaderboard for the current period and every earlier one, with each period's dates and whether it is open or closed. Search by name, filter by status or by who has scored, and sort by points, name or share.
* Improved: Engagement, conversion, obligation and transaction screens show a chart of how the sale was decided, from engagements through conversions, rewards, payouts, renewals and refunds. Select any card to trace its route. On wide screens, short cards on record screens sit side by side.
* Improved: The Program, Program Group and Distributor editors draw how the settings shape a result, such as engagement types merging into a conversion or a pool splitting among collaborators. Click a card to jump to that part of the form. On phones the chart shows below the form.
* Improved: A transaction's screen shows the property it came from, its customer, the coupon code used, whether it was a test, and the rewards it earned with their payouts. A sale's id reads as an order number for WooCommerce, Easy Digital Downloads and LifterLMS orders, and as a source ID for every other sale.
* Improved: Activity names records in words, such as a sale by its order number and amount and a conversion by its sale and program. Changes to programs and distributors show who made them, with the old and new value. Status changes show what the status was and became, and the member who made the change. Changes Siren makes on its own read as made by the system.
* Improved: Activity says why a sale or conversion did not pay, such as a repeat purchase or a sale after the attribution window, whether an order was refunded, cancelled or voided, and why a payout was held back, is waiting for payout setup, or failed. The Siren API's refund event takes an optional kind to say which.
* Improved: Activity notes link the member involved instead of storing their email address, and read "a member" once that member is removed. Notes already written stay as they are.
* Improved: A program or collaborator in the trash shows by its plain name on the records that came from it, and the name still links to it.
* Improved: Activity panels open faster on stores with a long history.
* Fixed: Activity shows each entry's time in your own time zone, and its date filter covers the whole of the days you pick.
* Fixed: Conversion and obligation screens, and the obligations list, show when a reward is held for review and why.
* Fixed: Stripe and Shopify sales keep the coupon code they used, a sale from a source with no name of its own shows that source in words, and a transaction's Related Conversions table shows each status in full on a phone.
* Fixed: People enrolled through a collaborator group count in a program's Collaborators total, once even when they are also enrolled directly, and show in its Enrolled Collaborators table and filtered Collaborators list. Removing collaborators from a program in bulk leaves group members enrolled and says so.
* Fixed: The Group column on the Programs list names each program's group, and the diagram for a program that pays a fixed amount per lead shows its setup as complete.
* Fixed: A collaborator's Earnings page lists recent payments newest first and always includes the latest one, and its This Month and Performance figures compare with the same point last month.
* Fixed: A sale is saved and credited even when Siren can't update its earnings and activity totals at that moment.

= 3.6.267 =

* New: Import collaborators from a CSV file on the Collaborators screen. Match your columns to Siren's fields, keep referral codes and coupon codes from another platform, check every row before anything saves, and download what happened to each row.
* New: Collaborators can hold custom fields, so you can keep extra details on their page. In Siren Cloud, notification emails can use each field as a merge tag.
* New: In Siren Cloud, the dashboard shows this month's referred revenue, conversions, what you owe collaborators and how many are active, each compared with last month. It also lists what needs your attention and your top collaborators.
* New: In Siren Cloud, import products from a CSV file on the Products screen or under Import & Export. Siren finds each product by its SKU or store id, renames it, and sets its owners by email address or referral code.
* New: In Siren Cloud, Metrics under Track shows each distributor's leaderboard and the pool share each collaborator is on track for, on plans that include distributors.
* New: In Siren Cloud, a property can be a storefront, a shop people visit in person with no website. Add one from Properties, and collaborators there share coupon codes instead of links.
* New: In Siren Cloud, application forms can run on your own website. Your pages can read a form's fields, send applications and confirm them from the visitor's browser, and the Applications screen shows which collaborator referred an applicant.
* New: Siren Cloud checks any store connection or connected WordPress site that goes a day without activity. Each connection's screen shows its last activity and what the check found, and the dashboard lists a connection that stopped sending sales.
* New: The Transactions screen has a Credited filter that shows only the sales credited to a collaborator, or only the ones that are not.
* Improved: In Siren Cloud, you write every word of each notification. Siren's suggested wording sits in the email editor for you to change or delete, and Siren adds only a short line naming who sent it and the link to email preferences. During a free trial, links you write are left out of emails, and their words stay.
* Improved: Moving a WordPress store to Siren Cloud through the connector copies your setup first, then your sales and commissions, and the move card shows each stage. Earlier buyers, refunds, coupon codes and reward balances come with the store.
* Improved: Collaborators get an email about a move to Siren Cloud after the store switches over, saying their referral links and earnings came with them. To hold it back, turn off "Email my collaborators about the move" under Settings, Organization in Siren Cloud, and send it later from the Collaborators screen.
* Improved: Siren creates a tracking record only when a visitor follows a referral link, signs in, applies a coupon, submits a form or buys, and removes unused records daily while keeping customer and attribution history.
* Improved: A sale Siren tracks now shows on the Transactions screen even when no program pays on sales yet, so you can credit it to a collaborator later.
* Fixed: Refunding or cancelling a processing or on-hold WooCommerce order now reverses its Siren transaction and unpaid rewards.
* Fixed: Rejecting a complete obligation now removes it from an unpaid payout. Obligations in processing or paid payouts stay as they are.
* Fixed: Recipes now apply the rates and flat amounts you set, and the program descriptions your collaborators read show the same values. If you applied a flat-amount recipe before this update, check the amount on that program.
* Fixed: Program groups now use the sale winner to choose which program earns subscription renewals, and grouped lead programs record qualified lead rewards without a purchase.
* Fixed: In Siren Cloud, Shopify and Stripe sales keep a returning customer's lifetime collaborator link when the sale uses a new referral.
* Fixed: After you update, earlier WooCommerce and Easy Digital Downloads sales fill in their coupon code uses, refunds and customers on the Coupon codes, Transactions and Customers screens. Rewards and balances stay as they were.
* Fixed: WooCommerce and Easy Digital Downloads orders show their order number, source and purchased items on Transactions screens, and WooCommerce product variations appear as products.
* Fixed: The Customers screen shows one customer for each account. If one customer holds several accounts on your site, the update gives each account its own customer and keeps its collaborator links.
* Fixed: The Approved filter on the Conversions screen now shows approved conversions, bulk restore changes only records in the Trash, and deleting several program groups at once deletes them.
* Fixed: Siren's admin screens, plugin update checks and scheduled payouts keep working when another plugin built on the same framework is active.
* Security: Security hardening for customer and transaction records.

= 3.6.265 =

* Fixed: Updating Siren now runs each upgrade step once, so the first page load after an update finishes faster and the status report shows the right count of imported coupon codes.
* Improved: An engagement expiry set on a program before the update gives every engagement one more expiry window before it ends any, and a notice names each program and the day it starts. An expiry set after the update applies right away.
* Improved: After the update, Siren lists each fixed payout under one whole unit, such as "pays $0.10 per sale", so you can check amounts an earlier program editor saved 100 times too small. Siren changes no amount. Open each program to enter the amount again, or dismiss it if it is right.
* Fixed: Fixed per Lead programs that were saved to credit sales only now credit leads, and a notice names them. Leads from before the update stay unpaid.
* Improved: In Siren Lite, a notice names the programs that shared a program group, since each of them now pays on the same sale. Turn off the ones that should not pay, or upgrade to Siren Essentials.
* Improved: A notice names each tracking code that more than one collaborator holds, with a link to each of them, and goes away once every code has one holder. A code a collaborator used before moving to a new one no longer counts as shared.
* Fixed: Recipe cards, details, and the Included in my plan filter now show the plan a recipe needs when its features require a higher plan.
* Fixed: In Siren Cloud, the Developer screen uses one main heading, and the API keys tab and heading use the same spelling.
* New: In Siren Cloud, an applicant who confirms their email address gets a link to set up their account right away. They can sign in while you review the application, their portal shows it as pending until you approve it, and the approval email then asks them to sign in. The email is a notification you can switch off on the Notifications screen.
* Fixed: Local Siren plugins stay off after a store moves to Siren Cloud, even when the Siren Cloud Connector is deactivated.
* Fixed: In Siren Cloud, the subject merge tag menu groups tags by their source, so tags with the same name can be told apart.
* New: In Siren Cloud, admins can rename their organization under Settings, Organization. The new name shows right away in the organization switcher, on your application pages and in emails, and your application and sign-in links keep working. A new organization's dashboard asks once whether its name is right.
* New: In Siren Cloud, collaborators can be paid in store credit and spend it at a connected WooCommerce, Easy Digital Downloads or LifterLMS store, and a refund gives the credit back.
* Improved: The collaborator portal says where to spend each store credit balance.
* New: In Siren Cloud, Integrations has a WordPress card. It lists the steps to connect a WordPress site with the Siren Cloud connector, shows whether your sites are connected, and lists what they send, such as blog post visits, form submissions and WooCommerce checkout sales.
* New: Stores connected to Siren Cloud now send their Gravity Forms and Ninja Forms submissions and their referred visitors' blog post visits, so programs that use the Collaborator Form Submitted and Blog Post Visited triggers credit collaborators in Siren Cloud. Update the Siren Cloud connector on your store to start sending blog post visits.
* Fixed: The Customer Rewards Program recipe, and any recipe that pays in a currency it defines, can be applied.
* Improved: A recipe that needs something your store lacks says what to do about it, such as "Needs checkout: connect a store that takes payments, such as Stripe, Shopify or WooCommerce, under Integrations", with a link. A recipe that misses for another reason no longer blames checkout.
* Improved: In Siren Cloud, a store connected in test mode counts as connected for setting things up. Its products, customers and coupons screens show, and the Integrations screen marks it Test mode.
* New: Siren Cloud webhooks cover more of your program. You can now subscribe to rewards being approved or rejected, a payout waiting for its collaborator to set up payouts, a confirmed application, a deleted collaborator, programs being edited, paused or deleted, program groups, distributors, collaborator group membership, coupon codes being linked to a collaborator, product and coupon merges, and stores connecting or disconnecting Stripe or Shopify.
* New: Send a fulfillment's unpaid payouts through the automatic payout method set for their currency, from the fulfillment screen. Select several fulfillments on the Fulfillments screen to send them together. Siren says how many payouts were sent and why any were not. Available in Essentials and up.
* Improved: Before you generate a fulfillment, Siren names each collaborator whose automatic payout will wait because they have not set up Stripe or PayPal. A payout to a Stripe account that has not finished onboarding now waits for the collaborator too, and is sent once the account can receive it.
* Improved: In Siren Cloud, the Stripe and Shopify setup screens list each webhook event to tick with a copy button, and Stripe's test mode has its own full steps and a direct link to the Stripe Webhooks page.
* New: In Siren Cloud, API keys can read and manage products, coupons, collaborators, collaborator groups, programs, program groups, distributors, application forms, applications and notification rules, and read engagements, opportunities, fulfillments and properties. Each has its own read and manage scope on the API keys screen, and a key bound to one property works only with that property's records.
* Improved: In Siren Cloud, a team member limited to some properties sees only those properties' listings of a product, and renames or sets owners on a product only when no other property sells it, as coupons already work.
* Fixed: In Siren Cloud, a product from a sale sent with a property's API key is now listed under that property.
* Fixed: In Siren Cloud, the collaborator portal fits the window, so its menu no longer scrolls past the bottom of the screen.
* Fixed: The Coupon codes screen now labels trashed collaborators as trashed.
* Fixed: Custom address notifications no longer include links that require a Siren dashboard account.
* Fixed: Customer data exports now say whether each purchase was credited to a partner.
* Fixed: WordPress privacy erasure requests now report when collaborator data must stay until an open payout is settled.
* Fixed: Customer record status details on the Utilities screen can now be translated and use customer terms.
* Fixed: Cross-store customer merge messages now tell organization admins that they can confirm the stores are one business.
* Improved: An automatic payout to a collaborator who has not set up Stripe or PayPal now waits for them instead of failing. The fulfillment screen says who it is waiting for, the collaborator's portal asks them to set up payouts, and the payout is sent on its own once they do. In Siren Cloud, the collaborator gets an email when a payout starts waiting, a reminder a week later, and a reminder to set up payouts when they join a program you pay out automatically.
* New: In Siren Cloud, recipes can include notifications. Applying a recipe makes its emails, applying it again updates them rather than adding copies, and an export of your configuration carries your notifications.
* New: In Siren Cloud, notifications are rules you make. Each one reads as a sentence, such as "When a reward is approved, email the collaborator", and you can keep several for one event, such as one to the collaborator and another to your finance address. The Notifications screen groups them under each event with a plain description of when it fires, switches several on or off at once, and makes new ones with a chart of the event, who gets the email and what it says. Your current notifications carry over as they are.
* New: In Siren Cloud, "Send a test" lets you choose who gets the test: you, your other admins, or addresses you type.
* New: In Siren Cloud, signing in on the Siren website signs you in to your dashboard too, and signing out of one signs you out of both.
* Improved: Partial refunds from WooCommerce, Easy Digital Downloads, Stripe, Shopify and the REST API now adjust commissions automatically. A commission already paid out stays as it is.
* Improved: A new PayPal connection asks you to choose Sandbox or Live before it saves your credentials, and the PayPal settings say when payouts are going to Sandbox.
* New: In Siren Cloud, send a test sale from the dashboard to watch a collaborator get credited before you connect your store. Test sales and their rewards are marked Test, never paid, left out of your usage and reports, and deleted in one click.
* Improved: In Siren Cloud, Stripe test-mode payments, renewals and refunds now make test sales with conversions and rewards, marked Test like the dashboard's test sales and deleted with them. Stripe test-mode products and promotion codes are saved too, apart from your live ones, and the Test mode tab links each event to what it made.
* Fixed: In Siren Cloud, a Stripe or Shopify refund that arrives before its order is applied once the order is recorded, so a refunded sale's commission is reversed.
* Security: Security hardening for Stripe and PayPal payout settings.
* Fixed: The fulfillment preview says that selected obligations are excluded when they are not approved.
* Changed: A sale in a currency a program does not pay in is recorded, and its reward is held for your review, since Siren does not convert currencies. Approve or reject the sale's conversion to settle it. In Siren Cloud, your admins get an email when a sale needs review.
* New: Siren tells you when an automatic payout fails. WordPress shows a notice on the admin screens until the payout is retried or paid, and Siren Cloud emails your admins and sends a payout.failed webhook event.
* Improved: Tracking cookie lifetimes are now consistent.
* New: Siren Cloud sign-up asks you to agree to the Terms of Service and Privacy Policy.
* Security: Security hardening for Siren Cloud error reports.
* Fixed: A collaborator who refers a free-trial subscriber now earns on that subscriber's paid renewals in percentage programs.
* Improved: A sale worth nothing, such as a free trial's first payment, no longer creates a reward of zero. The sale still counts toward rules based on order counts, and fixed rewards per order or per product are still paid on it.
* Fixed: In Siren Cloud, a refunded Stripe subscription renewal reverses its commission on every Stripe API version. Add the invoice_payment.paid event to your Stripe webhook to get this on API version 2025-03-31 and newer.
* Fixed: In Siren Cloud, a refunded Stripe subscription payment reverses its commission even when Stripe sends the invoice payment event before the invoice.
* Fixed: A transaction with lines in more than one currency shows a total for each currency, and the list no longer adds amounts in different currencies together.
* Fixed: A fixed payout in a points or store credit currency is saved as the amount you type, and shows that same amount on the program, its flow diagram, the obligation, and the collaborator's balance.
* Fixed: Internal Credit can only be set as the payout method for an internal currency, such as points or store credit.
* Fixed: The payout CSV export writes each amount in its own currency, with two decimals for dollars and whole units for points.
* Fixed: The credit adjustment dialog takes the amount as the balance shows it, and says what the adjustment will add or deduct before you submit it.
* Fixed: Prices from store integrations, such as 19.99, are recorded to the exact cent.
* Fixed: Form prices written with a thousands separator, such as 1,234.56, are read as the full amount.
* Improved: A collaborator you add yourself on the Collaborators screen starts as Active, so they are credited right away. Applications and sign-up forms keep their own starting status.
* Improved: Amounts in your WooCommerce or Easy Digital Downloads store currency use the store's own symbol, symbol position, and number of decimals.
* Improved: A sale sent to the REST API with a currency is recorded in that currency.
* Improved: The currencies list in the REST API includes each currency's name, symbol position, and decimal rules, and collaborators can read it so the portal shows amounts the way the admin does.
* Changed: Stripe payouts in Japanese yen and Korean won are refused, and the payout shows the reason. Fulfill these payouts another way.
* Changed: The largest amount the REST API accepts now depends on the currency. A points amount may be at most 999,999,999.
* Fixed: In Siren Cloud, transactions and conversions from Stripe and Shopify name their source as Stripe or Shopify.
* Fixed: The collaborator dashboard no longer shows a 0% change against last month when nothing was earned last month.
* Fixed: The collaborator detail screen now shows whether a collaborator's Stripe account is ready to receive payouts.
* Fixed: The collaborator portal's Performance cards no longer show a 100% change when nothing happened in the last period.
* Improved: The collaborator portal greets a first visit with "Welcome" and later visits with "Welcome back".
* Improved: The Programs list and its filter call the attribution model by that name, as the program form does.
* Fixed: The program picker on a collaborator's form shows each program's description and its status badge.
* Fixed: The Collaborators list shows each collaborator's ID under ID, and the referral code in its own column.
* Fixed: The dialog that creates fulfillments names its real button, and Last seen on Customers reads like the other dates.
* Fixed: On a phone, the message of an empty list stays in view, and "No address yet" stays on one line.
* Improved: In Siren Cloud, the collaborator portal names your organization on every page, and a collaborator's email preferences describe each email in their own words.
* Improved: An empty Fulfillments screen says how to create a fulfillment from the Obligations screen.
* Improved: In Siren Cloud, the dashboard's engine activity card names the month and counts one engagement as one engagement.
* Fixed: Help icons open their help when tapped on a phone or tablet, and a second tap closes it.
* Fixed: A Stripe payout whose transfer is reversed in full is marked failed with the reason, so you can retry it or pay it another way.
* New: A sign-up form can add the people who join to distributors, and to collaborator groups on Plus. Choose them on the registration form block, in a Gravity Forms feed or in a Ninja Forms action. Forms on a site connected to Siren Cloud do the same.
* New: In Siren Cloud, each notification you switch on goes out when its event happens, from an application to a payout, once to each person. A send that fails is tried again for several hours. Each email's activity, and the activity of the collaborator or reward it is about, shows each send.
* Improved: In Siren Cloud, the approved and declined emails use the notification layout, which ends with your name, your reply-to address and a link to the reader's email preferences. The approval request your admins get is the Applied email to admins, so you can write its subject and opening or switch it off, and its Approve button stays as it was.
* New: In Siren Cloud, the people who run one of your stores can get the reward emails for that store's sales, and manage them from their own email preferences.
* New: In Siren Cloud, Settings has a Notifications screen. Each event, from an application to a payout, has an email for the collaborator, one for your admins and one for an address you choose. You write each subject and body with merge tags, preview it and send yourself a test, and each email keeps an activity of who changed it.
* Improved: In Siren Cloud, you can edit the approved and declined emails applicants receive. They keep their current wording until you change it, and "Send Signup Email" sends the approved email.
* New: In Siren Cloud, you can set the reply-to address for your emails to collaborators. Collaborators can switch off the emails they don't want from Email preferences in their portal.
* New: In Siren Cloud, an Applications screen lists what people sent through all your application forms, opening on the ones waiting for review, with a count beside it in the menu. Open one to read the answers and approve or decline it, or approve or decline several at once. The forms list shows how many applications wait on each form.
* Improved: In Siren Cloud, the menu groups its pages under Create, Manage, Track and Reward. A group opens to show its pages and does not leave the page you are on, and the menu remembers the groups you open. Properties and Currencies are in the account menu with the other settings. Collapsed to icons, each group opens its pages on hover or from the keyboard, and the menu stays collapsed on your next visit. Dark mode is in the account menu.
* Improved: Admin screens use the same checkboxes, menus, tables, status badges and confirmation dialogs throughout, and call the people who earn from your programs collaborators everywhere.
* New: A collaborator.joined webhook. It goes out once when an existing collaborator joins more programs, distributors or collaborator groups, from the collaborator's page, a bulk action, the API, a recipe, a group's or program's members, or an approved request to join more, and it names everything that change added.
* Improved: The collaborator.registered webhook names the distributors and collaborator groups an applicant chose, beside the programs.
* Improved: The payout.paid webhook goes out once for each payout, with the payout as it was saved. Marking a payout unpaid and then paid again does not send it a second time.
* Improved: A collaborator's activity shows each program and distributor they are added to, however they were added.
* Improved: Siren removes finished background jobs after 30 days and failed ones after 90 days. A sent email keeps its recipient for a week, and the same email is still sent only once.
* Improved: Adding a product, or linking a store's coupon code, works only for an integration the store runs, and the message says so when it doesn't.
* Fixed: In Siren Cloud, an integration is added to a property when you start setting it up, rather than when you open its setup page.
* Fixed: In Siren Cloud, a property whose WordPress site is disconnected stops showing that site's integrations until the site connects again. Coupon codes, customers and products already kept stay on their screens.
* Fixed: Approving a conversion that was already approved no longer changes its reward.
* Fixed: An obligation you approve by hand from the Obligations screen is now paid in the next fulfillment, including obligations you approved before this update.
* New: In Siren Cloud, each application form has its own activity. It shows what your team changed on the form and who changed it, each application the form received, and who approved or declined it. The forms list opens the activity of every form, and a collaborator's activity shows their application and the decision.
* New: In Siren Cloud, the application form editor shows the public form beside it as applicants will see it, and follows your changes before you save.
* Improved: In Siren Cloud, Application forms and Currencies have their own places in the menu. Currencies opens a screen of its own for adding, editing and deleting custom currencies.
* Improved: In Siren Cloud, the application forms list has a search, filters for whether a form is taking applications and for its program, and pages.
* Improved: Applicants hear back by email when their application is approved or declined, however you decide it: from the approval link, the collaborator's page, a bulk action or the API. The approved email names the programs, distributors and groups they joined and links account setup, and each applicant gets it once. An existing collaborator who applies for more confirms the request first, and is told what was added once it is approved.
* New: A collaborator.declined webhook, and a reject action for the collaborator bulk actions in the REST API. The collaborator.created webhook goes out once for each approved applicant, including approvals made in the dashboard.
* New: In Siren Cloud, an application form can add applicants to distributors along with its programs, and to collaborator groups on plans that include them. The approval email, the approval screen and the collaborator's page list them next to the programs, and the account invite names the distributors.
* Improved: Signup confirmation emails, and the emails that ask program managers to approve a new collaborator or a program request, are sent in the background and tried again for several hours when the mail service fails. Confirming a signup now succeeds while mail is down, and the approval email follows once mail works again.
* New: In Siren Cloud, an application form can ask your own questions after the nickname, name and email, such as a website, an audience size, a choice from a list or a box to agree to your terms. The answers show on the collaborator's page, where you approve or decline a pending applicant, and on the approval screen the email links to. A customer data request by email exports or erases them.
* Improved: LifterLMS and LearnDash purchases add the buyer to the Customers screen, as WooCommerce and Easy Digital Downloads purchases do.
* New: In Siren Cloud, the Products screen suggests products on different stores that may be the same thing, because they share a SKU or a name. Merge them from the suggestion, with "Merge with…" on a product, or by selecting several products in the list. When their owners differ, you choose who owns the merged product. "Not the same" stops a suggestion, and "Split off" turns one store's listing back into a product of its own with the same owners.
* New: A Customers screen lists the shoppers Siren keeps, with the store accounts and guest checkouts that belong to each, the collaborators they are linked to, their sales and their activity. On Plus and Pro, you can link a customer to collaborators for life. On every plan, you can merge customers you know are one person and split a customer apart again. It shows when WooCommerce or Easy Digital Downloads is active, or customers are kept from before.
* Improved: The collaborator portal says how many customers credit the collaborator on every purchase.
* New: A Coupon codes page under Siren lists every coupon code your store saves, with the collaborator each one credits and how often shoppers used it. Link a code to a collaborator, see its own activity, and add a code your store hasn't sent yet. The page shows when an active integration provides coupons.
* Improved: In Siren Cloud, the Coupon codes screen lists each coupon once, with a badge for every store it works at, so linking it credits one collaborator for sales at all of them. Codes that are the same coupon at different stores can be merged, one at a time or in bulk, and a store can be split off again. Siren suggests codes that look like the same coupon.
* New: A collaborator's page lists the coupon codes that credit them, where you can link another code or unlink one.
* Improved: A customer linked to a collaborator for lifetime commissions stays linked on every visit Siren knows is theirs, such as each time they sign in to the same account, so each of their later purchases credits that collaborator.
* New: Siren's Utilities screen includes a Customer records check that compares lifetime links and customer accounts with Siren's customer records.
* Improved: In Siren Cloud, a property's page lists the products it sells now, with their owners, and opens the Products screen for that property.
* Changed: The /mappings API still reads and changes product owners, and now answers those calls with a Deprecation header that points to the /products API, which replaces it.
* Improved: The Product owners field on a product names the other stores that sell the same product. On a store connected to Siren Cloud, the owners of a product sold on several stores are changed in Siren Cloud, and the field shows them.
* New: In Siren Cloud, the Products screen lists each product once, with every store that sells it and the collaborators who earn from it. A product's page renames it, links and unlinks its owners on every store at once, and shows what each store calls it. A product a store removed keeps its owners.
* New: In Siren Cloud, Shopify and Stripe can tell Siren about your products as you add, rename or remove them. The Shopify and Stripe setup steps name the product events to add.
* New: Siren adds itself to WordPress's Export Personal Data and Erase Personal Data tools under Tools, so you can give a customer a copy of their referral program records or erase them when they ask. It also suggests text for your privacy policy in WordPress's privacy policy guide. On a site connected to Siren Cloud, these tools reach the customer's records in Siren Cloud.
* Improved: When a customer's data is erased, a browser that still holds the referral cookie starts fresh, so it is never linked back to that customer's past sales.
* Improved: Siren keeps its own record of the products your store sells, and updates it as you add, rename or remove products in WooCommerce, Easy Digital Downloads, North Commerce, LifterLMS, LearnDash and Gravity Forms. A site connected to Siren Cloud sends these changes to Siren Cloud.
* Security: Security hardening for referral tracking on stores connected to Siren Cloud.
* Security: Security hardening for Siren's logs.
* Security: Security hardening for Siren Cloud sign-up and invitations.
* Improved: Siren Cloud asks you to confirm your email address with the code we email you before your first sign-in, and can send a new code if the first one does not arrive.
* Fixed: A sale sent through the Siren API credits the owners of the products on its lines, as store sales do.
* Fixed: The opportunity.created webhook is sent once, when a visit or lead creates the opportunity. A returning visitor no longer sends it again.
* Fixed: When Siren combines a shopper's visits, for example after they sign in, the referrals that already earned a reward stay in that shopper's history.
* Improved: Removing a customer on a collaborator's Lifetime Attribution card asks first, and can reject that collaborator's unpaid obligations from the customer, as the WordPress user profile can.
* New: In Siren Cloud, Stripe promotion codes reach Siren when you create or change them, so a sale that names either the code or its promotion code ID credits the same collaborator. Add the promotion_code.created and promotion_code.updated events to your Stripe webhook to send them.
* Improved: In Siren Cloud, the Properties screens work like the rest of the app. The Properties list has search and pages. Each property has one page with its integrations, tracking line, programs, coupon codes, product owners, currencies, members and API keys, and an Edit screen to rename it or mark it inactive. A program's page names the properties it runs on, and its edit screen saves them when you click Update.
* New: In Siren Cloud, each Property keeps a history in its activity. It shows when the Property was created, when a program is added or removed, when an integration or a WordPress site connects or disconnects, where a currency's store credit can be spent, coupon code and product owner changes, and which members gained or lost access. A program added to or removed from a Property also shows in the program's activity, and coupon code and product owner changes show in each collaborator's. A member limited to some Properties sees the activity of only those.
* New: A product can have up to 10 owners on every integration: WooCommerce, Easy Digital Downloads, North Commerce, LifterLMS, LearnDash, Gravity Forms, Shopify and Stripe. The Product owners field on WooCommerce, Easy Digital Downloads and North Commerce product screens takes several collaborators.
* New: LifterLMS courses and memberships have a Product owners box. The course's first instructor is offered as its owner until you choose the owners yourself, and a choice you saved is never replaced.
* New: LearnDash courses and groups have a Product owners box, and each Gravity Forms product field has a Product owners setting, so you can choose up to 10 collaborators who earn on its sales. A LearnDash course's author is offered as its owner until you choose the owners yourself, and a choice you saved is never replaced. Course authors you set up before keep earning, now in programs that reward product sales too.
* Fixed: Removing every owner from a product and saving clears its owners, and owners chosen on a North Commerce product are saved.
* Improved: In Siren Cloud, a collaborator enrolled in a program that runs on a property can own its products or hold its coupon codes, whichever store they signed up through. The Product owners and Assign To Collaborator panels in a connected site offer them, and a short tip explains why someone else isn't listed. Who earns from a sale depends on the programs that run on the property and the collaborator's enrollment in them.
* Improved: In Siren Cloud, the account menu is shorter. Import and Export share one screen with a tab each. API keys, Webhooks and Logs share one Developer screen, which also lists the Siren SDKs. The Utilities screen is gone from Siren Cloud, and old links go to the new screens.
* New: In Siren Cloud, the Product owners screen works the same way for every integration, with up to 10 owners for each product. It lists the products of every connected site's WooCommerce, Easy Digital Downloads, LifterLMS, North Commerce, LearnDash and Gravity Forms store beside Shopify and Stripe, and you can filter it by property and integration, search it and page through it. The Product owners boxes on those product screens in your site stay in step with it: an owner you set in Siren Cloud shows in your site within a few minutes, and one you set in your site shows in Siren Cloud when you save.
* Fixed: A sale of a WooCommerce product with variations credits the product's owner.
* New: A Refresh plan button in the Siren Cloud Connector's Utilities picks up a plan change right away.
* New: Before a store moves to Siren Cloud, the Siren Cloud Connector shows which plan its programs need.
* Changed: Any Siren Cloud organization admin can download the Siren Cloud Connector.
* Improved: A Siren Cloud organization without an active plan can still sign in to get the connector, connect a store and choose a plan, and moving a store starts a free Pro trial.
* New: On Siren Cloud, the Shopify and Stripe setup screens give admins a single line to paste into their site or theme. Siren keeps the tracking script behind it up to date. Code you pasted earlier keeps working.
* New: In Siren Cloud, a coupon code can credit a collaborator, as an assigned WooCommerce coupon does on WordPress. On the Coupon codes screen, pick the Property, then the integration the code belongs to, then the collaborator, and type the code. Orders from that integration that use the code credit the collaborator in programs and distributors that use the Coupon code used engagement, and the code shows on the collaborator's Coupons page. The same code in your Shopify store and your Stripe account can credit different collaborators.
* New: The Coupon codes screen in Siren Cloud adds, changes and removes the codes of a connected WordPress store's WooCommerce, Easy Digital Downloads, LifterLMS and North Commerce coupons too. A change there shows on the coupon's Assign To Collaborator panel in your store, and a change on the panel shows in Siren Cloud. The screen lists every code with its Property and integration, and filters by both.
* Improved: A coupon code credits only sales from the plugin or store it belongs to. SAVE10 in WooCommerce and SAVE10 in Easy Digital Downloads can credit different collaborators. Codes you assigned before keep working.
* Improved: The Assign To Collaborator panel on WooCommerce and LifterLMS coupons can be cleared, and follows a coupon when you rename it or delete it for good, as the Easy Digital Downloads and North Commerce panels do.
* Fixed: On a store connected to Siren Cloud, a North Commerce order that used a collaborator's coupon credits that collaborator.
* Fixed: In Siren Cloud, a collaborator's Coupons page lists the Shopify and Stripe codes they hold.
* Improved: Custom currencies are for store credit, so a new one can't reuse a built-in currency code such as USD. Currencies you already have keep working.
* New: On Siren Cloud, an API key can read conversions, transactions, obligations and payouts, and create, change, delete and test webhooks. Choose these scopes when you create the key. Existing keys keep the access they have.
* New: In Siren Cloud, you can publish as many application forms as you like. Each form has its own link, embed code, programs, status for new signups and thank-you message, and you can turn a form on or off. Find them under Programs, Application forms, and on each program's page. The applications page you had set up is now an application form, and its link keeps working.
* Fixed: Moving a store to Siren Cloud lists the rewards and payouts in a currency it couldn't copy, so none of them is paid in another currency.
* Improved: Siren Cloud store credit can be limited to the stores you choose, and moving a store brings its store credit over as it was.
* Improved: A collaborator, program, currency, conversion or obligation with money still owed can't be deleted permanently. Siren says what is in the way, and the delete dialogs name the record and what is attached to it.
* Improved: A collaborator in the Trash no longer earns or gets paid. Their approved obligations wait, and restoring the collaborator puts them back into the next fulfillment. In Siren Cloud they are also signed out of the collaborator portal until they are restored.
* Improved: Deleting a fulfillment returns the obligations in its unpaid payouts to approved, so the next fulfillment can pay them. A fulfillment with a paid payout can't be deleted.
* Fixed: Deleting a program, distributor, program group, transaction or collaborator now removes the settings and links that belonged to it. Deleting a conversion no longer removes another record's order link.
* Improved: Permanent delete in bulk needs the record in the Trash first, and the Trash button reads Move to Trash.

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

== Upgrade Notice ==

= 3.6.256 =
Adds renewal commissions for LifterLMS and North Commerce and fixes paid edition update downloads. Moving to Siren Cloud uses the Siren Cloud Connector. After updating, check the amount on each fixed-payout program.

= 3.5.5 =
Adds Stripe and PayPal setup from the payout method picker, improves signup email reporting and Siren Cloud email delivery, and flags recipes that need a higher plan before the setup wizard starts.

= 3.5.0 =
Adds PayPal Payouts, Stripe Connect Express, automatic fulfillment, and credit coupons, and improves WooCommerce, North Commerce, and distribution pool accuracy.
