<?php
/**
 * Accessibility statement: shortcode and page generator.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Front;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * [orbitstem_accessibility_statement] prints a statement built from the
 * Statement settings, with the latest check date and score kept current.
 */
class Statement {

	const SHORTCODE = 'orbitstem_accessibility_statement';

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
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/**
	 * Creates (or reuses) the statement page as a draft and returns its id.
	 *
	 * @return int|\WP_Error
	 */
	public static function create_page() {
		$st = Settings::get( 'statement' );
		if ( ! empty( $st['page_id'] ) && get_post( (int) $st['page_id'] ) && 'trash' !== get_post_status( (int) $st['page_id'] ) ) {
			return (int) $st['page_id'];
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Accessibility statement', 'orbitstem-accessibility' ),
				'post_content' => '<!-- wp:shortcode -->[' . self::SHORTCODE . ']<!-- /wp:shortcode -->',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		Settings::update( array( 'statement' => array( 'page_id' => (int) $id ) ) );
		return (int) $id;
	}

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public function render() {
		$st      = Settings::get( 'statement' );
		$org     = '' !== $st['organization'] ? $st['organization'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$status  = array(
			/* translators: 1: organization, 2: standard like WCAG 2.2 AA */
			'full'    => __( '%1$s fully conforms to %2$s. This means the content meets the standard without exceptions.', 'orbitstem-accessibility' ),
			/* translators: 1: organization, 2: standard like WCAG 2.2 AA */
			'partial' => __( 'This website of %1$s partially conforms to %2$s. This means some parts of the content do not yet fully meet the standard.', 'orbitstem-accessibility' ),
			/* translators: 1: organization, 2: standard like WCAG 2.2 AA */
			'none'    => __( 'This website of %1$s does not yet conform to %2$s. We are working to improve it.', 'orbitstem-accessibility' ),
		);
		$summary = $this->plugin->store->summary();
		$last    = get_option( 'orbitstem_a11y_last_run' );

		$out = '<div class="oa11y-statement">';
		/* translators: %s: organization name */
		$out .= '<p>' . esc_html( sprintf( __( '%s wants everyone to be able to use this website, including people with disabilities and people who use assistive technology such as screen readers, magnifiers or voice control.', 'orbitstem-accessibility' ), $org ) ) . '</p>';
		$out .= '<h2>' . esc_html__( 'Conformance status', 'orbitstem-accessibility' ) . '</h2>';
		$out .= '<p>' . esc_html( sprintf( $status[ $st['status'] ], $org, $st['standard'] ) ) . ' ';
		$out .= esc_html__( 'The Web Content Accessibility Guidelines (WCAG) explain how to make web content more accessible.', 'orbitstem-accessibility' ) . '</p>';

		$out .= '<h2>' . esc_html__( 'What we do', 'orbitstem-accessibility' ) . '</h2><ul>';
		$out .= '<li>' . esc_html__( 'We check the website regularly with automatic tests for common accessibility problems, including colour contrast measured in a real browser.', 'orbitstem-accessibility' ) . '</li>';
		$out .= '<li>' . esc_html__( 'We fix problems we find and check new content as it is written.', 'orbitstem-accessibility' ) . '</li>';
		foreach ( array_filter( array_map( 'trim', explode( "\n", $st['measures'] ) ) ) as $line ) {
			$out .= '<li>' . esc_html( $line ) . '</li>';
		}
		$out .= '</ul>';

		if ( ! empty( $st['show_score'] ) && is_array( $last ) && ! empty( $last['finished'] ) && null !== $summary['score'] ) {
			$out .= '<p>' . esc_html(
				sprintf(
					/* translators: 1: date, 2: number of pages, 3: score */
					_n( 'Last automatic check: %1$s, %2$d page, average score %3$d out of 100.', 'Last automatic check: %1$s, %2$d pages, average score %3$d out of 100.', (int) $summary['pages'], 'orbitstem-accessibility' ),
					wp_date( get_option( 'date_format' ), (int) $last['finished'] ),
					(int) $summary['pages'],
					(int) $summary['score']
				)
			) . '</p>';
		}

		if ( '' !== trim( $st['limitations'] ) ) {
			$out .= '<h2>' . esc_html__( 'Known limitations', 'orbitstem-accessibility' ) . '</h2><ul>';
			foreach ( array_filter( array_map( 'trim', explode( "\n", $st['limitations'] ) ) ) as $line ) {
				$out .= '<li>' . esc_html( $line ) . '</li>';
			}
			$out .= '</ul>';
		}

		$out .= '<h2>' . esc_html__( 'Feedback and contact', 'orbitstem-accessibility' ) . '</h2>';
		$out .= '<p>' . esc_html__( 'If you find a barrier on this website or need content in another format, please tell us. We aim to reply within 5 working days.', 'orbitstem-accessibility' ) . '</p><ul>';
		if ( '' !== $st['email'] ) {
			$out .= '<li>' . esc_html__( 'Email:', 'orbitstem-accessibility' ) . ' <a href="' . esc_url( 'mailto:' . antispambot( $st['email'] ) ) . '">' . esc_html( antispambot( $st['email'] ) ) . '</a></li>';
		}
		if ( '' !== $st['phone'] ) {
			$out .= '<li>' . esc_html__( 'Phone:', 'orbitstem-accessibility' ) . ' <a href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $st['phone'] ) ) . '">' . esc_html( $st['phone'] ) . '</a></li>';
		}
		$out .= '</ul>';

		$modified = ! empty( $st['page_id'] ) ? get_post_modified_time( 'U', true, (int) $st['page_id'] ) : false;
		/* translators: %s: date */
		$out .= '<p><small>' . esc_html( sprintf( __( 'This statement was last updated on %s.', 'orbitstem-accessibility' ), wp_date( get_option( 'date_format' ), $modified ? (int) $modified : time() ) ) ) . '</small></p>';
		$out .= '</div>';
		return $out;
	}
}
