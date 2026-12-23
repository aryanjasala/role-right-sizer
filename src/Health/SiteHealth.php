<?php
/**
 * Site Health check.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer\Health;

use AryanX\Axle\RoleRightSizer\Admin\AxleUi;
use AryanX\Axle\RoleRightSizer\Admin\Screen;
use AryanX\Axle\RoleRightSizer\Alerts;
use AryanX\Axle\RoleRightSizer\Report;
use AryanX\Axle\RoleRightSizer\Reviews;
use AryanX\Axle\RoleRightSizer\Service;
use AryanX\Axle\RoleRightSizer\Settings;
use AryanX\Axle\RoleRightSizer\Trials;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a Role Right-Sizer test to Tools > Site Health: accounts with more
 * access than they use are a security risk worth a look.
 */
final class SiteHealth implements Service {

	/**
	 * Settings and limits.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Saved recommendations.
	 *
	 * @var Report
	 */
	private Report $report;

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
	 * Access that grew outside the plugin.
	 *
	 * @var Alerts
	 */
	private Alerts $alerts;

	/**
	 * Sets up the check.
	 *
	 * @param Settings $settings Settings and limits.
	 * @param Report   $report   Saved recommendations.
	 * @param Trials   $trials   Trials of a smaller role.
	 * @param Reviews  $reviews  Access reviews.
	 * @param Alerts   $alerts   Access that grew outside the plugin.
	 */
	public function __construct( Settings $settings, Report $report, Trials $trials, Reviews $reviews, Alerts $alerts ) {
		$this->alerts   = $alerts;
		$this->reviews  = $reviews;
		$this->settings = $settings;
		$this->report   = $report;
		$this->trials   = $trials;
	}

	/**
	 * Registers the test.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_test' ) );
	}

	/**
	 * Adds the test to the direct tests.
	 *
	 * @param mixed $tests Site Health tests.
	 * @return mixed
	 */
	public function add_test( $tests ) {
		if ( is_array( $tests ) ) {
			$tests['direct']['role_right_sizer'] = array(
				'label' => __( 'Role Right-Sizer', 'role-right-sizer' ),
				'test'  => array( $this, 'run' ),
			);
		}

		return $tests;
	}

