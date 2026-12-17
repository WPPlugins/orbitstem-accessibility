<?php
/**
 * WP-CLI commands.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Cli;

use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Checker;
use Orbitstem\Accessibility\Scan\Rules;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Checks pages for accessibility problems.
 */
class Command {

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
	 * Checks the whole site and stores the results.
	 *
	 * ## EXAMPLES
	 *
	 *     wp orbitstem-a11y scan
	 *
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function scan( $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI command signature.
		$status   = $this->plugin->scanner->start( 'cli' );
		$progress = \WP_CLI\Utils\make_progress_bar( 'Checking pages', $status['total'] );
		$done     = 0;
		while ( $status['running'] ) {
			$status = $this->plugin->scanner->step( 5.0 );
			$progress->tick( max( 0, $status['done'] - $done ) );
			$done = $status['done'];
		}
		$progress->finish();
		$this->summary( array(), array() );
	}

	/**
	 * Shows the site summary.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function summary( $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI command signature.
		$s = $this->plugin->store->summary();
		WP_CLI::log( sprintf( 'Pages: %d  Score: %s  Problems: %d  Likely: %d  Check by hand: %d', $s['pages'], null === $s['score'] ? '-' : $s['score'], $s['problems'], $s['warnings'], $s['reviews'] ) );
	}

	/**
	 * Checks one address without storing anything.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Address to check.
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function check( $args, $assoc ) {
		$html = $this->plugin->scanner->fetch( $args[0] );
		if ( null === $html ) {
			WP_CLI::error( 'Could not load that address.' );
		}
		$rows = array();
		foreach ( ( new Checker() )->check( $html, true ) as $issue ) {
			$rule   = Rules::get( $issue['rule'] );
			$rows[] = array(
				'type'    => $rule['type'],
				'check'   => $issue['rule'],
				'wcag'    => $rule['wcag'],
				'detail'  => $issue['detail'],
				'element' => substr( $issue['snippet'], 0, 80 ),
			);
		}
		\WP_CLI\Utils\format_items( $assoc['format'], $rows, array( 'type', 'check', 'wcag', 'detail', 'element' ) );
	}
}
