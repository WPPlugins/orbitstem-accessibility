<?php
/**
 * Admin menu, shared layout, form handlers and CSV export.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Admin;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Front\Statement;
use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Accessibility menu and handles every admin form.
 */
class Admin {

	const SLUG = 'orbitstem-accessibility';
	const CAP  = Plugin::CAP;

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Screens.
	 *
	 * @var Screens
	 */
	private $screens;

	/**
	 * Tools.
	 *
	 * @var Tools
	 */
	private $tools;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin  = $plugin;
		$this->screens = new Screens( $plugin );
		$this->tools   = new Tools( $plugin );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_oa11y_save', array( $this, 'save' ) );
		add_action( 'admin_post_oa11y_fix_on', array( $this, 'fix_on' ) );
		add_action( 'admin_post_oa11y_statement_page', array( $this, 'statement_page' ) );
		add_action( 'admin_post_oa11y_export', array( $this, 'export' ) );
		add_action( 'admin_post_oa11y_clear', array( $this, 'clear' ) );
		add_action( 'admin_post_oa11y_rescan', array( $this, 'rescan' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ORBITSTEM_A11Y_FILE ), array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Screen slugs => [ menu label, page title ].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function screens() {
		return array(
			self::SLUG                 => array( __( 'Overview', 'orbitstem-accessibility' ), __( 'Accessibility', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-problems'  => array( __( 'Problems', 'orbitstem-accessibility' ), __( 'Problems', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-pages'     => array( __( 'Pages', 'orbitstem-accessibility' ), __( 'Pages', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-fixes'     => array( __( 'Automatic fixes', 'orbitstem-accessibility' ), __( 'Automatic fixes', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-images'    => array( __( 'Image text', 'orbitstem-accessibility' ), __( 'Image text', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-toolbar'   => array( __( 'Visitor toolbar', 'orbitstem-accessibility' ), __( 'Visitor toolbar', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-statement' => array( __( 'Statement', 'orbitstem-accessibility' ), __( 'Accessibility statement', 'orbitstem-accessibility' ) ),
			'orbitstem-a11y-settings'  => array( __( 'Settings', 'orbitstem-accessibility' ), __( 'Settings', 'orbitstem-accessibility' ) ),
		);
	}

	/**
	 * Registers the menu.
	 */
	public function menu() {
		$summary = $this->plugin->store->summary();
		$bubble  = $summary['problems'] > 0 ? ' <span class="awaiting-mod"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $summary['problems'] ) ) . '</span><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: count */ _n( '%s problem', '%s problems', $summary['problems'], 'orbitstem-accessibility' ), number_format_i18n( $summary['problems'] ) ) ) . '</span></span>' : '';
		add_menu_page( __( 'Accessibility', 'orbitstem-accessibility' ), __( 'Accessibility', 'orbitstem-accessibility' ) . $bubble, self::CAP, self::SLUG, array( $this, 'render' ), 'dashicons-universal-access-alt', 81 );
		foreach ( self::screens() as $slug => $labels ) {
			add_submenu_page( self::SLUG, $labels[1], $labels[0], self::CAP, $slug, array( $this, 'render' ) );
		}
	}

	/**
	 * Current screen slug.
	 *
	 * @return string
	 */
	public static function current() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return isset( self::screens()[ $page ] ) ? $page : '';
	}

	/**
	 * Body class on plugin screens.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		return '' !== self::current() ? $classes . ' oa11y-screen' : $classes;
	}

	/**
	 * Assets on plugin screens.
	 */
	public function assets() {
		$current = self::current();
		if ( '' === $current ) {
			return;
		}
		wp_enqueue_style( 'orbitstem-a11y-admin', ORBITSTEM_A11Y_URL . 'assets/admin.css', array(), ORBITSTEM_A11Y_VERSION );
		wp_enqueue_script( 'orbitstem-a11y-engine', ORBITSTEM_A11Y_URL . 'assets/engine.js', array(), ORBITSTEM_A11Y_VERSION, true );
		wp_enqueue_script( 'orbitstem-a11y-admin', ORBITSTEM_A11Y_URL . 'assets/admin.js', array( 'orbitstem-a11y-engine' ), ORBITSTEM_A11Y_VERSION, true );
		wp_localize_script(
			'orbitstem-a11y-admin',
			'oa11yAdmin',
			array(
				'rest'  => esc_url_raw( rest_url( 'orbitstem-a11y/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					/* translators: 1: pages done, 2: total pages */
					'progress'     => __( 'Pages checked: %1$d of %2$d…', 'orbitstem-accessibility' ),
					'starting'     => __( 'Getting the list of pages…', 'orbitstem-accessibility' ),
					'finished'     => __( 'Check finished. Loading results…', 'orbitstem-accessibility' ),
					'failed'       => __( 'Something went wrong. Please reload the page and try again.', 'orbitstem-accessibility' ),
					/* translators: 1: pages done, 2: total pages, 3: page title */
					'visual'       => __( 'Browser check %1$d of %2$d: %3$s', 'orbitstem-accessibility' ),
					'visualNone'   => __( 'Check the whole site first, then run the browser check.', 'orbitstem-accessibility' ),
					'frameTitle'   => __( 'Page being checked (hidden)', 'orbitstem-accessibility' ),
					'saved'        => __( 'Saved.', 'orbitstem-accessibility' ),
					'ignored'      => __( 'Marked as not a problem.', 'orbitstem-accessibility' ),
					'restored'     => __( 'Will be reported again from the next check.', 'orbitstem-accessibility' ),
					'cancelled'    => __( 'Check stopped.', 'orbitstem-accessibility' ),
					/* translators: %d: number of pages that could not be loaded */
					'visualErrors' => __( 'Pages that could not be opened for the browser check: %d.', 'orbitstem-accessibility' ),
				),
			)
		);
	}

	/**
	 * Renders a screen.
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'orbitstem-accessibility' ) );
		}
		$current = self::current();
		$title   = self::screens()[ $current ][1];
		echo '<div class="wrap oa11y-wrap">';
		$this->header( $current, $title );
		$this->notice();
		switch ( $current ) {
			case 'orbitstem-a11y-problems':
				$this->screens->problems();
				break;
			case 'orbitstem-a11y-pages':
				$this->screens->pages();
				break;
			case 'orbitstem-a11y-fixes':
				$this->tools->fixes();
				break;
			case 'orbitstem-a11y-images':
				$this->tools->images();
				break;
			case 'orbitstem-a11y-toolbar':
				$this->tools->toolbar();
				break;
			case 'orbitstem-a11y-statement':
				$this->tools->statement();
				break;
			case 'orbitstem-a11y-settings':
				$this->tools->settings();
				break;
			default:
				$this->screens->overview();
		}
		echo '</div>';
	}

	/**
	 * Brand header and section navigation.
	 *
	 * @param string $current Current slug.
	 * @param string $title   Page title.
	 */
	private function header( $current, $title ) {
		?>
		<div class="oa11y-top">
			<span class="oa11y-top__logo dashicons dashicons-universal-access-alt" aria-hidden="true"></span>
			<span class="oa11y-top__name"><?php esc_html_e( 'Orbitstem Accessibility', 'orbitstem-accessibility' ); ?></span>
			<span class="oa11y-top__version"><?php echo esc_html( 'v' . ORBITSTEM_A11Y_VERSION ); ?></span>
		</div>
		<nav class="oa11y-nav" aria-label="<?php esc_attr_e( 'Accessibility sections', 'orbitstem-accessibility' ); ?>">
			<ul>
				<?php foreach ( self::screens() as $slug => $labels ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"<?php echo $slug === $current ? ' aria-current="page" class="is-active"' : ''; ?>><?php echo esc_html( $labels[0] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<h1 class="oa11y-title"><?php echo esc_html( $title ); ?></h1>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Result notice after a form.
	 */
	private function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['oa11y_done'] ) ? sanitize_key( wp_unslash( $_GET['oa11y_done'] ) ) : '';
		$map  = array(
			'saved'     => __( 'Settings saved.', 'orbitstem-accessibility' ),
			'fix'       => __( 'Automatic fix turned on. Run "Check whole site" again to update the results.', 'orbitstem-accessibility' ),
			'statement' => __( 'Statement page created as a draft. Review it and publish it when ready.', 'orbitstem-accessibility' ),
			'cleared'   => __( 'All results were removed. Your "not a problem" choices were kept.', 'orbitstem-accessibility' ),
			'rescanned' => __( 'Page checked again.', 'orbitstem-accessibility' ),
			'error'     => __( 'That did not work. Please try again.', 'orbitstem-accessibility' ),
		);
		if ( isset( $map[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $done ? 'error' : 'success', esc_html( $map[ $done ] ) );
		}
	}

	/**
	 * Redirect back with a notice.
	 *
	 * @param string $slug Screen.
	 * @param string $done Notice key.
	 * @param array  $args Extra args.
	 */
	private function back( $slug, $done, array $args = array() ) {
		wp_safe_redirect(
			add_query_arg(
				array_merge(
					array(
						'page'       => $slug,
						'oa11y_done' => $done,
					),
					$args
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Stops users without the plugin capability. Each handler then checks its
	 * own nonce with check_admin_referer().
	 */
	private function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'orbitstem-accessibility' ), 403 );
		}
	}

	/**
	 * Saves a settings section.
	 */
	public function save() {
		$this->guard();
		check_admin_referer( 'oa11y_save' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::sanitize() sanitises every field.
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$input   = isset( $_POST['oa11y'] ) && is_array( $_POST['oa11y'] ) ? wp_unslash( $_POST['oa11y'] ) : array();
		// phpcs:enable
		$slug    = 'orbitstem-a11y-settings';
		$changes = array();
		switch ( $section ) {
			case 'fixes':
				$changes = array( 'fixes' => array_fill_keys( array_keys( Settings::fixes() ), false ) );
				foreach ( array_keys( Settings::fixes() ) as $key ) {
					$changes['fixes'][ $key ] = ! empty( $input['fixes'][ $key ] );
				}
				$changes['focus_smart'] = ! empty( $input['focus_smart'] );
				$slug                   = 'orbitstem-a11y-fixes';
				break;
			case 'toolbar':
				$changes = array(
					'toolbar' => array(
						'enabled'        => ! empty( $input['toolbar']['enabled'] ),
						'position'       => isset( $input['toolbar']['position'] ) ? $input['toolbar']['position'] : 'right',
						'color'          => isset( $input['toolbar']['color'] ) ? $input['toolbar']['color'] : '',
						'features'       => isset( $input['toolbar']['features'] ) ? (array) $input['toolbar']['features'] : array(),
						'statement_link' => ! empty( $input['toolbar']['statement_link'] ),
					),
				);
				$slug    = 'orbitstem-a11y-toolbar';
				break;
			case 'statement':
				$st      = isset( $input['statement'] ) ? (array) $input['statement'] : array();
				$changes = array(
					'statement' => array(
						'organization' => isset( $st['organization'] ) ? $st['organization'] : '',
						'email'        => isset( $st['email'] ) ? $st['email'] : '',
						'phone'        => isset( $st['phone'] ) ? $st['phone'] : '',
						'standard'     => isset( $st['standard'] ) ? $st['standard'] : '',
						'status'       => isset( $st['status'] ) ? $st['status'] : '',
						'limitations'  => isset( $st['limitations'] ) ? $st['limitations'] : '',
						'measures'     => isset( $st['measures'] ) ? $st['measures'] : '',
						'show_score'   => ! empty( $st['show_score'] ),
					),
				);
				$slug    = 'orbitstem-a11y-statement';
				break;
			case 'settings':
				$changes = array(
					'post_types'       => isset( $input['post_types'] ) ? (array) $input['post_types'] : array(),
					'include_archives' => ! empty( $input['include_archives'] ),
					'schedule'         => isset( $input['schedule'] ) ? $input['schedule'] : 'weekly',
					'email_enabled'    => ! empty( $input['email_enabled'] ),
					'email'            => isset( $input['email'] ) ? $input['email'] : '',
					'editor_checks'    => ! empty( $input['editor_checks'] ),
					'list_column'      => ! empty( $input['list_column'] ),
					'delete_data'      => ! empty( $input['delete_data'] ),
				);
				break;
			default:
				$this->back( $slug, 'error' );
		}
		Settings::update( $changes );
		$this->plugin->scanner->sync_schedule();
		$this->back( $slug, 'saved' );
	}

	/**
	 * Turns on one automatic fix (from Overview or Problems).
	 */
	public function fix_on() {
		$this->guard();
		check_admin_referer( 'oa11y_fix_on' );
		$key  = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
		$back = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : self::SLUG;
		if ( ! isset( Settings::fixes()[ $key ] ) ) {
			$this->back( $back, 'error' );
		}
		Settings::update( array( 'fixes' => array( $key => true ) ) );
		$this->back( isset( self::screens()[ $back ] ) ? $back : self::SLUG, 'fix' );
	}

	/**
	 * Creates the statement page.
	 */
	public function statement_page() {
		$this->guard();
		check_admin_referer( 'oa11y_statement_page' );
		$id = Statement::create_page();
		$this->back( 'orbitstem-a11y-statement', is_wp_error( $id ) ? 'error' : 'statement' );
	}

	/**
	 * Removes every stored result.
	 */
	public function clear() {
		$this->guard();
		check_admin_referer( 'oa11y_clear' );
		$this->plugin->scanner->cancel();
		$this->plugin->store->clear();
		delete_option( 'orbitstem_a11y_last_run' );
		$this->back( 'orbitstem-a11y-settings', 'cleared' );
	}

	/**
	 * Re-checks one page.
	 */
	public function rescan() {
		$this->guard();
		check_admin_referer( 'oa11y_rescan' );
		$id   = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
		$page = $this->plugin->store->page( $id );
		if ( ! $page ) {
			$this->back( 'orbitstem-a11y-pages', 'error' );
		}
		$ok = $page['post_id'] ? $this->plugin->scanner->scan_post( (int) $page['post_id'] ) : $this->plugin->scanner->scan_url(
			$page['url'],
			array(
				'kind'  => $page['kind'],
				'title' => $page['title'],
			)
		);
		$this->back( 'orbitstem-a11y-pages', $ok ? 'rescanned' : 'error', array( 'report' => $id ) );
	}

	/**
	 * CSV export of open issues.
	 */
	public function export() {
		$this->guard();
		check_admin_referer( 'oa11y_export' );
		$page_id = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : 0;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="accessibility-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM so Excel reads UTF-8.
		fputcsv( $out, array( 'Page', 'URL', 'Score', 'Type', 'Check', 'WCAG', 'Level', 'Detail', 'Element', 'Selector', 'How to fix' ) );
		foreach ( $this->plugin->store->export_rows( $page_id ) as $row ) {
			$rule = Rules::get( $row['rule'] );
			if ( ! $rule ) {
				continue;
			}
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_cell' ),
					array( $row['title'], $row['url'], $row['score'], Rules::type_label( $rule['type'] ), $rule['title'], $rule['wcag'], $rule['level'], $row['detail'], $row['snippet'], $row['selector'], $rule['fix'] )
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming download.
		exit;
	}

	/**
	 * Guards spreadsheet formulas in CSV cells.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Check site', 'orbitstem-accessibility' ) . '</a>' );
		return $links;
	}
}
