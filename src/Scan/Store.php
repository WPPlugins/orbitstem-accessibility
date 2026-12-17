<?php
/**
 * Stores check results: pages, issues and "not a problem" rules.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

use Orbitstem\Accessibility\Core\Installer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin-owned tables; values are prepared, table names are fixed.

/**
 * All database access for results.
 */
class Store {

	/**
	 * Table names.
	 *
	 * @var array
	 */
	private $t;

	/**
	 * Ignore rules cache: fingerprint => list of url_hash ('' = everywhere).
	 *
	 * @var array|null
	 */
	private $ignores = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->t = Installer::tables();
	}

	/**
	 * Normalised URL hash (no fragment, no scan parameters).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function url_hash( $url ) {
		return md5( self::normalize_url( $url ) );
	}

	/**
	 * Hash for the logged-in view of an address (kept apart from the
	 * logged-out result, so the site check never overwrites it).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function member_hash( $url ) {
		return md5( self::normalize_url( $url ) . ' logged-in' );
	}

	/**
	 * Removes fragments and the plugin's own query arguments.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url = (string) strtok( (string) $url, '#' );
		$url = remove_query_arg( array( 'oa11y_scan', 'oa11y_check', 'oa11y_find', 'preview_id', 'preview_nonce', '_ppp' ), $url );
		return untrailingslashit( preg_replace( '#^https?://#i', '//', $url ) ) . '/';
	}

	/**
	 * Page row by id.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function page( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->t['pages'], $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Page row by URL.
	 *
	 * @param string $url    URL.
	 * @param bool   $member The logged-in view.
	 * @return array|null
	 */
	public function page_by_url( $url, $member = false ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE url_hash = %s', $this->t['pages'], $member ? self::member_hash( $url ) : self::url_hash( $url ) ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Latest page row for a post.
	 *
	 * @param int $post_id Post.
	 * @return array|null
	 */
	public function page_by_post( $post_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE post_id = %d AND kind = 'post' ORDER BY scanned_at DESC LIMIT 1", $this->t['pages'], $post_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Creates or updates the page row for a URL and returns its id.
	 *
	 * @param string $url     URL.
	 * @param array  $data    title, post_id, kind, mode. Kind "member" stores
	 *                        the logged-in view under its own key.
	 * @return int
	 */
	public function upsert_page( $url, array $data ) {
		global $wpdb;
		$hash = isset( $data['kind'] ) && 'member' === $data['kind'] ? self::member_hash( $url ) : self::url_hash( $url );
		$row  = array(
			'url'     => esc_url_raw( strtok( (string) $url, '#' ) ),
			'title'   => isset( $data['title'] ) ? wp_strip_all_tags( (string) $data['title'] ) : '',
			'post_id' => isset( $data['post_id'] ) ? (int) $data['post_id'] : 0,
			'kind'    => isset( $data['kind'] ) ? sanitize_key( $data['kind'] ) : 'post',
		);
		if ( isset( $data['mode'] ) ) {
			$row['mode'] = 'content' === $data['mode'] ? 'content' : 'page';
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s', $this->t['pages'], $hash ) );
		if ( $id ) {
			$wpdb->update( $this->t['pages'], $row, array( 'id' => $id ) );
			return $id;
		}
		$row['url_hash'] = $hash;
		$wpdb->insert( $this->t['pages'], $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Replaces a page's server-found issues.
	 *
	 * @param int    $page_id Page.
	 * @param array  $issues  Issues from Checker.
	 * @param string $mode   page|content.
	 */
	public function save_server( $page_id, array $issues, $mode = 'page' ) {
		global $wpdb;
		$page = $this->page( $page_id );
		if ( ! $page ) {
			return;
		}
		$wpdb->delete(
			$this->t['issues'],
			array(
				'page_id' => $page_id,
				'source'  => 'server',
			)
		);
		if ( ! empty( $page['visual_at'] ) ) {
			// The browser measured real colours; its contrast results win.
			$issues = array_filter(
				$issues,
				static function ( $i ) {
					return 'contrast' !== $i['rule'];
				}
			);
		}
		$this->insert( $page_id, $issues, 'server' );
		$wpdb->update(
			$this->t['pages'],
			array(
				'scanned_at' => current_time( 'mysql', true ),
				'mode'       => 'content' === $mode ? 'content' : 'page',
			),
			array( 'id' => $page_id )
		);
		$this->recount( $page_id );
	}

	/**
	 * Replaces a page's browser-found issues (contrast, target size, focus…).
	 *
	 * @param int   $page_id Page.
	 * @param array $issues  Issues (rule, selector, snippet, detail).
	 */
	public function save_visual( $page_id, array $issues ) {
		global $wpdb;
		$wpdb->delete(
			$this->t['issues'],
			array(
				'page_id' => $page_id,
				'source'  => 'visual',
			)
		);
		$wpdb->delete(
			$this->t['issues'],
			array(
				'page_id' => $page_id,
				'source'  => 'server',
				'rule'    => 'contrast',
			)
		);
		$this->insert( $page_id, $issues, 'visual' );
		$wpdb->update( $this->t['pages'], array( 'visual_at' => current_time( 'mysql', true ) ), array( 'id' => $page_id ) );
		$this->recount( $page_id );
		$this->refresh_focus_flag();
	}

	/**
	 * Remembers whether any page has keyboard focus that cannot be seen
	 * (used by the "smart" focus outline fix on every page view).
	 */
	public function refresh_focus_flag() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- result is stored in an option.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT i.fingerprint, p.url_hash FROM %i i INNER JOIN %i p ON p.id = i.page_id WHERE i.rule = %s LIMIT 2000', $this->t['issues'], $this->t['pages'], 'focus_not_visible' ), ARRAY_A );
		$found = 0;
		foreach ( $rows as $row ) {
			// Findings marked "not a problem" do not switch the outline on.
			if ( ! $this->is_ignored( $row['fingerprint'], $row['url_hash'] ) ) {
				$found = 1;
				break;
			}
		}
		update_option( 'orbitstem_a11y_focus_found', $found, true );
	}

	/**
	 * Inserts issues in batches.
	 *
	 * @param int    $page_id Page.
	 * @param array  $issues  Issues.
	 * @param string $source  server|visual.
	 */
	private function insert( $page_id, array $issues, $source ) {
		global $wpdb;
		$rules = Rules::all();
		$rows  = array();
		$args  = array();
		$seen  = 0;
		foreach ( $issues as $issue ) {
			$rule = isset( $issue['rule'] ) ? (string) $issue['rule'] : '';
			if ( ! isset( $rules[ $rule ] ) ) {
				continue;
			}
			if ( ++$seen > 2000 ) {
				break; // A page with thousands of issues is already answered.
			}
			$snippet     = substr( (string) ( isset( $issue['snippet'] ) ? $issue['snippet'] : '' ), 0, 1000 );
			$detail      = substr( sanitize_text_field( (string) ( isset( $issue['detail'] ) ? $issue['detail'] : '' ) ), 0, 500 );
			$fingerprint = isset( $issue['fingerprint'] ) && preg_match( '/^[a-f0-9]{32}$/', $issue['fingerprint'] ) ? $issue['fingerprint'] : Checker::fingerprint( $rule, $snippet, $detail );
			$rows[]      = '(%d, %s, %s, %s, %s, %s, %s)';
			array_push( $args, $page_id, $rule, $source, substr( (string) ( isset( $issue['selector'] ) ? $issue['selector'] : '' ), 0, 1000 ), $snippet, $detail, $fingerprint );
			if ( count( $rows ) >= 200 ) {
				$this->flush_rows( $rows, $args );
				$rows = array();
				$args = array();
			}
		}
		if ( $rows ) {
			$this->flush_rows( $rows, $args );
		}
	}

	/**
	 * Runs one multi-row insert.
	 *
	 * @param string[] $rows Placeholders.
	 * @param array    $args Values.
	 */
	private function flush_rows( array $rows, array $args ) {
		global $wpdb;
		array_unshift( $args, $this->t['issues'] );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $rows holds only "(%d, %s, ...)" placeholder groups built in insert(); values go through prepare().
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (page_id, rule, source, selector, snippet, detail, fingerprint) VALUES ' . implode( ', ', $rows ), $args ) );
	}

	/**
	 * Ignore rules: fingerprint => list of url_hash ('' = everywhere).
	 *
	 * @return array<string,string[]>
	 */
	public function ignore_map() {
		global $wpdb;
		if ( null === $this->ignores ) {
			$this->ignores = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT fingerprint, url_hash FROM %i', $this->t['ignores'] ), ARRAY_A ) as $row ) {
				$this->ignores[ $row['fingerprint'] ][] = $row['url_hash'];
			}
		}
		return $this->ignores;
	}

	/**
	 * Whether an issue is ignored on a page.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @param string $url_hash    Page URL hash.
	 * @return bool
	 */
	public function is_ignored( $fingerprint, $url_hash ) {
		$map = $this->ignore_map();
		if ( ! isset( $map[ $fingerprint ] ) ) {
			return false;
		}
		return in_array( '', $map[ $fingerprint ], true ) || in_array( $url_hash, $map[ $fingerprint ], true );
	}

	/**
	 * Recomputes a page's counts and score.
	 *
	 * @param int $page_id Page.
	 */
	public function recount( $page_id ) {
		global $wpdb;
		$page = $this->page( $page_id );
		if ( ! $page ) {
			return;
		}
		$counts = array(
			'problem' => 0,
			'warning' => 0,
			'review'  => 0,
		);
		$found  = array();
		foreach ( $this->issues( $page_id, false ) as $issue ) {
			$rule = Rules::get( $issue['rule'] );
			if ( ! $rule ) {
				continue;
			}
			++$counts[ $rule['type'] ];
			$found[] = $issue['rule'];
		}
		$wpdb->update(
			$this->t['pages'],
			array(
				'score'    => Score::calculate( $found, ! empty( $page['visual_at'] ), 'page' === $page['mode'] ),
				'problems' => $counts['problem'],
				'warnings' => $counts['warning'],
				'reviews'  => $counts['review'],
			),
			array( 'id' => $page_id )
		);
		delete_transient( 'orbitstem_a11y_summary' );
	}

	/**
	 * A page's issues.
	 *
	 * @param int  $page_id        Page.
	 * @param bool $include_ignored Include ignored ones (flagged 'ignored' => true).
	 * @return array[]
	 */
	public function issues( $page_id, $include_ignored = false ) {
		global $wpdb;
		$page = $this->page( $page_id );
		if ( ! $page ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE page_id = %d ORDER BY id', $this->t['issues'], $page_id ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$row['ignored'] = $this->is_ignored( $row['fingerprint'], $page['url_hash'] );
			if ( $row['ignored'] && ! $include_ignored ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Adds an ignore rule and recounts affected pages.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @param string $rule        Rule.
	 * @param string $url_hash    Page hash, '' for every page.
	 * @param string $snippet     Snippet (for the list of ignored items).
	 * @param string $note        Reason.
	 * @return int Ignore id.
	 */
	public function add_ignore( $fingerprint, $rule, $url_hash, $snippet, $note ) {
		global $wpdb;
		$wpdb->insert(
			$this->t['ignores'],
			array(
				'fingerprint' => $fingerprint,
				'rule'        => sanitize_key( $rule ),
				'url_hash'    => preg_match( '/^[a-f0-9]{32}$/', $url_hash ) ? $url_hash : '',
				'snippet'     => substr( (string) $snippet, 0, 1000 ),
				'note'        => sanitize_text_field( $note ),
				'user_id'     => get_current_user_id(),
				'created_at'  => current_time( 'mysql', true ),
			)
		);
		$id            = (int) $wpdb->insert_id;
		$this->ignores = null;
		$this->recount_fingerprint( $fingerprint );
		if ( 'focus_not_visible' === $rule ) {
			$this->refresh_focus_flag();
		}
		return $id;
	}

	/**
	 * Removes an ignore rule.
	 *
	 * @param int $id Ignore id.
	 * @return bool
	 */
	public function remove_ignore( $id ) {
		global $wpdb;
		$fingerprint = $wpdb->get_var( $wpdb->prepare( 'SELECT fingerprint FROM %i WHERE id = %d', $this->t['ignores'], $id ) );
		if ( ! $fingerprint ) {
			return false;
		}
		$wpdb->delete( $this->t['ignores'], array( 'id' => $id ) );
		$this->ignores = null;
		$this->recount_fingerprint( $fingerprint );
		$this->refresh_focus_flag();
		return true;
	}

	/**
	 * All ignore rules, newest first.
	 *
	 * @return array[]
	 */
	public function ignore_list() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 500', $this->t['ignores'] ), ARRAY_A );
	}

	/**
	 * Recounts every page that has an issue with a fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 */
	private function recount_fingerprint( $fingerprint ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT page_id FROM %i WHERE fingerprint = %s', $this->t['issues'], $fingerprint ) );
		foreach ( $ids as $id ) {
			$this->recount( (int) $id );
		}
	}

	/**
	 * Site summary (cached until results change).
	 *
	 * @return array{pages:int,score:int|null,problems:int,warnings:int,reviews:int,poor:int,last:string|null,visual:int}
	 */
	public function summary() {
		global $wpdb;
		$cached = get_transient( 'orbitstem_a11y_summary' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS pages, AVG(score) AS score, SUM(problems) AS problems, SUM(warnings) AS warnings, SUM(reviews) AS reviews, SUM(score < 70) AS poor, MAX(scanned_at) AS last, SUM(visual_at IS NOT NULL) AS visual FROM %i WHERE scanned_at IS NOT NULL', $this->t['pages'] ), ARRAY_A );
		$summary = array(
			'pages'    => (int) $row['pages'],
			'score'    => $row['pages'] ? (int) round( (float) $row['score'] ) : null,
			'problems' => (int) $row['problems'],
			'warnings' => (int) $row['warnings'],
			'reviews'  => (int) $row['reviews'],
			'poor'     => (int) $row['poor'],
			'last'     => $row['last'],
			'visual'   => (int) $row['visual'],
		);
		set_transient( 'orbitstem_a11y_summary', $summary, DAY_IN_SECONDS );
		return $summary;
	}

	/**
	 * Problems grouped by rule and element across the site.
	 *
	 * @param string $type Filter by type ('' for all).
	 * @param string $rule Filter by rule ('' for all).
	 * @return array[] Each: rule, fingerprint, pages, snippet, selector, detail, page_id, url, title, ignored.
	 */
	public function groups( $type = '', $rule = '' ) {
		global $wpdb;
		if ( '' !== $rule ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.rule, i.fingerprint, COUNT(DISTINCT i.page_id) AS pages, MIN(i.id) AS first_id FROM %i i WHERE i.rule = %s GROUP BY i.rule, i.fingerprint ORDER BY pages DESC, first_id ASC LIMIT 3000', $this->t['issues'], $rule ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.rule, i.fingerprint, COUNT(DISTINCT i.page_id) AS pages, MIN(i.id) AS first_id FROM %i i GROUP BY i.rule, i.fingerprint ORDER BY pages DESC, first_id ASC LIMIT 3000', $this->t['issues'] ), ARRAY_A );
		}
		$out = array();
		$map = $this->ignore_map();
		foreach ( (array) $rows as $row ) {
			$def = Rules::get( $row['rule'] );
			if ( ! $def || ( '' !== $type && $def['type'] !== $type ) ) {
				continue;
			}
			if ( isset( $map[ $row['fingerprint'] ] ) && in_array( '', $map[ $row['fingerprint'] ], true ) ) {
				continue; // Ignored everywhere.
			}
			$out[] = $row;
		}
		// Details of the first occurrence of each group, in one query.
		$ids = array_map( 'intval', wp_list_pluck( $out, 'first_id' ) );
		if ( $ids ) {
			$details = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- one %d placeholder per id.
					'SELECT i.id, i.page_id, i.snippet, i.selector, i.detail, p.url, p.title, p.url_hash FROM %i i JOIN %i p ON p.id = i.page_id WHERE i.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
					array_merge( array( $this->t['issues'], $this->t['pages'] ), $ids )
				),
				OBJECT_K
			);
			foreach ( $out as &$row ) {
				$d = isset( $details[ $row['first_id'] ] ) ? $details[ $row['first_id'] ] : null;
				if ( $d ) {
					$row = array_merge( $row, (array) $d );
				}
				$row['pages'] = (int) $row['pages'];
			}
			unset( $row );
		}
		// Page-specific ignores hide a group only when it is ignored on every page it appears.
		return array_values(
			array_filter(
				$out,
				function ( $row ) use ( $map ) {
					if ( ! isset( $map[ $row['fingerprint'] ] ) ) {
						return true;
					}
					return count( $this->pages_for( $row['fingerprint'], true ) ) > 0;
				}
			)
		);
	}

	/**
	 * Pages that have an issue (optionally only where it is not ignored).
	 *
	 * @param string $fingerprint Fingerprint.
	 * @param bool   $open_only   Skip pages where it is ignored.
	 * @param int    $limit       Max.
	 * @return array[] id, url, title, url_hash.
	 */
	public function pages_for( $fingerprint, $open_only = true, $limit = 200 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT p.id, p.url, p.title, p.url_hash, p.post_id FROM %i i JOIN %i p ON p.id = i.page_id WHERE i.fingerprint = %s ORDER BY p.title LIMIT %d', $this->t['issues'], $this->t['pages'], $fingerprint, $limit ), ARRAY_A );
		if ( ! $open_only ) {
			return $rows;
		}
		return array_values(
			array_filter(
				$rows,
				function ( $p ) use ( $fingerprint ) {
					return ! $this->is_ignored( $fingerprint, $p['url_hash'] );
				}
			)
		);
	}

	/**
	 * Page list for the Pages screen.
	 *
	 * @param array $args search, orderby (score|title|scanned_at|problems), order, paged, per_page.
	 * @return array{rows:array,total:int}
	 */
	public function pages( array $args = array() ) {
		global $wpdb;
		$args    = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'orderby'  => 'score',
				'order'    => 'ASC',
				'paged'    => 1,
				'per_page' => 50,
				'band'     => '',
			)
		);
		$orderby = in_array( $args['orderby'], array( 'score', 'title', 'scanned_at', 'problems' ), true ) ? $args['orderby'] : 'score';
		$desc    = 'DESC' === strtoupper( $args['order'] );
		$bands   = array(
			'poor' => array( 0, 69 ),
			'fair' => array( 70, 89 ),
			'good' => array( 90, 100 ),
		);
		$band    = isset( $bands[ $args['band'] ] ) ? $bands[ $args['band'] ] : array( 0, 100 );
		$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		$per     = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset  = ( max( 1, (int) $args['paged'] ) - 1 ) * $per;
		$params  = array( $this->t['pages'], $like, $like );
		$filter  = 'FROM %i WHERE scanned_at IS NOT NULL AND (title LIKE %s OR url LIKE %s)';
		if ( '' !== $args['band'] && isset( $bands[ $args['band'] ] ) ) {
			$filter  .= ' AND score BETWEEN %d AND %d';
			$params[] = $band[0];
			$params[] = $band[1];
		}
		$list = array_merge( $params, array( $orderby, $per, $offset ) );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $filter is built only from fixed strings in this method; every value is a placeholder.
		$rows  = $desc
			? $wpdb->get_results( $wpdb->prepare( "SELECT * {$filter} ORDER BY %i DESC, id ASC LIMIT %d OFFSET %d", $list ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * {$filter} ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d", $list ), ARRAY_A );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$filter}", $params ) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Deletes a page and its issues.
	 *
	 * @param int $page_id Page.
	 */
	public function delete_page( $page_id ) {
		global $wpdb;
		$wpdb->delete( $this->t['issues'], array( 'page_id' => $page_id ) );
		$wpdb->delete( $this->t['pages'], array( 'id' => $page_id ) );
		delete_transient( 'orbitstem_a11y_summary' );
		$this->refresh_focus_flag();
	}

	/**
	 * Deletes results for a post (trashed or unpublished).
	 *
	 * @param int $post_id Post.
	 */
	public function delete_post( $post_id ) {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE post_id = %d AND kind IN ('post', 'member')", $this->t['pages'], $post_id ) ) as $id ) {
			$this->delete_page( (int) $id );
		}
	}

	/**
	 * Every stored result is removed (ignore rules stay).
	 */
	public function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $this->t['issues'] ) );
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $this->t['pages'] ) );
		delete_transient( 'orbitstem_a11y_summary' );
		update_option( 'orbitstem_a11y_focus_found', 0, true );
	}

	/**
	 * Page ids scanned before a time (for removing stale pages after a full scan).
	 * Logged-in views are never stale: the site check cannot open them.
	 *
	 * @param string $before MySQL GMT datetime.
	 * @return int[]
	 */
	public function stale_pages( $before ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE ( scanned_at < %s OR scanned_at IS NULL ) AND kind <> 'member'", $this->t['pages'], $before ) ) );
	}

	/**
	 * Every issue row with page data, for CSV export.
	 *
	 * @param int $page_id Limit to one page (0 = all).
	 * @return \Generator
	 */
	public function export_rows( $page_id = 0 ) {
		global $wpdb;
		$last = 0;
		do {
			if ( $page_id ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.*, p.url, p.title, p.url_hash, p.score FROM %i i JOIN %i p ON p.id = i.page_id WHERE i.id > %d AND i.page_id = %d ORDER BY i.id LIMIT 1000', $this->t['issues'], $this->t['pages'], $last, $page_id ), ARRAY_A );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.*, p.url, p.title, p.url_hash, p.score FROM %i i JOIN %i p ON p.id = i.page_id WHERE i.id > %d ORDER BY i.id LIMIT 1000', $this->t['issues'], $this->t['pages'], $last ), ARRAY_A );
			}
			$rows = (array) $rows;
			$got  = count( $rows );
			foreach ( $rows as $row ) {
				$last = (int) $row['id'];
				if ( ! $this->is_ignored( $row['fingerprint'], $row['url_hash'] ) ) {
					yield $row;
				}
			}
		} while ( 1000 === $got );
	}
}
