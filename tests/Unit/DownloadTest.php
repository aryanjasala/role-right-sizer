<?php
/**
 * Tests for the download helper.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Tests\Unit;

use AryanX\Axle\RoleRightSizer\Download;

final class DownloadTest extends PluginTestCase {

	public function test_it_writes_each_chunk_to_the_output_in_order(): void {
		ob_start();
		Download::write( "\"a\",\"b\"\r\n" );
		Download::write( "\"c\",\"d\"\r\n" );
		$out = (string) ob_get_clean();

		$this->assertSame( "\"a\",\"b\"\r\n\"c\",\"d\"\r\n", $out );
	}

	public function test_markup_is_passed_through_as_it_is(): void {
		ob_start();
		Download::write( '<p class="note">Report</p>' );

		$this->assertSame( '<p class="note">Report</p>', (string) ob_get_clean() );
	}
}
