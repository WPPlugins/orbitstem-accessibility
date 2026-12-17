<?php
/**
 * Site scanner: builds the list of pages, checks them in small steps,
 * runs on a schedule and after a post is updated.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

use Orbitstem\Accessibility\Core\Installer;
use Orbitstem\Accessibility\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Each page is fetched like a visitor sees it (theme, header, footer) and
 * checked as a whole page. If the server cannot fetch its own pages, the
 * post content alone is checked and the page is marked "content only".
 */
class Scanner {

	const QUEUE  = 'orbitstem_a11y_queue';
	const LAST   = 'orbitstem_a11y_last_run';
	const LOCK   = 'orbitstem_a11y_scan_lock';
	const SINGLE = 'orbitstem_a11y_scan_post';

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Hooks: schedule, background steps, post updates.
	 */
	public function register() {
		add_action( Installer::CRON_HOOK, array( $this, 'scheduled_scan' ) );
		add_action( Installer::STEP_HOOK, array( $this, 'cron_step' ) );
		add_action( self::SINGLE, array( $this, 'scan_post_job' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- weekly/monthly only.
		add_action( 'init', array( $this, 'sync_schedule' ), 20 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_update' ), 10, 1 );
		add_action( 'deleted_post', array( $this->store, 'delete_post' ) );
	}

	/**
	 * Adds weekly and monthly schedules.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once a week', 'orbitstem-accessibility' ),
			);
		}
		if ( ! isset( $schedules['orbitstem_a11y_monthly'] ) ) {
			$schedules['orbitstem_a11y_monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once a month', 'orbitstem-accessibility' ),
			);
		}
		return $schedules;
	}

	/**
	 * Keeps the cron event in line with the setting.
	 */
	public function sync_schedule() {
		$schedule = Settings::get( 'schedule' );
		$map      = array(
			'daily'   => 'daily',
			'weekly'  => 'weekly',
			'monthly' => 'orbitstem_a11y_monthly',
		);
		$event    = wp_get_scheduled_event( Installer::CRON_HOOK );
		if ( ! isset( $map[ $schedule ] ) ) {
			if ( $event ) {
				wp_clear_scheduled_hook( Installer::CRON_HOOK );
			}
			return;
		}
		if ( $event && $event->schedule === $map[ $schedule ] ) {
			return;
		}
		wp_clear_scheduled_hook( Installer::CRON_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, $map[ $schedule ], Installer::CRON_HOOK );
	}

	/**
	 * Addresses checked before the posts: the home page and archive pages.
	 * Posts are not listed here: the check walks through them with a cursor
	 * (see next_post()), so a site with 100,000 posts keeps a tiny queue.
	 *
	 * @return array[] Items: [ 'url' => …, 'kind' => …, 'title' => … ] (or [ 'post' => id ] added by the filter).
	 */
	public function targets() {
		$items = array(
			array(
				'url'   => home_url( '/' ),
				'kind'  => 'home',
				'title' => __( 'Home page', 'orbitstem-accessibility' ),
			),
		);

		if ( Settings::get( 'include_archives' ) ) {
			foreach ( Settings::scan_post_types() as $type ) {
				$object = get_post_type_object( $type );
				$link   = $object && $object->has_archive ? get_post_type_archive_link( $type ) : '';
				if ( $link ) {
					$items[] = array(
						'url'   => $link,
						'kind'  => 'archive',
						/* translators: %s: post type name, e.g. Products */
						'title' => sprintf( __( '%s archive', 'orbitstem-accessibility' ), $object->labels->name ),
					);
				}
			}
		}

		/**
		 * Filters the extra addresses a full check visits before the posts.
		 *
		 * @param array $items Items: [ 'url', 'kind', 'title' ] or [ 'post' => id ].
		 */
		return (array) apply_filters( 'orbitstem_a11y_scan_targets', $items );
	}

	/**
	 * Post types whose published posts a full check visits.
	 *
	 * @return string[]
	 */
	public function post_types() {
		/**
		 * Filters the post types a full check walks through. Return an empty
		 * array to check only the addresses from orbitstem_a11y_scan_targets.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( array_filter( (array) apply_filters( 'orbitstem_a11y_scan_post_types', Settings::scan_post_types() ), 'post_type_exists' ) );
	}

	/**
	 * How many posts a full check visits.
	 *
	 * @return int
	 */
	public function count_posts() {
		$types = $this->post_types();
		if ( ! $types ) {
			return 0;
		}
		$query = new \WP_Query(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		$count = (int) $query->found_posts;
		// The front page is checked as the home address, not again as a post.
		$front = get_post( (int) get_option( 'page_on_front' ) );
		if ( $front && 'publish' === $front->post_status && '' === $front->post_password && in_array( $front->post_type, $types, true ) ) {
			--$count;
		}
		return max( 0, $count );
	}

	/**
	 * The next published post after a post ID (one small indexed query).
	 *
	 * @param int $after Last post ID done.
	 * @return int Post ID, or 0 when there are no more.
	 */
	public function next_post( $after ) {
		global $wpdb;
		$types = $this->post_types();
		if ( ! $types ) {
			return 0;
		}
		$front = (int) get_option( 'page_on_front' );
		$args  = array_merge( array( $wpdb->posts, (int) $after, $front ), $types );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- cursor over published posts; one %s placeholder per post type.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM %i WHERE ID > %d AND ID <> %d AND post_status = 'publish' AND post_password = '' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY ID ASC LIMIT 1', $args ) );
		return (int) $id;
	}

	/**
	 * Starts a full check.
	 *
	 * @param string $trigger manual|schedule|cli.
	 * @return array Queue state.
	 */
	public function start( $trigger = 'manual' ) {
		$items = array_values( $this->targets() );
		$queue = array(
			'started' => time(),
			'since'   => current_time( 'mysql', true ),
			'trigger' => $trigger,
			'items'   => $items,
			'cursor'  => 0,
			'done'    => 0,
			'total'   => count( $items ) + $this->count_posts(),
			'errors'  => 0,
			'content' => 0,
		);
		update_option( self::QUEUE, $queue, false );
		return $this->status();
	}

	/**
	 * Progress of the running check.
	 *
	 * @return array{running:bool,done:int,total:int,errors:int,content:int}
	 */
	public function status() {
		$queue = get_option( self::QUEUE );
		if ( ! is_array( $queue ) ) {
			return array(
				'running' => false,
				'done'    => 0,
				'total'   => 0,
				'errors'  => 0,
				'content' => 0,
			);
		}
		return array(
			'running' => true,
			'done'    => (int) $queue['done'],
			'total'   => max( (int) $queue['total'], (int) $queue['done'] + 1 ),
			'errors'  => (int) $queue['errors'],
			'content' => (int) $queue['content'],
		);
	}

	/**
	 * Cancels a running check.
	 */
	public function cancel() {
		delete_option( self::QUEUE );
		wp_clear_scheduled_hook( Installer::STEP_HOOK );
	}

	/**
	 * Checks pages until the time budget is used.
	 *
	 * @param float $seconds Time budget.
	 * @return array Status.
	 */
	public function step( $seconds = 8.0 ) {
		if ( get_transient( self::LOCK ) ) {
			return $this->status() + array( 'busy' => true );
		}
		set_transient( self::LOCK, 1, 120 );
		$end = microtime( true ) + $seconds;
		try {
			do {
				wp_cache_delete( self::QUEUE, 'options' );
				$queue = get_option( self::QUEUE );
				if ( ! is_array( $queue ) ) {
					break;
				}
				if ( ! isset( $queue['cursor'], $queue['items'] ) ) {
					delete_option( self::QUEUE ); // Unknown format: start again.
					break;
				}
				$pos  = isset( $queue['pos'] ) ? (int) $queue['pos'] : 0;
				$item = null;
				if ( $pos < count( $queue['items'] ) ) {
					$item         = $queue['items'][ $pos ];
					$queue['pos'] = $pos + 1;
				} else {
					$next = $this->next_post( (int) $queue['cursor'] );
					if ( $next ) {
						$item            = array( 'post' => $next );
						$queue['cursor'] = $next;
					}
				}
				if ( null === $item ) {
					$queue['total'] = $queue['done'];
					$this->finish( $queue );
					break;
				}
				$result = $this->scan_item( $item );
				++$queue['done'];
				if ( ! $result ) {
					++$queue['errors'];
				} elseif ( 'content' === $result ) {
					++$queue['content'];
				}
				update_option( self::QUEUE, $queue, false );
			} while ( microtime( true ) < $end );
		} finally {
			delete_transient( self::LOCK );
		}
		return $this->status();
	}

	/**
	 * After the last page: drop pages that no longer exist, record the run, email.
	 *
	 * @param array $queue Queue.
	 */
	private function finish( array $queue ) {
		foreach ( $this->store->stale_pages( $queue['since'] ) as $id ) {
			$page = $this->store->page( $id );
			if ( $page && (int) $page['post_id'] > 0 && 'publish' !== get_post_status( (int) $page['post_id'] ) ) {
				$this->store->delete_page( $id );
			}
		}
		$summary  = $this->store->summary();
		$last     = array(
			'finished' => time(),
			'started'  => (int) $queue['started'],
			'trigger'  => $queue['trigger'],
			'pages'    => (int) $queue['total'],
			'errors'   => (int) $queue['errors'],
			'content'  => (int) $queue['content'],
			'score'    => $summary['score'],
			'problems' => $summary['problems'],
		);
		$previous = get_option( self::LAST );
		update_option( self::LAST, $last, false );
		delete_option( self::QUEUE );
		if ( 'schedule' === $queue['trigger'] ) {
			$this->email( $last, is_array( $previous ) ? $previous : null );
		}
	}

	/**
	 * Checks one queue item.
	 *
	 * @param array $item Item.
	 * @return string|false 'page', 'content' or false on failure.
	 */
	private function scan_item( array $item ) {
		if ( isset( $item['post'] ) ) {
			return $this->scan_post( (int) $item['post'] );
		}
		return $this->scan_url(
			$item['url'],
			array(
				'kind'  => $item['kind'],
				'title' => $item['title'],
			)
		);
	}

	/**
	 * Checks one published post.
	 *
	 * @param int $post_id Post.
	 * @return string|false
	 */
	public function scan_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}
		$url = get_permalink( $post );
		if ( ! $url ) {
			return false;
		}
		return $this->scan_url(
			$url,
			array(
				'kind'    => 'post',
				'post_id' => $post->ID,
				'title'   => get_the_title( $post ),
			)
		);
	}

	/**
	 * Checks one address: fetch the page; fall back to the post content.
	 *
	 * @param string $url  URL.
	 * @param array  $meta kind, title, post_id.
	 * @return string|false
	 */
	public function scan_url( $url, array $meta ) {
		$html = $this->fetch( $url );
		$mode = 'page';
		if ( null === $html ) {
			if ( empty( $meta['post_id'] ) ) {
				return false;
			}
			$html = $this->render_content( (int) $meta['post_id'] );
			$mode = 'content';
		}
		$checker = new Checker();
		$issues  = $checker->check( $html, 'page' === $mode );
		$page_id = $this->store->upsert_page( $url, $meta + array( 'mode' => $mode ) );
		$this->store->save_server( $page_id, $issues, $mode );
		return $mode;
	}

	/**
	 * Fetches a page as a logged-out visitor.
	 *
	 * @param string $url URL.
	 * @return string|null HTML, or null when it could not be fetched.
	 */
	public function fetch( $url ) {
		$response = wp_remote_get(
			add_query_arg( 'oa11y_scan', '1', $url ),
			array(
				'timeout'     => 25,
				'redirection' => 3,
				// Same rule core uses for its own loopback requests.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
				'headers'     => array(
					'X-Orbitstem-A11y' => 'scan',
					'Cache-Control'    => 'no-cache',
				),
				'user-agent'  => 'Mozilla/5.0 (compatible; OrbitstemAccessibility/' . ORBITSTEM_A11Y_VERSION . '; +' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 || ( '' !== $type && false === stripos( $type, 'html' ) ) || false === stripos( $body, '<html' ) ) {
			return null;
		}
		return $body;
	}

	/**
	 * A post's content as the theme would print it.
	 *
	 * @param int         $post_id Post.
	 * @param string|null $content Unsaved content (editor), or null for the saved one.
	 * @return string
	 */
	public function render_content( $post_id, $content = null ) {
		global $post;
		$previous = $post;
		$post     = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		if ( $post ) {
			setup_postdata( $post );
		}
		$raw  = null === $content ? ( $post ? $post->post_content : '' ) : $content;
		$html = apply_filters( 'the_content', $raw ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring.
		if ( $previous ) {
			setup_postdata( $previous );
		} else {
			wp_reset_postdata();
		}
		return (string) $html;
	}

	/**
	 * Scheduled check: start, then continue in background steps.
	 */
	public function scheduled_scan() {
		if ( $this->status()['running'] ) {
			return;
		}
		$this->start( 'schedule' );
		$this->cron_step();
	}

	/**
	 * One background step; schedules the next while pages remain.
	 */
	public function cron_step() {
		$status = $this->step( 20.0 );
		if ( $status['running'] && ! wp_next_scheduled( Installer::STEP_HOOK ) ) {
			wp_schedule_single_event( time() + 30, Installer::STEP_HOOK );
		}
	}

	/**
	 * Re-checks a post shortly after it is published or updated.
	 *
	 * @param int $post_id Post.
	 */
	public function on_update( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || wp_is_post_revision( $post ) || ! in_array( $post->post_type, Settings::scan_post_types(), true ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::SINGLE, array( (int) $post_id ) ) ) {
			wp_schedule_single_event( time() + 15, self::SINGLE, array( (int) $post_id ) );
		}
	}

	/**
	 * Removes results when a post stops being public; checks newly published posts.
	 *
	 * @param string   $new_status New.
	 * @param string   $old_status Old.
	 * @param \WP_Post $post       Post.
	 */
	public function on_status( $new_status, $old_status, $post ) {
		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$this->store->delete_post( $post->ID );
		} elseif ( 'publish' === $new_status && 'publish' !== $old_status ) {
			$this->on_update( $post->ID );
		}
	}

	/**
	 * Background job for one post.
	 *
	 * @param int $post_id Post.
	 */
	public function scan_post_job( $post_id ) {
		$this->scan_post( (int) $post_id );
	}

	/**
	 * Summary email after a scheduled check.
	 *
	 * @param array      $last     This run.
	 * @param array|null $previous Previous run.
	 */
	private function email( array $last, $previous ) {
		if ( ! Settings::get( 'email_enabled' ) ) {
			return;
		}
		$to = Settings::get( 'email' );
		if ( '' === $to ) {
			$to = get_option( 'admin_email' );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site name, 2: score */
		$subject = sprintf( __( '[%1$s] Accessibility score: %2$s/100', 'orbitstem-accessibility' ), $site, null === $last['score'] ? '–' : $last['score'] );
		$lines   = array(
			/* translators: %d: number of pages */
			sprintf( __( 'Pages checked: %d', 'orbitstem-accessibility' ), $last['pages'] ),
			/* translators: %s: score */
			sprintf( __( 'Average score: %s/100', 'orbitstem-accessibility' ), null === $last['score'] ? '–' : $last['score'] ),
			/* translators: %d: number of problems */
			sprintf( __( 'Problems: %d', 'orbitstem-accessibility' ), $last['problems'] ),
		);
		if ( $previous && null !== $previous['score'] && null !== $last['score'] ) {
			$diff = (int) $last['score'] - (int) $previous['score'];
			/* translators: %s: change like +3 or -2 */
			$lines[] = sprintf( __( 'Change since last check: %s', 'orbitstem-accessibility' ), ( $diff > 0 ? '+' : '' ) . $diff );
		}
		$lines[] = '';
		$lines[] = __( 'See what to fix:', 'orbitstem-accessibility' ) . ' ' . admin_url( 'admin.php?page=orbitstem-accessibility' );
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}
}
