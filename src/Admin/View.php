<?php
/**
 * Small shared admin view helpers.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Admin;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Scan\Rules;
use Orbitstem\Accessibility\Scan\Score;

defined( 'ABSPATH' ) || exit;

/**
 * Markup builders. Everything returned is escaped HTML.
 */
class View {

	/**
	 * Score ring.
	 *
	 * @param int|null $score Score.
	 * @param string   $size  Size class (big|small).
	 * @return string
	 */
	public static function ring( $score, $size = 'big' ) {
		$band = Score::band( $score );
		return sprintf(
			'<span class="oa11y-ring oa11y-ring--%1$s oa11y-ring--%2$s" style="--oa11y-pct:%3$d"><span class="oa11y-ring__num">%4$s</span><span class="screen-reader-text"> %5$s, %6$s</span></span>',
			esc_attr( $band ),
			esc_attr( $size ),
			null === $score ? 0 : (int) $score,
			null === $score ? '–' : esc_html( (string) $score ),
			esc_html__( 'out of 100', 'orbitstem-accessibility' ),
			esc_html( Score::band_label( $band ) )
		);
	}

	/**
	 * Small score badge for tables.
	 *
	 * @param int|null $score Score.
	 * @return string
	 */
	public static function score_badge( $score ) {
		$band = Score::band( $score );
		return sprintf( '<span class="oa11y-score oa11y-score--%1$s">%2$s<span class="screen-reader-text"> %3$s</span></span>', esc_attr( $band ), null === $score ? '–' : esc_html( (string) $score ), esc_html( Score::band_label( $band ) ) );
	}

	/**
	 * Type badge.
	 *
	 * @param string $type problem|warning|review.
	 * @return string
	 */
	public static function type_badge( $type ) {
		return sprintf( '<span class="oa11y-badge oa11y-badge--%1$s">%2$s</span>', esc_attr( $type ), esc_html( Rules::type_label( $type ) ) );
	}

	/**
	 * WCAG reference link.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function wcag( array $rule ) {
		if ( '' === $rule['wcag'] ) {
			return '<span class="oa11y-wcag">' . esc_html__( 'Best practice', 'orbitstem-accessibility' ) . '</span>';
		}
		$label = 'WCAG ' . $rule['wcag'] . ( $rule['level'] ? ' (' . $rule['level'] . ')' : '' );
		$url   = Rules::wcag_url( $rule['wcag'] );
		if ( '' === $url ) {
			return '<span class="oa11y-wcag">' . esc_html( $label ) . '</span>';
		}
		return sprintf( '<a class="oa11y-wcag" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>', esc_url( $url ), esc_html( $label ), esc_html__( '(opens in a new tab)', 'orbitstem-accessibility' ) );
	}

	/**
	 * Code snippet.
	 *
	 * @param string $snippet HTML snippet (shown as text).
	 * @return string
	 */
	public static function code( $snippet ) {
		return '' === $snippet ? '' : '<code class="oa11y-code">' . esc_html( $snippet ) . '</code>';
	}

	/**
	 * Human time since a GMT MySQL date.
	 *
	 * @param string|null $gmt Date.
	 * @return string
	 */
	public static function ago( $gmt ) {
		if ( empty( $gmt ) ) {
			return __( 'never', 'orbitstem-accessibility' );
		}
		$time = strtotime( $gmt . ' UTC' );
		/* translators: %s: time like "3 hours" */
		return sprintf( __( '%s ago', 'orbitstem-accessibility' ), human_time_diff( $time, time() ) );
	}

	/**
	 * Link that opens a page with the live check and points at one issue.
	 *
	 * @param string $url         Page URL.
	 * @param string $fingerprint Issue fingerprint ('' to just run the check).
	 * @return string
	 */
	public static function live_url( $url, $fingerprint = '' ) {
		$args = array( 'oa11y_check' => 1 );
		if ( '' !== $fingerprint ) {
			$args['oa11y_find'] = $fingerprint;
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * "Turn on automatic fix" form for a rule (empty when none or already on).
	 *
	 * @param array  $rule Rule.
	 * @param string $back Screen to return to.
	 * @return string
	 */
	public static function fix_button( array $rule, $back ) {
		if ( '' === $rule['autofix'] ) {
			return '';
		}
		$fixes = Settings::fixes();
		if ( ! \Orbitstem\Accessibility\Fix\Fixes::available( $rule['autofix'] ) ) {
			return '<span class="oa11y-fixed">' . esc_html__( 'Automatic fix needs WordPress 6.9 or later', 'orbitstem-accessibility' ) . '</span>';
		}
		if ( Settings::fix_on( $rule['autofix'] ) ) {
			return '<span class="oa11y-fixed"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'Automatic fix is on', 'orbitstem-accessibility' ) . '</span>';
		}
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="oa11y-inline-form">';
		$html .= wp_nonce_field( 'oa11y_fix_on', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="oa11y_fix_on"><input type="hidden" name="fix" value="' . esc_attr( $rule['autofix'] ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		/* translators: %s: name of the fix */
		$html .= '<button type="submit" class="button button-small">' . esc_html( sprintf( __( 'Turn on fix: %s', 'orbitstem-accessibility' ), $fixes[ $rule['autofix'] ][0] ) ) . '</button>';
		$html .= '</form>';
		return $html;
	}
}
