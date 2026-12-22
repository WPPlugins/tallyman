<?php
/**
 * Class autoloader. Registered at the top level of the bootstrap so classes
 * resolve during activation (register_activation_hook fires before
 * plugins_loaded). Missing class files are a silent no-op so class_exists()
 * returns false instead of fatalling (needed in the Free build, where Pro
 * files are stripped).
 */

namespace Tallyman\Core;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Tallyman\Core\Autoloader' ) ) {
	final class Autoloader {

		/** @var array<string,string> FQCN => path relative to includes/ */
		private static $map = array(
			'Tallyman\Core\Install'     => 'class-install.php',
			'Tallyman\Core\Ledger'      => 'class-ledger.php',
			'Tallyman\Core\Stock'       => 'class-stock.php',
			'Tallyman\Core\Forecast'    => 'class-forecast.php',
			'Tallyman\Core\Planner'     => 'class-planner.php',
			'Tallyman\Core\REST'        => 'class-rest.php',
			'Tallyman\Core\Admin'       => 'class-admin.php',
		);

		private static $registered = false;

		public static function register(): void {
			if ( ! self::$registered ) {
				spl_autoload_register( array( self::class, 'load' ) );
				self::$registered = true;
			}
		}

		/**
		 * Resolve one class name to a file and include it.
		 *
		 * @param string $class
		 */
		public static function load( string $class ): void {
			$file = self::file_for( $class );
			if ( null !== $file && file_exists( $file ) ) {
				require_once $file;
			}
		}

		/**
		 * Absolute path for a class, or null when unknown/not shipped.
		 *
		 * @param string $class
		 * @return string|null
		 */
		public static function file_for( string $class ) {
			if ( isset( self::$map[ $class ] ) ) {
				return TALLYMAN_DIR . 'includes/' . self::$map[ $class ];
			}
			return null;
		}
	}
}
