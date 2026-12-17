<?php
/**
 * Optional visitor toolbar: personal display preferences.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Front;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Scan\Color;

defined( 'ABSPATH' ) || exit;

/**
 * A small, keyboard-friendly panel that lets each visitor choose bigger
 * text, more spacing, an easy-to-read font, high contrast and so on.
 * It changes only what that visitor sees, is remembered in their browser,
 * and does not claim to make the site compliant: the checks and fixes do that.
 */
class Toolbar {

	const STORAGE_KEY = 'oa11yPrefs';

	/**
	 * Hooks.
	 */
	public function register() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_footer', array( $this, 'markup' ), 50 );
	}

	/**
	 * Whether the toolbar shows on this request.
	 *
	 * @return bool
	 */
	public static function active() {
		$tb = Settings::get( 'toolbar' );
		if ( empty( $tb['enabled'] ) || empty( $tb['features'] ) || is_feed() || is_embed() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only switches for the plugin's own checks.
		if ( isset( $_GET['oa11y_scan'] ) || LiveCheck::is_visual_request() ) {
			return false;
		}
		/**
		 * Whether the visitor toolbar shows on this page.
		 *
		 * @param bool $show Show.
		 */
		return (bool) apply_filters( 'orbitstem_a11y_show_toolbar', true );
	}

	/**
	 * Styles and scripts.
	 */
	public function assets() {
		if ( ! self::active() ) {
			return;
		}
		$tb = Settings::get( 'toolbar' );
		wp_enqueue_style( 'orbitstem-a11y-toolbar', ORBITSTEM_A11Y_URL . 'assets/toolbar.css', array(), ORBITSTEM_A11Y_VERSION );
		$color = Color::parse( $tb['color'] );
		$ink   = $color && Color::luminance( $color ) > 0.36 ? '#000000' : '#ffffff';
		wp_add_inline_style( 'orbitstem-a11y-toolbar', '#oa11y-toolbar{--oa11y-tb:' . sanitize_hex_color( $tb['color'] ) . ';--oa11y-tb-ink:' . $ink . '}' );

		// Applies saved choices before the page paints (no flash of the default look).
		wp_register_script( 'orbitstem-a11y-toolbar-early', false, array(), ORBITSTEM_A11Y_VERSION, false );
		wp_enqueue_script( 'orbitstem-a11y-toolbar-early' );
		wp_add_inline_script(
			'orbitstem-a11y-toolbar-early',
			'(function(){try{var p=JSON.parse(localStorage.getItem("' . self::STORAGE_KEY . '")||"{}"),h=document.documentElement,c=h.classList,s=[100,115,130,150,175];Object.keys(p).forEach(function(k){if(k==="rem"){return}if(p[k]===true){c.add("oa11y-t-"+k)}else if(typeof p[k]==="number"&&p[k]>0){c.add("oa11y-t-"+k+"-"+p[k])}});if(p.size>0&&p.rem>0&&s[p.size]){c.add("oa11y-t-rem");h.style.setProperty("font-size",p.rem*s[p.size]/100+"px","important")}}catch(e){}})();'
		);

		wp_enqueue_script(
			'orbitstem-a11y-toolbar',
			ORBITSTEM_A11Y_URL . 'assets/toolbar.js',
			array(),
			ORBITSTEM_A11Y_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'orbitstem-a11y-toolbar',
			'oa11yToolbar',
			array(
				'key'  => self::STORAGE_KEY,
				'i18n' => array(
					/* translators: %s: percentage, e.g. 130% */
					'size'  => __( 'Text size: %s', 'orbitstem-accessibility' ),
					'on'    => __( 'On', 'orbitstem-accessibility' ),
					'off'   => __( 'Off', 'orbitstem-accessibility' ),
					'reset' => __( 'All settings are back to normal.', 'orbitstem-accessibility' ),
				),
			)
		);
	}

	/**
	 * Toolbar markup (hidden until its script runs).
	 */
	public function markup() {
		if ( ! self::active() ) {
			return;
		}
		$tb       = Settings::get( 'toolbar' );
		$features = array_intersect_key( Settings::toolbar_features(), array_flip( $tb['features'] ) );
		$st       = Settings::get( 'statement' );
		$link     = ! empty( $tb['statement_link'] ) && ! empty( $st['page_id'] ) && 'publish' === get_post_status( (int) $st['page_id'] ) ? get_permalink( (int) $st['page_id'] ) : '';
		?>
		<div id="oa11y-toolbar" class="oa11y-tb oa11y-tb--<?php echo esc_attr( $tb['position'] ); ?>" data-oa11y-ui hidden>
			<button type="button" class="oa11y-tb__toggle" aria-expanded="false" aria-controls="oa11y-tb-panel">
				<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><circle cx="12" cy="4.2" r="2.2" fill="currentColor"/><path d="M4 7.6c2.6.7 5.3 1 8 1s5.4-.3 8-1l.5 1.9c-2.1.6-4.3.9-6.5 1.1V14l2.3 7.2-1.9.6L12.1 15h-.2l-2.3 6.8-1.9-.6L10 14v-3.4C7.8 10.4 5.6 10.1 3.5 9.5z" fill="currentColor"/></svg>
				<span class="oa11y-tb__sr"><?php esc_html_e( 'Accessibility options', 'orbitstem-accessibility' ); ?></span>
			</button>
			<div id="oa11y-tb-panel" class="oa11y-tb__panel" role="region" aria-labelledby="oa11y-tb-title" hidden>
				<div class="oa11y-tb__head">
					<h2 id="oa11y-tb-title" class="oa11y-tb__title"><?php esc_html_e( 'Accessibility options', 'orbitstem-accessibility' ); ?></h2>
					<button type="button" class="oa11y-tb__close">
						<span aria-hidden="true">&times;</span>
						<span class="oa11y-tb__sr"><?php esc_html_e( 'Close accessibility options', 'orbitstem-accessibility' ); ?></span>
					</button>
				</div>
				<p class="oa11y-tb__note"><?php esc_html_e( 'Change how this site looks for you. Your choices are saved in this browser only.', 'orbitstem-accessibility' ); ?></p>
				<?php if ( isset( $features['text_size'] ) ) : ?>
					<div class="oa11y-tb__size" role="group" aria-labelledby="oa11y-tb-size-label">
						<span id="oa11y-tb-size-label" class="oa11y-tb__label"><?php echo esc_html( $features['text_size'] ); ?></span>
						<div class="oa11y-tb__stepper">
							<button type="button" class="oa11y-tb__step" data-oa11y-size="-1"><span aria-hidden="true">A&minus;</span><span class="oa11y-tb__sr"><?php esc_html_e( 'Smaller text', 'orbitstem-accessibility' ); ?></span></button>
							<output class="oa11y-tb__value" aria-live="polite">100%</output>
							<button type="button" class="oa11y-tb__step" data-oa11y-size="1"><span aria-hidden="true">A+</span><span class="oa11y-tb__sr"><?php esc_html_e( 'Bigger text', 'orbitstem-accessibility' ); ?></span></button>
						</div>
					</div>
					<?php unset( $features['text_size'] ); ?>
				<?php endif; ?>
				<ul class="oa11y-tb__list">
					<?php foreach ( $features as $key => $label ) : ?>
						<li><button type="button" class="oa11y-tb__opt" data-oa11y-pref="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><span class="oa11y-tb__opt-label"><?php echo esc_html( $label ); ?></span><span class="oa11y-tb__switch" aria-hidden="true"></span></button></li>
					<?php endforeach; ?>
				</ul>
				<div class="oa11y-tb__foot">
					<button type="button" class="oa11y-tb__reset"><?php esc_html_e( 'Reset all', 'orbitstem-accessibility' ); ?></button>
					<?php if ( $link ) : ?>
						<a class="oa11y-tb__link" href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Accessibility statement', 'orbitstem-accessibility' ); ?></a>
					<?php endif; ?>
				</div>
				<p class="oa11y-tb__status oa11y-tb__sr" role="status"></p>
			</div>
		</div>
		<div class="oa11y-guide" data-oa11y-ui aria-hidden="true" hidden></div>
		<?php
	}
}
