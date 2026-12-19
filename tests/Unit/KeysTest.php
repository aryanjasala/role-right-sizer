<?php
/**
 * Tests for application passwords and sessions in an access review.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Applier;
use AryanX\Axle\RoleRightSizer\Changes;
use AryanX\Axle\RoleRightSizer\Keys;
use AryanX\Axle\RoleRightSizer\Recommender;
use AryanX\Axle\RoleRightSizer\Report;
use AryanX\Axle\RoleRightSizer\Reviews;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Trials;
use AryanX\Axle\RoleRightSizer\Usage\Store;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

require_once dirname( __DIR__ ) . '/Doubles/keys.php';

final class KeysTest extends PluginTestCase {

	/**
	 * The change log.
	 *
	 * @var Changes
	 */
	private $changes;

	private function reviews(): Reviews {
		$settings      = new Settings();
		$store         = new Store();
		$recommender   = new Recommender( $settings, $store );
		$this->changes = new Changes();
		$report        = new Report( $settings, $recommender, $store );
		$applier       = new Applier( $settings, $recommender, $report, $this->changes );

		return new Reviews( $settings, $applier, $report, $store, $this->changes, new Trials( $settings, $applier, $recommender, $report ) );
	}

	protected function setUp(): void {
		parent::setUp();
		\WP_Application_Passwords::$items = array();
		\WP_Session_Tokens::$sessions     = array();
		$this->tracking_started( 60 );
		$this->add_user( 1, array( 'administrator' ), array( 'user_login' => 'ada', 'display_name' => 'Ada' ) );
		$this->add_user( 5, array( 'editor' ), array( 'user_login' => 'pat', 'display_name' => 'Pat' ) );
		$this->current_user = 1;

		Functions\when( 'wp_mail' )->justReturn( true );
		Functions\when( 'is_email' )->justReturn( false );
		Functions\when( 'wp_schedule_event' )->justReturn( true );
		Functions\when( 'get_bloginfo' )->justReturn( 'Test site' );
		Functions\when( 'home_url' )->justReturn( 'https://example.com' );
		Functions\when( 'admin_url' )->justReturn( 'https://example.com/wp-admin/' );
		Functions\when( 'add_query_arg' )->justReturn( 'https://example.com/wp-admin/users.php?page=role-right-sizer' );
		Functions\when( 'wp_timezone' )->alias(
			static function () {
				return new \DateTimeZone( 'UTC' );
			}
		);
		Functions\when( 'number_format_i18n' )->alias( 'strval' );
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );

		\WP_Application_Passwords::$items[5] = array(
			array( 'uuid' => 'a', 'name' => 'Old laptop', 'created' => 1000, 'last_used' => 5000, 'last_ip' => '203.0.113.9' ),
			array( 'uuid' => 'b', 'name' => 'Phone', 'created' => 2000, 'last_used' => null, 'last_ip' => null ),
		);
		\WP_Session_Tokens::$sessions[5]    = array(
			array( 'login' => 3000, 'expiration' => 9000, 'ip' => '198.51.100.4', 'ua' => 'Firefox' ),
		);
	}

	protected function tearDown(): void {
		\WP_Application_Passwords::$items = array();
		\WP_Session_Tokens::$sessions     = array();
		parent::tearDown();
	}

	public function test_the_summary_counts_keys_and_finds_the_last_use(): void {
		$summary = Keys::summary( 5 );

		$this->assertSame( 2, $summary['passwords'] );
		$this->assertSame( 5000, $summary['last_used'] );
		$this->assertSame( '203.0.113.9', $summary['last_ip'] );
		$this->assertSame( 1, $summary['sessions'] );
		$this->assertSame( 3000, $summary['latest_login'] );
		$this->assertSame( 'Phone', Keys::passwords( 5 )[0]['name'] );
	}

	public function test_a_review_keeps_the_counts_of_each_account_when_it_starts(): void {
		$review = $this->reviews()->start();

		$this->assertSame( 2, $review['entries'][5]['keys']['passwords'] );
		$this->assertSame( 0, $review['entries'][1]['keys']['passwords'] );
		$this->assertArrayNotHasKey( 'name', $review['entries'][5]['keys'] );
	}

	public function test_revoking_deletes_the_keys_and_writes_a_change_that_cannot_be_undone(): void {
		$reviews = $this->reviews();
		$review  = $reviews->start();

		Actions\expectDone( 'role_right_sizer_keys_revoked' )->once();
		$change = $reviews->revoke_keys( $review['id'], 5, 'all' );

		$this->assertSame( array( 'passwords' => 2, 'sessions' => 1 ), $change['revoked'] );
		$this->assertSame( array(), Keys::passwords( 5 ) );
		$this->assertSame( array(), Keys::sessions( 5 ) );
		$entry = $reviews->get( $review['id'] )['entries'][5];
		$this->assertSame( 2, $entry['revoked']['passwords'] );
		$this->assertSame( 0, $entry['keys']['passwords'] );

		$applier = new Applier( new Settings(), new Recommender( new Settings(), new Store() ), new Report( new Settings(), new Recommender( new Settings(), new Store() ), new Store() ), $this->changes );
		$this->assertSame( 'role_right_sizer_irreversible', $applier->undo( (int) $change['id'] )->get_error_code() );
		$this->assertStringContainsString( 'passwords', $reviews->csv( $reviews->get( $review['id'] ) ) );
	}

	public function test_only_sessions_or_only_passwords_can_be_revoked_and_nothing_else_is_accepted(): void {
		$reviews = $this->reviews();
		$review  = $reviews->start();

		$reviews->revoke_keys( $review['id'], 5, 'sessions' );
		$this->assertSame( array(), Keys::sessions( 5 ) );
		$this->assertCount( 2, Keys::passwords( 5 ) );
		$this->assertSame( 'role_right_sizer_keys_what', $reviews->revoke_keys( $review['id'], 5, 'everything' )->get_error_code() );
	}

	public function test_you_cannot_revoke_your_own_keys_or_those_of_an_account_you_may_not_manage_or_in_a_finished_review(): void {
		$reviews = $this->reviews();
		$review  = $reviews->start();

		$this->assertSame( 'role_right_sizer_self', $reviews->revoke_keys( $review['id'], 1, 'all' )->get_error_code() );
		$this->no_access = array( 5 );
		$this->assertNotNull( $reviews->revoke_keys( $review['id'], 5, 'all' )->get_error_code() );
		$this->no_access = array();
		$this->assertCount( 2, Keys::passwords( 5 ) );

		$reviews->keep_undecided( $review['id'] );
		$reviews->finish( $review['id'] );
		$this->assertSame( 'role_right_sizer_review_closed', $reviews->revoke_keys( $review['id'], 5, 'all' )->get_error_code() );
	}

	public function test_erasing_a_person_drops_the_ip_addresses_kept_in_a_review(): void {
		$reviews = $this->reviews();
		$review  = $reviews->start();
		$reviews->erase( 5 );

		$this->assertSame( array(), $reviews->get( $review['id'] )['entries'][5]['keys'] );
	}
}
