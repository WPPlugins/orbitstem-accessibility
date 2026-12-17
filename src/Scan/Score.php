<?php
/**
 * Accessibility score (0–100).
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * A fixed pool of points is split across rules by weight. A rule costs its
 * weight once (a problem) or half (a warning), however many elements fail it:
 * fifty images from one template are one root cause. "Check by hand" items
 * never cost points. The same maths runs in assets/engine.js (score()).
 */
class Score {

	/**
	 * Score for a list of rule ids found (ignored issues already removed).
	 *
	 * @param string[] $rule_ids Rule ids of open issues (duplicates fine).
	 * @param bool     $visual   Whether browser checks ran (else their rules are left out of the pool).
	 * @param bool     $page     Whether page-level rules apply (full page, not a content fragment).
	 * @return int
	 */
	public static function calculate( array $rule_ids, $visual = true, $page = true ) {
		$found = array_flip( $rule_ids );
		$total = 0;
		$lost  = 0.0;
		foreach ( Rules::all() as $id => $rule ) {
			$weight = (int) $rule['weight'];
			if ( $weight <= 0 || 'review' === $rule['type'] ) {
				continue;
			}
			if ( ! $visual && 'visual' === $rule['source'] && ! isset( $found[ $id ] ) ) {
				continue; // Not measured (inline colours found by the server still count).
			}
			if ( ! $page && 'page' === $rule['scope'] ) {
				continue;
			}
			$total += $weight;
			if ( isset( $found[ $id ] ) ) {
				$lost += 'problem' === $rule['type'] ? $weight : $weight / 2;
			}
		}
		if ( $total <= 0 ) {
			return 100;
		}
		return (int) max( 0, min( 100, round( 100 * ( $total - $lost ) / $total ) ) );
	}

	/**
	 * Plain label for a score.
	 *
	 * @param int|null $score Score.
	 * @return string good|fair|poor|none
	 */
	public static function band( $score ) {
		if ( null === $score ) {
			return 'none';
		}
		if ( $score >= 90 ) {
			return 'good';
		}
		return $score >= 70 ? 'fair' : 'poor';
	}

	/**
	 * Translated label for a band.
	 *
	 * @param string $band Band.
	 * @return string
	 */
	public static function band_label( $band ) {
		$labels = array(
			'good' => __( 'Good', 'orbitstem-accessibility' ),
			'fair' => __( 'Needs work', 'orbitstem-accessibility' ),
			'poor' => __( 'Poor', 'orbitstem-accessibility' ),
			'none' => __( 'Not checked', 'orbitstem-accessibility' ),
		);
		return isset( $labels[ $band ] ) ? $labels[ $band ] : '';
	}
}
