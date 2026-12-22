<?php
/**
 * `wp role-right-sizer alerts` commands.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Cli;

use AryanX\Axle\RoleRightSizer\Alerts;

defined( 'ABSPATH' ) || exit;

/**
 * Lists access that grew outside Role Right-Sizer, and deals with it.
 */
final class AlertsCommand {

	/**
	 * The alerts.
	 *
	 * @var Alerts
	 */
	private Alerts $alerts;

	/**
	 * Builds the command.
	 *
	 * @param Alerts $alerts The alerts.
	 */
	public function __construct( Alerts $alerts ) {
		$this->alerts = $alerts;
	}

	/**
	 * Lists the alerts nobody dealt with yet.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Include alerts that were dismissed or put back.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function list( array $args, array $assoc_args ): void {
		$rows = array();
		foreach ( empty( $assoc_args['all'] ) ? $this->alerts->open() : $this->alerts->all() as $event ) {
			$rows[] = array(
				'id'     => $event['id'],
				'when'   => gmdate( 'Y-m-d H:i', (int) $event['time'] ),
				'what'   => Alerts::describe( $event ),
				'by'     => Alerts::source_label( $event ),
				'status' => $event['status'],
			);
		}

		\WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'id', 'when', 'what', 'by', 'status' ) );
	}

	/**
	 * Marks an alert as seen.
	 *
	 * ## OPTIONS
	 *
	 * <alert>
	 * : Alert ID.
	 *
	 * @param array $args Positional arguments.
	 */
	public function dismiss( array $args ): void {
		if ( ! $this->alerts->dismiss( (int) $args[0] ) ) {
			\WP_CLI::error( 'That alert does not exist or is already dealt with.' );
		}
		\WP_CLI::success( 'Dismissed.' );
	}

	/**
	 * Takes a new administrator role away and gives back the roles the account had, or takes a capability given to the account away.
	 *
	 * ## OPTIONS
	 *
	 * <alert>
	 * : Alert ID.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @subcommand put-back
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function put_back( array $args, array $assoc_args ): void {
		\WP_CLI::confirm( 'Take this access away from the account?', $assoc_args );
		$change = $this->alerts->put_back( (int) $args[0] );
		if ( is_wp_error( $change ) ) {
			\WP_CLI::error( $change->get_error_message() );
		}
		\WP_CLI::success( sprintf( 'Put back. Change %d is in the log, and Undo reverses it.', $change['id'] ) );
	}
}
