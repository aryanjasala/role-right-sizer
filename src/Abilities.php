<?php
/**
 * Abilities: recommendations and changes for AI agents and other Abilities API clients.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

use AryanX\Axle\RoleRightSizer\Admin\Screen;
use AryanX\Axle\RoleRightSizer\Probe\Prober;
use AryanX\Axle\RoleRightSizer\Usage\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Role Right-Sizer's abilities on WordPress 6.9 and later.
 *
 * An agent can read the recommendations, one user's usage, the change log,
 * trials, reviews and why a person cannot do something. Changing roles is for
 * people on the screen or in WP-CLI, so there is no ability that changes
 * anything. The abilities need the same capability as the screen and hide
 * accounts the caller may not see.
 */
final class Abilities implements Service {

	public const CATEGORY = 'role-right-sizer';

	/**
	 * Settings and limits.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Recorded usage.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Works out recommendations.
	 *
	 * @var Recommender
	 */
	private Recommender $recommender;

	/**
	 * Saved recommendations.
	 *
	 * @var Report
	 */
	private Report $report;

	/**
	 * Change log.
	 *
	 * @var Changes
	 */
	private Changes $changes;

	/**
	 * Trials of a smaller role.
	 *
	 * @var Trials
	 */
	private Trials $trials;

	/**
	 * Access reviews.
	 *
	 * @var Reviews
	 */
	private Reviews $reviews;

	/**
	 * Sets up the abilities.
	 *
	 * @param Settings    $settings    Settings and limits.
	 * @param Store       $store       Recorded usage.
	 * @param Recommender $recommender Works out recommendations.
	 * @param Report      $report      Saved recommendations.
	 * @param Changes     $changes     Change log.
	 * @param Trials      $trials      Trials of a smaller role.
	 * @param Reviews     $reviews     Access reviews.
	 */
	public function __construct( Settings $settings, Store $store, Recommender $recommender, Report $report, Changes $changes, Trials $trials, Reviews $reviews ) {
		$this->trials      = $trials;
		$this->reviews     = $reviews;
		$this->settings    = $settings;
		$this->store       = $store;
		$this->recommender = $recommender;
		$this->report      = $report;
		$this->changes     = $changes;
	}

