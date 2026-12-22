<?php
/**
 * Plugin bootstrap.
 *
 * @package AryanX\Axle\RoleRightSizer
 */

namespace AryanX\Axle\RoleRightSizer;

use AryanX\Axle\RoleRightSizer\Admin\CheckScreen;
use AryanX\Axle\RoleRightSizer\Admin\NetworkScreen;
use AryanX\Axle\RoleRightSizer\Admin\Screen;
use AryanX\Axle\RoleRightSizer\Cli\AccessCommand;
use AryanX\Axle\RoleRightSizer\Cli\AlertsCommand;
use AryanX\Axle\RoleRightSizer\Cli\Command;
use AryanX\Axle\RoleRightSizer\Cli\ImpactCommand;
use AryanX\Axle\RoleRightSizer\Cli\ReviewCommand;
use AryanX\Axle\RoleRightSizer\Cli\TrialCommand;
use AryanX\Axle\RoleRightSizer\Health\SiteHealth;
use AryanX\Axle\RoleRightSizer\Probe\Prober;
use AryanX\Axle\RoleRightSizer\Probe\Responder;
use AryanX\Axle\RoleRightSizer\Trial\Watcher;
use AryanX\Axle\RoleRightSizer\Usage\AdminScreens;
use AryanX\Axle\RoleRightSizer\Usage\HookMap;
use AryanX\Axle\RoleRightSizer\Usage\Recorder;
use AryanX\Axle\RoleRightSizer\Usage\RestWatcher;
use AryanX\Axle\RoleRightSizer\Usage\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the shared objects once and registers their hooks.
 */
final class Plugin {

	/**
	 * The running instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Settings and limits.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Access that grew outside the plugin.
	 *
	 * @var Alerts
	 */
	private Alerts $alerts;

	/**
	 * Who would lose a capability a role gives up.
	 *
	 * @var Impact
	 */
	private Impact $impact;

	/**
	 * Recorded usage.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Records capability use.
	 *
	 * @var Recorder
	 */
	private Recorder $recorder;

	/**
	 * When each role gained each capability.
	 *
	 * @var CapabilityHistory
	 */
	private CapabilityHistory $history;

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
	 * Applies and undoes changes.
	 *
	 * @var Applier
	 */
	private Applier $applier;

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
	 * Starts the plugin. Runs on `plugins_loaded`.
	 */
	public static function boot(): void {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->register();
		}
	}

	/**
	 * The running instance.
	 *
	 * @return Plugin|null
	 */
	public static function instance(): ?Plugin {
		return self::$instance;
	}

	/**
	 * Starts tracking on activation, and notes the capabilities every role has
	 * now, so the ones plugins add later count as new.
	 */
	public static function activate(): void {
		$settings = new Settings();
		$settings->tracking_started();
		( new CapabilityHistory( $settings ) )->current();
	}

	/**
	 * Stops the background jobs on deactivation. Recorded usage stays.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Report::CRON );
		wp_clear_scheduled_hook( Report::DAILY );
		wp_clear_scheduled_hook( Trials::CRON );
	}

	/**
	 * Builds the shared objects.
	 */
	private function __construct() {
		$this->settings    = new Settings();
		$this->store       = new Store();
		$this->recorder    = new Recorder( $this->store, $this->settings, new HookMap() );
		$this->history     = new CapabilityHistory( $this->settings );
		$this->recommender = new Recommender( $this->settings, $this->store );
		$this->report      = new Report( $this->settings, $this->recommender, $this->store, $this->history );
		$this->impact      = new Impact( $this->settings, $this->store, $this->history );
		$this->changes     = new Changes();
		$this->applier     = new Applier( $this->settings, $this->recommender, $this->report, $this->changes );
		$this->alerts      = new Alerts( $this->applier );
		$this->trials      = new Trials( $this->settings, $this->applier, $this->recommender, $this->report );
		$this->reviews     = new Reviews( $this->settings, $this->applier, $this->report, $this->store, $this->changes, $this->trials );
	}

	/**
	 * Settings and limits.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Recorded usage.
	 *
	 * @return Store
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * Records capability use, for other plugins that want to report their own.
	 *
	 * @return Recorder
	 */
	public function recorder(): Recorder {
		return $this->recorder;
	}

	/**
	 * When each role gained each capability.
	 *
	 * @return CapabilityHistory
	 */
	public function history(): CapabilityHistory {
		return $this->history;
	}

	/**
	 * Who would lose a capability a role gives up.
	 *
	 * @return Impact
	 */
	public function impact(): Impact {
		return $this->impact;
	}

	/**
	 * Works out recommendations.
	 *
	 * @return Recommender
	 */
	public function recommender(): Recommender {
		return $this->recommender;
	}

	/**
	 * Saved recommendations.
	 *
	 * @return Report
	 */
	public function report(): Report {
		return $this->report;
	}

	/**
	 * Change log.
	 *
	 * @return Changes
	 */
	public function changes(): Changes {
		return $this->changes;
	}

	/**
	 * Applies and undoes changes.
	 *
	 * @return Applier
	 */
	public function applier(): Applier {
		return $this->applier;
	}

	/**
	 * Access that grew outside the plugin.
	 *
	 * @return Alerts
	 */
	public function alerts(): Alerts {
		return $this->alerts;
	}

	/**
	 * Trials of a smaller role.
	 *
	 * @return Trials
	 */
	public function trials(): Trials {
		return $this->trials;
	}

	/**
	 * Access reviews.
	 *
	 * @return Reviews
	 */
	public function reviews(): Reviews {
		return $this->reviews;
	}

	/**
	 * Registers the services.
	 */
	private function register(): void {
		$this->settings->tracking_started();

		$check    = new CheckScreen( new Prober(), $this->applier, $this->trials );
		$services = array(
			$this->recorder,
			$this->history,
			$this->alerts,
			new AdminScreens( $this->recorder ),
			new RestWatcher( $this->recorder ),
			$this->report,
			$this->trials,
			$this->reviews,
			new Watcher( $this->trials ),
			new Responder(),
			$check,
			new Screen( $this->settings, $this->store, $this->recommender, $this->report, $this->changes, $this->applier, $this->trials, $this->reviews, $check, $this->alerts, $this->impact ),
			new NetworkScreen( $this->store ),
			new SiteHealth( $this->settings, $this->report, $this->trials, $this->reviews, $this->alerts ),
			new Privacy( $this->store, $this->changes, $this->trials, $this->reviews ),
			new Abilities( $this->settings, $this->store, $this->recommender, $this->report, $this->changes, $this->applier, $this->trials, $this->reviews ),
		);

		foreach ( $services as $service ) {
			$service->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'role-right-sizer', new Command( $this->settings, $this->store, $this->recommender, $this->report, $this->changes, $this->applier ) );
			\WP_CLI::add_command( 'role-right-sizer trial', new TrialCommand( $this->trials ) );
			\WP_CLI::add_command( 'role-right-sizer review', new ReviewCommand( $this->reviews ) );
			\WP_CLI::add_command( 'role-right-sizer alerts', new AlertsCommand( $this->alerts ) );
			\WP_CLI::add_command( 'role-right-sizer impact', new ImpactCommand( $this->impact ) );
			\WP_CLI::add_command( 'role-right-sizer access', new AccessCommand( new Prober(), $this->applier ) );
		}
	}
}