	/**
	 * Runs the test from the saved report, without building one.
	 *
	 * Only accounts with more access than they use make it a security
	 * recommendation. Unused capabilities on roles are housekeeping: a leftover
	 * capability nobody checks grants nothing, and the ones an active plugin
	 * uses are not counted at all.
	 *
	 * @return array
	 */
	public function run(): array {
		$result = array(
			'label'       => __( 'Every account uses the access its role gives it', 'role-right-sizer' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'role-right-sizer' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Role Right-Sizer found no account with more access than it uses.', 'role-right-sizer' ) . '</p>',
			'actions'     => '',
			'test'        => 'role_right_sizer',
		);

		if ( $this->settings->is_learning() ) {
			$result['label']       = __( 'Role Right-Sizer is still learning how accounts are used', 'role-right-sizer' );
			$result['description'] = '<p>' . sprintf(
				/* translators: %s: when, e.g. "in 3 weeks". */
				esc_html__( 'Recommendations show up %s.', 'role-right-sizer' ),
				AxleUi::relative_time( $this->settings->learning_ends() )
			) . '</p>';

			return $this->filtered( $result );
		}

		$users = count( $this->report->users() );
		$roles = count(
			array_filter(
				$this->report->roles(),
				static function ( array $recommendation ): bool {
					return ! Report::has_active_owner( $recommendation );
				}
			)
		);

		if ( $users ) {
			$result['status']         = 'recommended';
			$result['badge']['color'] = 'orange';
			/* translators: %s: number of accounts. */
			$result['label']       = sprintf( _n( '%s account has more access than it uses', '%s accounts have more access than they use', $users, 'role-right-sizer' ), number_format_i18n( $users ) );
			$result['description'] = '<p>' . esc_html__( 'Accounts with more access than they need do more damage when a password leaks. Role Right-Sizer recommends a smaller role for each one, and every change can be undone.', 'role-right-sizer' ) . '</p>';
		}

		if ( $roles ) {
			$result['description'] .= '<p>' . esc_html(
				sprintf(
					/* translators: %s: number of capabilities. */
					_n(
						'%s capability on a role was never used. It is most likely left over from a plugin that is gone. That is housekeeping, not a risk.',
						'%s capabilities on roles were never used. They are most likely left over from plugins that are gone. That is housekeeping, not a risk.',
						$roles,
						'role-right-sizer'
					),
					number_format_i18n( $roles )
				)
			) . '</p>';
		}

		$waiting = array_filter(
			$this->trials->open(),
			static function ( array $trial ): bool {
				return 'ended' === $trial['status'];
			}
		);
		if ( $waiting && 'good' === $result['status'] ) {
			$result['status']         = 'recommended';
			$result['badge']['color'] = 'orange';
			/* translators: %s: number of trials. */
			$result['label']       = sprintf( _n( '%s role trial is over and waiting for a decision', '%s role trials are over and waiting for a decision', count( $waiting ), 'role-right-sizer' ), number_format_i18n( count( $waiting ) ) );
			$result['description'] = '<p>' . esc_html__( 'The person keeps the smaller role until you make it permanent or give the old role back.', 'role-right-sizer' ) . '</p>';
			$result['actions']     = sprintf( '<p><a href="%s">%s</a></p>', esc_url( Screen::url( array( 'tab' => 'trials' ) ) ), esc_html__( 'Decide on the trials', 'role-right-sizer' ) );
		} elseif ( $waiting ) {
			$result['description'] .= '<p>' . esc_html(
				sprintf(
					/* translators: %s: number of trials. */
					_n( '%s role trial is over and waiting for a decision.', '%s role trials are over and waiting for a decision.', count( $waiting ), 'role-right-sizer' ),
					number_format_i18n( count( $waiting ) )
				)
			) . '</p>';
		}

		$result = $this->review_status( $result );

		if ( $users || $roles ) {
			$result['actions'] .= sprintf( '<p><a href="%s">%s</a></p>', esc_url( Screen::url() ), esc_html__( 'See the recommendations', 'role-right-sizer' ) );
		}

		return $this->filtered( $result );
	}

	/**
	 * Adds the access review to the result: overdue to start, or an open one past its date.
	 *
	 * @param array $result Site Health result so far.
	 * @return array
	 */
	private function review_status( array $result ): array {
		$open = $this->reviews->open();
		if ( $open && Reviews::is_late( $open ) ) {
			$label = __( 'The access review is past its due date', 'role-right-sizer' );
			$text  = __( 'Accounts are waiting for a Keep, Reduce or Remove decision. Nothing changes until the review is finished.', 'role-right-sizer' );
			$link  = Screen::url(
				array(
					'tab'    => 'reviews',
					'review' => (int) $open['id'],
				)
			);
		} elseif ( $this->reviews->is_overdue() ) {
			$last  = $this->reviews->last_finished();
			$label = $last ? __( 'It is time for the next access review', 'role-right-sizer' ) : __( 'This site has not had an access review yet', 'role-right-sizer' );
			$text  = $last
				/* translators: %s: when, e.g. "3 months ago". */
				? sprintf( esc_html__( 'The last review was finished %s. Going through every account again shows who still needs their access.', 'role-right-sizer' ), AxleUi::relative_time( $last ) )
				: esc_html__( 'A review goes through every account and records who keeps, loses or reduces access. It is the evidence auditors ask for.', 'role-right-sizer' );
			$link = Screen::url( array( 'tab' => 'reviews' ) );
		} else {
			return $result;
		}

		if ( 'good' === $result['status'] ) {
			$result['status']         = 'recommended';
			$result['badge']['color'] = 'orange';
			$result['label']          = $label;
			$result['description']    = '<p>' . wp_kses(
				$text,
				array(
					'time' => array(
						'class'    => true,
						'datetime' => true,
						'title'    => true,
					),
					'span' => array( 'class' => true ),
				) 
			) . '</p>';
		} else {
			$result['description'] .= '<p>' . esc_html( $label ) . '.</p>';
		}
		$result['actions'] .= sprintf( '<p><a href="%s">%s</a></p>', esc_url( $link ), esc_html__( 'Open the reviews', 'role-right-sizer' ) );

		return $result;
	}

	/**
	 * Adds access that grew outside the plugin and nobody has looked at.
	 *
	 * @param array $result Site Health result so far.
	 * @return array
	 */
	private function alert_status( array $result ): array {
		$open = count( $this->alerts->open() );
		if ( ! $open ) {
			return $result;
		}

		/* translators: %s: number of alerts. */
		$label = sprintf( _n( '%s change in access was made outside Role Right-Sizer', '%s changes in access were made outside Role Right-Sizer', $open, 'role-right-sizer' ), number_format_i18n( $open ) );
		if ( 'good' === $result['status'] ) {
			$result['status']         = 'recommended';
			$result['badge']['color'] = 'orange';
			$result['label']          = $label;
			$result['description']    = '<p>' . esc_html__( 'Someone became an administrator, an account was given a capability, or a role gained one. Check that you know why.', 'role-right-sizer' ) . '</p>';
		} else {
			$result['description'] .= '<p>' . esc_html( $label ) . '.</p>';
		}
		$result['actions'] .= sprintf( '<p><a href="%s">%s</a></p>', esc_url( Screen::url( array( 'tab' => 'changes' ) ) ), esc_html__( 'Look at the changes', 'role-right-sizer' ) );

		return $result;
	}

	/**
	 * The result, through a filter.
	 *
	 * @param array $result Site Health result.
	 * @return array
	 */
	private function filtered( array $result ): array {
		$result = $this->alert_status( $result );

		/**
		 * Filters Role Right-Sizer's Site Health result.
		 *
		 * @param array $result `label`, `status` (good, recommended or critical), `badge`, `description`, `actions` and `test`.
		 */
		$filtered = (array) apply_filters( 'role_right_sizer_site_health_result', $result );
		if ( ! in_array( $filtered['status'] ?? '', array( 'good', 'recommended', 'critical' ), true ) ) {
			return $result;
		}

		return array_merge( $result, $filtered );
	}
}
