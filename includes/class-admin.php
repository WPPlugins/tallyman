<?php
/**
 * Admin UI: menu, page shell, asset enqueue. Renders a single-page cockpit
 * with 3 tabs (Stock Grid / Smart Planner / Audit Ledger) driven by vanilla JS.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Admin' ) ) {
	final class Admin {

		const CAP = 'manage_woocommerce';

		/** @var string Hook suffix returned by add_submenu_page(). */
		private static $hook_suffix = '';

		/**
		 * Effective capability: WooCommerce managers, or warehouse staff
		 * granted the scoped Pro capability manage_tallyman_stock.
		 */
		public static function user_cap(): string {
			if ( current_user_can( 'manage_woocommerce' ) ) {
				return 'manage_woocommerce';
			}
			return 'manage_tallyman_stock';
		}

		public static function init(): void {
			add_action( 'admin_menu', array( self::class, 'menu' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		}

		public static function menu(): void {
			self::$hook_suffix = (string) add_submenu_page(
				'woocommerce',
				__( 'Tallyman', 'tallyman' ),
				__( 'Tallyman', 'tallyman' ),
				self::user_cap(),
				'tallyman',
				array( self::class, 'render' )
			);
		}

		/**
		 * Product categories list for the Stock Grid filter dropdown.
		 *
		 * @return array<int,array{id:int,name:string}>
		 */
		private static function category_options(): array {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'number'     => 200,
				)
			);

			$out = array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$out[] = array(
						'id'   => (int) $term->term_id,
						'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					);
				}
			}

			return $out;
		}

		public static function assets( $hook ): void {
			if ( '' === self::$hook_suffix || $hook !== self::$hook_suffix ) {
				return;
			}

			Install::ensure_tables();
			Planner::ensure_schedules();

			/* Cache-bust by file mtime so mobile browsers always load fresh assets. */
			$css_file = TALLYMAN_DIR . 'assets/css/tallyman.css';
			$js_file  = TALLYMAN_DIR . 'assets/js/tallyman.js';
			$css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : TALLYMAN_VERSION;
			$js_ver   = file_exists( $js_file ) ? (string) filemtime( $js_file ) : TALLYMAN_VERSION;

			wp_enqueue_style( 'tallyman', TALLYMAN_URL . 'assets/css/tallyman.css', array(), $css_ver );
			wp_enqueue_script( 'tallyman', TALLYMAN_URL . 'assets/js/tallyman.js', array(), $js_ver, true );

			$preload = array(
				'categories' => self::category_options(),
				'summary'    => REST::compute_summary(),
				'products'   => REST::query_products(
					array(
						'page'    => 1,
						'managed' => 1,
						'orderby' => 'risk',
					)
				),
			);

			wp_localize_script(
				'tallyman',
				'TALLYMAN_BOOT',
				array(
					'restUrl'           => esc_url_raw( rest_url( REST::NS ) ),
					'nonce'             => wp_create_nonce( 'wp_rest' ),
					'canManageSettings' => current_user_can( 'manage_woocommerce' ),
					'settings'          => array_merge(
						Forecast::defaults(),
						array( 'delete_on_uninstall' => (bool) get_option( 'tallyman_delete_on_uninstall', false ) )
					),
					'showCosts'         => (bool) apply_filters( 'tallyman_show_costs', true ),
					'storeName'         => esc_html( get_bloginfo( 'name' ) ),
					'currency'          => array(
						'symbol' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
						'code'   => get_woocommerce_currency(),
					),
					'preload'           => $preload,
				)
			);
		}

		public static function render(): void {
			if ( ! current_user_can( self::user_cap() ) ) {
				wp_die( esc_html__( 'You do not have permission to access this page.', 'tallyman' ) );
			}
			?>
			<div class="wrap sl-app" id="tallyman-app">
				<div class="sl-top">
					<div class="sl-brand">
						<span class="sl-logo" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M3 10h18M8 7 10 3h4l2 4M9 15h6"/></svg></span>
						<h1 class="sl-title">
							<?php echo esc_html__( 'Tallyman', 'tallyman' ); ?>
							<span class="sl-version">v<?php echo esc_html( TALLYMAN_VERSION ); ?></span>
						</h1>
					</div>
					<div class="sl-actions">
						<button type="button" class="button" id="sl-refresh" title="<?php esc_attr_e( 'Refresh data', 'tallyman' ); ?>" aria-label="<?php esc_attr_e( 'Refresh data', 'tallyman' ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg>
						</button>
						<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
						<button type="button" class="button" id="sl-settings" title="<?php esc_attr_e( 'Planner settings', 'tallyman' ); ?>" aria-label="<?php esc_attr_e( 'Planner settings', 'tallyman' ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
						</button>
						<?php endif; ?>
					</div>
				</div>

				<nav class="sl-tabs" role="tablist">
					<button type="button" role="tab" class="sl-tab is-active" data-tab="grid" aria-selected="true"><?php esc_html_e( 'Stock Grid', 'tallyman' ); ?></button>
					<button type="button" role="tab" class="sl-tab" data-tab="planner" aria-selected="false"><?php esc_html_e( 'Smart Planner', 'tallyman' ); ?></button>
					<button type="button" role="tab" class="sl-tab" data-tab="ledger" aria-selected="false"><?php esc_html_e( 'Audit Ledger', 'tallyman' ); ?></button>
					<?php do_action( 'tallyman_pro_tab_button' ); ?>
				</nav>

				<section class="sl-panel" id="sl-panel-grid" role="tabpanel">
					<div class="sl-toolbar">
						<span class="sl-searchwrap"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg><input type="search" id="sl-search" placeholder="<?php esc_attr_e( 'Search name, SKU, GTIN or bin', 'tallyman' ); ?>"></span>
						<select id="sl-filter-stock" aria-label="<?php esc_attr_e( 'Filter by stock status', 'tallyman' ); ?>">
							<option value="all"><?php esc_html_e( 'All stock', 'tallyman' ); ?></option>
							<option value="instock"><?php esc_html_e( 'In stock', 'tallyman' ); ?></option>
							<option value="outofstock"><?php esc_html_e( 'Out of stock', 'tallyman' ); ?></option>
							<option value="onbackorder"><?php esc_html_e( 'On backorder', 'tallyman' ); ?></option>
						</select>
						<select id="sl-filter-cat" aria-label="<?php esc_attr_e( 'Filter by category', 'tallyman' ); ?>"><option value="0"><?php esc_html_e( 'All categories', 'tallyman' ); ?></option></select>
						<select id="sl-sort" aria-label="<?php esc_attr_e( 'Sort products', 'tallyman' ); ?>">
							<option value="risk"><?php esc_html_e( 'Sort: Risk', 'tallyman' ); ?></option>
							<option value="stock"><?php esc_html_e( 'Sort: Lowest stock', 'tallyman' ); ?></option>
							<option value="title"><?php esc_html_e( 'Sort: Name A to Z', 'tallyman' ); ?></option>
							<option value="packing"><?php esc_html_e( 'Sort: Most packing', 'tallyman' ); ?></option>
						</select>
						<label class="sl-managed-toggle"><span class="sl-switch"><input type="checkbox" id="sl-managed" checked><span class="sl-switch-knob"></span></span> <?php esc_html_e( 'Managed stock only', 'tallyman' ); ?></label>
						<button type="button" class="button" id="sl-export-stock"><?php esc_html_e( 'Export CSV', 'tallyman' ); ?></button>
					</div>
					<div class="sl-summary" id="sl-stock-summary"></div>
					<div class="sl-health-bar">
						<div class="sl-pills sl-health" id="sl-health-pills">
							<button type="button" class="button" data-health="out"><?php esc_html_e( 'Out of Stock', 'tallyman' ); ?></button>
							<button type="button" class="button" data-health="low"><?php esc_html_e( 'Low Stock', 'tallyman' ); ?></button>
							<button type="button" class="button" data-health="backorder"><?php esc_html_e( 'Backordered', 'tallyman' ); ?></button>
							<button type="button" class="button" data-health="untracked"><?php esc_html_e( 'Untracked Stock', 'tallyman' ); ?></button>
							<button type="button" class="button" data-health="missing"><?php esc_html_e( 'Missing SKU/Cost', 'tallyman' ); ?></button>
						</div>
						<div class="sl-grid-meta" id="sl-grid-meta"></div>
					</div>
					<div id="sl-grid" class="sl-grid"></div>
					<div id="sl-grid-pager" class="sl-pager"></div>
					<div id="sl-batch-bar" class="sl-batch-bar is-hidden">
						<span id="sl-batch-count"><?php esc_html_e( '0 changes staged', 'tallyman' ); ?></span>
						<select id="sl-batch-reason" aria-label="<?php esc_attr_e( 'Change reason', 'tallyman' ); ?>">
							<option value=""><?php esc_html_e( 'Reason (optional)', 'tallyman' ); ?></option>
							<option value="Restock"><?php esc_html_e( 'Restock', 'tallyman' ); ?></option>
							<option value="Cycle Count"><?php esc_html_e( 'Cycle Count', 'tallyman' ); ?></option>
							<option value="Damage"><?php esc_html_e( 'Damage', 'tallyman' ); ?></option>
							<option value="Return"><?php esc_html_e( 'Return', 'tallyman' ); ?></option>
						</select>
						<button type="button" class="button" id="sl-batch-discard"><?php esc_html_e( 'Discard', 'tallyman' ); ?></button>
						<button type="button" class="button button-primary" id="sl-batch-commit"><?php esc_html_e( 'Commit Batch', 'tallyman' ); ?></button>
					</div>
				</section>

				<section class="sl-panel is-hidden" id="sl-panel-planner" role="tabpanel" hidden>
					<div class="sl-summary" id="sl-planner-summary"></div>
					<div class="sl-toolbar">
						<div class="sl-pills" id="sl-whatif">
							<button type="button" class="button is-active" data-mult="1.0"><?php esc_html_e( '1.0x Normal', 'tallyman' ); ?></button>
							<button type="button" class="button" data-mult="1.5"><?php esc_html_e( '1.5x Promo', 'tallyman' ); ?></button>
							<button type="button" class="button" data-mult="2.0"><?php esc_html_e( '2.0x Peak', 'tallyman' ); ?></button>
							<span class="sl-custom-pill"><?php esc_html_e( 'Custom %', 'tallyman' ); ?> <input type="number" id="sl-custom-mult" min="1" max="500" value="100" class="small-text"> %</span>
						</div>
						<div class="sl-toolbar-actions">
							<button type="button" class="button" id="sl-export-planner"><?php esc_html_e( 'Export Reorder CSV', 'tallyman' ); ?></button>
							<button type="button" class="button" id="sl-planner-recalc">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg>
								<?php esc_html_e( 'Recalculate', 'tallyman' ); ?>
							</button>
						</div>
					</div>
					<div class="sl-pills sl-health" id="sl-planner-filters">
						<button type="button" class="button is-active" data-pfilter="all"><?php esc_html_e( 'All SKUs', 'tallyman' ); ?></button>
						<button type="button" class="button" data-pfilter="critical"><?php esc_html_e( 'Critical', 'tallyman' ); ?></button>
						<button type="button" class="button" data-pfilter="low"><?php esc_html_e( 'Low Stock', 'tallyman' ); ?></button>
						<button type="button" class="button" data-pfilter="dead"><?php esc_html_e( 'Dead Stock', 'tallyman' ); ?></button>
					</div>
					<div id="sl-planner" class="sl-grid"></div>
					<div id="sl-planner-pager" class="sl-pager"></div>
				</section>

				<section class="sl-panel is-hidden" id="sl-panel-ledger" role="tabpanel" hidden>
					<div class="sl-toolbar">
						<span class="sl-searchwrap"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg><input type="search" id="sl-ledger-search" placeholder="<?php esc_attr_e( 'Search SKU, product, order, user, batch', 'tallyman' ); ?>"></span>
						<select id="sl-ledger-source" aria-label="<?php esc_attr_e( 'Filter by source', 'tallyman' ); ?>">
							<option value="all"><?php esc_html_e( 'All sources', 'tallyman' ); ?></option>
							<option value="order"><?php esc_html_e( 'Order', 'tallyman' ); ?></option>
							<option value="admin"><?php esc_html_e( 'Admin', 'tallyman' ); ?></option>
							<option value="manual"><?php esc_html_e( 'Manual', 'tallyman' ); ?></option>
							<option value="csv"><?php esc_html_e( 'CSV', 'tallyman' ); ?></option>
							<option value="bulk"><?php esc_html_e( 'Bulk', 'tallyman' ); ?></option>
							<option value="rest_api"><?php esc_html_e( 'REST API', 'tallyman' ); ?></option>
							<option value="undo"><?php esc_html_e( 'Undo', 'tallyman' ); ?></option>
							<option value="other"><?php esc_html_e( 'Other', 'tallyman' ); ?></option>
						</select>
					</div>
					<div id="sl-ledger" class="sl-grid"></div>
					<div id="sl-ledger-pager" class="sl-pager"></div>
				</section>

				<?php do_action( 'tallyman_pro_tab_panel' ); ?>

				<div id="sl-modal-root"></div>
			</div>
			<?php
		}
	}
}
