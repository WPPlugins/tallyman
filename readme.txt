=== Tallyman: Stock Manager & Bulk Inventory Editor for WooCommerce ===
Contributors: mohsenn
Tags: woocommerce, stock manager, inventory, bulk stock, stock log
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast WooCommerce stock manager and bulk inventory editor with HPOS support, local sales forecasting, and a full stock audit log.

== Description ==

Tallyman is a fast, zero-nag inventory cockpit for WooCommerce with three tabs:

= Stock Grid =
* Paginated inline editor (50 rows/page) covering simple products and variations, fast on 10,000+ variations, with variations expanded inline beneath their parent product.
* Staged batch editing: edited cells show `17 -> 41 (+24)` and nothing is written until you press Commit Batch, with an optional reason tag (Restock, Cycle Count, Damage, Return).
* Atomic +N / -N / =N editing: type `+50`, `-3`, `45`, or `=45`; relative math is supported and committed as one audited batch.
* One-click `manage_stock` toggle per product or variation.
* Valuation header: Total Units, Retail Value, and Stock Cost Value (WooCommerce native COGS).
* Health filter pills: Out of Stock, Low Stock, Backordered, Untracked Stock, Missing SKU/Cost.
* Basic current-stock CSV export.
* Mobile card mode under 768px with thumb-friendly [-] [ 12 ] [+] controls.
* Read-only "+N packing" pill showing units currently inside processing and on-hold orders, with a popover of the exact order IDs.
* Instant search and filters: category, stock status, managed-stock-only.
* Keyboard ergonomics: Enter moves down, Tab moves right, Esc cancels, "/" focuses search. Edits stage cleanly until you commit the batch.

= Smart Planner =
* 100% local forecasting using WooCommerce's own order product lookup table.
* Blended velocity (50% / 30% / 20% over 7 / 30 / 90 days) with stockout adjustment once the ledger accumulates history.
* Days left, order-by date, reorder quantity, and revenue at risk, per product.
* Plain-English verdicts per SKU, no jargon.
* Summary strip: critical stockout SKUs, revenue at risk, SKUs to reorder soon, and dead SKUs.
* Instant client-side What-If multipliers (1.0x Normal, 1.5x Promo, 2.0x Peak, custom %).

= Audit Ledger =
* Every stock change is attributed: Order #123, Admin edit by Jane, REST API, Batch update.
* Fast, searchable, paginated history with the full local history, filtered by SKU, product, source, user, order ID, or batch ID.

== Installation ==

1. Upload the `tallyman` folder to `/wp-content/plugins/`.
2. Activate through the Plugins screen.
3. Open WooCommerce > Tallyman.

== Screenshots ==

1. Stock Grid with inline variation tree, staged batch editing, and COGS valuation header.
2. Smart Planner showing local sales velocity, days of stock left, and reorder quantities.
3. Audit Ledger tracking every stock change by order, user, source, and batch ID.
4. Mobile-friendly stock cards with quick +/- inventory controls.

== Frequently Asked Questions ==

= Does it work with HPOS? =
Yes. Compatibility with WooCommerce custom order tables is declared.

= Does it phone home? =
No. All forecasting runs locally against your own order data. No external telemetry, no tracking.

= How is data removed? =
Uninstalling is clean by default. Opt in to "Delete all data on uninstall" in the settings modal to drop the plugin's two tables and options.

== Development ==

No compiled or minified assets are shipped: all PHP, CSS, and JavaScript files in this plugin are human-readable source files.

== Changelog ==

= 1.1.0 =
* Staged batch commit bar with relative stock math and reason tags.
* Inline variation tree with attribute pills, manage-stock toggle, sort selector, and WooCommerce edit link.
* GTIN and shelf/bin search, private product notes, mobile card views across all tabs, COGS valuation header, and health filters.
* Smart Planner recalculate action, quick status filter pills, clickable Audit Ledger batch filters, and basic stock CSV export.

= 1.0.0 =
* Initial release: Stock Grid, Smart Planner, Audit Ledger.
