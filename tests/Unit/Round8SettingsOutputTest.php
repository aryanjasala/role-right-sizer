<?php
/**
 * Tests for `settings --format=json` when a setting changes.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Applier;
use AryanX\Axle\RoleRightSizer\Changes;
use AryanX\Axle\RoleRightSizer\Cli\Command;
use AryanX\Axle\RoleRightSizer\Recommender;
use AryanX\Axle\RoleRightSizer\Report;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Usage\Store;
use Brain\Monkey\Functions;

require_once dirname( __DIR__ ) . '/Doubles/round8-wpcli.php';

final class Round8SettingsOutputTest extends PluginTestCase {

	public function test_saving_as_json_prints_the_settings_alone(): void {
		\WP_CLI::$out = array();
		foreach ( array( 'update_option', 'delete_option', 'wp_clear_scheduled_hook' ) as $name ) {
			Functions\when( $name )->justReturn( true );
		}
		Functions\when( 'get_option' )->justReturn( array() );
		$settings    = new Settings();
		$store       = new Store();
		$recommender = new Recommender( $settings, $store );
		$report      = new Report( $settings, $recommender, $store );
		$changes     = new Changes();
		$command     = new Command( $settings, $store, $recommender, $report, $changes, new Applier( $settings, $recommender, $report, $changes ) );

		$command->settings(
			array(),
			array(
				'review-interval' => '30',
				'format'          => 'json',
			)
		);

		$this->assertCount( 1, \WP_CLI::$out );
		$this->assertSame( 'json', \WP_CLI::$out[0][0] );
	}
}
