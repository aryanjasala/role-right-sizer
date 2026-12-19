<?php
/**
 * Stand-ins for core's application passwords and session tokens.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

// phpcs:ignoreFile

if ( ! class_exists( 'WP_Application_Passwords' ) ) {
	/**
	 * Application passwords kept in memory: `user_id => items`.
	 */
	class WP_Application_Passwords {
		/** @var array<int, array[]> */
		public static $items = array();

		public static function get_user_application_passwords( $user_id ) {
			return self::$items[ (int) $user_id ] ?? array();
		}

		public static function delete_all_application_passwords( $user_id ) {
			$count = count( self::$items[ (int) $user_id ] ?? array() );
			unset( self::$items[ (int) $user_id ] );
			return $count;
		}
	}
}

if ( ! class_exists( 'WP_Session_Tokens' ) ) {
	/**
	 * Sessions kept in memory: `user_id => sessions`.
	 */
	class WP_Session_Tokens {
		/** @var array<int, array[]> */
		public static $sessions = array();
		/** @var int */
		private $user_id = 0;

		public static function get_instance( $user_id ) {
			$instance          = new self();
			$instance->user_id = (int) $user_id;
			return $instance;
		}

		public function get_all() {
			return self::$sessions[ $this->user_id ] ?? array();
		}

		public function destroy_all() {
			unset( self::$sessions[ $this->user_id ] );
		}
	}
}
