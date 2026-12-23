<?php
/**
 * Tests for the impact preview of taking a capability off a role.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\CapabilityHistory;
use AryanX\Axle\RoleRightSizer\Impact;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Usage\Store;
use Brain\Monkey\Filters;

final class ImpactTest extends PluginTestCase {

	private function impact(): Impact {
		$settings = new Settings();

		return new Impact( $settings, new Store(), new CapabilityHistory( $settings ) );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->tracking_started( 60 );
		$this->current_user = 1;
		$this->add_user( 1, array( 'administrator' ) );
	}

	public function test_it_names_the_people_who_lose_the_capability_and_when_they_last_used_it(): void {
		$this->add_user( 2, array( 'author' ) );
		$this->add_user( 3, array( 'author' ) );
		$this->used( 2, array( 'upload_files' => 3 ) );
		$this->had( 'author', array( 'upload_files' ), 30, 'some-plugin' );

		$result = $this->impact()->for_role_cap( 'author', 'upload_files' );

		$this->assertTrue( $result['has_cap'] );
		$this->assertSame( 2, $result['total'] );
		$this->assertSame( 2, $result['would_lose'] );
		$this->assertSame( 1, $result['used_recent'] );
		$this->assertSame( 'some-plugin', $result['added_by'] );
		$this->assertSame( 2, $result['people'][0]['user_id'] );
		$this->assertGreaterThan( 0, $result['people'][0]['last_used'] );
		$this->assertSame( 0, $result['people'][1]['last_used'] );
	}

	public function test_a_person_who_holds_it_another_way_keeps_it(): void {
		$this->add_user( 2, array( 'author', 'editor' ) );
		$this->add_user( 3, array( 'author' ), array( 'caps' => array( 'upload_files' => true ) ) );
		$this->add_user( 4, array( 'author' ) );

		$result = $this->impact()->for_role_cap( 'author', 'upload_files' );

		$this->assertSame( 3, $result['total'] );
		$this->assertSame( 1, $result['would_lose'] );
		$kept = array_column( array_filter( $result['people'], static fn( $p ) => $p['keeps'] ), 'user_id' );
		sort( $kept );
		$this->assertSame( array( 2, 3 ), $kept );
	}

	public function test_it_never_lists_accounts_the_current_user_may_not_see(): void {
		$this->add_user( 2, array( 'author' ) );
		$this->add_user( 3, array( 'author' ) );
		$this->no_access = array( 3 );

		$result = $this->impact()->for_role_cap( 'author', 'upload_files' );

		$this->assertSame( 1, $result['total'] );
		$this->assertSame( array( 2 ), array_column( $result['people'], 'user_id' ) );
	}

	public function test_use_while_lent_access_is_shown_apart(): void {
		$this->add_user( 2, array( 'author' ) );
		$this->meta[2]['wp_role_right_sizer_elevated_usage'] = array( 'upload_files' => array( time() - 100, time() - 100, 1 ) );

		$result = $this->impact()->for_role_cap( 'author', 'upload_files' );

		$this->assertSame( 0, $result['people'][0]['last_used'] );
		$this->assertGreaterThan( 0, $result['people'][0]['lent_last'] );
	}

	public function test_the_list_stops_at_the_limit_and_says_so(): void {
		Filters\expectApplied( 'role_right_sizer_impact_limit' )->andReturn( 1 );
		$this->add_user( 2, array( 'author' ) );
		$this->add_user( 3, array( 'author' ) );

		$result = $this->impact()->for_role_cap( 'author', 'upload_files' );

		$this->assertTrue( $result['truncated'] );
		$this->assertCount( 1, $result['people'] );
	}

	public function test_an_unknown_role_is_refused(): void {
		$this->assertSame( 'role_right_sizer_impact_role', $this->impact()->for_role_cap( 'nope', 'x' )->get_error_code() );
		$this->assertSame( 'role_right_sizer_impact_cap', $this->impact()->for_role_cap( 'author', '' )->get_error_code() );
	}
}
