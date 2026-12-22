<?php
/**
 * Velocity math and forecast row computation. 100% local: reads the native
 * WooCommerce order product lookup table, never heavy wc_get_orders loops.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Forecast' ) ) {
	final class Forecast {

		public static function init(): void {
			/* Recalculate the row incrementally as orders complete. */
			add_action( 'woocommerce_order_status_processing', array( self::class, 'recalc_from_order' ), 20 );
			add_action( 'woocommerce_order_status_completed', array( self::class, 'recalc_from_order' ), 20 );
		}

		/**
		 * Settings with clean defaults, overridable per product (Pro).
		 *
		 * @return array<string,mixed>
		 */
		public static function defaults(): array {
			$stored = get_option( 'tallyman_settings', array() );
			$stored = is_array( $stored ) ? $stored : array();

			return wp_parse_args(
				$stored,
				array(
					'lead_time'    => 14,
					'target_cover' => 30,
					'safety_buffer' => 5,
					'low_stock_threshold' => 5,
				)
			);
		}

		/**
		 * Units sold in a single window from the order lookup table,
		 * properly matching variations and excluding cancelled/failed orders.
		 *
		 * @param int  $product_id
		 * @param int  $days        Window length.
		 * @param bool $is_variable True when aggregating a variable parent.
		 * @return int Units sold in the window.
		 */
		public static function sales_in_window( int $product_id, int $days, bool $is_variable = false ): int {
			global $wpdb;

			$table = $wpdb->prefix . 'wc_order_product_lookup';
			$stats = $wpdb->prefix . 'wc_order_stats';
			$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

			if ( $is_variable ) {
				$sum = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare(
						"SELECT COALESCE(SUM(l.product_qty),0)
						 FROM %i l
						 INNER JOIN %i os ON os.order_id = l.order_id
						 WHERE l.product_id = %d
						   AND os.status IN ('wc-processing','wc-completed','wc-on-hold')
						   AND l.date_created >= %s",
						$table,
						$stats,
						$product_id,
						$since
					)
				);
			} else {
				$sum = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare(
						"SELECT COALESCE(SUM(l.product_qty),0)
						 FROM %i l
						 INNER JOIN %i os ON os.order_id = l.order_id
						 WHERE ( l.variation_id = %d OR ( l.variation_id = 0 AND l.product_id = %d ) )
						   AND os.status IN ('wc-processing','wc-completed','wc-on-hold')
						   AND l.date_created >= %s",
						$table,
						$stats,
						$product_id,
						$product_id,
						$since
					)
				);
			}

			return $sum ? (int) $sum : 0;
		}

		/**
		 * Fetch 7 / 30 / 60 / 90 day sales totals in one query.
		 *
		 * @param int  $product_id
		 * @param bool $is_variable True when aggregating a variable parent.
		 * @return array{s7:int,s30:int,s60:int,s90:int}
		 */
		public static function sales_windows( int $product_id, bool $is_variable = false ): array {
			global $wpdb;

			$table = $wpdb->prefix . 'wc_order_product_lookup';
			$stats = $wpdb->prefix . 'wc_order_stats';
			$now   = time();
			$d7    = gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS );
			$d30   = gmdate( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS );
			$d60   = gmdate( 'Y-m-d H:i:s', $now - 60 * DAY_IN_SECONDS );
			$d90   = gmdate( 'Y-m-d H:i:s', $now - 90 * DAY_IN_SECONDS );

			if ( $is_variable ) {
				$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare(
						"SELECT
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s7,
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s30,
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s60,
							COALESCE( SUM( l.product_qty ), 0 ) AS s90
						 FROM %i l
						 INNER JOIN %i os ON os.order_id = l.order_id
						 WHERE l.product_id = %d
						   AND os.status IN ('wc-processing','wc-completed','wc-on-hold')
						   AND l.date_created >= %s",
						$d7,
						$d30,
						$d60,
						$table,
						$stats,
						$product_id,
						$d90
					),
					ARRAY_A
				);
			} else {
				$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare(
						"SELECT
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s7,
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s30,
							COALESCE( SUM( CASE WHEN l.date_created >= %s THEN l.product_qty ELSE 0 END ), 0 ) AS s60,
							COALESCE( SUM( l.product_qty ), 0 ) AS s90
						 FROM %i l
						 INNER JOIN %i os ON os.order_id = l.order_id
						 WHERE ( l.variation_id = %d OR ( l.variation_id = 0 AND l.product_id = %d ) )
						   AND os.status IN ('wc-processing','wc-completed','wc-on-hold')
						   AND l.date_created >= %s",
						$d7,
						$d30,
						$d60,
						$table,
						$stats,
						$product_id,
						$product_id,
						$d90
					),
					ARRAY_A
				);
			}

			return array(
				's7'  => (int) ( $row['s7'] ?? 0 ),
				's30' => (int) ( $row['s30'] ?? 0 ),
				's60' => (int) ( $row['s60'] ?? 0 ),
				's90' => (int) ( $row['s90'] ?? 0 ),
			);
		}

		/**
		 * Units currently inside processing/on-hold orders (packing).
		 *
		 * @param int       $product_id
		 * @param bool|null $is_variable Optional override when product type is known.
		 * @return array<int,int> order_id => units
		 */
		public static function packing_orders( int $product_id, ?bool $is_variable = null ): array {
			global $wpdb;

			if ( null === $is_variable ) {
				$product     = wc_get_product( $product_id );
				$is_variable = $product instanceof \WC_Product && $product->is_type( 'variable' );
			}

			$lookup   = $wpdb->prefix . 'wc_order_product_lookup';
			$use_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

			if ( $use_hpos ) {
				$orders_table = $wpdb->prefix . 'wc_orders';
				if ( $is_variable ) {
					$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT o.id AS order_id, l.product_qty
							 FROM %i l
							 INNER JOIN %i o ON o.id = l.order_id
							 WHERE l.product_id = %d
							   AND o.status IN ('wc-processing','wc-on-hold')
							   AND o.type = 'shop_order'
							 ORDER BY o.id ASC",
							$lookup,
							$orders_table,
							$product_id
						),
						ARRAY_A
					);
				} else {
					$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT o.id AS order_id, l.product_qty
							 FROM %i l
							 INNER JOIN %i o ON o.id = l.order_id
							 WHERE ( l.variation_id = %d OR ( l.variation_id = 0 AND l.product_id = %d ) )
							   AND o.status IN ('wc-processing','wc-on-hold')
							   AND o.type = 'shop_order'
							 ORDER BY o.id ASC",
							$lookup,
							$orders_table,
							$product_id,
							$product_id
						),
						ARRAY_A
					);
				}
			} else {
				if ( $is_variable ) {
					$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT o.ID AS order_id, l.product_qty
							 FROM %i l
							 INNER JOIN %i o ON o.ID = l.order_id
							 WHERE l.product_id = %d
							   AND o.post_status IN ('wc-processing','wc-on-hold')
							   AND o.post_type = 'shop_order'
							 ORDER BY o.ID ASC",
							$lookup,
							$wpdb->posts,
							$product_id
						),
						ARRAY_A
					);
				} else {
					$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT o.ID AS order_id, l.product_qty
							 FROM %i l
							 INNER JOIN %i o ON o.ID = l.order_id
							 WHERE ( l.variation_id = %d OR ( l.variation_id = 0 AND l.product_id = %d ) )
							   AND o.post_status IN ('wc-processing','wc-on-hold')
							   AND o.post_type = 'shop_order'
							 ORDER BY o.ID ASC",
							$lookup,
							$wpdb->posts,
							$product_id,
							$product_id
						),
						ARRAY_A
					);
				}
			}

			$out = array();
			foreach ( $rows as $row ) {
				$oid         = (int) $row['order_id'];
				$out[ $oid ] = ( $out[ $oid ] ?? 0 ) + (int) $row['product_qty'];
			}

			return $out;
		}

		/**
		 * Compute and persist the forecast row for a single product.
		 *
		 * @param int $product_id
		 * @return array<string,mixed>|null
		 */
		public static function compute_for_product( int $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof \WC_Product ) {
				return null;
			}

			$stock = $product->get_stock_quantity();
			if ( null === $stock ) {
				return null;
			}
			$stock       = (int) $stock;
			$avail_stock = max( 0, $stock );
			$is_variable = $product->is_type( 'variable' );

			$sales = self::sales_windows( $product_id, $is_variable );
			$s7    = $sales['s7'];
			$s30   = $sales['s30'];
			$s60   = $sales['s60'];
			$s90   = $sales['s90'];

			$v7  = $s7 / 7;
			$v30 = $s30 / 30;
			$v90 = $s90 / 90;

			/* Once the ledger knows about stockouts, correct each window by
			   the days the product was actually purchasable. Day 1 fallback
			   is the plain average above. */
			if ( Ledger::has_any_history() ) {
				$out   = Ledger::stockout_days_windows( $product_id, array( 7, 30, 90 ) );
				$out7  = min( 6, $out[7] );
				$out30 = min( 29, $out[30] );
				$out90 = min( 89, $out[90] );
				$v7    = $s7 / max( 1, 7 - $out7 );
				$v30   = $s30 / max( 1, 30 - $out30 );
				$v90   = $s90 / max( 1, 90 - $out90 );
			}

			$blended = 0.50 * $v7 + 0.30 * $v30 + 0.20 * $v90;
			$trend   = $v30 > 0 ? ( ( $v7 - $v30 ) / $v30 ) * 100 : 0.0;

			$defaults = self::defaults();
			$lead     = (int) $defaults['lead_time'];
			$cover    = (int) $defaults['target_cover'];
			$buffer   = (int) $defaults['safety_buffer'];

			$days_left = $blended > 0 ? (int) floor( $avail_stock / $blended ) : null;

			$reorder = 0;
			if ( $blended > 0 ) {
				$need    = $blended * ( $lead + $cover + $buffer );
				$reorder = (int) ceil( $need - $avail_stock );
				$reorder = max( 0, $reorder );
			}

			$raw_price = $product->get_price();
			$price     = is_numeric( $raw_price ) ? (float) $raw_price : 0.0;
			$risk_rev  = $blended > 0 ? max( 0, ( $blended * 30 ) - $avail_stock ) * $price : 0.0;

			$packing_rows = self::packing_orders( $product_id, $is_variable );
			$packing      = array_sum( $packing_rows );

			$created     = $product->get_date_created();
			$created_ts  = $created ? $created->getTimestamp() : 0;
			$is_old_60d  = $created_ts > 0 && $created_ts <= ( time() - 60 * DAY_IN_SECONDS );

			if ( $stock <= 0 || ( null !== $days_left && $days_left <= $lead + $buffer ) ) {
				$risk = 'critical';
			} elseif ( $stock > 0 && 0 === $s60 && $is_old_60d ) {
				$risk = 'dead';
			} elseif ( null !== $days_left && $days_left <= $lead + $cover + $buffer ) {
				$risk = 'low';
			} elseif ( $s60 > 0 ) {
				$risk = 'safe';
			} else {
				$risk = 'unknown';
			}

			global $wpdb;
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'tallyman_forecasts',
				array(
					'product_id'      => $product_id,
					'vel_7'           => round( $v7, 4 ),
					'vel_30'          => round( $v30, 4 ),
					'vel_90'          => round( $v90, 4 ),
					'blended_vel'     => round( $blended, 4 ),
					'trend_pct'       => round( $trend, 2 ),
					'days_left'       => $days_left,
					'reorder_qty'     => $reorder,
					'revenue_at_risk' => round( $risk_rev, 2 ),
					'packing_qty'     => $packing,
					'risk_level'      => $risk,
					'updated_at'      => current_time( 'mysql', true ),
				),
				array( '%d', '%f', '%f', '%f', '%f', '%f', '%d', '%d', '%f', '%d', '%s', '%s' )
			);

			return array(
				'product_id'      => $product_id,
				'blended_vel'     => round( $blended, 4 ),
				'trend_pct'       => round( $trend, 2 ),
				'days_left'       => $days_left,
				'reorder_qty'     => $reorder,
				'revenue_at_risk' => round( $risk_rev, 2 ),
				'packing_qty'     => $packing,
				'risk_level'      => $risk,
				'order_by_date'   => null !== $days_left
					? gmdate( 'M j', time() + max( 0, $days_left - $lead - $buffer ) * DAY_IN_SECONDS )
					: null,
			);
		}

		/**
		 * Recompute forecasts for the products inside one order.
		 */
		public static function recalc_from_order( $order_id ): void {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}
			$ids = array();
			foreach ( $order->get_items() as $item ) {
				$pid = (int) $item->get_variation_id();
				if ( ! $pid ) {
					$pid = (int) $item->get_product_id();
				}
				if ( $pid ) {
					$ids[ $pid ] = true;
				}
			}
			foreach ( array_keys( $ids ) as $pid ) {
				if ( null === self::compute_for_product( $pid ) ) {
					self::refresh_packing_qty( $pid );
				}
			}
		}

		/**
		 * Cache the packing pill count into tallyman_forecasts.packing_qty.
		 */
		public static function refresh_packing_qty( int $product_id ): void {
			global $wpdb;

			$qty = array_sum( self::packing_orders( $product_id ) );

			$exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( 'SELECT product_id FROM %i WHERE product_id = %d', $wpdb->prefix . 'tallyman_forecasts', $product_id )
			);

			if ( $exists ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'tallyman_forecasts',
					array( 'packing_qty' => $qty ),
					array( 'product_id' => $product_id ),
					array( '%d' ),
					array( '%d' )
				);
			} else {
				$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'tallyman_forecasts',
					array(
						'product_id'  => $product_id,
						'packing_qty' => $qty,
						'updated_at'  => current_time( 'mysql', true ),
					),
					array( '%d', '%d', '%s' )
				);
			}
		}
	}
}
