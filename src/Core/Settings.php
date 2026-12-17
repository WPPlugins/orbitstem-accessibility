<?php
/**
 * Plugin settings: one option, typed defaults, strict sanitising.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the orbitstem_a11y_settings option.
 */
class Settings {

	const OPTION = 'orbitstem_a11y_settings';

	/**
	 * Cached merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Automatic fixes: key => [ label, plain description, WCAG ].
	 * All are off until the site owner turns them on.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function fixes() {
		return array(
			'skip_link'          => array( __( 'Add a "Skip to content" link', 'orbitstem-accessibility' ), __( 'Keyboard users can jump past the menu straight to the page content. The link only appears when it gets keyboard focus.', 'orbitstem-accessibility' ), '2.4.1' ),
			'focus_outline'      => array( __( 'Always show where keyboard focus is', 'orbitstem-accessibility' ), __( 'Adds a clear outline around the link or button that has keyboard focus, even if your theme removed it. Mouse users do not see it.', 'orbitstem-accessibility' ), '2.4.7' ),
			'media_alt'          => array( __( 'Use the image text from the Media Library', 'orbitstem-accessibility' ), __( 'When an image in a post has no text description, use the one saved for that image in the Media Library (or mark it decorative).', 'orbitstem-accessibility' ), '1.1.1' ),
			'new_window_warning' => array( __( 'Say when a link opens a new tab', 'orbitstem-accessibility' ), __( 'Screen reader users hear "opens in a new tab" on links that open a new tab, so they are not lost.', 'orbitstem-accessibility' ), '3.2.5' ),
			'link_names'         => array( __( 'Name icon-only social and email links', 'orbitstem-accessibility' ), __( 'Links that show only an icon (Facebook, Instagram, email…) get a name such as "Facebook" so screen readers can announce them.', 'orbitstem-accessibility' ), '2.4.4' ),
			'read_more'          => array( __( 'Make "Read more" links clear', 'orbitstem-accessibility' ), __( 'Screen readers hear the post title with "Read more" and "Continue reading" links (for example "Read more: Spring menu"), so they say where they go. The visible text does not change.', 'orbitstem-accessibility' ), '2.4.4' ),
			'viewport_zoom'      => array( __( 'Allow zooming on phones', 'orbitstem-accessibility' ), __( 'Removes theme settings that stop people from zooming in with two fingers.', 'orbitstem-accessibility' ), '1.4.4' ),
			'html_lang'          => array( __( 'Set the page language', 'orbitstem-accessibility' ), __( 'Adds the site language to pages whose theme forgot it, so screen readers use the right voice.', 'orbitstem-accessibility' ), '3.1.1' ),
			'positive_tabindex'  => array( __( 'Fix a jumbled keyboard order', 'orbitstem-accessibility' ), __( 'Removes forced tab orders (tabindex above 0) so the keyboard moves through the page in reading order.', 'orbitstem-accessibility' ), '2.4.3' ),
			'iframe_titles'      => array( __( 'Name embedded content', 'orbitstem-accessibility' ), __( 'Embedded videos, maps and forms without a title get one, such as "Embedded content from youtube.com".', 'orbitstem-accessibility' ), '4.1.2' ),
			'stop_autoplay'      => array( __( 'Stop sound that plays by itself', 'orbitstem-accessibility' ), __( 'Videos and audio that would start playing with sound wait until the visitor presses play. Muted background videos keep playing.', 'orbitstem-accessibility' ), '1.4.2' ),
			'underline_links'    => array( __( 'Underline links in text', 'orbitstem-accessibility' ), __( 'Links inside your posts and pages are underlined, so people who cannot see colours well can still find them.', 'orbitstem-accessibility' ), '1.4.1' ),
			'reduce_motion'      => array( __( 'Respect "reduce motion"', 'orbitstem-accessibility' ), __( 'Visitors who asked their device for less motion see no animations or smooth scrolling.', 'orbitstem-accessibility' ), '2.3.3' ),
		);
	}

	/**
	 * Visitor toolbar features: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function toolbar_features() {
		return array(
			'text_size' => __( 'Bigger text', 'orbitstem-accessibility' ),
			'spacing'   => __( 'More space between lines and letters', 'orbitstem-accessibility' ),
			'font'      => __( 'Easy-to-read font', 'orbitstem-accessibility' ),
			'contrast'  => __( 'High contrast', 'orbitstem-accessibility' ),
			'links'     => __( 'Highlight links', 'orbitstem-accessibility' ),
			'motion'    => __( 'Stop animations', 'orbitstem-accessibility' ),
			'focus'     => __( 'Bigger focus outline', 'orbitstem-accessibility' ),
			'cursor'    => __( 'Big cursor', 'orbitstem-accessibility' ),
			'guide'     => __( 'Reading guide', 'orbitstem-accessibility' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'       => array(),
			'include_archives' => true,
			'schedule'         => 'weekly',
			'email_enabled'    => false,
			'email'            => '',
			'editor_checks'    => true,
			'list_column'      => true,
			'fixes'            => array_fill_keys( array_keys( self::fixes() ), false ),
			'focus_smart'      => true,
			'toolbar'          => array(
				'enabled'        => false,
				'position'       => 'right',
				'color'          => '#1d4ed8',
				'features'       => array_keys( self::toolbar_features() ),
				'statement_link' => true,
			),
			'statement'        => array(
				'organization' => '',
				'email'        => '',
				'phone'        => '',
				'standard'     => 'WCAG 2.2 AA',
				'status'       => 'partial',
				'limitations'  => '',
				'measures'     => '',
				'show_score'   => true,
				'page_id'      => 0,
			),
			'delete_data'      => false,
		);
	}

	/**
	 * All settings, merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether an automatic fix is on.
	 *
	 * @param string $key Fix key.
	 * @return bool
	 */
	public static function fix_on( $key ) {
		$fixes = self::get( 'fixes' );
		return ! empty( $fixes[ $key ] );
	}

