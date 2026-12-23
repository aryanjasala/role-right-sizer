<?php
/**
 * Alerts for access that grew outside Role Right-Sizer.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

use AryanX\Axle\RoleRightSizer\Admin\Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Notices when someone becomes an administrator, an account is given a
 * capability, or a role gains one, by anything other than Role Right-Sizer.
 *
 * An event is an array:
 *
 * - `id`, `time`, `type` (`admin_gained`, `cap_gained`, `role_cap_gained`), `status` (`new`, `dismissed`, `undone`)
 * - `user_id`, `login`, `role`, `caps`: who or what grew, and with what
 * - `before`: the account's roles before an `admin_gained` event
 * - `by`: the user who did it (0 when not known), `source`: `user`, `wp-cli`, `cron`, `plugin:<folder>` or `unknown`
 *
 * Changes made by this plugin (apply, trial, review, Undo, a fix) are not
 * events, and neither are the changes Axle Elevate makes when it lends a role.
 * Capabilities a role gains while a plugin is being activated or updated are
 * not events either. Events are kept for 90 days.
 */
final class Alerts implements Service {

	public const OPTION = 'role_right_sizer_alerts';

	/**
	 * Applies and undoes changes.
	 *
	 * @var Applier
	 */
	private Applier $applier;

	/**
	 * Events found in this request, saved on shutdown.
	 *
	 * @var array[]
	 */
	private array $pending = array();

	/**
	 * Whether Role Right-Sizer itself changed something in this request.
	 *
	 * @var bool
	 */
	private bool $own = false;

	/**
	 * Whether the shutdown hook is set.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Builds the service.
	 *
	 * @param Applier $applier Applies and undoes changes.
	 */
	public function __construct( Applier $applier ) {
		$this->applier = $applier;
	}

