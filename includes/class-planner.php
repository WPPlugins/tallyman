<?php
/**
 * Smart Planner batch engine. Uses Action Scheduler when available
 * (bundled with WooCommerce) and falls back to WP-Cron.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Planner' ) ) {
	final class Planner {

		const HOOK_BATCH   = 'tallyman_planner_batch';
		const HOOK_DAILY   = 'tallyman_planner_daily';
		const BATCH_SIZE   = 200;

		public static function init(): void {
			add_action( self::HOOK_BATCH, array( self::class, 'run_batch' ) );
			add_action( self::HOOK_DAILY, array( self::class, 'run_full' ) );
		}

		public static function ensure_schedules(): void {
			if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
			}
		}

		public static function schedule_first_run(): void {
			if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
				wp_schedule_event( time() + 2 * MINUTE_IN_SECONDS, 'daily', self::HOOK_DAILY );
			}
		}

		public static function unschedule(): void {
			wp_clear_scheduled_hook( self::HOOK_DAILY );
			wp_unschedule_hook( self::HOOK_BATCH );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOOK_BATCH );
			}
		}

		/**
		 * Kick off a full planner pass, batched asynchronously.
		 *
		 * @param bool $force Clear pending batch jobs before scheduling fresh chunks.
		 */
		public static function run_full( bool $force = false ): void {
			if ( ! class_exists( 'WooCommerce' ) ) {
				return;
			}

			if ( function_exists( 'as_has_scheduled_action' ) ) {
				if ( as_has_scheduled_action( self::HOOK_BATCH, null, 'tallyman' ) ) {
					if ( ! $force ) {
						return;
					}
					if ( function_exists( 'as_unschedule_all_actions' ) ) {
						as_unschedule_all_actions( self::HOOK_BATCH, null, 'tallyman' );
					}
				}
			} elseif ( wp_next_scheduled( self::HOOK_BATCH ) ) {
				if ( ! $force ) {
					return;
				}
				wp_unschedule_hook( self::HOOK_BATCH );
			}

			$ids = self::all_stock_managed_ids();
			if ( empty( $ids ) ) {
				return;
			}

			if ( function_exists( 'as_schedule_single_action' ) ) {
				foreach ( array_chunk( $ids, self::BATCH_SIZE ) as $chunk ) {
					as_schedule_single_action( time() + 1, self::HOOK_BATCH, array( $chunk ), 'tallyman' );
				}
				return;
			}

			$delay = 5;
			foreach ( array_chunk( $ids, self::BATCH_SIZE ) as $chunk ) {
				wp_schedule_single_event( time() + $delay, self::HOOK_BATCH, array( $chunk ) );
				$delay += 15;
			}
		}

		/**
		 * Process one batch of product IDs (Action Scheduler or WP-Cron job).
		 *
		 * @param array<int> $ids
		 */
		public static function run_batch( $ids ): void {
			if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
				return;
			}

			$ids = array_map( 'absint', (array) $ids );
			foreach ( $ids as $pid ) {
				Forecast::compute_for_product( $pid );
			}
		}

		/**
		 * Every simple product and variation with stock management on.
		 *
		 * @return array<int>
		 */
		private static function all_stock_managed_ids(): array {
			global $wpdb;

			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT DISTINCT p.ID
					 FROM %i p
					 INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock' AND pm.meta_value = 'yes'
					 WHERE p.post_type IN ('product','product_variation') AND p.post_status = 'publish'
					 ORDER BY p.ID ASC",
					$wpdb->posts,
					$wpdb->postmeta
				)
			);

			return array_map( 'absint', (array) $ids );
		}
	}
}
