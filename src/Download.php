<?php
/**
 * Sends a file to the browser.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads and printable reports. Writes to the output stream, so nothing
 * here is echoed as page markup.
 */
final class Download {

	/**
	 * Sends the headers of a file.
	 *
	 * @param string $type     Content type, such as `text/csv`.
	 * @param string $filename File name for a download. Empty to show it in the browser.
	 */
	public static function start( string $type, string $filename = '' ): void {
		nocache_headers();
		header( 'Content-Type: ' . $type . '; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( '' !== $filename ) {
			header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );
		}
	}

	/**
	 * Writes a piece of the file.
	 *
	 * The caller builds the text: CSV from quoted cells, HTML from escaped parts.
	 *
	 * @param string $chunk The text.
	 */
	public static function write( string $chunk ): void {
		file_put_contents( 'php://output', $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- The output stream, not a file on disk.
	}
}
