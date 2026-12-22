<?php
/**
 * Atomic stock operations. Every write goes through wc_update_product_stock
 * so customer orders placed after a batch are never overwritten by an undo.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Stock' ) ) {
	final class Stock {

		public static function init(): void {
			add_action( 'woocommerce_order_status_changed', array( self::class, 'on_order_status' ), 10, 3 );
		}

		/**
		 * Apply +N / -N / =N in one call.
		 *
		 * @param int    $product_id Product or variation ID.
		 * @param string $mode       increase|decrease|set (or the raw operator).
		 * @param float  $qty        Quantity (absolute for set).
		 * @param string $note       Optional reason saved to the ledger note.
		 * @param string $batch_id   Shared batch id for multi-row sessions.
		 * @param string $source     Ledger source (manual, csv, undo...).
		 * @return array<string,mixed>|WP_Error
		 */
		public static function apply( int $product_id, string $mode, float $qty, string $note = '', string $batch_id = '', string $source = 'manual' ) {
			if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_tallyman_stock' ) ) {
				return new \WP_Error( 'tallyman_forbidden', __( 'Insufficient permission.', 'tallyman' ), array( 'status' => 403 ) );
			}

			$product = wc_get_product( $product_id );
			if ( ! $product instanceof \WC_Product ) {
				return new \WP_Error( 'tallyman_not_found', __( 'Product not found.', 'tallyman' ), array( 'status' => 404 ) );
			}

			if ( ! $product->get_manage_stock() ) {
				return new \WP_Error( 'tallyman_not_managed', __( 'Stock management is off for this product.', 'tallyman' ), array( 'status' => 400 ) );
			}

			$old = $product->get_stock_quantity();
			$old = ( null === $old ) ? null : (int) $old;

			/*
			 * Push attribution BEFORE the update: wc_update_product_stock()
			 * fires woocommerce_product_set_stock immediately, and Ledger
			 * reads this context to attribute the auto-logged row.
			 */
			Ledger::reset_write_status();
			Ledger::push_context(
				array(
					'source'   => $source,
					'old_qty'  => $old,
					'user_id'  => get_current_user_id(),
					'note'     => $note,
					'batch_id' => $batch_id,
				)
			);

			switch ( $mode ) {
				case '+':
				case 'increase':
					$new = wc_update_product_stock( $product, abs( $qty ), 'increase' );
					break;
				case '-':
				case 'decrease':
					$dec = abs( $qty );
					if ( ! $product->backorders_allowed() ) {
						$cur = null === $old ? 0 : max( 0, $old );
						$dec = min( $dec, $cur );
					}
					$new = wc_update_product_stock( $product, $dec, 'decrease' );
					break;
				case '=':
				case 'set':
					$new = wc_update_product_stock( $product, abs( $qty ), 'set' );
					break;
				default:
					Ledger::pop_context();
					return new \WP_Error( 'tallyman_bad_mode', __( 'Unknown edit mode.', 'tallyman' ), array( 'status' => 400 ) );
			}

			if ( null === $new ) {
				Ledger::pop_context();
				return new \WP_Error( 'tallyman_failed', __( 'Stock update failed.', 'tallyman' ), array( 'status' => 500 ) );
			}

			if ( Ledger::last_write_id() === 0 && ( null === $old || (int) $new !== $old ) ) {
				Ledger::write(
					$product_id,
					$old,
					(int) $new,
					array(
						'source'   => $source,
						'user_id'  => get_current_user_id(),
						'note'     => $note,
						'batch_id' => $batch_id,
					)
				);
			}

			Ledger::pop_context();
			delete_transient( 'tallyman_summary_cache' );

			return array(
				'product_id'    => $product_id,
				'old_qty'       => $old,
				'new_qty'       => (int) $new,
				'delta'         => (int) $new - (int) $old,
				'batch_id'      => $batch_id,
				'ledger_logged' => Ledger::last_write_id() > 0,
				'ledger_error'  => Ledger::last_error(),
		);
	}

		/**
		 * Refresh cached packing quantities when an order moves between
		 * processing / on-hold and any other status.
		 */
		public static function on_order_status( $order_id, $from, $to ): void {
			$packing_statuses = array( 'wc-processing', 'wc-on-hold' );
			$from_wc          = 'wc-' . $from;
			$to_wc            = 'wc-' . $to;

			if ( in_array( $from_wc, $packing_statuses, true ) === in_array( $to_wc, $packing_statuses, true ) ) {
				return;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}

			$product_ids = array();
			foreach ( $order->get_items() as $item ) {
				$pid = (int) $item->get_variation_id();
				if ( ! $pid ) {
					$pid = (int) $item->get_product_id();
				}
				if ( $pid ) {
					$product_ids[ $pid ] = true;
				}
			}

			foreach ( array_keys( $product_ids ) as $pid ) {
				Forecast::refresh_packing_qty( $pid );
			}
		}
	}
}
