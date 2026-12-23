<?php
/**
 * Who would notice if a capability left a role.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

use AryanX\Axle\RoleRightSizer\Usage\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Joins the people in a role with what each of them used.
 *
 * Read only. For one role and one capability it lists the people who have the
 * role, when each last used the capability, and who would really lose it
 * (people who hold it another way keep it). Only accounts the current user may
 * see are listed or counted, so the answer never reveals who else exists.
 */
final class Impact {

	/**
	 * Recorded usage.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * When each role gained each capability.
	 *
	 * @var CapabilityHistory
	 */
	private CapabilityHistory $history;

	/**
	 * Settings and limits.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Builds the preview.
	 *
	 * @param Settings          $settings Settings and limits.
	 * @param Store             $store    Recorded usage.
	 * @param CapabilityHistory $history  When each role gained each capability.
	 */
	public function __construct( Settings $settings, Store $store, CapabilityHistory $history ) {
		$this->settings = $settings;
		$this->store    = $store;
		$this->history  = $history;
	}

	/**
	 * What taking a capability off a role would affect.
	 *
	 * @param string $role Role name.
	 * @param string $cap  Capability.
	 * @return array|\WP_Error {
	 *     @type string $role        Role name.
	 *     @type string $cap         Capability.
	 *     @type bool   $has_cap     Whether the role holds the capability now.
	 *     @type int    $since       When the role first had it, 0 if unknown.
	 *     @type string $added_by    Plugin folder that added it, '' if unknown.
	 *     @type int    $window      Days of usage that count as recent.
	 *     @type int    $total       People with the role that you may see.
	 *     @type int    $would_lose  Of those, people who lose the capability.
	 *     @type int    $used_recent Of those who lose it, people who used it inside the window.
	 *     @type bool   $truncated   Whether the list stopped at the limit.
	 *     @type array  $people      Rows: user_id, login, name, last_used, count, lent_last, keeps, loses.
	 * }
	 */
	public function for_role_cap( string $role, string $cap ) {
		$object = get_role( $role );
		if ( ! $object ) {
			return new \WP_Error( 'role_right_sizer_impact_role', __( 'That role does not exist.', 'role-right-sizer' ) );
		}
		if ( '' === $cap ) {
			return new \WP_Error( 'role_right_sizer_impact_cap', __( 'Name the capability to look at.', 'role-right-sizer' ) );
		}

		/**
		 * Filters the most people an impact preview lists for one role.
		 *
		 * @param int $limit Default 500.
		 */
		$limit  = Settings::clamp( apply_filters( 'role_right_sizer_impact_limit', 500 ), 500, 1, 5000 );
		$window = $this->settings->window_days();
		$since  = time() - $window * DAY_IN_SECONDS;
		$page   = 1;
		$people = array();
		$total  = 0;
		$lose   = 0;
		$recent = 0;
		$stop   = false;
		$full   = false;

		do {
			$ids = get_users(
				array(
					'role__in' => array( $role ),
					'fields'   => 'ID',
					'number'   => 200,
					'paged'    => $page,
					'orderby'  => 'ID',
					'order'    => 'ASC',
				)
			);
			foreach ( (array) $ids as $id ) {
				$id = (int) $id;
				if ( ! Access::can_view_user( $id ) ) {
					continue;
				}
				if ( $total >= $limit ) {
					$full = true;
					$stop = true;
					break;
				}
				$user = get_userdata( $id );
				if ( ! $user ) {
					continue;
				}
				++$total;
				$keeps = $this->keeps( $user, $role, $cap );
				$used  = $this->store->usage( $id )[ $cap ] ?? array( 0, 0, 0 );
				$lent  = $this->store->elevated_usage( $id )[ $cap ] ?? array( 0, 0, 0 );
				if ( ! $keeps ) {
					++$lose;
					$recent += (int) $used[1] >= $since ? 1 : 0;
				}
				$people[] = array(
					'user_id'   => $id,
					'login'     => $user->user_login,
					'name'      => $user->display_name,
					'last_used' => (int) $used[1],
					'count'     => (int) $used[2],
					'lent_last' => (int) $lent[1],
					'keeps'     => $keeps,
					'loses'     => ! $keeps,
				);
			}
			++$page;
			$found = count( (array) $ids );
		} while ( ! $stop && 200 === $found );

		usort(
			$people,
			static function ( array $a, array $b ): int {
				return array( (int) $b['loses'], $b['last_used'] ) <=> array( (int) $a['loses'], $a['last_used'] );
			}
		);

		$history = $this->history->current();

		$result = array(
			'role'        => $role,
			'cap'         => $cap,
			'has_cap'     => ! empty( $object->capabilities[ $cap ] ),
			'since'       => CapabilityHistory::first_seen( $history, $role, $cap ),
			'added_by'    => CapabilityHistory::added_by( $history, $role, $cap ),
			'window'      => $window,
			'total'       => $total,
			'would_lose'  => $lose,
			'used_recent' => $recent,
			'truncated'   => $full,
			'people'      => $people,
		);

		/**
		 * Filters an impact preview before it is shown or returned.
		 *
		 * @param array  $result The preview.
		 * @param string $role   Role name.
		 * @param string $cap    Capability.
		 */
		return (array) apply_filters( 'role_right_sizer_impact', $result, $role, $cap );
	}

	/**
	 * Whether a person keeps a capability if one role loses it: another role or the account itself grants it.
	 *
	 * @param \WP_User $user User.
	 * @param string   $role The role that would lose it.
	 * @param string   $cap  Capability.
	 * @return bool
	 */
	private function keeps( \WP_User $user, string $role, string $cap ): bool {
		if ( ! empty( $user->caps[ $cap ] ) ) {
			return true;
		}
		foreach ( $user->roles as $other ) {
			$object = $other === $role ? null : get_role( $other );
			if ( $object && ! empty( $object->capabilities[ $cap ] ) ) {
				return true;
			}
		}

		return false;
	}
}
