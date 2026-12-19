<?php
/**
 * `wp role-right-sizer impact` command.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Cli;

use AryanX\Axle\RoleRightSizer\Impact;

defined( 'ABSPATH' ) || exit;

/**
 * Shows who would lose a capability if a role gave it up.
 */
final class ImpactCommand {

	/**
	 * The preview.
	 *
	 * @var Impact
	 */
	private Impact $impact;

	/**
	 * Builds the command.
	 *
	 * @param Impact $impact The preview.
	 */
	public function __construct( Impact $impact ) {
		$this->impact = $impact;
	}

	/**
	 * Lists the people with a role, when each last used a capability and who would lose it. Changes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <role>
	 * : Role name, for example author.
	 *
	 * <capability>
	 * : Capability, for example upload_files.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp role-right-sizer impact author upload_files
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$result = $this->impact->for_role_cap( (string) $args[0], (string) $args[1] );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		if ( ! $result['has_cap'] ) {
			\WP_CLI::warning( sprintf( 'The %s role does not have %s now.', $result['role'], $result['cap'] ) );
		}

		$rows = array();
		foreach ( $result['people'] as $person ) {
			$rows[] = array(
				'user'      => $person['login'],
				'last_used' => $person['last_used'] ? gmdate( 'Y-m-d H:i', $person['last_used'] ) : 'never',
				'uses'      => $person['count'],
				'lent_last' => $person['lent_last'] ? gmdate( 'Y-m-d H:i', $person['lent_last'] ) : '',
				'outcome'   => $person['keeps'] ? 'keeps it another way' : 'loses it',
			);
		}
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		\WP_CLI\Utils\format_items( $format, $rows, array( 'user', 'last_used', 'uses', 'lent_last', 'outcome' ) );

		if ( 'table' !== $format ) {
			return;
		}

		\WP_CLI::log(
			sprintf(
				'%d of %d people lose it, %d of them used it in the last %d days.%s',
				$result['would_lose'],
				$result['total'],
				$result['used_recent'],
				$result['window'],
				$result['truncated'] ? ' The list stopped at the limit.' : ''
			)
		);
	}
}
