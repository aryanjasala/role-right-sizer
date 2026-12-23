<?php
/**
 * Tests for the exit code when part of a batch is left as it was.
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

final class Round8BatchExitTest extends PluginTestCase {

	public function test_undo_of_a_batch_fails_when_a_change_stays(): void {
		\WP_CLI::$out = array();
		Functions\when( 'get_option' )->justReturn(
			array(
				'items' => array(
					array(
						'id'     => 1,
						'batch'  => 1,
						'kind'   => 'revoke_keys',
						'final'  => true,
						'undone' => 0,
					),
				),
			)
		);
		$settings    = new Settings();
		$store       = new Store();
		$recommender = new Recommender( $settings, $store );
		$report      = new Report( $settings, $recommender, $store );
		$changes     = new Changes();
		$command     = new Command( $settings, $store, $recommender, $report, $changes, new Applier( $settings, $recommender, $report, $changes ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Undid 0 change(s). 1 could not be undone.' );

		$command->undo( array( '1' ), array( 'batch' => true ) );
	}
}
