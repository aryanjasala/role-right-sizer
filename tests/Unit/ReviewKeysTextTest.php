<?php
/**
 * Tests for the keys column of the printable review report.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Reviews;
use Brain\Monkey\Functions;

final class ReviewKeysTextTest extends PluginTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'number_format_i18n' )->alias(
			static function ( $number ) {
				return (string) $number;
			}
		);
	}

	public function test_it_is_empty_when_the_review_did_not_record_keys(): void {
		$this->assertSame( '', Reviews::keys_text( array( 'keys' => array(), 'revoked' => null ) ) );
	}

	public function test_it_counts_keys_and_names_the_last_use(): void {
		$text = Reviews::keys_text(
			array(
				'keys'    => array(
					'passwords' => 2,
					'sessions'  => 1,
					'last_used' => 1700000000,
				),
				'revoked' => null,
			)
		);

		$this->assertStringContainsString( '2 application passwords, 1 sessions', $text );
		$this->assertStringContainsString( 'Last key use 2023-11-14', $text );
	}

	public function test_it_says_what_was_revoked(): void {
		$text = Reviews::keys_text(
			array(
				'keys'    => array(
					'passwords' => 1,
					'sessions'  => 0,
				),
				'revoked' => array(
					'time'      => 1700000000,
					'passwords' => 1,
					'sessions'  => 3,
				),
			)
		);

		$this->assertStringContainsString( 'Revoked 2023-11-14', $text );
		$this->assertStringContainsString( '1 application passwords, 3 sessions', $text );
	}
}
