<?php
/**
 * Application passwords and login sessions of an account.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and revokes the keys that let someone in without the password form:
 * application passwords and logged-in sessions.
 *
 * Revoking cannot be undone: a revoked application password is gone and the
 * person has to make a new one, and a destroyed session means signing in again.
 */
final class Keys {

	/**
	 * A short account of an account's keys, small enough to keep in a review.
	 *
	 * @param int $user_id User ID.
	 * @return array{passwords: int, last_used: int, last_ip: string, sessions: int, latest_login: int}
	 */
	public static function summary( int $user_id ): array {
		$last      = 0;
		$last_ip   = '';
		$passwords = self::passwords( $user_id );
		foreach ( $passwords as $item ) {
			if ( (int) $item['last_used'] >= $last && (int) $item['last_used'] > 0 ) {
				$last    = (int) $item['last_used'];
				$last_ip = (string) $item['last_ip'];
			}
		}
		$latest   = 0;
		$sessions = self::sessions( $user_id );
		foreach ( $sessions as $item ) {
			$latest = max( $latest, (int) $item['login'] );
		}

		return array(
			'passwords'    => count( $passwords ),
			'last_used'    => $last,
			'last_ip'      => $last_ip,
			'sessions'     => count( $sessions ),
			'latest_login' => $latest,
		);
	}

	/**
	 * The application passwords of an account, newest first. Never the password itself.
	 *
	 * @param int $user_id User ID.
	 * @return array[] Each `uuid`, `name`, `created`, `last_used`, `last_ip`.
	 */
	public static function passwords( int $user_id ): array {
		if ( ! class_exists( '\WP_Application_Passwords' ) ) {
			return array();
		}

		$found = array();
		foreach ( (array) \WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			$found[] = array(
				'uuid'      => $item['uuid'],
				'name'      => $item['name'],
				'created'   => $item['created'],
				'last_used' => (int) ( $item['last_used'] ?? 0 ),
				'last_ip'   => (string) ( $item['last_ip'] ?? '' ),
			);
		}
		usort(
			$found,
			static function ( array $a, array $b ): int {
				return $b['created'] <=> $a['created'];
			}
		);

		return $found;
	}

	/**
	 * The login sessions of an account that have not expired, newest first.
	 *
	 * @param int $user_id User ID.
	 * @return array[] Each `login`, `expiration`, `ip`, `agent`.
	 */
	public static function sessions( int $user_id ): array {
		if ( ! class_exists( '\WP_Session_Tokens' ) ) {
			return array();
		}

		$found = array();
		foreach ( (array) \WP_Session_Tokens::get_instance( $user_id )->get_all() as $item ) {
			$found[] = array(
				'login'      => (int) ( $item['login'] ?? 0 ),
				'expiration' => (int) ( $item['expiration'] ?? 0 ),
				'ip'         => (string) ( $item['ip'] ?? '' ),
				'agent'      => substr( (string) ( $item['ua'] ?? '' ), 0, 120 ),
			);
		}
		usort(
			$found,
			static function ( array $a, array $b ): int {
				return $b['login'] <=> $a['login'];
			}
		);

		return $found;
	}

	/**
	 * Deletes an account's application passwords, its sessions, or both.
	 *
	 * @param int  $user_id   User ID.
	 * @param bool $passwords Whether to delete the application passwords.
	 * @param bool $sessions  Whether to destroy the sessions.
	 * @return array{passwords: int, sessions: int} How many of each went.
	 */
	public static function revoke( int $user_id, bool $passwords, bool $sessions ): array {
		$done = array(
			'passwords' => 0,
			'sessions'  => 0,
		);

		if ( $passwords && class_exists( '\WP_Application_Passwords' ) ) {
			$deleted           = \WP_Application_Passwords::delete_all_application_passwords( $user_id );
			$done['passwords'] = is_int( $deleted ) ? $deleted : 0;
		}
		if ( $sessions && class_exists( '\WP_Session_Tokens' ) ) {
			$done['sessions'] = count( self::sessions( $user_id ) );
			\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		}

		return $done;
	}
}
