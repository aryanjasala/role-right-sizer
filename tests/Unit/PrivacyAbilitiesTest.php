<?php
/**
 * Tests for the privacy tools and the abilities.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Abilities;
use AryanX\Axle\RoleRightSizer\Applier;
use AryanX\Axle\RoleRightSizer\Changes;
use AryanX\Axle\RoleRightSizer\Privacy;
use AryanX\Axle\RoleRightSizer\Recommender;
use AryanX\Axle\RoleRightSizer\Report;
use AryanX\Axle\RoleRightSizer\Reviews;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Trials;
use AryanX\Axle\RoleRightSizer\Usage\Store;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

final class PrivacyAbilitiesTest extends PluginTestCase {

	/**
	 * Abilities registered in the test: name => arguments.
	 *
	 * @var array<string, array>
	 */
	private $registered = array();

	protected function setUp(): void {
		parent::setUp();
		$this->tracking_started( 60 );
		$this->add_user( 1, array( 'administrator' ), array( 'user_login' => 'admin' ) );
		$this->used( 1, array( 'manage_options' => 1 ) );
		$this->active( 1, 1 );
		$this->add_user( 5, array( 'administrator' ), array( 'user_login' => 'pat' ) );
		$this->used( 5, array( 'edit_others_posts' => 1 ) );
		$this->active( 5, 1 );
		$this->current_user = 1;

		Functions\when( 'get_user_by' )->alias(
			function ( $field, $value ) {
				foreach ( $this->users as $user ) {
					if ( ( 'login' === $field && $user->user_login === $value ) || ( 'email' === $field && $user->user_login . '@example.com' === $value ) ) {
						return $user;
					}
				}
				return false;
			}
		);
		Functions\when( 'sanitize_key' )->returnArg();
		$this->registered = array();
		Functions\when( 'wp_register_ability' )->alias(
			function ( $name, $args ) {
				$this->registered[ $name ] = $args;
				return null;
			}
		);
		Functions\when( 'wp_register_ability_category' )->justReturn( null );
		Functions\when( 'sanitize_text_field' )->alias( 'trim' );
		Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'UTC' ) );
		Functions\when( 'is_email' )->justReturn( true );
		Functions\when( 'wp_mail' )->justReturn( true );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
		Functions\when( 'home_url' )->justReturn( 'https://example.com' );
		Functions\when( 'admin_url' )->justReturn( 'https://example.com/wp-admin/' );
		Functions\when( 'add_query_arg' )->justReturn( 'https://example.com/wp-admin/users.php' );
		Functions\when( 'wp_schedule_event' )->justReturn( true );
		Functions\when( 'translate_user_role' )->returnArg();
		Functions\when( 'number_format_i18n' )->alias( 'strval' );
	}

	/**
	 * The plugin's parts, wired like Plugin does.
	 *
	 * @return array{0: Abilities, 1: Privacy, 2: Changes, 3: Report, 4: Trials, 5: Reviews, 6: Applier}
	 */
	private function parts(): array {
		$settings    = new Settings();
		$store       = new Store();
		$recommender = new Recommender( $settings, $store );
		$report      = new Report( $settings, $recommender, $store );
		$changes     = new Changes();
		$applier     = new Applier( $settings, $recommender, $report, $changes );

		$trials      = new Trials( $settings, $applier, $recommender, $report );

		$reviews     = new Reviews( $settings, $applier, $report, $store, $changes, $trials );

		return array( new Abilities( $settings, $store, $recommender, $report, $changes, $trials, $reviews ), new Privacy( $store, $changes, $trials, $reviews ), $changes, $report, $trials, $reviews, $applier );
	}

	public function test_the_exporter_covers_activity_usage_and_changes(): void {
		list( , $privacy, , , , , $applier ) = $this->parts();
		$applier->apply_many( array( 5 ), array() );

		$groups = array_column( $privacy->export( 'pat@example.com' )['data'], 'group_id' );
		$this->assertSame( array( 'role-right-sizer-activity', 'role-right-sizer-usage', 'role-right-sizer-changes' ), array_values( array_unique( $groups ) ) );
		$this->assertSame( array(), $privacy->export( 'nobody@example.com' )['data'] );
	}

	public function test_the_eraser_deletes_usage_and_changes_and_fires_the_action(): void {
		list( , $privacy, $changes, , , , $applier ) = $this->parts();
		$applier->apply_many( array( 5 ), array() );

		Actions\expectDone( 'role_right_sizer_usage_forgotten' )->once()->with( 5 );
		$this->assertSame(
			array(
				'items_removed'  => true,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			),
			$privacy->erase( 'pat@example.com' )
		);
		$this->assertArrayNotHasKey( 'wp_role_right_sizer_usage', $this->meta[5] );
		$this->assertSame( array(), $changes->all() );
	}

	public function test_the_abilities_are_registered_as_public_and_read_only(): void {
		list( $abilities ) = $this->parts();
		$abilities->register_abilities();

		$this->assertSame( array( 'role-right-sizer/get-recommendations', 'role-right-sizer/get-user-usage', 'role-right-sizer/get-changes', 'role-right-sizer/list-trials', 'role-right-sizer/list-reviews', 'role-right-sizer/export-review', 'role-right-sizer/check-access' ), array_keys( $this->registered ) );
		foreach ( $this->registered as $name => $args ) {
			$this->assertTrue( $args['meta']['public'] );
			$this->assertTrue( $args['meta']['mcp']['public'] );
			$this->assertTrue( $args['meta']['show_in_rest'] );
			// WordPress.org does not accept abilities that change anything.
			$this->assertTrue( $args['meta']['annotations']['readonly'], $name );
		}
		foreach ( array( 'apply-recommendation', 'undo-change', 'give-access', 'start-trial', 'restore-trial', 'extend-trial', 'keep-trial', 'start-review', 'decide-review', 'finish-review' ) as $gone ) {
			$this->assertArrayNotHasKey( 'role-right-sizer/' . $gone, $this->registered );
		}
	}

	public function test_an_agent_reads_recommendations_and_usage(): void {
		list( $abilities ) = $this->parts();

		$recommendations = $abilities->get_recommendations();
		$this->assertFalse( $recommendations['learning'] );
		$this->assertSame( 'pat', $recommendations['users'][0]['login'] );
		$this->assertSame( 'editor', $recommendations['users'][0]['proposed'] );

		$usage = $abilities->get_user_usage( array( 'user' => 'pat' ) );
		$this->assertSame( 'edit_others_posts', $usage['capabilities'][0]['name'] );
		$this->assertTrue( $usage['capabilities'][0]['in_window'] );
		$this->assertSame( 404, $abilities->get_user_usage( array( 'user' => 'ghost' ) )->get_error_data()['status'] );
		$this->assertSame( array( 'administrator' ), $this->users[5]->roles );
	}

	public function test_while_learning_the_recommendations_are_empty(): void {
		$this->tracking_started( 1 );
		list( $abilities ) = $this->parts();

		$recommendations = $abilities->get_recommendations();
		$this->assertTrue( $recommendations['learning'] );
		$this->assertSame( array(), $recommendations['users'] );
	}

	public function test_unused_capabilities_say_who_they_belong_to_for_agents(): void {
		list( $abilities ) = $this->parts();
		$this->options[ Report::OPTION ] = array(
			'format' => Report::FORMAT,
			'status' => 'done',
			'built'  => time(),
			'roles'  => array(
				array( 'role' => 'shop_editor', 'cap' => 'manage_woocommerce', 'users' => 1, 'owner' => array( 'type' => 'plugin', 'id' => 'woocommerce/woocommerce.php', 'name' => 'WooCommerce', 'active' => true ) ),
				array( 'role' => 'shop_editor', 'cap' => 'old_cap', 'users' => 1, 'owner' => null ),
			),
		);

		$this->assertSame(
			array(
				array( 'role' => 'shop_editor', 'cap' => 'manage_woocommerce', 'users' => 1, 'owner' => 'WooCommerce', 'owner_active' => true ),
				array( 'role' => 'shop_editor', 'cap' => 'old_cap', 'users' => 1, 'owner' => '', 'owner_active' => false ),
			),
			$abilities->get_recommendations()['roles']
		);
	}

	public function test_someone_who_may_not_edit_an_account_gets_no_details_about_it(): void {
		list( $abilities ) = $this->parts();
		$this->no_access = array( 5 );

		$this->assertSame( array(), $abilities->get_recommendations()['users'] );

		$usage = $abilities->get_user_usage( array( 'user' => 'pat' ) );
		$this->assertSame( 403, $usage->get_error_data()['status'] );

		$abilities->register_abilities();
		$this->assertFalse( call_user_func( $this->registered['role-right-sizer/get-user-usage']['permission_callback'], array( 'user' => 'pat' ) ) );
		$this->assertTrue( call_user_func( $this->registered['role-right-sizer/get-user-usage']['permission_callback'], array( 'user' => 'admin' ) ) );
	}

	public function test_the_change_log_ability_leaves_out_accounts_the_viewer_may_not_see(): void {
		list( $abilities, , , , , , $applier ) = $this->parts();
		$applier->apply_many( array( 5 ), array() );

		$this->assertCount( 1, $abilities->get_changes( array() )['changes'] );
		$this->assertSame( 'downgrade', $abilities->get_changes( array() )['changes'][0]['kind'] );

		$this->no_access = array( 5 );
		$this->assertSame( array(), $abilities->get_changes( array() )['changes'] );
	}

	public function test_trials_of_accounts_the_viewer_may_not_manage_stay_out_of_reach(): void {
		list( $abilities, , , , $trials ) = $this->parts();
		$trials->start( 5 );

		$this->assertCount( 1, $abilities->list_trials( array( 'status' => 'open' ) )['trials'] );
		$this->assertSame( array(), $abilities->list_trials( array( 'status' => 'kept' ) )['trials'] );

		$this->no_access = array( 5 );
		$this->assertSame( array(), $abilities->list_trials( array() )['trials'] );
	}

	public function test_the_exporter_and_eraser_cover_trials(): void {
		list( $abilities, $privacy, , , $trials ) = $this->parts();
		$this->add_user( 1, array( 'administrator' ), array( 'user_login' => 'admin', 'user_email' => 'admin@example.com' ) );
		$this->users[5]->user_email = 'pat@example.com';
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
		$trial = $trials->start( 5 );
		$trials->add_denials( $trial['id'], array( array( 'key' => 'screen:plugins.php', 'kind' => 'screen', 'label' => 'Tried to open Plugins', 'cap' => 'activate_plugins' ) ) );

		$export = $privacy->export( 'pat@example.com' );
		$groups = array_column( $export['data'], 'group_id' );
		$this->assertContains( 'role-right-sizer-trials', $groups );
		$values = array();
		foreach ( $export['data'] as $item ) {
			foreach ( $item['data'] as $row ) {
				$values[] = $row['value'];
			}
		}
		$this->assertContains( 'Tried to open Plugins (1 time)', $values );

		$privacy->erase( 'pat@example.com' );
		$this->assertSame( array(), $trials->all() );
		$this->assertNotNull( $abilities );
	}

	public function test_the_exporter_and_eraser_cover_access_reviews(): void {
		list( $abilities, $privacy, , , , $reviews ) = $this->parts();
		$this->current_user = 1;
		$review             = $reviews->start( 'Q4' );
		$reviews->decide( $review['id'], 5, 'keep', '', 'Needs it' );

		$groups = array_column( $privacy->export( 'pat@example.com' )['data'], 'group_id' );
		$this->assertContains( 'role-right-sizer-reviews', $groups );

		$this->assertTrue( $privacy->erase( 'pat@example.com' )['items_removed'] );
		$this->assertNotContains( 'role-right-sizer-reviews', array_column( $privacy->export( 'pat@example.com' )['data'], 'group_id' ) );
	}

	public function test_the_review_abilities_only_list_and_export(): void {
		list( $abilities, , , , , $reviews ) = $this->parts();
		$this->current_user = 1;
		$review             = $reviews->start( 'Q4' );

		$listed = $abilities->list_reviews( array( 'status' => 'open' ) );
		$this->assertSame( 'Q4', $listed['reviews'][0]['name'] );
		$this->assertSame( array(), $abilities->list_reviews( array( 'status' => 'finished' ) )['reviews'] );

		$this->assertSame( 'csv', $abilities->export_review( array( 'review_id' => $review['id'] ) )['format'] );
		$this->assertSame( 'html', $abilities->export_review( array( 'review_id' => $review['id'], 'format' => 'html' ) )['format'] );
		$this->assertSame( 'role_right_sizer_review_not_found', $abilities->export_review( array( 'review_id' => 99 ) )->get_error_code() );
	}
}
