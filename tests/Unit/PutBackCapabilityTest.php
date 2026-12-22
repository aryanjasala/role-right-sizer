<?php
/**
 * Tests for taking a capability away again from an alert.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Alerts;
use AryanX\Axle\RoleRightSizer\Applier;
use AryanX\Axle\RoleRightSizer\Changes;
use AryanX\Axle\RoleRightSizer\Recommender;
use AryanX\Axle\RoleRightSizer\Report;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Usage\Store;
use Brain\Monkey\Functions;

final class PutBackCapabilityTest extends PluginTestCase {

	/**
	 * The change log.
	 *
	 * @var Changes
	 */
	private $changes;

	private function applier(): Applier {
		$settings      = new Settings();
		$store         = new Store();
		$recommender   = new Recommender( $settings, $store );
		$this->changes = new Changes();

		return new Applier( $settings, $recommender, new Report( $settings, $recommender, $store ), $this->changes );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->tracking_started( 60 );
		$this->options['admin_email'] = 'boss@example.com';
		$this->add_user( 1, array( 'administrator' ), array( 'user_login' => 'admin' ) );
		$this->add_user( 7, array( 'subscriber' ), array( 'user_login' => 'sam' ) );
		$this->users[7]->caps = array( 'subscriber' => true, 'install_plugins' => true );
		$this->current_user   = 1;

		Functions\when( 'wp_mail' )->justReturn( true );
		Functions\when( 'is_email' )->justReturn( false );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'doing_action' )->justReturn( false );
		Functions\when( 'wp_doing_cron' )->justReturn( false );
		Functions\when( 'wp_installing' )->justReturn( false );
		Functions\when( 'get_bloginfo' )->justReturn( 'Test site' );
		Functions\when( 'add_query_arg' )->justReturn( 'https://example.com/wp-admin/users.php?page=role-right-sizer&tab=changes' );
		Functions\when( 'admin_url' )->justReturn( 'https://example.com/wp-admin/' );
	}

	public function test_taking_a_given_capability_away_is_logged_and_undo_gives_it_back(): void {
		$applier = $this->applier();

		$change = $applier->apply_revoke_cap( 7, 'install_plugins' );

		$this->assertFalse( is_wp_error( $change ) );
		$this->assertSame( 'revoke_cap', $change['kind'] );
		$this->assertArrayNotHasKey( 'install_plugins', $this->users[7]->caps );

		$applier->undo( $change['id'] );
		$this->assertTrue( $this->users[7]->caps['install_plugins'] );
	}

	public function test_a_capability_that_comes_through_the_role_is_left_alone(): void {
		$this->assertSame( 'role_right_sizer_nothing', $this->applier()->apply_revoke_cap( 7, 'read' )->get_error_code() );
	}

	public function test_your_own_account_and_accounts_you_may_not_edit_are_refused(): void {
		$applier = $this->applier();
		$this->add_user( 8, array( 'subscriber' ) );
		$this->users[8]->caps = array( 'subscriber' => true, 'install_plugins' => true );

		$this->current_user = 7;
		$this->assertSame( 'role_right_sizer_self', $applier->apply_revoke_cap( 7, 'install_plugins' )->get_error_code() );

		$this->current_user = 1;
		$this->no_access    = array( 8 );
		$this->assertSame( 'role_right_sizer_forbidden', $applier->apply_revoke_cap( 8, 'install_plugins' )->get_error_code() );
		$this->assertTrue( $this->users[8]->caps['install_plugins'] );
	}

	public function test_an_alert_about_a_given_capability_puts_it_back_in_one_batch(): void {
		$applier = $this->applier();
		$alerts  = new Alerts( $applier );
		$this->users[7]->caps['edit_themes'] = true;
		$this->meta[7]['wp_capabilities']    = array( 'subscriber' => true );

		$alerts->user_meta_updated( 1, 7, 'wp_capabilities', array( 'subscriber' => true, 'install_plugins' => true, 'edit_themes' => true ) );
		$alerts->flush();
		$event = $alerts->open()[0];
		$this->assertTrue( Alerts::can_put_back( $event ) );

		$change = $alerts->put_back( $event['id'] );

		$this->assertFalse( is_wp_error( $change ) );
		$this->assertArrayNotHasKey( 'install_plugins', $this->users[7]->caps );
		$this->assertArrayNotHasKey( 'edit_themes', $this->users[7]->caps );
		$this->assertSame( 'undone', $alerts->get( $event['id'] )['status'] );
		$this->assertCount( 2, $this->changes->all() );
		$this->assertSame( $this->changes->all()[0]['batch'], $this->changes->all()[1]['batch'] );
		$this->assertSame( 'role_right_sizer_alert_gone', $alerts->put_back( $event['id'] )->get_error_code() );
	}

	public function test_a_capability_alert_cannot_be_put_back_once_the_capability_is_gone(): void {
		$applier = $this->applier();
		$alerts  = new Alerts( $applier );
		$this->meta[7]['wp_capabilities'] = array( 'subscriber' => true );
		$alerts->user_meta_updated( 1, 7, 'wp_capabilities', array( 'subscriber' => true, 'install_plugins' => true ) );
		$alerts->flush();
		$event = $alerts->open()[0];

		unset( $this->users[7]->caps['install_plugins'] );

		$this->assertFalse( Alerts::can_put_back( $event ) );
		$this->assertSame( 'role_right_sizer_nothing', $alerts->put_back( $event['id'] )->get_error_code() );
	}

	public function test_alerts_about_a_role_gaining_a_capability_are_not_put_back_from_here(): void {
		$alerts = new Alerts( $this->applier() );
		$old    = array( 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_posts' => true ) ) );
		$new    = array( 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_posts' => true, 'manage_options' => true ) ) );
		$alerts->option_updated( 'wp_user_roles', $old, $new );
		$alerts->flush();
		$event = $alerts->open()[0];

		$this->assertFalse( Alerts::can_put_back( $event ) );
		$this->assertSame( 'role_right_sizer_alert_type', $alerts->put_back( $event['id'] )->get_error_code() );
	}
}
