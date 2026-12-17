<?php
/**
 * Block editor checks and the score column on post lists.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Admin;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Editor sidebar + pre-publish panel, and the list column.
 */
class Editor {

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
	 * Hooks.
	 */
	public function register() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this, 'columns' ) );
	}

	/**
	 * Editor script.
	 */
	public function assets() {
		if ( ! Settings::get( 'editor_checks' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! in_array( $screen->post_type, array_keys( Settings::scannable_post_types() ), true ) ) {
			return;
		}
		wp_enqueue_style( 'orbitstem-a11y-editor', ORBITSTEM_A11Y_URL . 'assets/editor.css', array(), ORBITSTEM_A11Y_VERSION );
		wp_enqueue_script(
			'orbitstem-a11y-editor',
			ORBITSTEM_A11Y_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-blocks', 'wp-block-editor', 'wp-i18n' ),
			ORBITSTEM_A11Y_VERSION,
			true
		);
		wp_localize_script(
			'orbitstem-a11y-editor',
			'oa11yEditor',
			array(
				'rules' => Rules::for_js(),
				'types' => array(
					'problem' => Rules::type_label( 'problem' ),
					'warning' => Rules::type_label( 'warning' ),
					'review'  => Rules::type_label( 'review' ),
				),
				'i18n'  => array(
					'title'     => __( 'Accessibility', 'orbitstem-accessibility' ),
					'checking'  => __( 'Checking…', 'orbitstem-accessibility' ),
					'score'     => __( 'Content score', 'orbitstem-accessibility' ),
					'outOf'     => __( 'out of 100', 'orbitstem-accessibility' ),
					'none'      => __( 'No problems found in this content.', 'orbitstem-accessibility' ),
					'note'      => __( 'Checks the content you are writing. Use Accessibility › Check this page on the live page to include your theme, colours and keyboard focus.', 'orbitstem-accessibility' ),
					'select'    => __( 'Select block', 'orbitstem-accessibility' ),
					'autofixed' => __( 'Fixed automatically on your site.', 'orbitstem-accessibility' ),
					'why'       => __( 'Why it matters:', 'orbitstem-accessibility' ),
					'fix'       => __( 'How to fix:', 'orbitstem-accessibility' ),
					'failed'    => __( 'The check could not run. It will try again when you edit.', 'orbitstem-accessibility' ),
					/* translators: %d: number of problems */
					'prepub'    => __( 'Accessibility problems in this content: %d. They make it harder for some people to use.', 'orbitstem-accessibility' ),
					'prepubOk'  => __( 'No accessibility problems found in this content.', 'orbitstem-accessibility' ),
					'open'      => __( 'Show accessibility checks', 'orbitstem-accessibility' ),
				),
			)
		);
	}

	/**
	 * Score column on post lists.
	 */
	public function columns() {
		if ( ! Settings::get( 'list_column' ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		foreach ( Settings::scan_post_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( $this, 'add_column' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		}
	}

	/**
	 * Adds the column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public function add_column( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			if ( 'date' === $key ) {
				$out['oa11y'] = '<span class="dashicons dashicons-universal-access-alt" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Accessibility score', 'orbitstem-accessibility' ) . '</span>';
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out['oa11y'] ) ) {
			$out['oa11y'] = esc_html__( 'Accessibility', 'orbitstem-accessibility' );
		}
		return $out;
	}

	/**
	 * Column cell.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post.
	 */
	public function column( $column, $post_id ) {
		if ( 'oa11y' !== $column ) {
			return;
		}
		$page = $this->plugin->store->page_by_post( (int) $post_id );
		if ( ! $page || null === $page['score'] ) {
			echo '<span aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'Not checked', 'orbitstem-accessibility' ) . '</span>';
			return;
		}
		$link = current_user_can( Plugin::CAP ) ? admin_url( 'admin.php?page=orbitstem-a11y-pages&report=' . (int) $page['id'] ) : '';
		$html = View::score_badge( (int) $page['score'] );
		if ( $link ) {
			printf( '<a href="%1$s" class="oa11y-col-link">%2$s</a>', esc_url( $link ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View.
		} else {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View.
		}
		wp_enqueue_style( 'orbitstem-a11y-column', ORBITSTEM_A11Y_URL . 'assets/admin.css', array(), ORBITSTEM_A11Y_VERSION );
	}
}