	/**
	 * Saves a partial update (sanitised) and returns the result.
	 *
	 * @param array $changes Changed keys (raw input).
	 * @return array
	 */
	public static function update( array $changes ) {
		$next = self::sanitize( self::merge( self::all(), $changes ) );
		update_option( self::OPTION, $next, true );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Clears the in-memory cache (tests, option changes elsewhere).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Recursive merge where $over wins, list values replace instead of merging.
	 *
	 * @param array $base Base.
	 * @param array $over Override.
	 * @return array
	 */
	private static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			if ( ! array_key_exists( $key, $base ) ) {
				continue;
			}
			if ( is_array( $base[ $key ] ) && is_array( $value ) && self::is_assoc( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether an array has string keys.
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_assoc( array $value ) {
		return array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Sanitises a full settings array.
	 *
	 * @param array $raw Raw (already merged over defaults).
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$d   = self::defaults();
		$out = $d;

		$types             = array_keys( self::scannable_post_types() );
		$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $raw['post_types'] ), $types ) );

		$out['include_archives'] = ! empty( $raw['include_archives'] );
		$out['schedule']         = in_array( $raw['schedule'], array( 'off', 'daily', 'weekly', 'monthly' ), true ) ? $raw['schedule'] : $d['schedule'];
		$out['email_enabled']    = ! empty( $raw['email_enabled'] );
		$out['email']            = implode( ', ', array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) $raw['email'] ) ) ), 'is_email' ) );
		$out['editor_checks']    = ! empty( $raw['editor_checks'] );
		$out['list_column']      = ! empty( $raw['list_column'] );
		$out['delete_data']      = ! empty( $raw['delete_data'] );
		$out['focus_smart']      = ! empty( $raw['focus_smart'] );

		foreach ( array_keys( self::fixes() ) as $key ) {
			$out['fixes'][ $key ] = ! empty( $raw['fixes'][ $key ] );
		}

		$tb                               = (array) $raw['toolbar'];
		$out['toolbar']['enabled']        = ! empty( $tb['enabled'] );
		$out['toolbar']['position']       = in_array( isset( $tb['position'] ) ? $tb['position'] : '', array( 'left', 'right' ), true ) ? $tb['position'] : 'right';
		$color                            = sanitize_hex_color( isset( $tb['color'] ) ? (string) $tb['color'] : '' );
		$out['toolbar']['color']          = $color ? $color : $d['toolbar']['color'];
		$out['toolbar']['features']       = array_values( array_intersect( array_keys( self::toolbar_features() ), array_map( 'sanitize_key', (array) ( isset( $tb['features'] ) ? $tb['features'] : array() ) ) ) );
		$out['toolbar']['statement_link'] = ! empty( $tb['statement_link'] );

		$st                               = (array) $raw['statement'];
		$out['statement']['organization'] = sanitize_text_field( isset( $st['organization'] ) ? $st['organization'] : '' );
		$out['statement']['email']        = sanitize_email( isset( $st['email'] ) ? $st['email'] : '' );
		$out['statement']['phone']        = sanitize_text_field( isset( $st['phone'] ) ? $st['phone'] : '' );
		$out['statement']['standard']     = in_array( isset( $st['standard'] ) ? $st['standard'] : '', array( 'WCAG 2.2 AA', 'WCAG 2.1 AA', 'WCAG 2.2 A' ), true ) ? $st['standard'] : 'WCAG 2.2 AA';
		$out['statement']['status']       = in_array( isset( $st['status'] ) ? $st['status'] : '', array( 'full', 'partial', 'none' ), true ) ? $st['status'] : 'partial';
		$out['statement']['limitations']  = sanitize_textarea_field( isset( $st['limitations'] ) ? $st['limitations'] : '' );
		$out['statement']['measures']     = sanitize_textarea_field( isset( $st['measures'] ) ? $st['measures'] : '' );
		$out['statement']['show_score']   = ! empty( $st['show_score'] );
		$out['statement']['page_id']      = absint( isset( $st['page_id'] ) ? $st['page_id'] : 0 );

		return $out;
	}

	/**
	 * Post types that have a real public page: slug => label.
	 *
	 * @return array<string,string>
	 */
	public static function scannable_post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$out[ $type->name ] = $type->labels->name;
		}
		return $out;
	}

	/**
	 * Post types selected for scanning (all scannable when none chosen).
	 *
	 * @return string[]
	 */
	public static function scan_post_types() {
		$chosen = (array) self::get( 'post_types' );
		$all    = array_keys( self::scannable_post_types() );
		return $chosen ? array_values( array_intersect( $chosen, $all ) ) : $all;
	}
}
