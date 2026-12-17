<?php
/**
 * Uninstall: removes results; settings and choices only when asked.
 *
 * @package OrbitstemAccessibility
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Core/Settings.php';
require_once __DIR__ . '/src/Core/Installer.php';

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $orbitstem_a11y_site ) {
		switch_to_blog( $orbitstem_a11y_site );
		Orbitstem\Accessibility\Core\Installer::uninstall();
		restore_current_blog();
	}
} else {
	Orbitstem\Accessibility\Core\Installer::uninstall();
}
