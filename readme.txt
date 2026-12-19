=== SuyogTech Smart Pricing & Compliance Manager ===
Contributors: suyogtech
Tags: woocommerce, price history, discounts, pricing, offers
Requires at least: 6.5
Requires PHP: 8.0
Tested up to: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Three-layer pricing, scheduled offers, discount protection and price history for simple WooCommerce products and variations.

== Description ==

SuyogTech Smart Pricing & Compliance Manager gives WooCommerce merchants greater control over promotional pricing, discount protection and historical price records. Add a dedicated Offer Price alongside the regular and sale prices, without requiring an external account or subscription.

= Key features =

* Three-layer pricing for simple products and individual variations.
* Custom offer names, scheduled offers and configurable price presentation.
* Configurable WooCommerce coupon permissions and supported FlyCart discount protection.
* Local price history, documented evidence and merchant-reviewed prior price disclosures.
* Compliance Centre, evidence reports and bounded CSV exports.
* Classic cart and checkout price comparisons and informational Store API item data.
* Guided setup, diagnostics and three administration themes.
* No telemetry or automatic background catalogue scans.

= How it works =

For example, set a regular price of 299, a sale price of 249 and an enabled offer price of 199. The active offer becomes the selling price for a supported product. Configure the offer name and schedule in the product editor. Review your storefront, cart and checkout before promoting the offer.

= Pricing transparency and regulatory context =

The plugin supports merchant review of historical prices and prior-price disclosures, including workflows relevant to Article 6a of the EU Price Indication Directive (98/6/EC). See the [official consolidated directive](https://eur-lex.europa.eu/legal-content/EN/ALL/?uri=CELEX%3A01998L0006-20220528). Requirements and exceptions vary by jurisdiction. The plugin is not a legal compliance certification or a complete record of every public price.

= Compatibility and limitations =

Simple products and individual variations are supported, including virtual and downloadable simple products. Grouped, external, bundle and specialised extension product types are outside the supported offer scope. Variable parent ranges remain native in Classic mode. Blocks, third-party checkout layouts and external discount rules require independent testing. Store API item data does not guarantee native Blocks comparison rendering.

The plugin records configured prices and merchant evidence, not every public promotion. It does not certify legal compliance. Review local requirements, external discounts, cached pages and actual public prices independently.

== Installation ==

1. Back up your store and test on a staging copy with WooCommerce installed.
2. Install and activate SuyogTech Smart Pricing & Compliance Manager.
3. Open Smart Pricing > Getting Started and review the settings. New installations enable pricing by default unless a known conflict blocks it; existing preferences are retained.
4. Edit a supported WooCommerce product, configure an offer and save. For variable products, configure individual variations.
5. Test product display, cart, checkout and allowed and blocked coupons. Refresh storefront and CDN caches after pricing changes.

= Moving from a pre-release installation =

Back up the database and files, and use maintenance mode. Deactivate the old Smart Pricing plugin before installing and activating this release. Do not uninstall or delete the old plugin through WordPress during the transition: its uninstall routine changes a shared setting. Verify the pricing preference, offers and history after activation. Keep the old ZIP for rollback. Never activate both copies.

== Frequently Asked Questions ==

= Do I need an account or subscription? =

No. All included features work locally without an external account or subscription.

= Does activation change every product price? =

No. Only configured enabled offers on supported products are applied. Existing enabled offers may take effect when pricing is turned on. Review them before enabling on a live store. Known legacy pricing conflicts pause pricing; other discount tools require independent testing.

= Which product types are supported? =

Simple products and individual variations. Grouped, external, bundle and specialised extension product types are not supported by the offer engine.

= How do I migrate from the previous pricing snippet? =

Use maintenance mode and a database backup. Under Migration, export settings JSON, disable the old snippet, reload the screen and enable Smart Pricing. The plugin reuses the original offer fields. No automatic settings import is required. Verify prices before reopening the store.

= How do historical price disclosures work? =

Product saves and stock-status changes record changed configured price states. Manual scans process five products. Only documented evidence intervals count toward coverage; time between samples is not proof of public prices. Scheduled or external discounts can cause gaps. Use real source references, the store tax basis and site timezone. Do not enter personal data. Evidence is append-only; mistaken lows affect calculations until they age out. Review the preceding window before announcing a campaign. Publish an eligible reference for each variation separately. A snapshot requires apparently complete coverage and a price below the preceding low. Evidence changes or a different observed state invalidate it. Scheduled changes do not automatically announce campaigns. Withdraw a reference without changing checkout price.

= What is the difference between Classic and Reviewed display? =

Classic shows configured comparisons and may display them without an approved reference. Reviewed shows the effective price and only an approved matching prior price when available. Reviewed savings require a reviewed reference. Neither display mode changes cart calculations. Classic savings compare standard selling prices with line subtotals before coupons; permitted coupons may produce a separate total item savings figure. No extra discounts or fees are created. Store API savings require both savings switches. Native Blocks, theme badges, feeds and custom markup may show independent comparisons; test them separately. Monitoring mode does not control storefront rendering.

= Can I use other discount plugins? =

Test exact rules on staging. Native fixed-cart coupons are blocked for the entire cart if any offer is protected. Negative fees on mixed carts may trigger checkout protection. Exclude protected products from conflicting FlyCart rules where needed. Pausing Smart Pricing does not disable external promotions.

= Can I back up my offers and history? =

Manual offer export checks up to 5,000 catalogue products and variations. Active query filters may affect coverage. Event CSV export supports up to 1,000 records per product. Use a full database backup for complete recovery or larger catalogues.

= Does this guarantee legal compliance? =

No. The tools support merchant review and documentation, not legal certification. Verify actual public prices, local requirements and third-party promotions independently.

= What data is stored? =

The site stores offer metadata, local options and a table with the site prefix followed by spcm_events. Evidence and campaign records may contain the acting user ID and source notes. The plugin does not send this information externally. Deletion retains records for continuity. For permanent erasure, an administrator should review retention obligations, back up records and remove only the plugin table and spcm_ options. Shared _alm_offer_ fields may still be needed by the previous snippet.

= How do I roll back? =

Pause Smart Pricing and, if applicable, restore the previous snippet. Deactivation stops plugin execution and removes its scheduler without changing the stored activation preference. Existing settings and historical events remain in the database. Verify pricing before reopening the store.

== Changelog ==

= 1.0.0 =
* Initial public release.
* Three-layer pricing, scheduled offers and configurable discount protection.
* Simple product and individual variation support.
* Local price history, merchant-reviewed disclosures, evidence and reports.
* Classic checkout comparisons and informational Store API integration.
* Guided setup, diagnostics and configurable administration themes.

== Upgrade Notice ==

= 1.0.0 =
Initial public release. Configure offer pricing and review historical prices for your WooCommerce store.
