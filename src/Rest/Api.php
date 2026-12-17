<?php
/**
 * REST endpoints used by the admin screens, the live page check and the editor.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Rest;

use Orbitstem\Accessibility\Fix\Fixes;
use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Checker;
use Orbitstem\Accessibility\Scan\Rules;
use Orbitstem\Accessibility\Scan\Score;
use Orbitstem\Accessibility\Scan\Store;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Namespace orbitstem-a11y/v1.
 */
class Api {

	const NS       = 'orbitstem-a11y/v1';
	const MAX_HTML = 6291456; // 6 MB.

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
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Permission: site manager.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( Plugin::CAP );
	}

	/**
	 * Registers routes.
	 */
	public function routes() {
		register_rest_route(
			self::NS,
			'/scan',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'scan_status' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'scan_action' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'action' => array(
							'type'     => 'string',
							'enum'     => array( 'start', 'step', 'cancel' ),
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'check' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'html'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'url'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'title'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'post_id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'save'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'member'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'visual'  => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visual',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'visual' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'page_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'issues'  => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/content',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'content' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return current_user_can( 'edit_post', (int) $request['post_id'] );
				},
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/pages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pages' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/ignore',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ignore' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'fingerprint' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-f0-9]{32}$',
					),
					'rule'        => array(
						'type'     => 'string',
						'required' => true,
					),
					'scope'       => array(
						'type'    => 'string',
						'enum'    => array( 'page', 'site' ),
						'default' => 'site',
					),
					'url'         => array(
						'type'    => 'string',
						'default' => '',
					),
					'snippet'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'note'        => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ignore/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'unignore' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/alt',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'alt' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return current_user_can( 'upload_files' ) && current_user_can( 'edit_post', (int) $request['id'] );
				},
				'args'                => array(
					'id'         => array(
						'type'     => 'integer',
						'required' => true,
					),
					'alt'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'decorative' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * GET /scan.
	 *
	 * @return array
	 */
	public function scan_status() {
		return $this->plugin->scanner->status();
	}

	/**
	 * POST /scan.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function scan_action( WP_REST_Request $request ) {
		$action = $request['action'];
		if ( 'start' === $action ) {
			return $this->plugin->scanner->start( 'manual' );
		}
		if ( 'cancel' === $action ) {
			$this->plugin->scanner->cancel();
			return $this->plugin->scanner->status();
		}
		$status            = $this->plugin->scanner->step( 6.0 );
		$status['summary'] = $status['running'] ? null : $this->plugin->store->summary();
		return $status;
	}

	/**
	 * Issue for the browser: rule data merged in.
	 *
	 * @param array $issue Issue.
	 * @return array
	 */
	private static function present( array $issue ) {
		return array(
			'rule'        => $issue['rule'],
			'selector'    => $issue['selector'],
			'snippet'     => $issue['snippet'],
			'detail'      => $issue['detail'],
			'ref'         => isset( $issue['ref'] ) ? (string) $issue['ref'] : '',
			'fingerprint' => $issue['fingerprint'],
		);
	}

	/**
	 * POST /check: checks the live page HTML sent by the browser.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function check( WP_REST_Request $request ) {
		$html = (string) $request['html'];
		if ( strlen( $html ) > self::MAX_HTML ) {
			return new WP_Error( 'oa11y_too_big', __( 'This page is too large to check in one go.', 'orbitstem-accessibility' ), array( 'status' => 413 ) );
		}
		$issues  = ( new Checker() )->check( $html, true );
		$url     = esc_url_raw( (string) $request['url'] );
		$post_id = (int) $request['post_id'];
		$store   = $this->plugin->store;
		$member  = (bool) $request['member'] && is_user_logged_in();
		$hash    = '' !== $url ? Store::url_hash( $url ) : '';
		$out     = array();
		foreach ( $issues as $issue ) {
			$row            = self::present( $issue );
			$row['ignored'] = '' !== $hash && $store->is_ignored( $issue['fingerprint'], $hash );
			$out[]          = $row;
		}
		// A post ID counts only when the address really is that post, so
		// editing one post never gives the right to save results for another address.
		if ( $post_id && ( '' === $url || ! self::url_is_post( $url, $post_id ) ) ) {
			$post_id = 0;
		}
		$saved = 0;
		if ( $request['save'] && self::can_save( $url, $post_id ) ) {
			$saved = $store->upsert_page(
				$url,
				array(
					'title'   => '' !== $request['title'] ? $request['title'] : $url,
					'post_id' => $post_id,
					// A page that only logged-in people see (account, checkout…) is kept apart from the logged-out site check.
					'kind'    => $member ? 'member' : ( $post_id ? 'post' : ( Store::url_hash( home_url( '/' ) ) === $hash ? 'home' : 'other' ) ),
					'mode'    => 'page',
				)
			);
			// The admin unticked "logged-in only": the saved logged-in view of this address goes.
			$old_member = $member ? null : $store->page_by_url( $url, true );
			if ( $old_member ) {
				$store->delete_page( (int) $old_member['id'] );
			}
			// Browser results first, so server contrast results are dropped in favour of measured ones.
			$store->save_visual( $saved, self::clean_visual( (array) $request['visual'] ) );
			$store->save_server( $saved, $issues, 'page' );
		}
		return array(
			'issues'  => $out,
			'page_id' => $saved,
		);
	}

	/**
	 * Whether the current user may save the live check result of an address:
	 * site managers for any address on this site, other users only for a post
	 * they can edit, at that post's own address.
	 *
	 * @param string $url     Address (sanitised).
	 * @param int    $post_id Post ID, already confirmed to be this address (or 0).
	 * @return bool
	 */
	public static function can_save( $url, $post_id ) {
		if ( '' === $url || ! self::same_site( $url ) ) {
			return false;
		}
		if ( self::can_manage() ) {
			return true;
		}
		return $post_id > 0 && current_user_can( 'edit_post', $post_id ) && self::url_is_post( $url, $post_id );
	}

	/**
	 * Whether an address is the given post (its permalink, preview or a page of it).
	 *
	 * @param string $url     Address.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function url_is_post( $url, $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! get_post( $post_id ) || ! self::same_site( $url ) ) {
			return false;
		}
		if ( (int) url_to_postid( $url ) === $post_id ) {
			return true;
		}
		$link = get_permalink( $post_id );
		return $link && Store::url_hash( $link ) === Store::url_hash( $url );
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function same_site( $url ) {
		return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Sanitises browser-found issues.
	 *
	 * @param array $issues Raw.
	 * @return array
	 */
	private static function clean_visual( array $issues ) {
		$out = array();
		foreach ( array_slice( $issues, 0, 2000 ) as $issue ) {
			if ( ! is_array( $issue ) || empty( $issue['rule'] ) ) {
				continue;
			}
			$rule = Rules::get( (string) $issue['rule'] );
			if ( ! $rule || 'visual' !== $rule['source'] ) {
				continue;
			}
			$snippet = substr( (string) ( isset( $issue['snippet'] ) ? $issue['snippet'] : '' ), 0, 1000 );
			$detail  = sanitize_text_field( (string) ( isset( $issue['detail'] ) ? $issue['detail'] : '' ) );
			$out[]   = array(
				'rule'        => $rule['id'],
				'selector'    => sanitize_text_field( (string) ( isset( $issue['selector'] ) ? $issue['selector'] : '' ) ),
				'snippet'     => $snippet,
				'detail'      => $detail,
				'fingerprint' => Checker::fingerprint( $rule['id'], $snippet, $detail ),
			);
		}
		return $out;
	}

	/**
	 * POST /visual: stores browser checks for a page from the deep check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function visual( WP_REST_Request $request ) {
		$page_id = (int) $request['page_id'];
		if ( ! $this->plugin->store->page( $page_id ) ) {
			return new WP_Error( 'oa11y_no_page', __( 'That page is not in the results.', 'orbitstem-accessibility' ), array( 'status' => 404 ) );
		}
		$this->plugin->store->save_visual( $page_id, self::clean_visual( (array) $request['issues'] ) );
		$page = $this->plugin->store->page( $page_id );
		return array(
			'score'    => null === $page['score'] ? null : (int) $page['score'],
			'problems' => (int) $page['problems'],
		);
	}

	/**
	 * POST /content: checks unsaved editor content.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function content( WP_REST_Request $request ) {
		$content = (string) $request['content'];
		if ( strlen( $content ) > self::MAX_HTML ) {
			return new WP_Error( 'oa11y_too_big', __( 'This content is too large to check in one go.', 'orbitstem-accessibility' ), array( 'status' => 413 ) );
		}
		$html   = $this->plugin->scanner->render_content( (int) $request['post_id'], $content );
		$issues = ( new Checker() )->check( $html, false );
		$rules  = array();
		$out    = array();
		foreach ( $issues as $issue ) {
			$out[]   = self::present( $issue );
			$def     = Rules::get( $issue['rule'] );
			$rules[] = $issue['rule'];
			if ( $def && $def['autofix'] && Fixes::works( $def['autofix'] ) ) {
				$out[ count( $out ) - 1 ]['autofixed'] = true;
			}
		}
		return array(
			'issues' => $out,
			'score'  => Score::calculate( $rules, false, false ),
		);
	}

	/**
	 * GET /pages: pages for the deep (browser) check.
	 *
	 * @return array
	 */
	public function pages() {
		$result = $this->plugin->store->pages(
			array(
				'per_page' => 200,
				'orderby'  => 'title',
				'order'    => 'ASC',
			)
		);
		$out    = array();
		$paged  = 1;
		do {
			foreach ( $result['rows'] as $row ) {
				$out[] = array(
					'id'    => (int) $row['id'],
					'url'   => $row['url'],
					'title' => $row['title'],
				);
			}
			++$paged;
			$result = count( $out ) < $result['total'] ? $this->plugin->store->pages(
				array(
					'per_page' => 200,
					'orderby'  => 'title',
					'order'    => 'ASC',
					'paged'    => $paged,
				)
			) : array(
				'rows'  => array(),
				'total' => 0,
			);
		} while ( $result['rows'] );
		return $out;
	}

	/**
	 * POST /ignore.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function ignore( WP_REST_Request $request ) {
		if ( ! Rules::get( (string) $request['rule'] ) ) {
			return new WP_Error( 'oa11y_rule', __( 'Unknown check.', 'orbitstem-accessibility' ), array( 'status' => 400 ) );
		}
		$hash = 'page' === $request['scope'] && '' !== $request['url'] ? Store::url_hash( (string) $request['url'] ) : '';
		if ( 'page' === $request['scope'] && '' === $hash ) {
			return new WP_Error( 'oa11y_url', __( 'Which page?', 'orbitstem-accessibility' ), array( 'status' => 400 ) );
		}
		$id = $this->plugin->store->add_ignore( (string) $request['fingerprint'], (string) $request['rule'], $hash, (string) $request['snippet'], (string) $request['note'] );
		return array(
			'id'      => $id,
			'summary' => $this->plugin->store->summary(),
		);
	}

	/**
	 * DELETE /ignore/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function unignore( WP_REST_Request $request ) {
		if ( ! $this->plugin->store->remove_ignore( (int) $request['id'] ) ) {
			return new WP_Error( 'oa11y_not_found', __( 'Not found.', 'orbitstem-accessibility' ), array( 'status' => 404 ) );
		}
		return array( 'removed' => true );
	}

	/**
	 * POST /alt: saves image text for an attachment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function alt( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! wp_attachment_is_image( $id ) ) {
			return new WP_Error( 'oa11y_not_image', __( 'That is not an image.', 'orbitstem-accessibility' ), array( 'status' => 400 ) );
		}
		$decorative = (bool) $request['decorative'];
		$alt        = $decorative ? '' : sanitize_text_field( (string) $request['alt'] );
		if ( $decorative ) {
			update_post_meta( $id, Fixes::DECORATIVE_META, 1 );
			delete_post_meta( $id, '_wp_attachment_image_alt' );
		} else {
			delete_post_meta( $id, Fixes::DECORATIVE_META );
			if ( '' === $alt ) {
				delete_post_meta( $id, '_wp_attachment_image_alt' );
			} else {
				update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			}
		}
		return array(
			'id'         => $id,
			'alt'        => $alt,
			'decorative' => $decorative,
		);
	}
}
