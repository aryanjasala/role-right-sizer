<?php
/**
 * Nothing writes after uninstall in the same request.
 *
 * @package RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use Brain\Monkey;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * `wp plugin uninstall --deactivate` runs uninstall.php with the plugin loaded.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class UninstallInProgressTest extends TestCase {

	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_nothing_is_written_once_uninstall_has_run(): void {
		define( 'ROLE_RIGHT_SIZER_UNINSTALLED', true );

		Monkey\Functions\expect( 'get_current_user_id' )->never();
		( new \AryanX\Axle\RoleRightSizer\Usage\Recorder( new \AryanX\Axle\RoleRightSizer\Usage\Store(), new \AryanX\Axle\RoleRightSizer\Settings(), new \AryanX\Axle\RoleRightSizer\Usage\HookMap() ) )->flush();
		$this->addToAssertionCount( 1 );
	}
}
