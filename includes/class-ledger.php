<?php
/**
 * Audit Ledger capture and writes.
 *
 * Attribution strategy: capture the pre-save stock quantity on
 * woocommerce_before_product_object_save, then on the two set_stock hooks
 * compare and resolve the most specific context currently active
 * (order > csv > undo > rest > manual > admin > other).
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Ledger' ) ) {
	final class Ledger {

		/** @var array<int,int|null> product_id => old qty */
		private static $before_save = array();

		/** @var array<string,mixed>|null explicit context pushed by callers */
		private static $context = null;

		/** @var string Last insert error, exposed to the REST response. */
		private static $last_error = '';

		/** @var int Last inserted ledger row ID. */
		private static $last_write_id = 0;

		/** @var bool|null Per-request cache for has_any_history(). */
		private static $has_history = null;

		public static function init(): void {
			/*
			 * Capture pre-change stock for both wc_update_product_stock() and
			 * admin $product->save() flows before the DB value is mutated.
			 */
			add_action( 'woocommerce_product_before_set_stock', array( self::class, 'capture_before_stock_change' ), 5, 1 );
			add_action( 'woocommerce_variation_before_set_stock', array( self::class, 'capture_before_stock_change' ), 5, 1 );
			add_action( 'woocommerce_before_product_object_save', array( self::class, 'capture_before_save' ), 5, 1 );
			add_action( 'woocommerce_product_set_stock', array( self::class, 'on_product_set_stock' ), 10, 1 );
			add_action( 'woocommerce_variation_set_stock', array( self::class, 'on_product_set_stock' ), 10, 1 );

			/* Push order context BEFORE wc_update_product_stock() runs, pop right after. */
			add_filter( 'woocommerce_can_reduce_order_stock', array( self::class, 'before_order_stock_change' ), 99, 2 );
			add_filter( 'woocommerce_can_restore_order_stock', array( self::class, 'before_order_stock_change' ), 99, 2 );
			add_action( 'woocommerce_reduce_order_stock', array( self::class, 'clear_order_context' ), 99, 1 );
			add_action( 'woocommerce_restore_order_stock', array( self::class, 'clear_order_context' ), 99, 1 );
			add_action( 'shutdown', array( self::class, 'clear_order_context' ) );
		}

		/**
		 * Explicitly set context for programmatic writes (REST, CSV, undo).
		 * Accepts: source, ref_id, user_id, note, batch_id.
		 *
		 * @param array<string,mixed> $context
		 */
		public static function push_context( array $context ): void {
			self::$context = $context;
		}

		public static function pop_context(): void {
			self::$context = null;
		}

		public static function reset_write_status(): void {
			self::$last_error   = '';
			self::$last_write_id = 0;
		}

		public static function last_error(): string {
			return self::$last_error;
		}

		public static function last_write_id(): int {
			return self::$last_write_id;
		}

		/**
		 * Capture stock before WooCommerce's direct stock update. Never
		 * overwrite a pre-save value already captured before DB mutation.
		 */
		public static function capture_before_stock_change( $product ): void {
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
			$pid = (int) $product->get_id();
			if ( array_key_exists( $pid, self::$before_save ) ) {
				return;
			}
			$raw = get_post_meta( $pid, '_stock', true );
			if ( '' !== $raw && null !== $raw ) {
				self::$before_save[ $pid ] = (int) $raw;
				return;
			}
			$qty = $product->get_stock_quantity();
			self::$before_save[ $pid ] = null === $qty ? null : (int) $qty;
		}

		/**
		 * Filter hook fired immediately before WooCommerce reduces or restores
		 * order stock levels. Pushes order attribution when allowed.
		 *
		 * @param bool      $allowed Whether stock adjustment is permitted.
		 * @param \WC_Order $order   Order instance.
		 * @return bool
		 */
		public static function before_order_stock_change( $allowed, $order ) {
			if ( $allowed && $order instanceof \WC_Order ) {
				self::push_order_context( $order );
			}
			return $allowed;
		}

		public static function push_order_context( $order ): void {
			if ( $order instanceof \WC_Order ) {
				self::$context = array(
					'source'  => 'order',
					'ref_id'  => $order->get_id(),
					'user_id' => 0,
					'note'    => '',
				);
			}
		}

		public static function clear_order_context( $order = null ): void {
			if ( is_array( self::$context ) && ( self::$context['source'] ?? '' ) === 'order' ) {
				self::$context = null;
			}
		}

		public static function capture_before_save( $product ): void {
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
			$pid = (int) $product->get_id();
			if ( ! $pid || array_key_exists( $pid, self::$before_save ) ) {
				return;
			}
			/* Read pre-save DB meta: $product->get_data() already merges $changes. */
			$raw = get_post_meta( $pid, '_stock', true );
			if ( '' !== $raw && null !== $raw ) {
				self::$before_save[ $pid ] = (int) $raw;
			} else {
				self::$before_save[ $pid ] = null;
			}
		}

		/**
		 * Log a stock change originating from WooCommerce.
		 *
		 * @param \WC_Product $product Product (or variation) after the save.
		 */
		public static function on_product_set_stock( $product ): void {
			if ( ! $product instanceof \WC_Product ) {
				return;
			}

			$pid = (int) $product->get_id();
			$new = $product->get_stock_quantity();
			$new = ( null === $new ) ? null : (int) $new;
			$ctx = is_array( self::$context ) ? self::$context : array();
			$old = self::$before_save[ $pid ] ?? ( $ctx['old_qty'] ?? null );
			unset( self::$before_save[ $pid ] );

			if ( ( null === $old && null === $new ) || $old === $new ) {
				return;
			}

			if ( empty( $ctx['source'] ) ) {
				$ctx['source'] = self::detect_source();
			}

			self::write(
				$pid,
				$old,
				$new,
				array(
					'source'   => $ctx['source'],
					'ref_id'   => $ctx['ref_id'] ?? null,
					'user_id'  => (int) ( $ctx['user_id'] ?? get_current_user_id() ),
					'note'     => (string) ( $ctx['note'] ?? '' ),
					'batch_id' => $ctx['batch_id'] ?? null,
				)
			);
		}

		/**
		 * Record a ledger row. All writes funnel through here.
		 *
		 * @param int      $product_id Product or variation ID.
		 * @param int|null $old        Previous quantity (null = unknown).
		 * @param int|null $new        New quantity (null = unknown).
		 * @param array<string,mixed> $args source, ref_id, user_id, note, batch_id, parent_id.
		 * @return int Inserted row ID or 0.
		 */
		public static function write( int $product_id, $old, $new, array $args = array() ): int {
			global $wpdb;

			/*
			 * Attribution resolution order: explicit args wins, then the
			 * pushed context (populated before wc_update_product_stock()
			 * fires its set_stock hook), then detection, else 'other'.
			 */
			$ctx = is_array( self::$context ) ? self::$context : array();

			$source = (string) ( $args['source'] ?? ( $ctx['source'] ?? '' ) );
			if ( '' === $source ) {
				$source = self::detect_source();
			}
			if ( ! in_array( $source, array( 'order', 'admin', 'manual', 'csv', 'bulk', 'rest_api', 'undo', 'other' ), true ) ) {
				$source = 'other';
			}

			$product = wc_get_product( $product_id );
			$sku     = $product ? (string) $product->get_sku() : '';
			$parent  = $product ? (int) ( $product->get_parent_id() ?? 0 ) : 0;
			$delta   = ( ( null === $new ? 0 : (int) $new ) ) - ( ( null === $old ? 0 : (int) $old ) );

			if ( 0 === $delta && null !== $old && null !== $new ) {
				return 0;
			}

			/* The table must exist even if the plugin was overwritten without
			   a deactivate/reactivate cycle. */
			Install::ensure_tables();

			$batch = (string) ( $args['batch_id'] ?? '' );
			$batch = '' === $batch ? self::make_batch_id() : $batch;

			self::$last_error   = '';
			self::$last_write_id = 0;

			$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'tallyman_ledger',
				array(
					'batch_id'   => $batch,
					'product_id' => $product_id,
					'parent_id'  => $parent,
					'sku'        => substr( $sku, 0, 100 ),
					'old_qty'    => $old,
					'new_qty'    => $new,
					'delta'      => $delta,
					'source'     => $source,
					'ref_id'     => isset( $args['ref_id'] ) && $args['ref_id'] ? (int) $args['ref_id'] : null,
					'user_id'    => (int) ( $args['user_id'] ?? get_current_user_id() ),
					'note'       => substr( (string) ( $args['note'] ?? ( $ctx['note'] ?? '' ) ), 0, 255 ),
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s' )
			);

			if ( false === $inserted ) {
				self::$last_error = (string) $wpdb->last_error;
				return 0;
			}

			self::$last_write_id = (int) $wpdb->insert_id;
			self::$has_history   = true;
			delete_transient( 'tallyman_summary_cache' );
			return self::$last_write_id;
		}

		/**
		 * Ordered list of ledger rows for one product (or its variations).
		 *
		 * @param int $product_id
		 * @return array<int,array<string,mixed>>
		 */
		public static function history_for_product( int $product_id ): array {
			global $wpdb;

			$table = $wpdb->prefix . 'tallyman_ledger';
			return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT old_qty, new_qty, source, created_at FROM %i
					 WHERE product_id = %d OR parent_id = %d
					 ORDER BY created_at DESC, id DESC LIMIT 500",
					$table,
					$product_id,
					$product_id
				),
				ARRAY_A
			);
		}

		/**
		 * Count days in the last N days where stock was at or below zero,
		 * derived from ledger rows (stockout approximation).
		 *
		 * @param int $product_id
		 * @param int $window
		 * @return int
		 */
		public static function stockout_days( int $product_id, int $window = 90 ): int {
			$res = self::stockout_days_windows( $product_id, array( max( 1, $window ) ) );
			return (int) ( $res[ max( 1, $window ) ] ?? 0 );
		}

		/**
		 * Compute stockout days across multiple trailing windows in a single
		 * ledger pass, accounting for products that entered the window at 0.
		 *
		 * @param int        $product_id
		 * @param array<int> $windows Window lengths in days.
		 * @return array<int,int> window => stockout days
		 */
		public static function stockout_days_windows( int $product_id, array $windows = array( 7, 30, 90 ) ): array {
			global $wpdb;

			$windows = array_values( array_unique( array_map( static function ( $w ) { return max( 1, (int) $w ); }, $windows ) ) );
			$out     = array_fill_keys( $windows, 0 );
			if ( empty( $windows ) ) {
				return $out;
			}

			$max_window = max( $windows );
			$now_ts     = time();
			$start_max  = max( 0, $now_ts - $max_window * DAY_IN_SECONDS );
			$since_max  = gmdate( 'Y-m-d H:i:s', $start_max );
			$table      = $wpdb->prefix . 'tallyman_ledger';

			$prior_qty = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT new_qty
					 FROM %i
					 WHERE product_id = %d AND new_qty IS NOT NULL AND created_at < %s
					 ORDER BY created_at DESC, id DESC
					 LIMIT 1",
					$table,
					$product_id,
					$since_max
				)
			);

			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT old_qty, new_qty, created_at
					 FROM %i
					 WHERE product_id = %d AND new_qty IS NOT NULL AND created_at >= %s
					 ORDER BY created_at ASC, id ASC",
					$table,
					$product_id,
					$since_max
				),
				ARRAY_A
			);

			$zero_since = null;
			if ( null !== $prior_qty && (int) $prior_qty <= 0 ) {
				$zero_since = $start_max;
			} elseif ( null === $prior_qty && ! empty( $rows ) && null !== $rows[0]['old_qty'] && (int) $rows[0]['old_qty'] <= 0 ) {
				$zero_since = $start_max;
			}

			$intervals = array();
			foreach ( $rows as $r ) {
				$ts  = strtotime( (string) $r['created_at'] . ' UTC' );
				$new = (int) $r['new_qty'];
				if ( false === $ts ) {
					continue;
				}
				if ( $new <= 0 && null === $zero_since ) {
					$zero_since = max( $start_max, $ts );
				} elseif ( $new > 0 && null !== $zero_since ) {
					$intervals[] = array( $zero_since, $ts );
					$zero_since  = null;
				}
			}

			if ( null !== $zero_since ) {
				$intervals[] = array( $zero_since, $now_ts );
			}

			if ( empty( $intervals ) ) {
				return $out;
			}

			foreach ( $windows as $w ) {
				$w_start = max( 0, $now_ts - $w * DAY_IN_SECONDS );
				$sec     = 0;
				foreach ( $intervals as $iv ) {
					$a = max( $w_start, $iv[0] );
					$b = min( $now_ts, $iv[1] );
					if ( $b > $a ) {
						$sec += ( $b - $a );
					}
				}
				$out[ $w ] = max( 0, min( $w, (int) floor( $sec / DAY_IN_SECONDS ) ) );
			}

			return $out;
		}

		public static function has_any_history(): bool {
			if ( null !== self::$has_history ) {
				return self::$has_history;
			}
			global $wpdb;

			$table             = $wpdb->prefix . 'tallyman_ledger';
			self::$has_history = (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table )
			);
			return self::$has_history;
		}

		/**
		 * Best available attribution for a hook-triggered change.
		 */
		private static function detect_source(): string {
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				return 'other';
			}
			if ( wp_doing_ajax() ) {
				return 'admin';
			}
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return 'rest_api';
			}
			return 'admin';
		}

		public static function make_batch_id(): string {
			if ( function_exists( 'wp_generate_uuid4' ) ) {
				return wp_generate_uuid4();
			}
			return sprintf(
				'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
				wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ),
				wp_rand( 0, 0x0fff ) | 0x4000,
				wp_rand( 0, 0x3fff ) | 0x8000,
				wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff )
			);
		}
	}
}
