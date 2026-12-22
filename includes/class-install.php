<?php
/**
 * Database installation via dbDelta.
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Install' ) ) {
	final class Install {

		/** @var bool Already verified the tables exist this request. */
		private static $tables_checked = false;

		public static function init(): void {
			add_action( 'plugins_loaded', array( self::class, 'maybe_upgrade' ) );
		}

		/**
		 * Verify the custom tables exist on this request and create them if
		 * missing (e.g. plugin files upgraded/overwritten without a
		 * deactivate/reactivate cycle). Cheap: one SHOW TABLES per request.
		 */
		public static function ensure_tables(): void {
			if ( self::$tables_checked ) {
				return;
			}
			global $wpdb;

			$ledger = $wpdb->prefix . 'tallyman_ledger';
			$found  = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES is a cheap schema probe, cached by $tables_checked.
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- literal query
					'SHOW TABLES LIKE %s',
					$wpdb->esc_like( $ledger )
				)
			);

			if ( $found !== $ledger ) {
				self::create_tables();
			}
			self::$tables_checked = true;
		}

		public static function create_tables(): void {
			global $wpdb;

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$charset = $wpdb->get_charset_collate();
			$prefix  = $wpdb->prefix;

			$ledger = "CREATE TABLE {$prefix}tallyman_ledger (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_id VARCHAR(36) NULL,
				product_id BIGINT UNSIGNED NOT NULL,
				parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				sku VARCHAR(100) NOT NULL DEFAULT '',
				old_qty INT NULL,
				new_qty INT NULL,
				delta INT NOT NULL DEFAULT 0,
				source VARCHAR(32) NOT NULL DEFAULT 'other',
				ref_id BIGINT UNSIGNED NULL,
				user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				note VARCHAR(255) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY product_id_created_at (product_id, created_at),
				KEY sku (sku),
				KEY batch_id (batch_id),
				KEY created_at (created_at)
			) $charset;";

			$forecasts = "CREATE TABLE {$prefix}tallyman_forecasts (
				product_id BIGINT UNSIGNED NOT NULL,
				vel_7 DECIMAL(10,4) NOT NULL DEFAULT 0,
				vel_30 DECIMAL(10,4) NOT NULL DEFAULT 0,
				vel_90 DECIMAL(10,4) NOT NULL DEFAULT 0,
				blended_vel DECIMAL(10,4) NOT NULL DEFAULT 0,
				trend_pct DECIMAL(8,2) NOT NULL DEFAULT 0,
				days_left INT NULL,
				reorder_qty INT NOT NULL DEFAULT 0,
				revenue_at_risk DECIMAL(12,2) NOT NULL DEFAULT 0,
				packing_qty INT NOT NULL DEFAULT 0,
				risk_level VARCHAR(16) NOT NULL DEFAULT 'unknown',
				updated_at DATETIME NOT NULL,
				PRIMARY KEY  (product_id),
				KEY risk_level_revenue (risk_level, revenue_at_risk),
				KEY days_left (days_left)
			) $charset;";

			dbDelta( $ledger );
			dbDelta( $forecasts );

			update_option( 'tallyman_db_version', '1.0.0', false );
		}

		public static function maybe_upgrade(): void {
			if ( get_option( 'tallyman_db_version' ) !== '1.0.0' ) {
				self::create_tables();
				self::$tables_checked = true;
			}
		}
	}
}
