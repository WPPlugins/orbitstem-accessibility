<?php
/**
 * Live page check from the admin bar.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Front;

use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Rules;
use Orbitstem\Accessibility\Scan\Score;
use Orbitstem\Accessibility\Scan\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Accessibility › Check this page" to the admin bar on the front end.
 * The browser runs the visual checks and sends the live page (including
 * anything scripts added) to the server for the structural checks.
 */
class LiveCheck {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Whether this request is the admin's hidden-frame visual check.
	 *
	 * @return bool
	 */
	public static function is_visual_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display switch.
		return isset( $_GET['oa11y_visual'] ) && is_user_logged_in();
	}

	/**
	 * Hooks.
	 */
	public function register() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'init', array( $this, 'visual_mode' ) );
		add_action( 'admin_bar_menu', array( $this, 'menu' ), 90 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * The hidden-frame check sees the page without the admin bar.
	 */
	public function visual_mode() {
		if ( self::is_visual_request() ) {
			add_filter( 'show_admin_bar', '__return_false', 1000 );
		}
	}

	/**
	 * Whether the current user may run the live check here.
	 *
	 * @return bool
	 */
	private function allowed() {
		return current_user_can( 'edit_posts' ) && is_admin_bar_showing() && ! self::is_visual_request() && ! is_customize_preview();
	}

	/**
	 * Admin bar menu.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public function menu( $bar ) {
		if ( ! $this->allowed() ) {
			return;
		}
		$page  = $this->current_page();
		$score = $page && null !== $page['score'] ? (int) $page['score'] : null;
		$title = '<span class="ab-icon dashicons dashicons-universal-access-alt" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Accessibility', 'orbitstem-accessibility' ) . '</span>';
		if ( null !== $score ) {
			$title .= ' <span class="oa11y-ab-score oa11y-ab-score--' . esc_attr( Score::band( $score ) ) . '">' . esc_html( (string) $score ) . '<span class="screen-reader-text"> ' . esc_html__( 'out of 100', 'orbitstem-accessibility' ) . '</span></span>';
		}
		$bar->add_node(
			array(
				'id'    => 'oa11y',
				'title' => $title,
				'href'  => '#',
				'meta'  => array( 'class' => 'oa11y-ab' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'oa11y',
				'id'     => 'oa11y-check',
				'title'  => esc_html__( 'Check this page', 'orbitstem-accessibility' ),
				'href'   => '#',
			)
		);
		if ( current_user_can( Plugin::CAP ) ) {
			$bar->add_node(
				array(
					'parent' => 'oa11y',
					'id'     => 'oa11y-dashboard',
					'title'  => esc_html__( 'Site results', 'orbitstem-accessibility' ),
					'href'   => admin_url( 'admin.php?page=orbitstem-accessibility' ),
				)
			);
		}
	}

	/**
	 * Stored result for this address.
	 *
	 * @return array|null
	 */
	private function current_page() {
		$url = $this->current_url();
		return '' === $url ? null : $this->plugin->store->page_by_url( $url, self::member_page() );
	}

	/**
	 * Whether this page looks different for logged-in people, so its live
	 * check result is saved as the logged-in view (the site check, which
	 * runs logged out, then never overwrites or removes it).
	 *
	 * @return bool
	 */
	public static function member_page() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$member = false;
		foreach ( array( 'is_account_page', 'is_checkout', 'is_cart' ) as $fn ) {
			if ( function_exists( $fn ) && $fn() ) {
				$member = true;
			}
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$member = $member
					|| 'private' === $post->post_status
					|| '' !== $post->post_password
					// LearnDash courses, lessons, topics and quizzes.
					|| 0 === strpos( $post->post_type, 'sfwd-' )
					// MemberPress: content covered by an access rule.
					|| self::memberpress_rule( $post );
			}
		}
		// The admin said so earlier with the switch in the check panel.
		if ( ! $member && Plugin::instance() ) {
			$url    = self::address();
			$member = '' !== $url && null !== Plugin::instance()->store->page_by_url( $url, true );
		}
		/**
		 * Whether the current page is one only logged-in people see as it is
		 * (membership, course or account pages).
		 *
		 * @param bool $member Logged-in view.
		 */
		return (bool) apply_filters( 'orbitstem_a11y_member_page', $member );
	}

	/**
	 * Whether MemberPress protects a post with an access rule.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function memberpress_rule( $post ) {
		try {
			if ( is_callable( array( 'MeprRule', 'get_rules' ) ) ) {
				return (bool) call_user_func( array( 'MeprRule', 'get_rules' ), $post );
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return false;
	}

	/**
	 * The address being viewed.
	 *
	 * @return string
	 */
	private function current_url() {
		return self::address();
	}

	/**
	 * The address being viewed.
	 *
	 * @return string
	 */
	public static function address() {
		if ( empty( $_SERVER['HTTP_HOST'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		$scheme = is_ssl() ? 'https://' : 'http://';
		return esc_url_raw( $scheme . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
	}

	/**
	 * Scripts for the live check.
	 */
	public function assets() {
		if ( ! $this->allowed() ) {
			return;
		}
		$post_id  = is_singular() ? (int) get_queried_object_id() : 0;
		$can_save = \Orbitstem\Accessibility\Rest\Api::can_save( $this->current_url(), $post_id );
		wp_enqueue_style( 'orbitstem-a11y-live', ORBITSTEM_A11Y_URL . 'assets/live.css', array( 'dashicons' ), ORBITSTEM_A11Y_VERSION );
		wp_enqueue_script(
			'orbitstem-a11y-engine',
			ORBITSTEM_A11Y_URL . 'assets/engine.js',
			array(),
			ORBITSTEM_A11Y_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_enqueue_script(
			'orbitstem-a11y-live',
			ORBITSTEM_A11Y_URL . 'assets/live.js',
			array( 'orbitstem-a11y-engine' ),
			ORBITSTEM_A11Y_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display switches.
		$find = isset( $_GET['oa11y_find'] ) ? sanitize_key( wp_unslash( $_GET['oa11y_find'] ) ) : '';
		$auto = isset( $_GET['oa11y_check'] ) || '' !== $find;
		// phpcs:enable
		wp_localize_script(
			'orbitstem-a11y-live',
			'oa11yLive',
			array(
				'rest'      => esc_url_raw( rest_url( 'orbitstem-a11y/v1/' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'rules'     => Rules::for_js(),
				'postId'    => $post_id,
				'canSave'   => $can_save,
				'member'    => self::member_page(),
				'canIgnore' => current_user_can( Plugin::CAP ),
				'auto'      => $auto,
				'find'      => $find,
				'admin'     => admin_url( 'admin.php?page=orbitstem-accessibility' ),
				'types'     => array(
					'problem' => Rules::type_label( 'problem' ),
					'warning' => Rules::type_label( 'warning' ),
					'review'  => Rules::type_label( 'review' ),
				),
				'i18n'      => array(
					'title'      => __( 'Accessibility check', 'orbitstem-accessibility' ),
					'checking'   => __( 'Checking this page…', 'orbitstem-accessibility' ),
					'done'       => __( 'Check finished.', 'orbitstem-accessibility' ),
					'failed'     => __( 'The check could not finish. Please reload the page and try again.', 'orbitstem-accessibility' ),
					'close'      => __( 'Close', 'orbitstem-accessibility' ),
					'score'      => __( 'Score', 'orbitstem-accessibility' ),
					'outOf'      => __( 'out of 100', 'orbitstem-accessibility' ),
					'all'        => __( 'All', 'orbitstem-accessibility' ),
					'none'       => __( 'No problems found by automatic checks. Automatic checks find about a third of all accessibility problems, so also try the page with a keyboard and a screen reader.', 'orbitstem-accessibility' ),
					'show'       => __( 'Show on page', 'orbitstem-accessibility' ),
					'hiddenEl'   => __( 'This element is hidden right now (for example inside a closed menu), so it cannot be shown.', 'orbitstem-accessibility' ),
					'ignore'     => __( 'Not a problem', 'orbitstem-accessibility' ),
					'ignored'    => __( 'Marked as not a problem everywhere.', 'orbitstem-accessibility' ),
					'why'        => __( 'Why it matters:', 'orbitstem-accessibility' ),
					'fix'        => __( 'How to fix:', 'orbitstem-accessibility' ),
					'wcag'       => __( 'WCAG', 'orbitstem-accessibility' ),
					'saved'      => __( 'Saved to your site results.', 'orbitstem-accessibility' ),
					'member'     => __( 'This page is for logged-in people only (account, member or course page)', 'orbitstem-accessibility' ),
					'memberOn'   => __( 'Saved as the logged-in view. The site check runs logged out, so it will not overwrite or remove this result.', 'orbitstem-accessibility' ),
					'memberOff'  => __( 'Saved as the normal page. The next site check, which runs logged out, replaces this result.', 'orbitstem-accessibility' ),
					'focusSkip'  => __( 'Focus visibility was not measured because the last action was a mouse click. Press Tab once and run the check again, or use the deep check on the Accessibility screen.', 'orbitstem-accessibility' ),
					'shown'      => __( 'Shown on the page.', 'orbitstem-accessibility' ),
					'siteResult' => __( 'Site results', 'orbitstem-accessibility' ),
					'more'       => __( 'Learn more', 'orbitstem-accessibility' ),
				),
			)
		);
	}
}