	/**
	 * Adds the hooks.
	 */
	public function register(): void {
		add_action( 'update_user_meta', array( $this, 'user_meta_updated' ), 10, 4 );
		add_action( 'added_user_meta', array( $this, 'user_meta_added' ), 10, 4 );
		add_action( 'updated_option', array( $this, 'option_updated' ), 10, 3 );
		add_action( 'role_right_sizer_before_apply', array( $this, 'own_change' ) );
		add_action( 'role_right_sizer_undone', array( $this, 'own_change' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Role Right-Sizer is changing something, so what the request changes is not an outside change.
	 */
	public function own_change(): void {
		$this->own = true;
	}

	/**
	 * An account's roles and capabilities are about to change.
	 *
	 * @param mixed $meta_id  Meta ID.
	 * @param mixed $user_id  User ID.
	 * @param mixed $key      Meta key.
	 * @param mixed $value    New value.
	 */
	public function user_meta_updated( $meta_id, $user_id, $key, $value ): void {
		if ( self::capabilities_key() !== $key ) {
			return;
		}

		$this->compare( (int) $user_id, self::flags( get_user_meta( (int) $user_id, $key, true ) ), self::flags( $value ) );
	}

	/**
	 * An account was given its roles and capabilities for the first time.
	 *
	 * @param mixed $meta_id Meta ID.
	 * @param mixed $user_id User ID.
	 * @param mixed $key     Meta key.
	 * @param mixed $value   Value.
	 */
	public function user_meta_added( $meta_id, $user_id, $key, $value ): void {
		if ( self::capabilities_key() === $key ) {
			$this->compare( (int) $user_id, array(), self::flags( $value ) );
		}
	}

	/**
	 * The roles option changed.
	 *
	 * @param mixed $option Option name.
	 * @param mixed $old    Old value.
	 * @param mixed $value  New value.
	 */
	public function option_updated( $option, $old, $value ): void {
		if ( CapabilityHistory::roles_option() !== $option || ! is_array( $old ) || ! is_array( $value ) ) {
			return;
		}

		$before = CapabilityHistory::granted_by_role( $old );
		foreach ( CapabilityHistory::granted_by_role( $value ) as $role => $caps ) {
			if ( ! isset( $before[ $role ] ) ) {
				continue;
			}
			$added = array_values( array_diff( $caps, $before[ $role ] ) );
			if ( $added && ! self::installing() ) {
				$this->found(
					array(
						'type' => 'role_cap_gained',
						'role' => (string) $role,
						'caps' => $added,
					)
				);
			}
		}
	}

	/**
	 * Every event, newest first.
	 *
	 * @return array[]
	 */
	public function all(): array {
		$items = get_option( self::OPTION, array() );

		return is_array( $items ) ? array_values( array_filter( $items, 'is_array' ) ) : array();
	}

	/**
	 * Events nobody dealt with yet, for the accounts the current user may see.
	 *
	 * @return array[]
	 */
	public function open(): array {
		return array_values(
			array_filter(
				$this->all(),
				static function ( array $event ): bool {
					return 'new' === $event['status'] && ( empty( $event['user_id'] ) || Access::can_view_user( (int) $event['user_id'] ) );
				}
			)
		);
	}

	/**
	 * One event.
	 *
	 * @param int $id Event ID.
	 * @return array|null
	 */
	public function get( int $id ): ?array {
		foreach ( $this->all() as $event ) {
			if ( (int) $event['id'] === $id ) {
				return $event;
			}
		}

		return null;
	}

	/**
	 * Marks an event as seen.
	 *
	 * @param int $id Event ID.
	 * @return bool Whether there was an open event.
	 */
	public function dismiss( int $id ): bool {
		$event = $this->get( $id );
		if ( $event && ! empty( $event['user_id'] ) && ! Access::can_view_user( (int) $event['user_id'] ) ) {
			return false;
		}

		return $this->set_status( $id, 'dismissed' );
	}

	/**
	 * Takes what an outside change gave away again, with the change log and its Undo.
	 *
	 * A new administrator goes back to the roles the account had before. A capability given
	 * to the account is taken away, each one in the same batch. Only for an open alert.
	 *
	 * @param int $id Event ID.
	 * @return array|\WP_Error The change (the first one, for a capability alert with several), or why it was refused.
	 */
	public function put_back( int $id ) {
		$event = $this->get( $id );
		if ( ! $event || 'new' !== $event['status'] ) {
			return new \WP_Error( 'role_right_sizer_alert_gone', __( 'That alert is already dealt with.', 'role-right-sizer' ) );
		}
		if ( ! in_array( $event['type'], array( 'admin_gained', 'cap_gained' ), true ) ) {
			return new \WP_Error( 'role_right_sizer_alert_type', __( 'Only a new administrator or a capability given to an account can be put back from here.', 'role-right-sizer' ) );
		}
		if ( ! Access::can_view_user( (int) $event['user_id'] ) ) {
			return new \WP_Error( 'role_right_sizer_forbidden', __( 'Sorry, you are not allowed to change this user\'s role.', 'role-right-sizer' ) );
		}

		if ( 'cap_gained' === $event['type'] ) {
			$change = $this->take_back_caps( $event );
		} else {
			$before = array_values( array_diff( (array) $event['before'], Recommender::protected_roles() ) );
			$change = $this->applier->apply_role( (int) $event['user_id'], (string) ( $before[0] ?? '' ), 0, 'alert' );
		}
		if ( is_wp_error( $change ) ) {
			return $change;
		}

		$this->set_status( $id, 'undone' );

		return $change;
	}

	/**
	 * Whether an alert can be put back: a new administrator, or a capability the account still holds.
	 *
	 * @param array $event The event.
	 * @return bool
	 */
	public static function can_put_back( array $event ): bool {
		if ( 'admin_gained' === $event['type'] ) {
			return true;
		}
		if ( 'cap_gained' !== $event['type'] ) {
			return false;
		}
		$user = get_userdata( (int) $event['user_id'] );

		return $user instanceof \WP_User && array() !== array_filter(
			(array) $event['caps'],
			static function ( $cap ) use ( $user ): bool {
				return ! empty( $user->caps[ (string) $cap ] );
			}
		);
	}

	/**
	 * Takes the capabilities of an alert away, the ones the account still holds directly.
	 *
	 * @param array $event The event.
	 * @return array|\WP_Error The first change, or why none could be made.
	 */
	private function take_back_caps( array $event ) {
		$first = null;
		$error = null;
		$batch = 0;
		foreach ( (array) $event['caps'] as $cap ) {
			$change = $this->applier->apply_revoke_cap( (int) $event['user_id'], (string) $cap, $batch );
			if ( is_wp_error( $change ) ) {
				$error = $error ?? $change;
				continue;
			}
			$batch = (int) $change['batch'];
			$first = $first ?? $change;
		}

		return $first ?? $error ?? new \WP_Error( 'role_right_sizer_nothing', __( 'There is nothing to change for this user.', 'role-right-sizer' ) );
	}

	/**
	 * Adds the exporter to Tools > Export Personal Data.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return mixed
	 */
	public function add_exporter( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters['role-right-sizer-alerts'] = array(
				'exporter_friendly_name' => __( 'Role Right-Sizer alerts', 'role-right-sizer' ),
				'callback'               => array( $this, 'export' ),
			);
		}

		return $exporters;
	}

	/**
	 * Adds the eraser to Tools > Erase Personal Data.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return mixed
	 */
	public function add_eraser( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers['role-right-sizer-alerts'] = array(
				'eraser_friendly_name' => __( 'Role Right-Sizer alerts', 'role-right-sizer' ),
				'callback'             => array( $this, 'erase' ),
			);
		}

		return $erasers;
	}

	/**
	 * Personal data exporter: alerts about the account.
	 *
	 * @param mixed $email Email address.
	 * @return array{data: array, done: bool}
	 */
	public function export( $email ): array {
		$user = get_user_by( 'email', (string) $email );
		$data = array();
		foreach ( $user ? $this->all() : array() as $event ) {
			if ( (int) ( $event['user_id'] ?? 0 ) !== $user->ID && (int) $event['by'] !== $user->ID ) {
				continue;
			}
			$data[] = array(
				'group_id'    => 'role-right-sizer-alerts',
				'group_label' => __( 'Access alerts', 'role-right-sizer' ),
				'item_id'     => 'role-right-sizer-alert-' . $event['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'role-right-sizer' ),
						'value' => gmdate( 'Y-m-d H:i', (int) $event['time'] ) . ' UTC',
					),
					array(
						'name'  => __( 'What happened', 'role-right-sizer' ),
						'value' => self::describe( $event ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Personal data eraser: alerts about the account.
	 *
	 * @param mixed $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email ): array {
		$user    = get_user_by( 'email', (string) $email );
		$removed = false;
		if ( $user ) {
			$all  = $this->all();
			$keep = array_values(
				array_filter(
					$all,
					static function ( array $event ) use ( $user ): bool {
						return (int) ( $event['user_id'] ?? 0 ) !== $user->ID && (int) $event['by'] !== $user->ID;
					}
				)
			);
			if ( count( $keep ) !== count( $all ) ) {
				$removed = true;
				update_option( self::OPTION, $keep, false );
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * A line that says what an event was.
	 *
	 * @param array $event The event.
	 * @return string
	 */
	public static function describe( array $event ): string {
		$caps = implode( ', ', (array) $event['caps'] );
		switch ( $event['type'] ) {
			case 'admin_gained':
				/* translators: 1: user login, 2: role. */
				return sprintf( __( '%1$s became %2$s', 'role-right-sizer' ), $event['login'], $caps );
			case 'cap_gained':
				/* translators: 1: user login, 2: capabilities. */
				return sprintf( __( '%1$s was given %2$s', 'role-right-sizer' ), $event['login'], $caps );
			default:
				/* translators: 1: role, 2: capabilities. */
				return sprintf( __( 'The %1$s role gained %2$s', 'role-right-sizer' ), $event['role'], $caps );
		}
	}

	/**
	 * Names who did it, from an event.
	 *
	 * @param array $event The event.
	 * @return string
	 */
	public static function source_label( array $event ): string {
		$by = (int) $event['by'] ? get_userdata( (int) $event['by'] ) : false;
		if ( 0 === strpos( (string) $event['source'], 'plugin:' ) ) {
			/* translators: %s: plugin folder. */
			return sprintf( __( 'the plugin %s', 'role-right-sizer' ), substr( (string) $event['source'], 7 ) );
		}
		if ( 'wp-cli' === $event['source'] ) {
			return __( 'WP-CLI', 'role-right-sizer' );
		}
		if ( 'cron' === $event['source'] ) {
			return __( 'a scheduled task', 'role-right-sizer' );
		}

		return $by ? $by->user_login : __( 'someone not known', 'role-right-sizer' );
	}

	/**
	 * Writes the events found in this request and sends one email about them.
	 */
	public function flush(): void {
		$pending       = $this->pending;
		$this->pending = array();
		$this->queued  = false;
		if ( ! $pending || $this->own ) {
			return;
		}

		$items = $this->all();
		$next  = 1;
		foreach ( $items as $item ) {
			$next = max( $next, (int) $item['id'] + 1 );
		}
		foreach ( $pending as $event ) {
			$event['id'] = $next++;
			array_unshift( $items, $event );
			/**
			 * Fires when access grew outside Role Right-Sizer and the event was saved.
			 *
			 * @param array $event The event: `id`, `time`, `type`, `user_id`, `login`, `role`, `caps`, `before`, `by`, `source`.
			 */
			do_action( 'role_right_sizer_alert', $event );
		}

		/**
		 * Filters how many days alerts are kept.
		 *
		 * @param int $days Default 90.
		 */
		$days  = Settings::clamp( apply_filters( 'role_right_sizer_alert_keep_days', 90 ), 90, 1, 3650 );
		$items = array_slice(
			array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $days ): bool {
						return (int) $item['time'] >= time() - $days * DAY_IN_SECONDS;
					}
				)
			),
			0,
			200
		);
		update_option( self::OPTION, $items, false );

		$this->mail( $pending );
	}

	/**
	 * Compares an account's roles and capabilities before and after.
	 *
	 * @param int                $user_id User ID.
	 * @param array<string,bool> $before  Granted before.
	 * @param array<string,bool> $after   Granted after.
	 */
	private function compare( int $user_id, array $before, array $after ): void {
		$added = array_values( array_diff( array_keys( $after ), array_keys( $before ) ) );
		if ( ! $added ) {
			return;
		}

		$roles = array_keys( (array) wp_roles()->roles );
		$admin = array_values( array_intersect( $added, Recommender::protected_roles() ) );
		$had   = array_values( array_intersect( array_keys( $before ), Recommender::protected_roles() ) );
		if ( $admin && ! $had ) {
			$this->found(
				array(
					'type'    => 'admin_gained',
					'user_id' => $user_id,
					'caps'    => $admin,
					'before'  => array_values( array_intersect( array_keys( $before ), $roles ) ),
				)
			);
		}

		$caps = array_values( array_diff( $added, $roles ) );
		if ( $caps ) {
			$this->found(
				array(
					'type'    => 'cap_gained',
					'user_id' => $user_id,
					'caps'    => $caps,
				)
			);
		}
	}

	/**
	 * Notes an event for this request, unless it should not be one.
	 *
	 * @param array $event What grew.
	 */
	private function found( array $event ): void {
		$folder = CapabilityHistory::caller();
		$cli    = defined( 'WP_CLI' ) && WP_CLI;
		$user   = ! empty( $event['user_id'] ) ? get_userdata( (int) $event['user_id'] ) : false;

		$event += array(
			'id'      => 0,
			'time'    => time(),
			'status'  => 'new',
			'user_id' => 0,
			'login'   => $user instanceof \WP_User ? $user->user_login : '',
			'role'    => '',
			'before'  => array(),
			'by'      => get_current_user_id(),
		);
		if ( '' !== $folder ) {
			$event['source'] = 'plugin:' . $folder;
		} elseif ( $cli ) {
			$event['source'] = 'wp-cli';
		} elseif ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			$event['source'] = 'cron';
		} else {
			$event['source'] = $event['by'] ? 'user' : 'unknown';
		}

		// Axle Elevate lends and takes back roles on purpose.
		$ignore = 0 === strpos( $folder, 'axle-elevate' );

		/**
		 * Filters whether an outside change in access is left out of the alerts.
		 *
		 * @param bool  $ignore Default true for Axle Elevate and false otherwise.
		 * @param array $event  The event, see the Alerts class.
		 */
		if ( apply_filters( 'role_right_sizer_alert_ignore', $ignore, $event ) ) {
			return;
		}

		$this->pending[] = $event;
		if ( ! $this->queued ) {
			$this->queued = true;
			add_action( 'shutdown', array( $this, 'flush' ) );
		}
	}

	/**
	 * Emails the people who should know.
	 *
	 * @param array[] $events Events just saved.
	 */
	private function mail( array $events ): void {
		/**
		 * Filters who gets an email when access grew outside Role Right-Sizer.
		 *
		 * @param string[] $recipients Default the site admin email. Return an empty array to send no email.
		 */
		$recipients = Settings::strings( apply_filters( 'role_right_sizer_alert_recipients', array( (string) get_option( 'admin_email' ) ) ) );
		$recipients = array_values( array_filter( $recipients, 'is_email' ) );
		if ( ! $recipients ) {
			return;
		}

		$lines = array();
		foreach ( $events as $event ) {
			/* translators: 1: what happened, 2: who did it. */
			$lines[] = sprintf( __( '- %1$s, by %2$s', 'role-right-sizer' ), self::describe( $event ), self::source_label( $event ) );
		}
		$subject = sprintf(
			/* translators: %s: site name. */
			__( '[%s] Access grew outside Role Right-Sizer', 'role-right-sizer' ),
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$body = __( 'These changes were made by something other than Role Right-Sizer:', 'role-right-sizer' ) . "\n\n" . implode( "\n", $lines ) . "\n\n" . sprintf(
			/* translators: %s: link. */
			__( 'Review them, and put a new administrator back, here: %s', 'role-right-sizer' ),
			Screen::url( array( 'tab' => 'changes' ) )
		);

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_mail_wp_mail -- One email per request that found something, to the site admin.
		wp_mail( $recipients, $subject, $body );
	}

	/**
	 * Sets the status of an open event.
	 *
	 * @param int    $id     Event ID.
	 * @param string $status New status.
	 * @return bool Whether an open event was found.
	 */
	private function set_status( int $id, string $status ): bool {
		$items = $this->all();
		foreach ( $items as $index => $event ) {
			if ( (int) $event['id'] === $id && 'new' === $event['status'] ) {
				$items[ $index ]['status'] = $status;
				update_option( self::OPTION, $items, false );

				return true;
			}
		}

		return false;
	}

	/**
	 * Name of the user meta core keeps an account's roles and capabilities in, on this site.
	 *
	 * @return string
	 */
	private static function capabilities_key(): string {
		global $wpdb;

		return ( is_object( $wpdb ) && method_exists( $wpdb, 'get_blog_prefix' ) ? (string) $wpdb->get_blog_prefix() : 'wp_' ) . 'capabilities';
	}

	/**
	 * The names that are granted in a capabilities value.
	 *
	 * @param mixed $value Meta value.
	 * @return array<string, bool>
	 */
	private static function flags( $value ): array {
		return is_array( $value ) ? array_filter( $value ) : array();
	}

	/**
	 * Whether a plugin, theme or core is being installed, activated or updated.
	 *
	 * @return bool
	 */
	private static function installing(): bool {
		return ( function_exists( 'wp_installing' ) && wp_installing() )
			|| doing_action( 'activate_plugin' )
			|| doing_action( 'activated_plugin' )
			|| doing_action( 'upgrader_process_complete' )
			|| doing_action( 'switch_theme' );
	}
}
