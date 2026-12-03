=== PriceCue Quantity Tiers for WooCommerce ===
Contributors: storeopswp
Tags: woocommerce, quantity pricing, bulk pricing, tier pricing, discounts
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.15
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create quantity-tier offer cards and server-side per-unit pricing for WooCommerce simple products.

== Description ==

PriceCue Quantity Tiers for WooCommerce helps stores create simple quantity-tier pricing for WooCommerce simple products.

Use PriceCue to show quantity offer cards on the product page, keep the native WooCommerce quantity field as the source of truth, and apply the correct per-unit price in the cart and checkout.

Example:

* Quantity 1: $39.99 each
* Quantity 2: $34.99 each
* Quantity 3 or more: $29.99 each

PriceCue uses real WooCommerce cart quantities. If a shopper changes the quantity manually, the plugin resolves the highest qualifying threshold and applies that tier price. The final tier remains active above its threshold, so a 3+ tier can also price quantities such as 4, 5, or 8.

= Key features =

* Quantity-tier offer cards for simple WooCommerce products.
* Exact unit price, percentage discount, or fixed amount off per unit.
* Server-side price resolution from the real WooCommerce quantity.
* Native WooCommerce quantity field remains authoritative.
* Quantity card and WooCommerce quantity input stay synchronized.
* Final-tier helper text for quantities above the last threshold.
* Editable storefront text formats for unit price, savings and quantity notes in any language.
* Customer-facing cart, checkout, and order label based on the actual quantity.
* Hidden audit metadata for order records.
* Price ceiling protection: PriceCue will not raise the current WooCommerce product price.
* Supports rules with zero assigned products, so merchants can prepare rules before assigning products.
* WooCommerce HPOS compatibility.
* No analytics, telemetry, remote API calls, gifts, bundles, or upsells.

== Important v1 scope ==

PriceCue 1.x is intentionally focused on whole-unit simple products.

The plugin does not support variable products, product bundles, buy-one-get-one offers, free gifts, companion products, cross-sells, or analytics.

Do not use another dynamic pricing or quantity pricing plugin on the same PriceCue-enabled products.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the plugin ZIP from Plugins > Add New > Upload Plugin, or install it from the WordPress.org plugin directory.
3. Activate PriceCue Quantity Tiers for WooCommerce.
4. Go to WooCommerce > PriceCue Quantity Tiers.
5. Add a rule, assign one or more simple products, and configure unique quantity thresholds beginning at quantity 1.
6. Configure the storefront selector headline, optional text formats and customer-facing metadata labels as needed. Leave the new text formats blank to use the defaults.

== Pricing behavior ==

Quantity thresholds are minimum quantities.

For example, if the thresholds are 1, 3, and 5:

* Quantity 1 and 2 use the threshold-1 price.
* Quantity 3 and 4 use the threshold-3 price.
* Quantity 5 and above use the threshold-5 price.

The browser never controls the final price. PHP resolves the applicable tier from the real WooCommerce cart quantity.

PriceCue will never raise the current WooCommerce catalog or sale price. If a configured tier price is higher than the product's current WooCommerce price, the customer pays the lower WooCommerce price.

== Order metadata ==

PriceCue saves the configured visible metadata label and value to WooCommerce order items. It also stores machine-managed audit metadata such as rule ID, tier threshold, effective quantity, applied unit price, pricing mode, and plugin version.

The audit fields remain stored for traceability but are hidden from WooCommerce's normal order-item meta display.

== Frequently Asked Questions ==

= Does PriceCue work with variable products? =

No. PriceCue 1.x supports WooCommerce simple products only.

= Does PriceCue create bundle products or separate cart lines? =

No. PriceCue keeps the native WooCommerce product and quantity. It changes the cart line's unit price based on the resolved tier.

= Can customers manually enter quantities above the last tier? =

Yes. The final tier remains active above its threshold. For example, a 3+ tier applies to quantities such as 4, 5, and 8.

= Does PriceCue combine different products for quantity pricing? =

No. Quantity calculation is per product. Different products do not combine toward the same tier.

= Can PriceCue raise a product's price? =

No. PriceCue caps the calculated tier price so it will not exceed the product's current WooCommerce catalog or sale price.

= Does PriceCue send data to external services? =

No. PriceCue does not include analytics, telemetry, tracking pixels, or remote API calls.

== Screenshots ==

1. Quantity-tier offer cards on a simple product page.
2. PriceCue rule editor in WooCommerce admin.
3. Cart line showing the customer-facing quantity label.

== Changelog ==

= 1.0.15 =
* Added four optional per-rule storefront text formats for unit price, savings, final-tier note and additional quantity note.
* Supports custom wording in any language using required pricing and quantity tokens. Blank fields retain the existing translatable defaults.
* No changes to quantity-tier pricing, cart, checkout or order logic.

= 1.0.13 =
* Updated the plugin text domain to match the WordPress.org plugin slug.
* Scoped PriceCue admin notices to relevant plugin/admin screens.
* No quantity-tier pricing, cart, checkout, or order behavior changes.

= 1.0.12 =
* Public WordPress.org submission build.
* Updated plugin/readme metadata for StoreOpsWP publication.
* Removed internal testing notes from the production package.
* Added uninstall cleanup for PriceCue rules and product assignment metadata.
* Removed a store-specific third-party sticky-bar compatibility style from the public package.
* Added explicit text domain usage to Quick Edit status labels.
* No quantity-tier pricing, cart, checkout, or order behavior changes.

= 1.0.10 =
* Added a scoped product-page body class for PriceCue-enabled products.
* Pricing, cart, checkout, order, and tier-resolution logic are unchanged.

= 1.0.9 =
* Hardened admin validation for zero-value quantity pricing.
* Exact unit-price tiers must be greater than 0.
* Percentage-off tiers must be less than 100%.
* Fixed-amount-off tiers cannot equal or exceed the assigned product current price.
* Thresholds are checked server-side as positive whole numbers.
* Runtime pricing treats legacy invalid/free-producing tier values as no discount instead of producing a zero-priced line.

= 1.0.8 =
* Allowed rules to be saved with zero assigned products.
* Removing the final product cleanly detaches it while leaving the rule intact.
* Restricted PriceCue Quick Edit and Bulk Edit status choices to Published, Pending Review, and Draft.

= 1.0.6 =
* Hid PriceCue machine-managed `_pcqt_*` audit fields from the normal WooCommerce order-item meta UI while preserving them in order-item storage.
* Customer-facing order metadata remains visible and unchanged.

= 1.0.4 =
* Added an editable storefront selector headline per pricing rule.
* Added a final-tier helper beneath the cards.
* When quantity exceeds the last threshold, the helper dynamically confirms quantity × unit price = total before Add to Cart.
* The helper is hidden when stock or max-purchase limits do not allow buying above the final threshold.

= 1.0.3 =
* Refined the selected tier style, mobile spacing, badge styling, and savings display.

= 1.0.1 =
* Reworked the product-page tier selector into compact radio cards.
* Added clearer title, unit-price, total-price, savings, selected, hover, focus, disabled, and mobile states.

= 1.0.0 =
* Initial release.
