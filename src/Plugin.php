<?php
/**
 * Service container and bootstrap.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility;

use Orbitstem\Accessibility\Admin\Admin;
use Orbitstem\Accessibility\Admin\Editor;
use Orbitstem\Accessibility\Core\Installer;
use Orbitstem\Accessibility\Fix\Fixes;
use Orbitstem\Accessibility\Front\LiveCheck;
use Orbitstem\Accessibility\Front\Statement;
use Orbitstem\Accessibility\Front\Toolbar;
use Orbitstem\Accessibility\Rest\Api;
use Orbitstem\Accessibility\Scan\Scanner;
use Orbitstem\Accessibility\Scan\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the shared services.
 */
class Plugin {

	/**
	 * Capability for the plugin's screens and data. Anyone who can manage
	 * options has it; role editors can grant it to other roles (or take it
	 * away from administrators by setting it to false).
	 */
	const CAP = 'orbitstem_a11y_manage';

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Results store.
	 *
	 * @var Store
	 */
	public $store;

	/**
	 * Scanner.
	 *
	 * @var Scanner
	 */
	public $scanner;

	/**
	 * Fixes.
	 *
	 * @var Fixes
	 */
	public $fixes;

	/**
	 * The instance (null before boot).
	 *
	 * @return Plugin|null
	 */
	public static function instance() {
		return self::$instance;
	}

	/**
	 * Boots the plugin on plugins_loaded.
	 */
	public static function boot() {
		if ( self::$instance ) {
			return;
		}
		Installer::maybe_upgrade();
		self::$instance = new self();
		self::$instance->init();
	}

	/**
	 * Creates services and registers hooks.
	 */
	private function init() {
		$this->store   = new Store();
		$this->scanner = new Scanner( $this->store );
		$this->fixes   = new Fixes();

		$this->scanner->register();
		$this->fixes->register();
		( new Api( $this ) )->register();
		( new LiveCheck( $this ) )->register();
		( new Toolbar() )->register();
		( new Statement( $this ) )->register();

		if ( is_admin() ) {
			( new Admin( $this ) )->register();
			( new Editor( $this ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'orbitstem-a11y', new Cli\Command( $this ) );
		}

		add_action( 'wp_initialize_site', array( $this, 'new_site' ), 20 );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ), 10, 1 );
	}

	/**
	 * Gives the plugin capability to users who can manage options, unless a
	 * role or user has it set explicitly.
	 *
	 * @param array $allcaps The user's capabilities.
	 * @return array
	 */
	public static function grant_cap( $allcaps ) {
		if ( ! isset( $allcaps[ self::CAP ] ) && ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * Creates tables for a new multisite site when network-active.
	 *
	 * @param \WP_Site $site Site.
	 */
	public function new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( ORBITSTEM_A11Y_FILE ) ) ) {
			switch_to_blog( $site->blog_id );
			Installer::install();
			restore_current_blog();
		}
	}
}
