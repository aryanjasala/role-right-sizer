<?php
/**
 * Tests for alerts about access that grew outside the plugin.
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
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class AlertsTest extends PluginTestCase {

	/**
	 * Emails sent: each `[ to, subject, body ]`.
	 *
	 * @var array[]
	 */
	private $mails = array();

	private function alerts(): Alerts {
		$settings    = new Settings();
		$store       = new Store();
		$recommender = new Recommender( $settings, $store );
		$report      = new Report( $settings, $recommender, $store );

		return new Alerts( new Applier( $settings, $recommender, $report, new Changes() ) );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->mails        = array();
		$this->current_user = 1;
		$this->add_user( 1, array( 'administrator' ) );
		$this->add_user( 2, array( 'editor' ) );
		$this->options['admin_email'] = 'boss@example.com';

		Functions\when( 'wp_mail' )->alias(
			function ( $to, $subject, $body ) {
				$this->mails[] = array( $to, $subject, $body );
				return true;
			}
		);
		Functions\when( 'is_email' )->alias(
			static function ( $email ) {
				return false !== strpos( (string) $email, '@' );
			}
		);
		Functions\when( 'add_query_arg' )->justReturn( 'https://example.com/wp-admin/users.php?page=role-right-sizer&tab=changes' );
		Functions\when( 'get_bloginfo' )->justReturn( 'Test site' );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'doing_action' )->justReturn( false );
		Functions\when( 'wp_doing_cron' )->justReturn( false );
		Functions\when( 'wp_installing' )->justReturn( false );
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.com/wp-admin/' . $path;
			}
		);
		Functions\when( 'get_user_by' )->alias(
			function ( $field, $value ) {
				foreach ( $this->users as $user ) {
					if ( 'email' === $field && $user->user_email === $value ) {
						return $user;
					}
				}
				return false;
			}
		);
	}

	public function test_someone_becoming_an_administrator_is_an_alert_with_who_did_it_and_an_email(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );

		Actions\expectDone( 'role_right_sizer_alert' )->once();
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();

		$event = $alerts->open()[0];
		$this->assertSame( 'admin_gained', $event['type'] );
		$this->assertSame( 2, $event['user_id'] );
		$this->assertSame( 1, $event['by'] );
		$this->assertSame( array( 'editor' ), $event['before'] );
		$this->assertSame( 'user', $event['source'] );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( 'boss@example.com' ), $this->mails[0][0] );
		$this->assertStringContainsString( 'user2 became administrator', $this->mails[0][2] );
	}

	public function test_a_capability_given_to_an_account_is_an_alert_and_a_plain_role_change_is_not(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );

		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'editor' => true, 'install_plugins' => true ) );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'author' => true ) );
		$alerts->user_meta_updated( 1, 2, 'wp_other_key', array( 'administrator' => true ) );
		$alerts->flush();

		$open = $alerts->open();
		$this->assertCount( 1, $open );
		$this->assertSame( 'cap_gained', $open[0]['type'] );
		$this->assertSame( array( 'install_plugins' ), $open[0]['caps'] );
	}

	public function test_a_role_gaining_a_capability_is_an_alert_unless_a_plugin_is_being_installed(): void {
		$alerts = $this->alerts();
		$old    = array( 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_posts' => true ) ) );
		$new    = array( 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_posts' => true, 'manage_options' => true ) ) );

		$alerts->option_updated( 'wp_user_roles', $old, $new );
		$alerts->flush();
		$this->assertSame( 'role_cap_gained', $alerts->open()[0]['type'] );
		$this->assertSame( 'editor', $alerts->open()[0]['role'] );

		Functions\when( 'doing_action' )->alias(
			static function ( $hook ) {
				return 'activated_plugin' === $hook;
			}
		);
		$alerts->option_updated( 'wp_user_roles', $old, $new );
		$alerts->flush();
		$this->assertCount( 1, $alerts->all() );
	}

	public function test_what_this_plugin_changes_is_never_an_alert(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );

		$alerts->own_change();
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();

		$this->assertSame( array(), $alerts->all() );
		$this->assertSame( array(), $this->mails );
	}

	public function test_a_filter_can_leave_a_change_out(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		Filters\expectApplied( 'role_right_sizer_alert_ignore' )->once()->andReturn( true );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();

		$this->assertSame( array(), $alerts->all() );
	}

	public function test_a_filter_chooses_who_gets_the_email(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		Filters\expectApplied( 'role_right_sizer_alert_recipients' )->once()->andReturn( array() );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();

		$this->assertCount( 1, $alerts->all() );
		$this->assertSame( array(), $this->mails );
	}

	public function test_an_alert_can_be_dismissed_once(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();
		$id = $alerts->open()[0]['id'];

		$this->assertTrue( $alerts->dismiss( $id ) );
		$this->assertFalse( $alerts->dismiss( $id ) );
		$this->assertSame( array(), $alerts->open() );
		$this->assertSame( 'role_right_sizer_alert_gone', $alerts->put_back( $id )->get_error_code() );
	}

	public function test_an_alert_about_an_account_you_may_not_edit_cannot_be_dismissed(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();
		$id = $alerts->all()[0]['id'];

		$this->no_access = array( 2 );
		$this->assertFalse( $alerts->dismiss( $id ) );
		$this->no_access = array();
		$this->assertSame( 'new', $alerts->get( $id )['status'] );
	}

	public function test_putting_back_gives_the_earlier_role_back_through_the_change_log(): void {
		$alerts = $this->alerts();
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();
		$this->users[2]->roles = array( 'administrator' );
		$id = $alerts->open()[0]['id'];

		$change = $alerts->put_back( $id );

		$this->assertFalse( is_wp_error( $change ) );
		$this->assertSame( 'alert', $change['kind'] );
		$this->assertSame( array( 'editor' ), $this->users[2]->roles );
		$this->assertSame( 'undone', $alerts->get( $id )['status'] );
	}

	public function test_alerts_about_accounts_you_may_not_edit_stay_out_of_sight_and_the_eraser_removes_them(): void {
		$alerts = $this->alerts();
		$this->users[2]->user_email = 'two@example.com';
		$this->meta[2]['wp_capabilities'] = array( 'editor' => true );
		$alerts->user_meta_updated( 1, 2, 'wp_capabilities', array( 'administrator' => true ) );
		$alerts->flush();

		$this->no_access = array( 2 );
		$this->assertSame( array(), $alerts->open() );
		$this->no_access = array();

		$this->assertCount( 1, $alerts->export( 'two@example.com' )['data'] );
		$this->assertTrue( $alerts->erase( 'two@example.com' )['items_removed'] );
		$this->assertSame( array(), $alerts->all() );
	}
}
