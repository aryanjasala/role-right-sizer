<?php
/**
 * Uninstall on a network that has deleted a site.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use Brain\Monkey\Functions;

final class UninstallDeletedSiteTest extends TestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_usage_kept_for_a_deleted_site_is_removed(): void {
		define( 'WP_UNINSTALL_PLUGIN', 'role-right-sizer/role-right-sizer.php' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wpdb'] = new class() {
			public $options     = 'wp_options';
			public $usermeta    = 'wp_usermeta';
			public $base_prefix = 'wp_';

			public function prepare( $query ) {
				return $query;
			}

			public function esc_like( $text ) {
				return $text;
			}

			public function query() {
				return 0;
			}

			public function get_blog_prefix() {
				return 'wp_';
			}

			public function get_col() {
				return array( 'wp_3_role_right_sizer_usage', 'wp_3_role_right_sizer_trial', 'wp_3_role_right_sizer_usage_of_another_plugin', 'other_3_role_right_sizer_usage' );
			}
		};
		$deleted = array();
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'get_sites' )->justReturn( array() );
		Functions\when( 'delete_metadata' )->alias(
			static function ( $type, $id, $key ) use ( &$deleted ) {
				$deleted[] = $key;
			}
		);

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertSame( array( 'wp_3_role_right_sizer_usage', 'wp_3_role_right_sizer_trial', 'role_right_sizer_last_login' ), $deleted );
	}
}