	/**
	 * Hooks into the Abilities API when WordPress has it.
	 */
	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Registers the Role Right-Sizer category the abilities belong to.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Role Right-Sizer', 'role-right-sizer' ),
				'description' => __( 'See which accounts have more access than they use, the changes made and why a person cannot do something.', 'role-right-sizer' ),
			)
		);
	}

	/**
	 * Registers the 7 read-only abilities, from get-recommendations to check-access.
	 */
	public function register_abilities(): void {
		$can_manage = static function (): bool {
			return current_user_can( Screen::capability() );
		};
		$caps       = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		$change     = array(
			'type'       => 'object',
			'properties' => array(
				'id'      => array( 'type' => 'integer' ),
				'batch'   => array( 'type' => 'integer' ),
				'kind'    => array( 'type' => 'string' ),
				'user_id' => array( 'type' => 'integer' ),
				'before'  => $caps,
				'after'   => $caps,
				'role'    => array( 'type' => 'string' ),
				'cap'     => array( 'type' => 'string' ),
				'lost'    => $caps,
			),
		);

		$this->ability(
			'get-recommendations',
			__( 'Get role recommendations', 'role-right-sizer' ),
			__( 'Accounts that could have a smaller role, based on what they used, dormant accounts, accounts that never logged in since tracking began, and capabilities on roles nobody used. Empty while the plugin is still learning.', 'role-right-sizer' ),
			array(),
			array(
				'type'       => 'object',
				'properties' => array(
					'learning'      => array( 'type' => 'boolean' ),
					'learning_ends' => array(
						'type'        => 'string',
						'description' => 'ISO 8601, UTC.',
					),
					'built'         => array( 'type' => 'string' ),
					'users'         => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'user_id'     => array( 'type' => 'integer' ),
								'login'       => array( 'type' => 'string' ),
								'type'        => array(
									'type' => 'string',
									'enum' => array( 'downgrade', 'dormant', 'never' ),
								),
								'current'     => $caps,
								'proposed'    => array(
									'type'        => 'string',
									'description' => 'Role name. Empty means no role on this site.',
								),
								'lost'        => $caps,
								'last_active' => array( 'type' => 'string' ),
							),
						),
					),
					'roles'         => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'role'         => array( 'type' => 'string' ),
								'cap'          => array( 'type' => 'string' ),
								'users'        => array( 'type' => 'integer' ),
								'owner'        => array(
									'type'        => 'string',
									'description' => 'The plugin, post type or taxonomy the capability belongs to, when it can be told.',
								),
								'owner_active' => array(
									'type'        => 'boolean',
									'description' => 'Whether that owner is active. Removing its capabilities can break it.',
								),
							),
						),
					),
				),
			),
			array( $this, 'get_recommendations' ),
			$can_manage,
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->ability(
			'get-user-usage',
			__( 'Get what a user used', 'role-right-sizer' ),
			__( 'The capabilities a user used with first and last use, the abilities they ran, their last login and activity, and the recommendation for them.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'user' => array(
						'type'        => array( 'integer', 'string' ),
						'description' => __( 'User ID, username or email address.', 'role-right-sizer' ),
					),
				),
				'required'             => array( 'user' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'user_id'        => array( 'type' => 'integer' ),
					'login'          => array( 'type' => 'string' ),
					'roles'          => $caps,
					'last_login'     => array( 'type' => 'string' ),
					'last_active'    => array( 'type' => 'string' ),
					'capabilities'   => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'name'       => array( 'type' => 'string' ),
								'first_used' => array( 'type' => 'string' ),
								'last_used'  => array( 'type' => 'string' ),
								'count'      => array( 'type' => 'integer' ),
								'in_window'  => array( 'type' => 'boolean' ),
							),
						),
					),
					'abilities'      => array( 'type' => 'array' ),
					'recommendation' => array( 'type' => array( 'object', 'null' ) ),
				),
			),
			array( $this, 'get_user_usage' ),
			function ( $input = null ) use ( $can_manage ): bool {
				$user = self::find_user( ( (array) $input )['user'] ?? '' );

				return $can_manage() && ( ! $user || Access::can_view_user( $user->ID ) );
			},
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$trial_schema = array(
			'type'       => 'object',
			'properties' => array(
				'id'           => array( 'type' => 'integer' ),
				'user_id'      => array( 'type' => 'integer' ),
				'login'        => array( 'type' => 'string' ),
				'status'       => array(
					'type' => 'string',
					'enum' => array( 'active', 'ended', 'kept', 'restored' ),
				),
				'started'      => array( 'type' => 'string' ),
				'ends'         => array( 'type' => 'string' ),
				'days_left'    => array( 'type' => 'integer' ),
				'before'       => $caps,
				'during'       => $caps,
				'change_id'    => array( 'type' => 'integer' ),
				'requested'    => array(
					'type'        => 'string',
					'description' => 'When the person last asked for their access back. Empty if they never did.',
				),
				'denial_count' => array( 'type' => 'integer' ),
				'denials'      => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'label' => array( 'type' => 'string' ),
							'kind'  => array( 'type' => 'string' ),
							'cap'   => array( 'type' => 'string' ),
							'count' => array( 'type' => 'integer' ),
							'last'  => array( 'type' => 'string' ),
						),
					),
				),
			),
		);

		$this->ability(
			'get-changes',
			__( 'Get the change log', 'role-right-sizer' ),
			__( 'The role changes Role Right-Sizer made, newest first, with what each one replaced and whether it was undone. Changes to accounts you may not edit are left out.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
						'default' => 50,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'changes' => array(
						'type'  => 'array',
						'items' => array_merge(
							$change,
							array(
								'properties' => array_merge(
									$change['properties'],
									array(
										'time'   => array( 'type' => 'string' ),
										'undone' => array(
											'type'        => 'string',
											'description' => 'When it was undone. Empty if it was not.',
										),
									)
								),
							)
						),
					),
				),
			),
			array( $this, 'get_changes' ),
			$can_manage,
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->ability(
			'list-trials',
			__( 'List role trials', 'role-right-sizer' ),
			__( 'Trials of a smaller role: who is on one, how many days are left and what the person could not do. Trials of accounts you may not edit are left out.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'status' => array(
						'type'        => 'string',
						'enum'        => array( 'open', 'active', 'ended', 'kept', 'restored' ),
						'description' => 'open means active or ended. Leave out for every trial.',
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'trials' => array(
						'type'  => 'array',
						'items' => $trial_schema,
					),
				),
			),
			array( $this, 'list_trials' ),
			$can_manage,
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->ability(
			'list-reviews',
			__( 'List access reviews', 'role-right-sizer' ),
			__( 'Access reviews with their due date and how many accounts have a Keep, Reduce or Remove decision. Read only: agents cannot start, decide or finish a review.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'status' => array(
						'type' => 'string',
						'enum' => array( 'open', 'finished' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'reviews' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'       => array( 'type' => 'integer' ),
								'name'     => array( 'type' => 'string' ),
								'status'   => array( 'type' => 'string' ),
								'started'  => array( 'type' => 'string' ),
								'due'      => array( 'type' => 'string' ),
								'finished' => array( 'type' => 'string' ),
								'accounts' => array( 'type' => 'integer' ),
								'decided'  => array( 'type' => 'integer' ),
								'keep'     => array( 'type' => 'integer' ),
								'reduce'   => array( 'type' => 'integer' ),
								'remove'   => array( 'type' => 'integer' ),
								'batch'    => array( 'type' => 'integer' ),
							),
						),
					),
				),
			),
			array( $this, 'list_reviews' ),
			$can_manage,
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->ability(
			'export-review',
			__( 'Export an access review', 'role-right-sizer' ),
			__( 'The evidence for one review as CSV or a printable HTML report: who reviewed, when, each decision and note, and what changed. Accounts you may not edit are left out.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'review_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'format'    => array(
						'type'    => 'string',
						'enum'    => array( 'csv', 'html' ),
						'default' => 'csv',
					),
				),
				'required'             => array( 'review_id' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'format'  => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
				),
			),
			array( $this, 'export_review' ),
			$can_manage,
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->ability(
			'check-access',
			__( 'Check why a person cannot do something', 'role-right-sizer' ),
			__( 'Tries an admin screen or a REST route of this site as a person, without signing in as them, and says whether it was allowed, which capability refused it, which roles have that capability and the smallest fixes. A REST write is checked for permission and stopped, so nothing is saved. Needs the right to edit that person.', 'role-right-sizer' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'user_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'screen'  => array(
						'type'        => 'string',
						'description' => 'An admin screen, such as upload.php or admin.php?page=my-plugin. Give this or route.',
					),
					'route'   => array(
						'type'        => 'string',
						'description' => 'A REST route of this site, such as /wp/v2/media. Give this or screen.',
					),
					'method'  => array(
						'type'        => 'string',
						'enum'        => array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ),
						'description' => 'For routes. Defaults to GET.',
					),
				),
				'required'             => array( 'user_id' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'verdict'       => array(
						'type' => 'string',
						'enum' => array( 'allowed', 'refused', 'redirected', 'missing', 'error' ),
					),
					'status'        => array( 'type' => 'integer' ),
					'capability'    => array(
						'type'        => 'string',
						'description' => 'The capability that refused it. Empty when none did.',
					),
					'roles_with'    => $caps,
					'failed_checks' => $caps,
					'fixes'         => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'type'   => array(
									'type' => 'string',
									'enum' => array( 'cap', 'role' ),
								),
								'value'  => array( 'type' => 'string' ),
								'gained' => $caps,
							),
						),
					),
				),
			),
			array( $this, 'check_access' ),
			function ( $input = null ) use ( $can_manage ): bool {
				return $can_manage() && Prober::can_check( (int) ( ( (array) $input )['user_id'] ?? 0 ) );
			},
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);
	}

	/**
	 * Ability: the access reviews.
	 *
	 * Agents can read reviews and export the evidence. Deciding, finishing and
	 * discarding are for people, so there is no ability for them.
	 *
	 * @param mixed $input Ability input.
	 * @return array
	 */
	public function list_reviews( $input = null ): array {
		$status  = (string) ( ( (array) $input )['status'] ?? '' );
		$reviews = array();
		foreach ( $this->reviews->all() as $review ) {
			if ( '' !== $status && $review['status'] !== $status ) {
				continue;
			}
			$progress  = Reviews::progress( $review );
			$reviews[] = array(
				'id'       => (int) $review['id'],
				'name'     => (string) $review['name'],
				'status'   => (string) $review['status'],
				'started'  => self::iso( (int) $review['started'] ),
				'due'      => self::iso( (int) $review['due'] ),
				'finished' => self::iso( (int) $review['finished'] ),
				'accounts' => $progress['total'],
				'decided'  => $progress['decided'],
				'keep'     => $progress['keep'],
				'reduce'   => $progress['reduce'],
				'remove'   => $progress['remove'],
				'batch'    => (int) $review['batch'],
			);
		}

		return array( 'reviews' => $reviews );
	}

	/**
	 * Ability: the evidence of one review.
	 *
	 * @param mixed $input Ability input.
	 * @return array|\WP_Error
	 */
	public function export_review( $input = null ) {
		$input  = (array) $input;
		$review = $this->reviews->get( (int) ( $input['review_id'] ?? 0 ) );
		if ( ! $review ) {
			return new \WP_Error( 'role_right_sizer_review_not_found', __( 'That review does not exist.', 'role-right-sizer' ), array( 'status' => 404 ) );
		}

		$html = 'html' === ( $input['format'] ?? 'csv' );

		return array(
			'format'  => $html ? 'html' : 'csv',
			'content' => $html ? $this->reviews->html( $review ) : $this->reviews->csv( $review ),
		);
	}

	/**
	 * Ability: the recommendations.
	 *
	 * @return array
	 */
	public function get_recommendations(): array {
		$learning = $this->settings->is_learning();
		if ( ! $learning && $this->report->is_stale() ) {
			$this->report->rebuild();
		}
		$report = $this->report->get();

		$users = array();
		foreach ( $learning ? array() : Access::visible_recommendations( $report['users'] ) as $recommendation ) {
			$user    = get_userdata( (int) $recommendation['user_id'] );
			$users[] = array(
				'user_id'     => (int) $recommendation['user_id'],
				'login'       => $user ? $user->user_login : '',
				'type'        => (string) $recommendation['type'],
				'current'     => array_values( (array) $recommendation['current'] ),
				'proposed'    => (string) $recommendation['proposed'],
				'lost'        => array_values( (array) $recommendation['lost'] ),
				'last_active' => self::iso( max( (int) $recommendation['last_active'], (int) $recommendation['last_login'] ) ),
			);
		}

		$roles = array();
		foreach ( $learning ? array() : $report['roles'] as $recommendation ) {
			$owner   = is_array( $recommendation['owner'] ?? null ) ? $recommendation['owner'] : null;
			$roles[] = array(
				'role'         => (string) $recommendation['role'],
				'cap'          => (string) $recommendation['cap'],
				'users'        => (int) $recommendation['users'],
				'owner'        => $owner ? (string) $owner['name'] : '',
				'owner_active' => Report::has_active_owner( $recommendation ),
			);
		}

		return array(
			'learning'      => $learning,
			'learning_ends' => self::iso( $this->settings->learning_ends() ),
			'built'         => self::iso( $report['built'] ),
			'users'         => $users,
			'roles'         => $roles,
		);
	}

	/**
	 * Ability: one user's usage.
	 *
	 * @param mixed $input Ability input.
	 * @return array|\WP_Error
	 */
	public function get_user_usage( $input = null ) {
		$user = self::find_user( ( (array) $input )['user'] ?? '' );
		if ( ! $user ) {
			return new \WP_Error( 'role_right_sizer_not_found', __( 'That user does not exist.', 'role-right-sizer' ), array( 'status' => 404 ) );
		}
		if ( ! Access::can_view_user( $user->ID ) ) {
			return new \WP_Error( 'role_right_sizer_forbidden', __( 'Sorry, you are not allowed to see this user.', 'role-right-sizer' ), array( 'status' => 403 ) );
		}

		$since = time() - $this->settings->window_days() * DAY_IN_SECONDS;
		$list  = static function ( array $record ) use ( $since ): array {
			$items = array();
			foreach ( $record as $name => $times ) {
				$items[] = array(
					'name'       => (string) $name,
					'first_used' => self::iso( $times[0] ),
					'last_used'  => self::iso( $times[1] ),
					'count'      => $times[2],
					'in_window'  => $times[1] >= $since,
				);
			}

			return $items;
		};

		return array(
			'user_id'        => $user->ID,
			'login'          => $user->user_login,
			'roles'          => array_values( (array) $user->roles ),
			'last_login'     => self::iso( $this->store->last_login( $user->ID ) ),
			'last_active'    => self::iso( $this->store->last_active( $user->ID ) ),
			'capabilities'   => $list( $this->store->usage( $user->ID ) ),
			'abilities'      => $list( $this->store->abilities( $user->ID ) ),
			'recommendation' => $this->recommender->for_user( $user, time(), Recommender::admin_count() ),
		);
	}

	/**
	 * Ability: the change log.
	 *
	 * @param mixed $input Ability input.
	 * @return array
	 */
	public function get_changes( $input = null ): array {
		$limit   = Settings::clamp( ( (array) $input )['limit'] ?? 50, 50, 1, 200 );
		$changes = array();
		foreach ( $this->changes->all() as $change ) {
			if ( isset( $change['user_id'] ) && ! Access::can_view_user( (int) $change['user_id'] ) ) {
				continue;
			}
			$changes[] = array(
				'id'      => (int) $change['id'],
				'batch'   => (int) $change['batch'],
				'kind'    => (string) $change['kind'],
				'user_id' => (int) ( $change['user_id'] ?? 0 ),
				'before'  => array_values( (array) ( $change['before'] ?? array() ) ),
				'after'   => array_values( (array) ( $change['after'] ?? array() ) ),
				'role'    => (string) ( $change['role'] ?? '' ),
				'cap'     => (string) ( $change['cap'] ?? '' ),
				'lost'    => array_values( (array) $change['lost'] ),
				'time'    => self::iso( (int) $change['time'] ),
				'undone'  => self::iso( (int) $change['undone'] ),
			);
			if ( count( $changes ) >= $limit ) {
				break;
			}
		}

		return array( 'changes' => $changes );
	}

	/**
	 * Ability: the trials.
	 *
	 * @param mixed $input Ability input.
	 * @return array
	 */
	public function list_trials( $input = null ): array {
		$status = (string) ( ( (array) $input )['status'] ?? '' );
		$trials = array();
		foreach ( $this->trials->all() as $trial ) {
			$open = in_array( $trial['status'], array( 'active', 'ended' ), true );
			if ( ( 'open' === $status && ! $open ) || ( '' !== $status && 'open' !== $status && $trial['status'] !== $status ) ) {
				continue;
			}
			if ( ! Access::can_view_user( (int) $trial['user_id'] ) ) {
				continue;
			}
			$trials[] = self::trial_output( $trial );
		}

		return array( 'trials' => $trials );
	}

	/**
	 * Ability: checks what stops a person.
	 *
	 * @param mixed $input Ability input.
	 * @return array|\WP_Error
	 */
	public function check_access( $input = null ) {
		$input = (array) $input;
		$user  = get_userdata( (int) ( $input['user_id'] ?? 0 ) );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'role_right_sizer_not_found', __( 'That user does not exist.', 'role-right-sizer' ), array( 'status' => 404 ) );
		}
		if ( ! empty( $input['screen'] ) === ! empty( $input['route'] ) ) {
			return new \WP_Error( 'role_right_sizer_probe_target', __( 'Give either a screen or a route.', 'role-right-sizer' ), array( 'status' => 400 ) );
		}

		$kind   = ! empty( $input['route'] ) ? 'rest' : 'screen';
		$result = ( new Prober() )->run( $user->ID, $kind, (string) ( 'rest' === $kind ? $input['route'] : $input['screen'] ), (string) ( $input['method'] ?? 'GET' ) );
		if ( is_wp_error( $result ) ) {
			return new \WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		$fixes = array();
		foreach ( 'refused' === $result['verdict'] && '' !== $result['cap'] ? Prober::fixes( $user, $result['cap'] ) : array() as $fix ) {
			$fixes[] = $fix;
		}

		return array(
			'verdict'       => $result['verdict'],
			'status'        => $result['status'],
			'capability'    => $result['cap'],
			'roles_with'    => '' !== $result['cap'] ? Prober::roles_with( $result['cap'] ) : array(),
			'failed_checks' => array_values( array_unique( array_column( $result['failed'], 'cap' ) ) ),
			'fixes'         => $fixes,
		);
	}

	/**
	 * A trial as ability output.
	 *
	 * @param array $trial The trial.
	 * @return array
	 */
	private static function trial_output( array $trial ): array {
		$denials = array();
		foreach ( (array) $trial['denials'] as $denial ) {
			$denials[] = array(
				'label' => (string) $denial['label'],
				'kind'  => (string) $denial['kind'],
				'cap'   => (string) $denial['cap'],
				'count' => (int) $denial['count'],
				'last'  => self::iso( (int) $denial['last'] ),
			);
		}

		return array(
			'id'           => (int) $trial['id'],
			'user_id'      => (int) $trial['user_id'],
			'login'        => (string) $trial['login'],
			'status'       => (string) $trial['status'],
			'started'      => self::iso( (int) $trial['started'] ),
			'ends'         => self::iso( (int) $trial['ends'] ),
			'days_left'    => Trials::days_left( $trial ),
			'before'       => array_values( (array) $trial['before'] ),
			'during'       => array_values( (array) $trial['after'] ),
			'change_id'    => (int) $trial['change_id'],
			'requested'    => self::iso( (int) $trial['requested'] ),
			'denial_count' => Trials::denial_total( $trial ),
			'denials'      => $denials,
		);
	}

	/**
	 * A user by ID, username or email address.
	 *
	 * @param mixed $key ID, username or email.
	 * @return \WP_User|null
	 */
	public static function find_user( $key ): ?\WP_User {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return null;
		}

		if ( ctype_digit( $key ) ) {
			$user = get_userdata( (int) $key );
		} elseif ( false !== strpos( $key, '@' ) ) {
			$user = get_user_by( 'email', $key );
		} else {
			$user = get_user_by( 'login', $key );
		}

		return $user instanceof \WP_User ? $user : null;
	}

	/**
	 * A time as ISO 8601, or '' for never.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function iso( int $time ): string {
		return $time ? gmdate( 'c', $time ) : '';
	}

	/**
	 * Registers one ability in the Role Right-Sizer category.
	 *
	 * @param string   $name        Name without the namespace.
	 * @param string   $label       Label.
	 * @param string   $description What it does, for people and agents.
	 * @param array    $input       Input schema, or empty for none.
	 * @param array    $output      Output schema.
	 * @param callable $execute     Execute callback.
	 * @param callable $permission  Permission callback.
	 * @param array    $annotations readonly, destructive, idempotent.
	 */
	private function ability( string $name, string $label, string $description, array $input, array $output, callable $execute, callable $permission, array $annotations ): void {
		$args = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'output_schema'       => $output,
			'execute_callback'    => $execute,
			'permission_callback' => $permission,
			'meta'                => array(
				'annotations'  => $annotations,
				'show_in_rest' => true,
				// Clients such as the MCP adapter only list abilities marked public:
				// `public` from WordPress 7.1, `mcp.public` for the adapter on 6.9 and 7.0.
				'public'       => true,
				'mcp'          => array( 'public' => true ),
			),
		);
		if ( $input ) {
			$args['input_schema'] = $input;
		}

		wp_register_ability( self::CATEGORY . '/' . $name, $args );
	}
}
