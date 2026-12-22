<?php
/**
 * REST API: tallyman/v1 namespace. Every route requires
 * manage_woocommerce and a valid wp_rest nonce.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\REST' ) ) {
	final class REST {

		const NS = 'tallyman/v1';

		public static function init(): void {
			add_action( 'rest_api_init', array( self::class, 'routes' ) );
		}

		public static function permission(): bool {
			return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_tallyman_stock' );
		}

		public static function admin_permission(): bool {
			return current_user_can( 'manage_woocommerce' );
		}

		public static function routes(): void {
			register_rest_route(
				self::NS,
				'/products',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_products' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'page'        => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'search'      => array( 'type' => 'string', 'default' => '' ),
						'category'    => array( 'type' => 'integer', 'default' => 0 ),
						'stock'       => array( 'type' => 'string', 'default' => 'all', 'enum' => array( 'all', 'instock', 'outofstock', 'onbackorder' ) ),
						'managed'     => array( 'type' => 'integer', 'default' => 1 ),
						'orderby'     => array( 'type' => 'string', 'default' => 'risk', 'enum' => array( 'risk', 'title', 'stock', 'packing' ) ),
						'health'      => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'out', 'low', 'backorder', 'untracked', 'missing' ) ),
						'risk'        => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'all', 'critical', 'low', 'dead', 'safe', 'unknown' ) ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/stock',
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'update_stock' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'product_id' => array( 'type' => 'integer', 'required' => true ),
						'mode'       => array( 'type' => 'string', 'required' => true, 'enum' => array( '+', '-', '=', 'increase', 'decrease', 'set' ) ),
						'qty'        => array( 'type' => 'number', 'required' => true ),
						'note'       => array( 'type' => 'string', 'default' => '' ),
						'batch_id'   => array( 'type' => 'string', 'default' => '' ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/ledger',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_ledger' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'page'   => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'search' => array( 'type' => 'string', 'default' => '' ),
						'source' => array( 'type' => 'string', 'default' => 'all' ),
						'since'  => array( 'type' => 'string', 'default' => '' ),
					),
				)
			);



			register_rest_route(
				self::NS,
				'/packing/(?P<product_id>\\d+)',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_packing' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'product_id' => array( 'type' => 'integer', 'required' => true ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/stock/batch',
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'commit_batch' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'reason' => array( 'type' => 'string', 'default' => '' ),
						'rows'   => array(
							'type'     => 'array',
							'required' => true,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array( 'type' => 'integer', 'required' => true ),
									'mode'       => array( 'type' => 'string', 'enum' => array( '+', '-', '=', 'increase', 'decrease', 'set' ) ),
									'qty'        => array( 'type' => 'number', 'required' => true ),
								),
							),
						),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/stock/manage',
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'set_manage_stock' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'product_id' => array( 'type' => 'integer', 'required' => true ),
						'manage'     => array( 'type' => 'integer', 'required' => true ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/export/stock',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'export_stock' ),
					'permission_callback' => array( self::class, 'permission' ),
				)
			);

			register_rest_route(
				self::NS,
				'/export/planner',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'export_planner' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'mult' => array( 'type' => 'number', 'default' => 1.0, 'minimum' => 0.01, 'maximum' => 5.0 ),
						'risk' => array( 'type' => 'string', 'default' => 'all', 'enum' => array( '', 'all', 'critical', 'low', 'dead', 'safe', 'unknown' ) ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/summary',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_summary' ),
					'permission_callback' => array( self::class, 'permission' ),
				)
			);

			register_rest_route(
				self::NS,
				'/planner/summary',
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_planner_summary' ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => array(
						'mult' => array( 'type' => 'number', 'default' => 1.0, 'minimum' => 0.01, 'maximum' => 5.0 ),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/settings',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => array( self::class, 'get_settings' ),
						'permission_callback' => array( self::class, 'permission' ),
					),
					array(
						'methods'             => 'POST',
						'callback'            => array( self::class, 'save_settings' ),
						'permission_callback' => array( self::class, 'admin_permission' ),
						'args'                => array(
							'low_stock_threshold' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 9999 ),
							'lead_time'           => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 365 ),
							'target_cover'        => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 365 ),
							'safety_buffer'       => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 365 ),
							'delete_on_uninstall' => array( 'type' => 'boolean' ),
						),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/product/note',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => array( self::class, 'get_note' ),
						'permission_callback' => array( self::class, 'permission' ),
						'args'                => array(
							'product_id' => array( 'type' => 'integer', 'required' => true ),
						),
					),
					array(
						'methods'             => 'POST',
						'callback'            => array( self::class, 'save_note' ),
						'permission_callback' => array( self::class, 'permission' ),
						'args'                => array(
							'product_id'    => array( 'type' => 'integer', 'required' => true ),
							'note'          => array( 'type' => 'string', 'default' => '' ),
							'bin'           => array( 'type' => 'string' ),
							'low_threshold' => array( 'type' => 'string' ),
							'backorders'    => array( 'type' => 'string', 'enum' => array( 'no', 'notify', 'yes' ) ),
							'stock_status'  => array( 'type' => 'string', 'enum' => array( 'instock', 'outofstock', 'onbackorder' ) ),
						),
					),
				)
			);

			register_rest_route(
				self::NS,
				'/forecast/run',
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'run_forecast' ),
					'permission_callback' => array( self::class, 'permission' ),
				)
			);
		}

		/* ---------------------------------------------------------------
		 * Products / Stock Grid
		 * ------------------------------------------------------------- */

		public static function get_products( \WP_REST_Request $request ) {
			$data = self::query_products(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'search'   => (string) $request->get_param( 'search' ),
					'category' => (int) $request->get_param( 'category' ),
					'stock'    => (string) $request->get_param( 'stock' ),
					'managed'  => (int) $request->get_param( 'managed' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'health'   => (string) $request->get_param( 'health' ),
					'risk'     => (string) $request->get_param( 'risk' ),
				)
			);

			return rest_ensure_response( $data );
		}

		/**
		 * Shared fast product query used by both GET /products and initial Admin boot preload.
		 *
		 * @param array<string,mixed> $args
		 * @return array<string,mixed>
		 */
		public static function query_products( array $args = array() ): array {
			global $wpdb;

			$page       = max( 1, (int) ( $args['page'] ?? 1 ) );
			$per        = 50;
			$search     = trim( (string) ( $args['search'] ?? '' ) );
			$cat        = (int) ( $args['category'] ?? 0 );
			$stock      = (string) ( $args['stock'] ?? 'all' );
			$managed    = isset( $args['managed'] ) ? (int) $args['managed'] : 1;
			$orderby    = (string) ( $args['orderby'] ?? 'risk' );
			$health_raw = (string) ( $args['health'] ?? '' );
			$risk_raw   = (string) ( $args['risk'] ?? '' );

			$posts  = $wpdb->posts;
			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
			$fc     = $wpdb->prefix . 'tallyman_forecasts';
			$pmtbl  = $wpdb->postmeta;
			$tr     = $wpdb->term_relationships;
			$tt     = $wpdb->term_taxonomy;

			$like        = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
			$stock_val   = in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $stock : '';
			$health      = in_array( $health_raw, array( 'out', 'low', 'backorder', 'untracked', 'missing' ), true ) ? $health_raw : '';
			$risk_val    = in_array( $risk_raw, array( 'critical', 'low', 'dead', 'safe', 'unknown' ), true ) ? $risk_raw : '';
			$has_managed = ( '1' === (string) $managed && 'untracked' !== $health ) ? 'yes' : '';
			$offset      = ( $page - 1 ) * $per;
			$cat_id      = max( 0, $cat );
			$low_thr     = (int) ( Forecast::defaults()['low_stock_threshold'] ?? 0 );

			$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT COUNT(p.ID)
					 FROM %i p
					 LEFT JOIN %i l ON l.product_id = p.ID
					 LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock'
					 LEFT JOIN %i pm_low ON pm_low.post_id = p.ID AND pm_low.meta_key = '_low_stock_amount'
					 LEFT JOIN %i f ON f.product_id = p.ID
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
					   AND ( %s = '' OR COALESCE( pm.meta_value, 'no' ) = 'yes' )
					   AND ( %s = '' OR l.stock_status = %s )
					   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
					   AND ( %s = '' OR l.sku LIKE %s OR p.post_title LIKE %s
					          OR p.ID IN ( SELECT gx.post_id FROM %i gx WHERE gx.meta_key IN ('_global_unique_id','_tallyman_bin') AND gx.meta_value LIKE %s ) )
					   AND ( %d = 0 OR p.ID IN (
						 SELECT tr.object_id FROM %i tr
						 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
						 WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
						 UNION ALL
						 SELECT p2.ID FROM %i p2
						 WHERE p2.post_type = 'product_variation' AND p2.post_parent IN (
							 SELECT tr2.object_id FROM %i tr2
							 INNER JOIN %i tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
							 WHERE tt2.term_id = %d AND tt2.taxonomy = 'product_cat'
						 )
					 ) )
					   AND ( %s = ''
					     OR ( %s = 'out' AND l.stock_status = 'outofstock' )
					     OR ( %s = 'low' AND COALESCE( pm.meta_value, 'no' ) = 'yes' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= COALESCE( NULLIF( CAST( NULLIF( pm_low.meta_value, '' ) AS SIGNED ), 0 ), %d ) )
					     OR ( %s = 'backorder' AND l.stock_status = 'onbackorder' )
					     OR ( %s = 'untracked' AND COALESCE( pm.meta_value, 'no' ) <> 'yes' )
					     OR ( %s = 'missing' AND ( COALESCE( l.sku, '' ) = '' OR COALESCE( CAST( NULLIF( ( SELECT cx.meta_value FROM %i cx WHERE cx.post_id = p.ID AND cx.meta_key = '_cogs_total_value' LIMIT 1 ), '' ) AS DECIMAL(12,4) ), 0 ) <= 0 ) )
					   )",
					$posts, $lookup, $pmtbl, $pmtbl, $fc,
					$has_managed, $stock_val, $stock_val, $risk_val, $risk_val,
					$like, $like, $like, $pmtbl, $like,
					$cat_id, $tr, $tt, $cat_id, $posts, $tr, $tt, $cat_id,
					$health, $health, $health, $low_thr, $health, $health, $health, $pmtbl
				)
			);

			switch ( $orderby ) {
				case 'title':
					$rows_db = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT p.ID, p.post_title, p.post_parent, p.post_type,
								l.sku, ( pm.meta_value = 'yes' ) AS manage_stock, l.stock_quantity, l.stock_status,
								COALESCE(f.packing_qty,0) AS packing_qty,
								f.days_left, f.risk_level, f.revenue_at_risk, f.blended_vel, f.trend_pct
							 FROM %i p
							 LEFT JOIN %i l ON l.product_id = p.ID
							 LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock'
							 LEFT JOIN %i pm_low ON pm_low.post_id = p.ID AND pm_low.meta_key = '_low_stock_amount'
							 LEFT JOIN %i f ON f.product_id = p.ID
							 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
							   AND ( %s = '' OR COALESCE( pm.meta_value, 'no' ) = 'yes' )
							   AND ( %s = '' OR l.stock_status = %s )
							   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
							   AND ( %s = '' OR l.sku LIKE %s OR p.post_title LIKE %s
							          OR p.ID IN ( SELECT gx.post_id FROM %i gx WHERE gx.meta_key IN ('_global_unique_id','_tallyman_bin') AND gx.meta_value LIKE %s ) )
							   AND ( %d = 0 OR p.ID IN (
								 SELECT tr.object_id FROM %i tr
								 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
								 WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
								 UNION ALL
								 SELECT p2.ID FROM %i p2
								 WHERE p2.post_type = 'product_variation' AND p2.post_parent IN (
									 SELECT tr2.object_id FROM %i tr2
									 INNER JOIN %i tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
									 WHERE tt2.term_id = %d AND tt2.taxonomy = 'product_cat'
								 )
							 ) )
							   AND ( %s = ''
							     OR ( %s = 'out' AND l.stock_status = 'outofstock' )
							     OR ( %s = 'low' AND COALESCE( pm.meta_value, 'no' ) = 'yes' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= COALESCE( NULLIF( CAST( NULLIF( pm_low.meta_value, '' ) AS SIGNED ), 0 ), %d ) )
							     OR ( %s = 'backorder' AND l.stock_status = 'onbackorder' )
							     OR ( %s = 'untracked' AND COALESCE( pm.meta_value, 'no' ) <> 'yes' )
							     OR ( %s = 'missing' AND ( COALESCE( l.sku, '' ) = '' OR COALESCE( CAST( NULLIF( ( SELECT cx.meta_value FROM %i cx WHERE cx.post_id = p.ID AND cx.meta_key = '_cogs_total_value' LIMIT 1 ), '' ) AS DECIMAL(12,4) ), 0 ) <= 0 ) )
							   )
							 ORDER BY p.post_title ASC
							 LIMIT %d OFFSET %d",
							$posts, $lookup, $pmtbl, $pmtbl, $fc,
							$has_managed, $stock_val, $stock_val, $risk_val, $risk_val,
							$like, $like, $like, $pmtbl, $like,
							$cat_id, $tr, $tt, $cat_id, $posts, $tr, $tt, $cat_id,
							$health, $health, $health, $low_thr, $health, $health, $health, $pmtbl,
							$per, $offset
						),
						ARRAY_A
					);
					break;

				case 'stock':
					$rows_db = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT p.ID, p.post_title, p.post_parent, p.post_type,
								l.sku, ( pm.meta_value = 'yes' ) AS manage_stock, l.stock_quantity, l.stock_status,
								COALESCE(f.packing_qty,0) AS packing_qty,
								f.days_left, f.risk_level, f.revenue_at_risk, f.blended_vel, f.trend_pct
							 FROM %i p
							 LEFT JOIN %i l ON l.product_id = p.ID
							 LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock'
							 LEFT JOIN %i pm_low ON pm_low.post_id = p.ID AND pm_low.meta_key = '_low_stock_amount'
							 LEFT JOIN %i f ON f.product_id = p.ID
							 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
							   AND ( %s = '' OR COALESCE( pm.meta_value, 'no' ) = 'yes' )
							   AND ( %s = '' OR l.stock_status = %s )
							   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
							   AND ( %s = '' OR l.sku LIKE %s OR p.post_title LIKE %s
							          OR p.ID IN ( SELECT gx.post_id FROM %i gx WHERE gx.meta_key IN ('_global_unique_id','_tallyman_bin') AND gx.meta_value LIKE %s ) )
							   AND ( %d = 0 OR p.ID IN (
								 SELECT tr.object_id FROM %i tr
								 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
								 WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
								 UNION ALL
								 SELECT p2.ID FROM %i p2
								 WHERE p2.post_type = 'product_variation' AND p2.post_parent IN (
									 SELECT tr2.object_id FROM %i tr2
									 INNER JOIN %i tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
									 WHERE tt2.term_id = %d AND tt2.taxonomy = 'product_cat'
								 )
							 ) )
							   AND ( %s = ''
							     OR ( %s = 'out' AND l.stock_status = 'outofstock' )
							     OR ( %s = 'low' AND COALESCE( pm.meta_value, 'no' ) = 'yes' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= COALESCE( NULLIF( CAST( NULLIF( pm_low.meta_value, '' ) AS SIGNED ), 0 ), %d ) )
							     OR ( %s = 'backorder' AND l.stock_status = 'onbackorder' )
							     OR ( %s = 'untracked' AND COALESCE( pm.meta_value, 'no' ) <> 'yes' )
							     OR ( %s = 'missing' AND ( COALESCE( l.sku, '' ) = '' OR COALESCE( CAST( NULLIF( ( SELECT cx.meta_value FROM %i cx WHERE cx.post_id = p.ID AND cx.meta_key = '_cogs_total_value' LIMIT 1 ), '' ) AS DECIMAL(12,4) ), 0 ) <= 0 ) )
							   )
							 ORDER BY COALESCE(l.stock_quantity,0) ASC
							 LIMIT %d OFFSET %d",
							$posts, $lookup, $pmtbl, $pmtbl, $fc,
							$has_managed, $stock_val, $stock_val, $risk_val, $risk_val,
							$like, $like, $like, $pmtbl, $like,
							$cat_id, $tr, $tt, $cat_id, $posts, $tr, $tt, $cat_id,
							$health, $health, $health, $low_thr, $health, $health, $health, $pmtbl,
							$per, $offset
						),
						ARRAY_A
					);
					break;

				case 'packing':
					$rows_db = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT p.ID, p.post_title, p.post_parent, p.post_type,
								l.sku, ( pm.meta_value = 'yes' ) AS manage_stock, l.stock_quantity, l.stock_status,
								COALESCE(f.packing_qty,0) AS packing_qty,
								f.days_left, f.risk_level, f.revenue_at_risk, f.blended_vel, f.trend_pct
							 FROM %i p
							 LEFT JOIN %i l ON l.product_id = p.ID
							 LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock'
							 LEFT JOIN %i pm_low ON pm_low.post_id = p.ID AND pm_low.meta_key = '_low_stock_amount'
							 LEFT JOIN %i f ON f.product_id = p.ID
							 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
							   AND ( %s = '' OR COALESCE( pm.meta_value, 'no' ) = 'yes' )
							   AND ( %s = '' OR l.stock_status = %s )
							   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
							   AND ( %s = '' OR l.sku LIKE %s OR p.post_title LIKE %s
							          OR p.ID IN ( SELECT gx.post_id FROM %i gx WHERE gx.meta_key IN ('_global_unique_id','_tallyman_bin') AND gx.meta_value LIKE %s ) )
							   AND ( %d = 0 OR p.ID IN (
								 SELECT tr.object_id FROM %i tr
								 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
								 WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
								 UNION ALL
								 SELECT p2.ID FROM %i p2
								 WHERE p2.post_type = 'product_variation' AND p2.post_parent IN (
									 SELECT tr2.object_id FROM %i tr2
									 INNER JOIN %i tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
									 WHERE tt2.term_id = %d AND tt2.taxonomy = 'product_cat'
								 )
							 ) )
							   AND ( %s = ''
							     OR ( %s = 'out' AND l.stock_status = 'outofstock' )
							     OR ( %s = 'low' AND COALESCE( pm.meta_value, 'no' ) = 'yes' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= COALESCE( NULLIF( CAST( NULLIF( pm_low.meta_value, '' ) AS SIGNED ), 0 ), %d ) )
							     OR ( %s = 'backorder' AND l.stock_status = 'onbackorder' )
							     OR ( %s = 'untracked' AND COALESCE( pm.meta_value, 'no' ) <> 'yes' )
							     OR ( %s = 'missing' AND ( COALESCE( l.sku, '' ) = '' OR COALESCE( CAST( NULLIF( ( SELECT cx.meta_value FROM %i cx WHERE cx.post_id = p.ID AND cx.meta_key = '_cogs_total_value' LIMIT 1 ), '' ) AS DECIMAL(12,4) ), 0 ) <= 0 ) )
							   )
							 ORDER BY COALESCE(f.packing_qty,0) DESC
							 LIMIT %d OFFSET %d",
							$posts, $lookup, $pmtbl, $pmtbl, $fc,
							$has_managed, $stock_val, $stock_val, $risk_val, $risk_val,
							$like, $like, $like, $pmtbl, $like,
							$cat_id, $tr, $tt, $cat_id, $posts, $tr, $tt, $cat_id,
							$health, $health, $health, $low_thr, $health, $health, $health, $pmtbl,
							$per, $offset
						),
						ARRAY_A
					);
					break;

				default: /* risk */
					$rows_db = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT p.ID, p.post_title, p.post_parent, p.post_type,
								l.sku, ( pm.meta_value = 'yes' ) AS manage_stock, l.stock_quantity, l.stock_status,
								COALESCE(f.packing_qty,0) AS packing_qty,
								f.days_left, f.risk_level, f.revenue_at_risk, f.blended_vel, f.trend_pct
							 FROM %i p
							 LEFT JOIN %i l ON l.product_id = p.ID
							 LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock'
							 LEFT JOIN %i pm_low ON pm_low.post_id = p.ID AND pm_low.meta_key = '_low_stock_amount'
							 LEFT JOIN %i f ON f.product_id = p.ID
							 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
							   AND ( %s = '' OR COALESCE( pm.meta_value, 'no' ) = 'yes' )
							   AND ( %s = '' OR l.stock_status = %s )
							   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
							   AND ( %s = '' OR l.sku LIKE %s OR p.post_title LIKE %s
							          OR p.ID IN ( SELECT gx.post_id FROM %i gx WHERE gx.meta_key IN ('_global_unique_id','_tallyman_bin') AND gx.meta_value LIKE %s ) )
							   AND ( %d = 0 OR p.ID IN (
								 SELECT tr.object_id FROM %i tr
								 INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
								 WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
								 UNION ALL
								 SELECT p2.ID FROM %i p2
								 WHERE p2.post_type = 'product_variation' AND p2.post_parent IN (
									 SELECT tr2.object_id FROM %i tr2
									 INNER JOIN %i tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
									 WHERE tt2.term_id = %d AND tt2.taxonomy = 'product_cat'
								 )
							 ) )
							   AND ( %s = ''
							     OR ( %s = 'out' AND l.stock_status = 'outofstock' )
							     OR ( %s = 'low' AND COALESCE( pm.meta_value, 'no' ) = 'yes' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= COALESCE( NULLIF( CAST( NULLIF( pm_low.meta_value, '' ) AS SIGNED ), 0 ), %d ) )
							     OR ( %s = 'backorder' AND l.stock_status = 'onbackorder' )
							     OR ( %s = 'untracked' AND COALESCE( pm.meta_value, 'no' ) <> 'yes' )
							     OR ( %s = 'missing' AND ( COALESCE( l.sku, '' ) = '' OR COALESCE( CAST( NULLIF( ( SELECT cx.meta_value FROM %i cx WHERE cx.post_id = p.ID AND cx.meta_key = '_cogs_total_value' LIMIT 1 ), '' ) AS DECIMAL(12,4) ), 0 ) <= 0 ) )
							   )
							 ORDER BY CASE WHEN f.revenue_at_risk IS NULL THEN 0 ELSE f.revenue_at_risk END DESC, COALESCE(f.days_left, 9999) ASC
							 LIMIT %d OFFSET %d",
							$posts, $lookup, $pmtbl, $pmtbl, $fc,
							$has_managed, $stock_val, $stock_val, $risk_val, $risk_val,
							$like, $like, $like, $pmtbl, $like,
							$cat_id, $tr, $tt, $cat_id, $posts, $tr, $tt, $cat_id,
							$health, $health, $health, $low_thr, $health, $health, $health, $pmtbl,
							$per, $offset
						),
						ARRAY_A
					);
					break;
			}

			$labels = self::parent_titles( $rows_db );
			$rows   = array();

			$meta_ids = array();
			foreach ( $rows_db as $r ) {
				$meta_ids[] = (int) $r['ID'];
				if ( (int) $r['post_parent'] > 0 ) {
					$meta_ids[] = (int) $r['post_parent'];
				}
			}
			$meta_ids = array_values( array_unique( array_filter( $meta_ids ) ) );
			if ( ! empty( $meta_ids ) ) {
				update_meta_cache( 'post', $meta_ids );
			}

			/* Batch-prime thumbnail attachment meta so rendering 50 thumbnails has zero N+1 queries. */
			$thumb_ids = array();
			foreach ( $rows_db as $r ) {
				$tid = (int) get_post_meta( (int) $r['ID'], '_thumbnail_id', true );
				if ( ! $tid && (int) $r['post_parent'] > 0 ) {
					$tid = (int) get_post_meta( (int) $r['post_parent'], '_thumbnail_id', true );
				}
				if ( $tid > 0 ) {
					$thumb_ids[] = $tid;
				}
			}
			$thumb_ids = array_values( array_unique( $thumb_ids ) );
			if ( ! empty( $thumb_ids ) ) {
				get_posts(
					array(
						'post__in'               => $thumb_ids,
						'post_type'              => 'attachment',
						'post_status'            => 'inherit',
						'posts_per_page'         => count( $thumb_ids ),
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
					)
				);
			}

			$default_low = (int) ( Forecast::defaults()['low_stock_threshold'] ?? 0 );

			foreach ( $rows_db as $row ) {
				$pid       = (int) $row['ID'];
				$parent_id = (int) $row['post_parent'];
				$all_meta  = get_post_meta( $pid );

				$attrs = array();
				if ( 'product_variation' === $row['post_type'] && is_array( $all_meta ) ) {
					foreach ( $all_meta as $mk => $mv ) {
						if ( 0 === strpos( $mk, 'attribute_' ) ) {
							$av      = is_array( $mv ) && isset( $mv[0] ) ? (string) $mv[0] : '';
							$label   = '' !== $av ? $av : str_replace( array( 'attribute_', 'pa_' ), '', $mk );
							$attrs[] = ucfirst( str_replace( '-', ' ', $label ) );
						}
					}
				}

				if ( 'product_variation' === $row['post_type'] && isset( $labels[ $parent_id ] ) ) {
					$name = $labels[ $parent_id ] . ( ! empty( $attrs ) ? ' - ' . implode( ', ', $attrs ) : '' );
				} else {
					$name = (string) $row['post_title'];
				}

				$low_meta   = isset( $all_meta['_low_stock_amount'][0] ) ? (int) $all_meta['_low_stock_amount'][0] : 0;
				$backorders = isset( $all_meta['_backorders'][0] ) && '' !== $all_meta['_backorders'][0] ? (string) $all_meta['_backorders'][0] : 'no';
				$gtin       = isset( $all_meta['_global_unique_id'][0] ) ? (string) $all_meta['_global_unique_id'][0] : '';
				$cogs_raw   = isset( $all_meta['_cogs_total_value'][0] ) ? (float) $all_meta['_cogs_total_value'][0] : 0.0;
				if ( $cogs_raw <= 0 && $parent_id > 0 ) {
					$cogs_raw = (float) get_post_meta( $parent_id, '_cogs_total_value', true );
				}
				$note_val = isset( $all_meta['_tallyman_product_note'][0] ) ? trim( (string) $all_meta['_tallyman_product_note'][0] ) : '';
				$bin_val  = isset( $all_meta['_tallyman_bin'][0] ) ? (string) $all_meta['_tallyman_bin'][0] : '';

				$tid = isset( $all_meta['_thumbnail_id'][0] ) ? (int) $all_meta['_thumbnail_id'][0] : 0;
				if ( ! $tid && $parent_id > 0 ) {
					$tid = (int) get_post_meta( $parent_id, '_thumbnail_id', true );
				}
				$thumb_url = $tid > 0 ? (string) wp_get_attachment_image_url( $tid, 'woocommerce_gallery_thumbnail' ) : '';

				$edit_id  = ( 'product_variation' === $row['post_type'] && $parent_id > 0 ) ? $parent_id : $pid;
				$edit_url = get_edit_post_link( $edit_id, 'raw' );

				$rows[] = array(
					'id'            => $pid,
					'parent_id'     => $parent_id,
					'type'          => (string) $row['post_type'],
					'attrs'         => $attrs,
					'name'          => $name,
					'thumb'         => $thumb_url,
					'edit_url'      => $edit_url ? (string) $edit_url : '',
					'sku'           => (string) $row['sku'],
					'gtin'          => $gtin,
					'managed'       => (bool) (int) $row['manage_stock'],
					'stock'         => null === $row['stock_quantity'] ? null : (int) $row['stock_quantity'],
					'stock_status'  => (string) $row['stock_status'],
					'packing_qty'   => (int) $row['packing_qty'],
					'low_threshold' => $low_meta > 0 ? $low_meta : $default_low,
					'backorders'    => $backorders,
					'has_note'      => '' !== $note_val,
					'bin'           => $bin_val,
					'cogs_total'    => $cogs_raw,
					'risk'          => array(
						'level'           => (string) ( $row['risk_level'] ?? 'unknown' ),
						'days_left'       => null === $row['days_left'] ? null : max( 0, (int) $row['days_left'] ),
						'vel'             => (float) $row['blended_vel'],
						'trend_pct'       => (float) ( $row['trend_pct'] ?? 0 ),
						'revenue_at_risk' => (float) $row['revenue_at_risk'],
					),
				);
			}

			/** Extend each product row (Pro adds waitlist / runway / reserved columns). */
			$rows = apply_filters( 'tallyman_product_rows', $rows );

			return array(
				'rows'  => $rows,
				'total' => $total,
				'page'  => $page,
				'pages' => max( 1, (int) ceil( $total / $per ) ),
			);
		}

		/**
		 * Fetch parent titles in one query (avoids N+1 on variations).
		 *
		 * @param array<int,array<string,mixed>> $rows
		 * @return array<int,string>
		 */
		private static function parent_titles( array $rows ): array {
			$parent_ids = array();
			foreach ( $rows as $row ) {
				if ( 'product_variation' === $row['post_type'] && (int) $row['post_parent'] > 0 ) {
					$parent_ids[] = (int) $row['post_parent'];
				}
			}
			if ( empty( $parent_ids ) ) {
				return array();
			}
			$ids   = array_values( array_unique( array_map( 'absint', $parent_ids ) ) );
			$posts = get_posts(
				array(
					'post__in'               => $ids,
					'post_type'              => 'product',
					'post_status'            => 'any',
					'posts_per_page'         => count( $ids ),
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$out   = array();
			foreach ( $posts as $post ) {
				$out[ (int) $post->ID ] = (string) $post->post_title;
			}
			return $out;
		}

		public static function update_stock( \WP_REST_Request $request ) {
			$pid  = (int) $request->get_param( 'product_id' );
			$mode = (string) $request->get_param( 'mode' );
			$qty  = (float) $request->get_param( 'qty' );
			$note = sanitize_text_field( (string) $request->get_param( 'note' ) );
			$bid  = sanitize_text_field( (string) $request->get_param( 'batch_id' ) );

			$result = Stock::apply( $pid, $mode, $qty, $note, $bid, 'manual' );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			/* Keep planner fresh for the edited row. */
			Forecast::compute_for_product( $pid );
			Forecast::refresh_packing_qty( $pid );

			return rest_ensure_response( $result );
		}

		/* ---------------------------------------------------------------
		 * Audit Ledger
		 * ------------------------------------------------------------- */

		public static function get_ledger( \WP_REST_Request $request ) {
			global $wpdb;

			$page   = max( 1, (int) $request->get_param( 'page' ) );
			$per    = 50;
			$search = trim( (string) $request->get_param( 'search' ) );
			$source = (string) $request->get_param( 'source' );
			$source = '' !== $source ? $source : 'all';
			$since  = (string) $request->get_param( 'since' );

			$table = $wpdb->prefix . 'tallyman_ledger';
			$posts = $wpdb->posts;
			$users = $wpdb->users;

			$since_ts  = '' !== $since ? strtotime( $since ) : false;
			$has_since = false !== $since_ts ? 1 : 0;
			$since_sql = false !== $since_ts ? gmdate( 'Y-m-d H:i:s', $since_ts ) : '1970-01-01 00:00:00';

			$numeric_int = ( '' !== $search && ctype_digit( $search ) ) ? 1 : 0;
			$like        = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

			$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT COUNT(l.id)
					 FROM %i l
					 LEFT JOIN %i p ON p.ID = IF( l.parent_id > 0, l.parent_id, l.product_id )
					 LEFT JOIN %i u ON u.ID = l.user_id
					 WHERE 1=1
					   AND ( %d = 0 OR l.created_at >= %s )
					   AND ( %s = 'all' OR l.source = %s )
					   AND ( %s = '' OR l.sku LIKE %s OR l.note LIKE %s OR l.batch_id LIKE %s
					          OR p.post_title LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s
					          OR ( %d = 1 AND ( l.ref_id = %d OR l.user_id = %d OR l.product_id = %d ) ) )",
					$table, $posts, $users,
					$has_since, $since_sql,
					$source, $source,
					$search, $like, $like, $like, $like, $like, $like,
					$numeric_int, (int) $search, (int) $search, (int) $search
				)
			);

			$offset = ( $page - 1 ) * $per;
			$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT l.*, p.post_title AS product_name, u.display_name AS user_name
					 FROM %i l
					 LEFT JOIN %i p ON p.ID = IF( l.parent_id > 0, l.parent_id, l.product_id )
					 LEFT JOIN %i u ON u.ID = l.user_id
					 WHERE 1=1
					   AND ( %d = 0 OR l.created_at >= %s )
					   AND ( %s = 'all' OR l.source = %s )
					   AND ( %s = '' OR l.sku LIKE %s OR l.note LIKE %s OR l.batch_id LIKE %s
					          OR p.post_title LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s
					          OR ( %d = 1 AND ( l.ref_id = %d OR l.user_id = %d OR l.product_id = %d ) ) )
					 ORDER BY l.created_at DESC, l.id DESC
					 LIMIT %d OFFSET %d",
					$table, $posts, $users,
					$has_since, $since_sql,
					$source, $source,
					$search, $like, $like, $like, $like, $like, $like,
					$numeric_int, (int) $search, (int) $search, (int) $search,
					$per, $offset
				),
				ARRAY_A
			);

			$use_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

			$out = array();
			foreach ( $rows as $row ) {
				$ref_id    = null === $row['ref_id'] ? null : (int) $row['ref_id'];
				$order_url = '';
				if ( 'order' === $row['source'] && $ref_id > 0 ) {
					$order_url = $use_hpos
						? admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $ref_id )
						: admin_url( 'post.php?post=' . $ref_id . '&action=edit' );
				}

				$out[] = array(
					'id'               => (int) $row['id'],
					'batch_id'         => (string) $row['batch_id'],
					'product_id'       => (int) $row['product_id'],
					'sku'              => (string) $row['sku'],
					'product_name'     => (string) ( $row['product_name'] ?? '' ),
					'old_qty'          => null === $row['old_qty'] ? null : (int) $row['old_qty'],
					'new_qty'          => null === $row['new_qty'] ? null : (int) $row['new_qty'],
					'delta'            => (int) $row['delta'],
					'source'           => (string) $row['source'],
					'ref_id'           => $ref_id,
					'order_url'        => $order_url,
					'user_id'          => (int) $row['user_id'],
					'user_name'        => (string) ( $row['user_name'] ?? '' ),
					'note'             => (string) $row['note'],
					'created_at'       => (string) $row['created_at'],
					'created_at_utc'   => gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $row['created_at'] . ' UTC' ) ),
					'created_at_local' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['created_at'] . ' UTC' ) ),
				);
			}

			return rest_ensure_response(
				array(
					'rows'  => $out,
					'total' => $total,
					'page'  => $page,
					'pages' => max( 1, (int) ceil( $total / $per ) ),
				)
			);
		}

		/* ---------------------------------------------------------------
		 * Packing popover
		 * ------------------------------------------------------------- */

		public static function get_packing( \WP_REST_Request $request ) {
			$pid = (int) $request->get_param( 'product_id' );
			$orders = Forecast::packing_orders( $pid );

			$out = array();
			foreach ( $orders as $order_id => $qty ) {
				$order = wc_get_order( $order_id );
				$out[] = array(
					'order_id'   => $order_id,
					'qty'        => $qty,
					'status'     => $order ? wc_get_order_status_name( $order->get_status() ) : '',
					'admin_url'  => $order ? $order->get_edit_order_url() : '',
				);
			}

			return rest_ensure_response(
				array(
					'product_id' => $pid,
					'total'      => array_sum( $orders ),
					'orders'     => $out,
				)
			);
		}

		/* ---------------------------------------------------------------
		 * Settings / planner control
		 * ------------------------------------------------------------- */

		public static function get_settings( \WP_REST_Request $request ) {
			return rest_ensure_response(
				array(
					'settings' => array_merge(
						Forecast::defaults(),
						array( 'delete_on_uninstall' => (bool) get_option( 'tallyman_delete_on_uninstall', false ) )
					),
					'version'  => TALLYMAN_VERSION,
				)
			);
		}

		public static function save_settings( \WP_REST_Request $request ) {
			$defaults = Forecast::defaults();

			$lead   = $request->get_param( 'lead_time' );
			$cover  = $request->get_param( 'target_cover' );
			$buffer = $request->get_param( 'safety_buffer' );
			$low    = $request->get_param( 'low_stock_threshold' );

			$new = array(
				'lead_time'           => max( 0, min( 365, null !== $lead && '' !== $lead ? (int) $lead : (int) $defaults['lead_time'] ) ),
				'target_cover'        => max( 0, min( 365, null !== $cover && '' !== $cover ? (int) $cover : (int) $defaults['target_cover'] ) ),
				'safety_buffer'       => max( 0, min( 365, null !== $buffer && '' !== $buffer ? (int) $buffer : (int) $defaults['safety_buffer'] ) ),
				'low_stock_threshold' => max( 0, min( 9999, null !== $low && '' !== $low ? (int) $low : (int) $defaults['low_stock_threshold'] ) ),
			);

			update_option( 'tallyman_settings', $new, false );

			$delete = $request->has_param( 'delete_on_uninstall' )
				? (bool) $request->get_param( 'delete_on_uninstall' )
				: (bool) get_option( 'tallyman_delete_on_uninstall', false );
			update_option( 'tallyman_delete_on_uninstall', $delete, false );

			return rest_ensure_response(
				array(
					'settings' => array_merge( $new, array( 'delete_on_uninstall' => $delete ) ),
				)
			);
		}


		/**
		 * Commit several staged stock edits as one ledger batch.
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response|\WP_Error
		 */
		public static function commit_batch( \WP_REST_Request $request ) {
			$rows   = $request->get_param( 'rows' );
			$reason = sanitize_text_field( (string) $request->get_param( 'reason' ) );

			if ( ! is_array( $rows ) || empty( $rows ) ) {
				return new \WP_Error( 'tallyman_empty_batch', __( 'No changes to commit.', 'tallyman' ), array( 'status' => 400 ) );
			}

			$batch      = Ledger::make_batch_id();
			$note       = '' !== $reason ? $reason : __( 'Batch update', 'tallyman' );
			$slice      = array_slice( $rows, 0, 200 );
			$results    = array();
			$ok_pids    = array();
			$inline_max = 25;

			foreach ( $slice as $row ) {
				$pid  = (int) ( $row['product_id'] ?? 0 );
				$mode = (string) ( $row['mode'] ?? '=' );
				$qty  = (float) ( $row['qty'] ?? 0 );

				$res = Stock::apply( $pid, $mode, $qty, $note, $batch, 'manual' );
				if ( is_wp_error( $res ) ) {
					$results[] = array( 'product_id' => $pid, 'ok' => false, 'error' => $res->get_error_message() );
					continue;
				}
				$ok_pids[] = $pid;
				$results[] = array( 'product_id' => $pid, 'ok' => true, 'old_qty' => $res['old_qty'], 'new_qty' => $res['new_qty'] );
			}

			/* Compute forecasts inline for small batches; offload large batches to avoid PHP timeouts. */
			if ( count( $ok_pids ) <= $inline_max ) {
				foreach ( $ok_pids as $pid ) {
					Forecast::compute_for_product( $pid );
				}
			} elseif ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + 1, Planner::HOOK_BATCH, array( $ok_pids ), 'tallyman' );
			} else {
				wp_schedule_single_event( time() + 2, Planner::HOOK_BATCH, array( $ok_pids ) );
			}

			return rest_ensure_response( array( 'batch_id' => $batch, 'results' => $results ) );
		}

		/**
		 * Toggle stock management for a product or variation.
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response|\WP_Error
		 */
		public static function set_manage_stock( \WP_REST_Request $request ) {
			$pid     = (int) $request->get_param( 'product_id' );
			$manage  = (bool) (int) $request->get_param( 'manage' );
			$product = wc_get_product( $pid );

			if ( ! $product ) {
				return new \WP_Error( 'tallyman_not_found', __( 'Product not found.', 'tallyman' ), array( 'status' => 404 ) );
			}

			$product->set_manage_stock( $manage );
			if ( $manage && null === $product->get_stock_quantity() ) {
				$product->set_stock_quantity( 0 );
			}
			$product->save();
			delete_transient( 'tallyman_summary_cache' );

			if ( $manage ) {
				Forecast::compute_for_product( $pid );
			}

			return rest_ensure_response(
				array(
					'product_id' => $pid,
					'managed'    => $manage,
					'stock'      => null === $product->get_stock_quantity() ? null : (int) $product->get_stock_quantity(),
				)
			);
		}

		/**
		 * Escape a CSV cell and neutralize spreadsheet formula prefixes.
		 *
		 * @param mixed $val
		 * @return string
		 */
		private static function csv_cell( $val ): string {
			$s = null === $val ? '' : (string) $val;
			if ( '' !== $s && in_array( $s[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$s = "'" . $s;
			}
			return '"' . str_replace( '"', '""', $s ) . '"';
		}

		/**
		 * Basic current-stock CSV export (free).
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response
		 */
		public static function export_stock( \WP_REST_Request $request ) {
			global $wpdb;

			$posts  = $wpdb->posts;
			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, l.sku, l.stock_quantity, l.stock_status
					 FROM %i p
					 LEFT JOIN %i l ON l.product_id = p.ID
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
					 ORDER BY p.post_title ASC
					 LIMIT 50000",
					$posts,
					$lookup
				),
				ARRAY_A
			);

			$lines = array( 'product_id,product_name,sku,stock_quantity,stock_status' );
			foreach ( $rows as $row ) {
				$lines[] = implode(
					',',
					array(
						self::csv_cell( $row['ID'] ),
						self::csv_cell( $row['post_title'] ),
						self::csv_cell( $row['sku'] ),
						self::csv_cell( $row['stock_quantity'] ),
						self::csv_cell( $row['stock_status'] ),
					)
				);
			}

			return rest_ensure_response(
				array(
					'filename' => 'tallyman-stock-' . gmdate( 'Ymd-His' ) . '.csv',
					'content'  => "\xEF\xBB\xBF" . implode( "\n", $lines ),
				)
			);
		}

		/**
		 * Smart Planner reorder list CSV export.
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response
		 */
		public static function export_planner( \WP_REST_Request $request ) {
			global $wpdb;

			$mult     = max( 0.01, min( 5.0, (float) $request->get_param( 'mult' ) ) );
			$risk_raw = (string) $request->get_param( 'risk' );
			$risk_val = in_array( $risk_raw, array( 'critical', 'low', 'dead', 'safe', 'unknown' ), true ) ? $risk_raw : '';

			$defaults = Forecast::defaults();
			$lead     = (int) $defaults['lead_time'];
			$cover    = (int) $defaults['target_cover'];
			$buffer   = (int) $defaults['safety_buffer'];

			$posts  = $wpdb->posts;
			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
			$pm     = $wpdb->postmeta;
			$fc     = $wpdb->prefix . 'tallyman_forecasts';

			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, l.sku, l.stock_quantity,
						COALESCE( f.blended_vel, 0 ) AS blended_vel,
						COALESCE( f.risk_level, 'unknown' ) AS risk_level
					 FROM %i p
					 INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock' AND pm.meta_value = 'yes'
					 LEFT JOIN %i l ON l.product_id = p.ID
					 LEFT JOIN %i f ON f.product_id = p.ID
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
					   AND ( %s = '' OR COALESCE( f.risk_level, 'unknown' ) = %s )
					 ORDER BY COALESCE( f.revenue_at_risk, 0 ) DESC, COALESCE( f.days_left, 9999 ) ASC
					 LIMIT 50000",
					$posts, $pm, $lookup, $fc,
					$risk_val, $risk_val
				),
				ARRAY_A
			);

			$lines = array( 'product_id,product_name,sku,stock,selling_per_day,days_left,reorder_qty,order_by,risk_level' );
			foreach ( $rows as $r ) {
				$vel       = (float) $r['blended_vel'] * $mult;
				$stock     = null === $r['stock_quantity'] ? 0 : max( 0, (int) $r['stock_quantity'] );
				$days_left = $vel > 0 ? (int) floor( $stock / $vel ) : '';
				$reorder   = $vel > 0 ? max( 0, (int) ceil( $vel * ( $lead + $cover + $buffer ) - $stock ) ) : 0;
				$order_by  = '' !== $days_left
					? gmdate( 'Y-m-d', time() + max( 0, (int) $days_left - $lead - $buffer ) * DAY_IN_SECONDS )
					: '';

				$lines[] = implode(
					',',
					array(
						self::csv_cell( $r['ID'] ),
						self::csv_cell( $r['post_title'] ),
						self::csv_cell( $r['sku'] ),
						self::csv_cell( null === $r['stock_quantity'] ? '' : (int) $r['stock_quantity'] ),
						self::csv_cell( number_format( $vel, 2, '.', '' ) ),
						self::csv_cell( $days_left ),
						self::csv_cell( $reorder ),
						self::csv_cell( $order_by ),
						self::csv_cell( $r['risk_level'] ),
					)
				);
			}

			return rest_ensure_response(
				array(
					'filename' => 'tallyman-reorder-' . gmdate( 'Ymd-His' ) . '.csv',
					'content'  => "\xEF\xBB\xBF" . implode( "\n", $lines ),
				)
			);
		}

		/**
		 * Compute and cache valuation summary: units, retail value, stock cost value.
		 *
		 * @return array<string,mixed>
		 */
		public static function compute_summary(): array {
			$cached = get_transient( 'tallyman_summary_cache' );
			if ( is_array( $cached ) ) {
				/** Extend the valuation header (Pro adds dead-stock COGS). */
				return apply_filters( 'tallyman_summary', $cached );
			}

			global $wpdb;

			$posts  = $wpdb->posts;
			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
			$pm     = $wpdb->postmeta;

			$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT COUNT(p.ID) AS products,
						SUM( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) ) AS units,
						SUM( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) * COALESCE( l.max_price, 0 ) ) AS retail_value,
						SUM( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) * COALESCE( NULLIF( CAST( NULLIF( c.meta_value, '' ) AS DECIMAL(12,4) ), 0 ), CAST( NULLIF( cp.meta_value, '' ) AS DECIMAL(12,4) ), 0 ) ) AS cost_value
					 FROM %i p
					 INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock' AND pm.meta_value = 'yes'
					 LEFT JOIN %i l ON l.product_id = p.ID
					 LEFT JOIN %i c ON c.post_id = p.ID AND c.meta_key = '_cogs_total_value'
					 LEFT JOIN %i cp ON cp.post_id = p.post_parent AND p.post_parent > 0 AND cp.meta_key = '_cogs_total_value'
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'",
					$posts,
					$pm,
					$lookup,
					$pm,
					$pm
				),
				ARRAY_A
			);

			$sum = array(
				'products'     => (int) ( $row['products'] ?? 0 ),
				'units'        => (int) ( $row['units'] ?? 0 ),
				'retail_value' => (float) ( $row['retail_value'] ?? 0 ),
				'cost_value'   => (float) ( $row['cost_value'] ?? 0 ),
			);

			set_transient( 'tallyman_summary_cache', $sum, 5 * MINUTE_IN_SECONDS );

			/** Extend the valuation header (Pro adds dead-stock COGS). */
			return apply_filters( 'tallyman_summary', $sum );
		}

		/**
		 * Valuation header REST endpoint.
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response
		 */
		public static function get_summary( \WP_REST_Request $request ) {
			return rest_ensure_response( self::compute_summary() );
		}

		/**
		 * Full-catalog Smart Planner summary, dynamically adjusted for What-If multiplier.
		 *
		 * @param \WP_REST_Request $request
		 * @return \WP_REST_Response
		 */
		public static function get_planner_summary( \WP_REST_Request $request ) {
			global $wpdb;

			$mult      = max( 0.01, min( 5.0, (float) $request->get_param( 'mult' ) ) );
			$defaults  = Forecast::defaults();
			$lead      = (int) $defaults['lead_time'];
			$cover     = (int) $defaults['target_cover'];
			$buffer    = (int) $defaults['safety_buffer'];
			$crit_days = $lead + $buffer;
			$low_days  = $lead + $cover + $buffer;

			$posts  = $wpdb->posts;
			$pm     = $wpdb->postmeta;
			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
			$fc     = $wpdb->prefix . 'tallyman_forecasts';

			$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT
						SUM( CASE
							WHEN COALESCE( l.stock_quantity, 0 ) <= 0
								OR ( COALESCE( f.blended_vel, 0 ) * %f > 0 AND FLOOR( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) / ( f.blended_vel * %f ) ) <= %d )
							THEN 1 ELSE 0
						END ) AS critical_count,
						SUM( CASE
							WHEN COALESCE( l.stock_quantity, 0 ) > 0
								AND COALESCE( f.blended_vel, 0 ) * %f > 0
								AND FLOOR( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) / ( f.blended_vel * %f ) ) > %d
								AND FLOOR( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) / ( f.blended_vel * %f ) ) <= %d
							THEN 1 ELSE 0
						END ) AS low_count,
						SUM( CASE WHEN f.risk_level = 'dead' THEN 1 ELSE 0 END ) AS dead_count,
						SUM( CASE
							WHEN ( COALESCE( l.stock_quantity, 0 ) <= 0
								OR ( COALESCE( f.blended_vel, 0 ) * %f > 0 AND FLOOR( GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) / ( f.blended_vel * %f ) ) <= %d ) )
								AND COALESCE( f.blended_vel, 0 ) * %f > 0
							THEN GREATEST( 0, ( f.blended_vel * %f * 30 ) - GREATEST( 0, COALESCE( l.stock_quantity, 0 ) ) ) * COALESCE( l.max_price, 0 )
							ELSE 0
						END ) AS revenue_at_risk
					 FROM %i p
					 INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock' AND pm.meta_value = 'yes'
					 LEFT JOIN %i l ON l.product_id = p.ID
					 LEFT JOIN %i f ON f.product_id = p.ID
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'",
					$mult, $mult, $crit_days,
					$mult, $mult, $crit_days, $mult, $low_days,
					$mult, $mult, $crit_days, $mult, $mult,
					$posts, $pm, $lookup, $fc
				),
				ARRAY_A
			);

			return rest_ensure_response(
				array(
					'critical'        => (int) ( $row['critical_count'] ?? 0 ),
					'low'             => (int) ( $row['low_count'] ?? 0 ),
					'dead'            => (int) ( $row['dead_count'] ?? 0 ),
					'revenue_at_risk' => round( (float) ( $row['revenue_at_risk'] ?? 0 ), 2 ),
					'critical_days'   => $crit_days,
				)
			);
		}

		/** Product details, shelf/bin location, and private note. */
		public static function get_note( \WP_REST_Request $request ) {
			$pid     = (int) $request->get_param( 'product_id' );
			$product = $pid ? wc_get_product( $pid ) : null;
			if ( ! $product instanceof \WC_Product ) {
				return new \WP_Error( 'tallyman_not_found', __( 'Product not found.', 'tallyman' ), array( 'status' => 404 ) );
			}
			$low_amt = $product->get_low_stock_amount();
			return rest_ensure_response(
				array(
					'note'          => (string) get_post_meta( $pid, '_tallyman_product_note', true ),
					'bin'           => (string) get_post_meta( $pid, '_tallyman_bin', true ),
					'managed'       => (bool) $product->get_manage_stock(),
					'low_threshold' => '' === (string) $low_amt ? '' : (string) (int) $low_amt,
					'backorders'    => (string) $product->get_backorders(),
					'stock_status'  => (string) $product->get_stock_status(),
				)
			);
		}

		/** Save or clear product details, shelf/bin location, and private note. */
		public static function save_note( \WP_REST_Request $request ) {
			$pid     = (int) $request->get_param( 'product_id' );
			$product = $pid ? wc_get_product( $pid ) : null;
			if ( ! $product instanceof \WC_Product ) {
				return new \WP_Error( 'tallyman_not_found', __( 'Product not found.', 'tallyman' ), array( 'status' => 404 ) );
			}
			$note = sanitize_textarea_field( (string) $request->get_param( 'note' ) );
			if ( '' === trim( $note ) ) {
				delete_post_meta( $pid, '_tallyman_product_note' );
				$note = '';
			} else {
				update_post_meta( $pid, '_tallyman_product_note', $note );
			}

			$bin = (string) get_post_meta( $pid, '_tallyman_bin', true );
			if ( $request->has_param( 'bin' ) ) {
				$bin = substr( sanitize_text_field( (string) $request->get_param( 'bin' ) ), 0, 64 );
				if ( '' === trim( $bin ) ) {
					delete_post_meta( $pid, '_tallyman_bin' );
					$bin = '';
				} else {
					update_post_meta( $pid, '_tallyman_bin', $bin );
				}
			}

			$dirty = false;
			if ( $request->has_param( 'low_threshold' ) ) {
				$raw_low = trim( (string) $request->get_param( 'low_threshold' ) );
				$product->set_low_stock_amount( '' === $raw_low ? '' : max( 0, (int) $raw_low ) );
				$dirty = true;
			}
			if ( $request->has_param( 'backorders' ) ) {
				$bo = (string) $request->get_param( 'backorders' );
				if ( in_array( $bo, array( 'no', 'notify', 'yes' ), true ) ) {
					$product->set_backorders( $bo );
					$dirty = true;
				}
			}
			if ( $request->has_param( 'stock_status' ) && ! $product->get_manage_stock() ) {
				$st = (string) $request->get_param( 'stock_status' );
				if ( in_array( $st, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					$product->set_stock_status( $st );
					$dirty = true;
				}
			}
			if ( $dirty ) {
				$product->save();
				delete_transient( 'tallyman_summary_cache' );
			}

			return rest_ensure_response(
				array(
					'ok'   => true,
					'note' => $note,
					'bin'  => $bin,
				)
			);
		}

		public static function run_forecast( \WP_REST_Request $request ) {
			Planner::run_full( true );
			return rest_ensure_response( array( 'started' => true ) );
		}
	}
}
