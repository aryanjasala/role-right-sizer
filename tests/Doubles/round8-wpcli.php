<?php
/**
 * Enough of WP-CLI to run a command class in unit tests: what goes to standard output is recorded.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

// phpcs:ignoreFile

namespace {
	if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
			public static $out = array();

			public static function line( $text = '' ) {
				self::$out[] = $text;
			}

			public static function log( $text ) {
				self::$out[] = $text;
			}

			public static function success( $text ) {
				self::$out[] = 'Success: ' . $text;
			}

			public static function warning( $text ) {}

			public static function error( $text ) {
				throw new \RuntimeException( $text );
			}

			public static function halt( $code ) {
				throw new \RuntimeException( 'Halt ' . (int) $code );
			}
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( __NAMESPACE__ . '\format_items' ) ) {
		function format_items( $format, $items, $fields ) {
			\WP_CLI::$out[] = array( $format, $items );
		}
	}
}
