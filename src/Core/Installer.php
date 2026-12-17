<?php
/**
 * Database tables, activation, deactivation and uninstall.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin's three tables:
 * - pages:   one row per checked address with its score and counts.
 * - issues:  the problems found on each page (rebuilt on every check).
 * - ignores: problems the site owner marked as "not a problem" (user data).
 */
class Installer {

	const DB_VERSION = 1;
	const DB_OPTION  = 'orbitstem_a11y_db_version';
	const CRON_HOOK  = 'orbitstem_a11y_scheduled_scan';
	const STEP_HOOK  = 'orbitstem_a11y_scan_step';

	/**
	 * Table names.
	 *
	 * @return array{pages:string,issues:string,ignores:string}
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'pages'   => $wpdb->prefix . 'orbitstem_a11y_pages',
			'issues'  => $wpdb->prefix . 'orbitstem_a11y_issues',
			'ignores' => $wpdb->prefix . 'orbitstem_a11y_ignores',
		);
	}

	/**
	 * Activation: per site, or every site on network activation.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Deactivation: stop scheduled work, keep data.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::STEP_HOOK );
	}

	/**
	 * Creates or upgrades tables when needed.
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates the tables (dbDelta) and records the schema version.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$t['pages']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(32) NOT NULL,
			url text NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title text NOT NULL,
			kind varchar(20) NOT NULL DEFAULT 'post',
			mode varchar(10) NOT NULL DEFAULT 'page',
			score tinyint(3) unsigned DEFAULT NULL,
			problems int(10) unsigned NOT NULL DEFAULT 0,
			warnings int(10) unsigned NOT NULL DEFAULT 0,
			reviews int(10) unsigned NOT NULL DEFAULT 0,
			scanned_at datetime DEFAULT NULL,
			visual_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY post_id (post_id),
			KEY score (score)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['issues']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			page_id bigint(20) unsigned NOT NULL,
			rule varchar(64) NOT NULL,
			source varchar(10) NOT NULL DEFAULT 'server',
			selector text NOT NULL,
			snippet text NOT NULL,
			detail text NOT NULL,
			fingerprint char(32) NOT NULL,
			PRIMARY KEY  (id),
			KEY page_id (page_id),
			KEY rule (rule),
			KEY fingerprint (fingerprint)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['ignores']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			fingerprint char(32) NOT NULL,
			rule varchar(64) NOT NULL,
			url_hash char(32) NOT NULL DEFAULT '',
			snippet text NOT NULL,
			note text NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY fingerprint (fingerprint)
			) $charset;"
		);

		update_option( self::DB_OPTION, self::DB_VERSION, false );
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
	}

	/**
	 * Removes everything on uninstall. Ignore rules are user data: kept unless
	 * the owner chose "delete all data" (or $force).
	 *
	 * @param bool $force Delete even when the setting is off.
	 */
	public static function uninstall( $force = false ) {
		global $wpdb;
		$settings = get_option( Settings::OPTION, array() );
		$all      = $force || ! empty( $settings['delete_data'] );
		$t        = self::tables();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t['pages'] ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t['issues'] ) );
		if ( $all ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t['ignores'] ) );
			delete_option( Settings::OPTION );
			delete_option( self::DB_OPTION );
			delete_post_meta_by_key( '_orbitstem_a11y_decorative' );
		} else {
			// Tables for results are gone; the version must reflect that so a reinstall recreates them.
			update_option( self::DB_OPTION, 0, false );
		}
		// phpcs:enable
		delete_option( 'orbitstem_a11y_queue' );
		delete_option( 'orbitstem_a11y_last_run' );
		delete_option( 'orbitstem_a11y_alt_map' );
		delete_option( 'orbitstem_a11y_focus_found' );
		delete_transient( 'orbitstem_a11y_summary' );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::STEP_HOOK );
	}
}
