<?php
/**
 * CSS colour parsing and WCAG contrast maths.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Parses hex, rgb(a), hsl(a) and named colours into [r, g, b, a] and
 * computes WCAG 2 contrast ratios.
 */
class Color {

	/**
	 * Named colours most often used in content.
	 *
	 * @var array<string,string>
	 */
	const NAMED = array(
		'black'       => '000000',
		'white'       => 'ffffff',
		'red'         => 'ff0000',
		'green'       => '008000',
		'blue'        => '0000ff',
		'yellow'      => 'ffff00',
		'orange'      => 'ffa500',
		'purple'      => '800080',
		'gray'        => '808080',
		'grey'        => '808080',
		'silver'      => 'c0c0c0',
		'maroon'      => '800000',
		'navy'        => '000080',
		'teal'        => '008080',
		'olive'       => '808000',
		'lime'        => '00ff00',
		'aqua'        => '00ffff',
		'cyan'        => '00ffff',
		'fuchsia'     => 'ff00ff',
		'magenta'     => 'ff00ff',
		'pink'        => 'ffc0cb',
		'gold'        => 'ffd700',
		'lightgray'   => 'd3d3d3',
		'lightgrey'   => 'd3d3d3',
		'darkgray'    => 'a9a9a9',
		'darkgrey'    => 'a9a9a9',
		'whitesmoke'  => 'f5f5f5',
		'gainsboro'   => 'dcdcdc',
		'lightyellow' => 'ffffe0',
		'beige'       => 'f5f5dc',
		'ivory'       => 'fffff0',
		'transparent' => '00000000',
	);

	/**
	 * Parses a CSS colour.
	 *
	 * @param string $value CSS value.
	 * @return array{0:float,1:float,2:float,3:float}|null r,g,b 0–255, a 0–1.
	 */
	public static function parse( $value ) {
		$v = strtolower( trim( (string) $value ) );
		$v = preg_replace( '/\s*!important$/', '', $v );
		if ( '' === $v ) {
			return null;
		}
		if ( isset( self::NAMED[ $v ] ) ) {
			$v = '#' . self::NAMED[ $v ];
		}
		if ( preg_match( '/^#([0-9a-f]{3,8})$/', $v, $m ) ) {
			$hex = $m[1];
			$len = strlen( $hex );
			if ( 3 === $len || 4 === $len ) {
				$hex = preg_replace( '/(.)/', '$1$1', $hex );
				$len = strlen( $hex );
			}
			if ( 6 !== $len && 8 !== $len ) {
				return null;
			}
			return array(
				(float) hexdec( substr( $hex, 0, 2 ) ),
				(float) hexdec( substr( $hex, 2, 2 ) ),
				(float) hexdec( substr( $hex, 4, 2 ) ),
				8 === $len ? hexdec( substr( $hex, 6, 2 ) ) / 255 : 1.0,
			);
		}
		if ( preg_match( '/^rgba?\(\s*([\d.]+%?)[\s,]+([\d.]+%?)[\s,]+([\d.]+%?)(?:[\s,\/]+([\d.]+%?))?\s*\)$/', $v, $m ) ) {
			$c = array();
			for ( $i = 1; $i <= 3; $i++ ) {
				$c[] = '%' === substr( $m[ $i ], -1 ) ? 2.55 * (float) $m[ $i ] : (float) $m[ $i ];
			}
			$c[] = isset( $m[4] ) && '' !== $m[4] ? self::alpha( $m[4] ) : 1.0;
			return array_map( 'floatval', $c );
		}
		if ( preg_match( '/^hsla?\(\s*([\d.]+)(?:deg)?[\s,]+([\d.]+)%[\s,]+([\d.]+)%(?:[\s,\/]+([\d.]+%?))?\s*\)$/', $v, $m ) ) {
			list( $r, $g, $b ) = self::hsl_to_rgb( (float) $m[1], (float) $m[2] / 100, (float) $m[3] / 100 );
			return array( $r, $g, $b, isset( $m[4] ) && '' !== $m[4] ? self::alpha( $m[4] ) : 1.0 );
		}
		return null;
	}

	/**
	 * Parses an alpha value (number or percentage).
	 *
	 * @param string $a Alpha.
	 * @return float
	 */
	private static function alpha( $a ) {
		$value = '%' === substr( $a, -1 ) ? (float) $a / 100 : (float) $a;
		return max( 0.0, min( 1.0, $value ) );
	}

	/**
	 * HSL to RGB.
	 *
	 * @param float $h Hue degrees.
	 * @param float $s Saturation 0–1.
	 * @param float $l Lightness 0–1.
	 * @return float[]
	 */
	private static function hsl_to_rgb( $h, $s, $l ) {
		$h = fmod( $h, 360 ) / 360;
		if ( 0.0 === (float) $s ) {
			return array( $l * 255, $l * 255, $l * 255 );
		}
		$q   = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p   = 2 * $l - $q;
		$out = array();
		foreach ( array( $h + 1 / 3, $h, $h - 1 / 3 ) as $t ) {
			if ( $t < 0 ) {
				++$t;
			}
			if ( $t > 1 ) {
				--$t;
			}
			if ( $t < 1 / 6 ) {
				$c = $p + ( $q - $p ) * 6 * $t;
			} elseif ( $t < 1 / 2 ) {
				$c = $q;
			} elseif ( $t < 2 / 3 ) {
				$c = $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
			} else {
				$c = $p;
			}
			$out[] = $c * 255;
		}
		return $out;
	}

	/**
	 * Blends a (possibly transparent) colour over an opaque one.
	 *
	 * @param array $top    [r,g,b,a].
	 * @param array $bottom [r,g,b,a] (alpha ignored, treated as opaque).
	 * @return array
	 */
	public static function blend( array $top, array $bottom ) {
		$a = $top[3];
		return array(
			$top[0] * $a + $bottom[0] * ( 1 - $a ),
			$top[1] * $a + $bottom[1] * ( 1 - $a ),
			$top[2] * $a + $bottom[2] * ( 1 - $a ),
			1.0,
		);
	}

	/**
	 * Relative luminance.
	 *
	 * @param array $c [r,g,b,…].
	 * @return float
	 */
	public static function luminance( array $c ) {
		$l = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$s   = $c[ $i ] / 255;
			$l[] = $s <= 0.04045 ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	}

	/**
	 * Contrast ratio between two colours (1–21).
	 *
	 * @param array $a Colour.
	 * @param array $b Colour.
	 * @return float
	 */
	public static function ratio( array $a, array $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Hex for display.
	 *
	 * @param array $c Colour.
	 * @return string
	 */
	public static function hex( array $c ) {
		return sprintf( '#%02x%02x%02x', (int) round( $c[0] ), (int) round( $c[1] ), (int) round( $c[2] ) );
	}
}
