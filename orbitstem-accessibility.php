<?php
/**
 * Plugin Name:       Orbitstem Accessibility
 * Description:       Finds and fixes accessibility problems (WCAG 2.2): full-site and live page checks with real colour contrast, checks while you write, safe automatic fixes you can switch off, image text manager, accessibility statement and an optional visitor toolbar.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Pratik Prajapati
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       orbitstem-accessibility
 *
 * @package OrbitstemAccessibility
 */

defined( 'ABSPATH' ) || exit;

define( 'ORBITSTEM_A11Y_VERSION', '1.0.0' );
define( 'ORBITSTEM_A11Y_FILE', __FILE__ );
define( 'ORBITSTEM_A11Y_DIR', plugin_dir_path( __FILE__ ) );
define( 'ORBITSTEM_A11Y_URL', plugin_dir_url( __FILE__ ) );
define( 'ORBITSTEM_A11Y_MIN_PHP', '7.4' );
define( 'ORBITSTEM_A11Y_MIN_WP', '6.5' );

/**
 * Whether this server meets the minimum PHP and WordPress versions.
 * Kept free of PHP 7+ syntax so old servers see a notice, not a fatal error.
 *
 * @return bool
 */
function orbitstem_a11y_requirements_met() {
	global $wp_version;
	return version_compare( PHP_VERSION, ORBITSTEM_A11Y_MIN_PHP, '>=' )
		&& version_compare( $wp_version, ORBITSTEM_A11Y_MIN_WP, '>=' )
		&& class_exists( 'DOMDocument' );
}

/**
 * Admin notice shown when requirements are not met.
 */
function orbitstem_a11y_requirements_notice() {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: minimum PHP version, 2: minimum WordPress version */
				__( 'Orbitstem Accessibility needs PHP %1$s, WordPress %2$s and the PHP DOM extension. It is installed but not running.', 'orbitstem-accessibility' ),
				ORBITSTEM_A11Y_MIN_PHP,
				ORBITSTEM_A11Y_MIN_WP
			)
		)
	);
}

if ( ! orbitstem_a11y_requirements_met() ) {
	add_action( 'admin_notices', 'orbitstem_a11y_requirements_notice' );
	return;
}

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Orbitstem\\Accessibility\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$file = ORBITSTEM_A11Y_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Orbitstem\\Accessibility\\Core\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Orbitstem\\Accessibility\\Core\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Orbitstem\\Accessibility\\Plugin', 'boot' ) );
