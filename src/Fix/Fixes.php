<?php
/**
 * Automatic fixes applied to the page as it is sent (never saved to content),
 * so switching a fix off undoes it immediately.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Fix;

use Orbitstem\Accessibility\Core\Settings;
use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * CSS fixes are a small inline stylesheet. HTML fixes run once on the final
 * page through WP_HTML_Tag_Processor (attributes) and a guarded pass over
 * links (text), skipping scripts, styles and text areas.
 */
class Fixes {

	const DECORATIVE_META = '_orbitstem_a11y_decorative';

	/**
	 * Stored map of image upload paths to Media Library IDs.
	 */
	const ALT_MAP = 'orbitstem_a11y_alt_map';

	/**
	 * Set when the browser check found focus that cannot be seen.
	 */
	const FOCUS_FLAG = 'orbitstem_a11y_focus_found';

	/**
	 * Fixes that need the page HTML.
	 *
	 * @var string[]
	 */
	const HTML_FIXES = array( 'skip_link', 'media_alt', 'new_window_warning', 'link_names', 'read_more', 'viewport_zoom', 'html_lang', 'positive_tabindex', 'iframe_titles', 'stop_autoplay' );

	/**
	 * Hooks.
	 */
	public function register() {
		foreach ( array( 'add_attachment', 'edit_attachment', 'delete_attachment' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_alt_map' ) );
		}
		add_filter( 'update_attached_file', array( __CLASS__, 'attached_file_changed' ) );
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'styles' ), 1 );
		add_action( 'template_redirect', array( $this, 'start_buffer' ), PHP_INT_MAX );
		if ( Settings::fix_on( 'read_more' ) ) {
			add_filter( 'the_content_more_link', array( $this, 'more_link' ), 20 );
			add_filter( 'excerpt_more', array( $this, 'excerpt_more' ), 20 );
		}
	}

	/**
	 * Whether any HTML fix is on.
	 *
	 * @return bool
	 */
	public static function html_fixes_on() {
		foreach ( self::HTML_FIXES as $key ) {
			if ( Settings::fix_on( $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inline CSS for the enabled fixes.
	 *
	 * @return string
	 */
	public static function css() {
		$css = '';
		if ( Settings::fix_on( 'skip_link' ) ) {
			$css .= '.oa11y-skip-link{position:absolute;left:-9999px;top:0;z-index:999999;padding:12px 18px;background:#fff;color:#111;font:600 16px/1.3 system-ui,sans-serif;text-decoration:underline;border:2px solid #111;border-radius:0 0 6px 0}.oa11y-skip-link:focus{left:0;outline:3px solid #0b57d0;outline-offset:2px}';
		}
		if ( self::focus_outline_active() ) {
			// Two-tone ring (WCAG technique C40): a dark outline with a white
			// halo on both sides (the white shadow shows in the 2px gap and
			// 2px beyond the outline), so it is visible on light and dark backgrounds.
			$css .= ':focus-visible{outline:3px solid #0b0b0b!important;outline-offset:2px!important;box-shadow:0 0 0 7px #fff!important}';
		}
		if ( Settings::fix_on( 'underline_links' ) ) {
			$scope = array( '.entry-content', '.wp-block-post-content', '.post-content', '.page-content', '.comment-content', '.widget_text', '.woocommerce-product-details__short-description' );
			$sel   = array();
			foreach ( $scope as $s ) {
				$sel[] = $s . ' a:not(.wp-block-button__link):not(.wp-element-button):not(.button)';
			}
			$css .= implode( ',', $sel ) . '{text-decoration-line:underline!important;text-underline-offset:.15em}';
		}
		if ( Settings::fix_on( 'reduce_motion' ) ) {
			$css .= '@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}';
		}
		return $css;
	}

	/**
	 * Whether the last browser check found keyboard focus that cannot be seen.
	 *
	 * @return bool
	 */
	public static function focus_problem_found() {
		return (bool) get_option( self::FOCUS_FLAG, false );
	}

	/**
	 * Whether the focus outline fix applies: switched on, and in smart mode
	 * only once the browser check has found invisible focus (so a theme
	 * with good focus styles keeps them).
	 *
	 * @return bool
	 */
	public static function focus_outline_active() {
		return Settings::fix_on( 'focus_outline' ) && ( ! Settings::get( 'focus_smart' ) || self::focus_problem_found() );
	}

	/**
	 * Prints the CSS fixes.
	 */
	public function styles() {
		$any = false;
		foreach ( array_keys( Settings::fixes() ) as $key ) {
			if ( Settings::fix_on( $key ) ) {
				$any = true;
				break;
			}
		}
		if ( ! $any ) {
			return;
		}
		wp_register_style( 'orbitstem-a11y-fixes', false, array(), ORBITSTEM_A11Y_VERSION );
		wp_enqueue_style( 'orbitstem-a11y-fixes' );
		wp_add_inline_style( 'orbitstem-a11y-fixes', self::css() );
	}

	/**
	 * Whether a fix changes the page HTML, so it needs WordPress core's
	 * page buffer ("Read more" also works through content filters).
	 *
	 * @param string $key Fix key.
	 * @return bool
	 */
	public static function needs_buffer( $key ) {
		return in_array( $key, self::HTML_FIXES, true ) && 'read_more' !== $key;
	}

	/**
	 * Whether a fix can run on this site (WordPress 6.9+ for HTML fixes).
	 *
	 * @param string $key Fix key.
	 * @return bool
	 */
	public static function available( $key ) {
		return ! self::needs_buffer( $key ) || self::core_buffer();
	}

	/**
	 * Whether a fix is switched on and can run on this site.
	 *
	 * @param string $key Fix key.
	 * @return bool
	 */
	public static function works( $key ) {
		return Settings::fix_on( $key ) && self::available( $key );
	}

	/**
	 * Joins WordPress core's page buffer for the HTML fixes. The plugin opens
	 * no output buffer of its own: before WordPress 6.9 the HTML fixes do not run.
	 */
	public function start_buffer() {
		if ( ! self::core_buffer() || ! self::html_fixes_on() || is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}
		/**
		 * Whether HTML fixes run for this request.
		 *
		 * @param bool $run Run.
		 */
		if ( ! apply_filters( 'orbitstem_a11y_apply_fixes', true ) ) {
			return;
		}
		// WordPress 6.9+ has one shared page buffer that caching and optimising
		// plugins also use; core opens and closes it.
		add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'process' ), 5 );
	}

	/**
	 * Whether WordPress core's shared page buffer is available (WordPress 6.9+).
	 *
	 * @return bool
	 */
	public static function core_buffer() {
		return function_exists( 'wp_start_template_enhancement_output_buffer' ) && false !== has_action( 'wp_before_include_template', 'wp_start_template_enhancement_output_buffer' );
	}

	/**
	 * Applies the HTML fixes to a page.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<html' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		try {
			if ( Settings::fix_on( 'link_names' ) || Settings::fix_on( 'read_more' ) ) {
				$html = $this->fix_links( $html );
			}
			$html = $this->fix_tags( $html );
			if ( Settings::fix_on( 'skip_link' ) ) {
				$html = $this->add_skip_link( $html );
			}
			if ( Settings::fix_on( 'new_window_warning' ) && false !== strpos( $html, 'aria-describedby="oa11y-new-tab"' ) ) {
				$note = '<span id="oa11y-new-tab" hidden>' . esc_html__( 'Opens in a new tab', 'orbitstem-accessibility' ) . '</span>';
				$pos  = strripos( $html, '</body>' );
				$html = false === $pos ? $html . $note : substr_replace( $html, $note, $pos, 0 );
			}
		} catch ( \Throwable $e ) {
			return $html; // Never break a page because of a fix.
		}
		return $html;
	}

	/**
	 * Attribute fixes through the HTML tag processor.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function fix_tags( $html ) {
		$media_alt = Settings::fix_on( 'media_alt' );
		$by_src    = array();
		if ( $media_alt ) {
			$ids  = preg_match_all( '/wp-image-(\d+)/', $html, $m ) ? array_map( 'intval', $m[1] ) : array();
			$srcs = array();
			$scan = new WP_HTML_Tag_Processor( $html );
			while ( $scan->next_tag( 'IMG' ) ) {
				if ( null === $scan->get_attribute( 'alt' ) && ! preg_match( '/\bwp-image-\d+\b/', (string) $scan->get_attribute( 'class' ) ) ) {
					$srcs[] = (string) $scan->get_attribute( 'src' );
				}
			}
			$by_src = $srcs ? self::attachments_for( $srcs ) : array();
			$ids    = array_unique( array_filter( array_merge( $ids, array_values( $by_src ) ) ) );
			if ( $ids ) {
				update_meta_cache( 'post', $ids );
			}
		}
		$lang = str_replace( '_', '-', (string) get_bloginfo( 'language' ) );
		$p    = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag() ) {
			$tag = $p->get_tag();
			if ( 'HTML' === $tag ) {
				if ( Settings::fix_on( 'html_lang' ) && '' !== $lang && ! trim( (string) $p->get_attribute( 'lang' ) ) ) {
					$p->set_attribute( 'lang', $lang );
				}
				continue;
			}
			if ( 'META' === $tag && Settings::fix_on( 'viewport_zoom' ) && 'viewport' === strtolower( (string) $p->get_attribute( 'name' ) ) ) {
				$p->set_attribute( 'content', self::viewport_content( (string) $p->get_attribute( 'content' ) ) );
				continue;
			}
			if ( Settings::fix_on( 'positive_tabindex' ) ) {
				$tabindex = $p->get_attribute( 'tabindex' );
				if ( is_string( $tabindex ) && (int) $tabindex > 0 ) {
					$p->set_attribute( 'tabindex', '0' );
				}
			}
			if ( 'IMG' === $tag && $media_alt && null === $p->get_attribute( 'alt' ) ) {
				$class = (string) $p->get_attribute( 'class' );
				$path  = preg_match( '/\bwp-image-(\d+)\b/', $class, $m ) ? '' : self::upload_path( (string) $p->get_attribute( 'src' ) );
				$id    = '' === $path ? ( $m ? (int) $m[1] : 0 ) : ( isset( $by_src[ $path ] ) ? (int) $by_src[ $path ] : 0 );
				$alt   = $id ? self::attachment_alt( $id ) : null;
				if ( null !== $alt ) {
					$p->set_attribute( 'alt', $alt );
				}
				continue;
			}
			if ( 'A' === $tag && Settings::fix_on( 'new_window_warning' ) && '_blank' === strtolower( (string) $p->get_attribute( 'target' ) ) && null === $p->get_attribute( 'aria-describedby' ) ) {
				$p->set_attribute( 'aria-describedby', 'oa11y-new-tab' );
				$rel = trim( (string) $p->get_attribute( 'rel' ) );
				if ( false === strpos( $rel, 'noopener' ) ) {
					$p->set_attribute( 'rel', trim( $rel . ' noopener' ) );
				}
				continue;
			}
			if ( 'IFRAME' === $tag && Settings::fix_on( 'iframe_titles' ) && '' === trim( (string) $p->get_attribute( 'title' ) ) && null === $p->get_attribute( 'aria-label' ) ) {
				$host = wp_parse_url( (string) $p->get_attribute( 'src' ), PHP_URL_HOST );
				$host = $host ? preg_replace( '/^www\./', '', $host ) : '';
				/* translators: %s: website the embed comes from, e.g. youtube.com */
				$p->set_attribute( 'title', $host ? sprintf( __( 'Embedded content from %s', 'orbitstem-accessibility' ), $host ) : __( 'Embedded content', 'orbitstem-accessibility' ) );
				continue;
			}
			if ( ( 'VIDEO' === $tag || 'AUDIO' === $tag ) && Settings::fix_on( 'stop_autoplay' ) && null !== $p->get_attribute( 'autoplay' ) && null === $p->get_attribute( 'muted' ) ) {
				$p->remove_attribute( 'autoplay' );
				if ( null === $p->get_attribute( 'controls' ) ) {
					$p->set_attribute( 'controls', true );
				}
			}
		}
		return $p->get_updated_html();
	}

	/**
	 * Alt text for an attachment: its saved alt, '' when decorative, null when unknown.
	 *
	 * @param int $id Attachment.
	 * @return string|null
	 */
	public static function attachment_alt( $id ) {
		if ( get_post_meta( $id, self::DECORATIVE_META, true ) ) {
			return '';
		}
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		return '' === $alt ? null : $alt;
	}

	/**
	 * Path of an image inside the uploads folder ('' when it is not there).
	 *
	 * @param string $src Image address.
	 * @return string For example 2024/05/photo-300x200.jpg.
	 */
	public static function upload_path( $src ) {
		static $base = null, $hosts = null;
		if ( null === $base ) {
			$uploads = wp_get_upload_dir();
			$base    = empty( $uploads['error'] ) ? trailingslashit( (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_PATH ) ) : '';
			$own     = array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ), wp_parse_url( (string) $uploads['baseurl'], PHP_URL_HOST ) ) );
			/**
			 * Extra hosts that serve this site's uploads (a CDN such as cdn.example.com).
			 *
			 * @param string[] $hosts Host names.
			 */
			$hosts = array_unique( array_map( 'strtolower', array_merge( $own, (array) apply_filters( 'orbitstem_a11y_cdn_hosts', array() ) ) ) );
		}
		$src = trim( (string) $src );
		if ( '' === $src || strlen( $base ) < 2 ) {
			return '';
		}
		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		}
		$host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		// Jetpack's image CDN: i0.wp.com/<this site>/wp-content/uploads/...
		if ( preg_match( '/^i[0-3]\.wp\.com$/', $host ) && preg_match( '#^/([^/]+)(/.*)$#', $path, $m ) && in_array( strtolower( $m[1] ), $hosts, true ) ) {
			$host = strtolower( $m[1] );
			$path = $m[2];
		}
		if ( '' !== $host && ! in_array( $host, $hosts, true ) ) {
			return '';
		}
		return 0 === strpos( $path, $base ) ? rawurldecode( substr( $path, strlen( $base ) ) ) : '';
	}

	/**
	 * Media Library items for image addresses on this site.
	 *
	 * Handles resized copies (photo-300x200.jpg) and big-image copies
	 * (photo-scaled.jpg). New addresses are looked up together in one
	 * database query per page, and the answers are kept in a stored map
	 * (cleared whenever media is added, changed or deleted), so later page
	 * views need no lookup at all.
	 *
	 * @param string[] $srcs Image addresses.
	 * @return array<string,int> Upload path => attachment ID (0 when unknown).
	 */
	public static function attachments_for( array $srcs ) {
		global $wpdb;
		$paths = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'upload_path' ), $srcs ) ) ) );
		if ( ! $paths ) {
			return array();
		}
		$map     = get_option( self::ALT_MAP, array() );
		$map     = is_array( $map ) ? $map : array();
		$missing = array_values( array_diff( $paths, array_keys( $map ) ) );
		/**
		 * Most new image addresses looked up in the Media Library per page.
		 *
		 * @param int $max Limit.
		 */
		$missing = array_slice( $missing, 0, max( 0, (int) apply_filters( 'orbitstem_a11y_alt_lookups', 100 ) ) );
		if ( $missing ) {
			$tries = array();
			foreach ( $missing as $path ) {
				$plain          = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $path );
				$tries[ $path ] = array_unique( array( $path, $plain, preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $plain ) ) );
			}
			$files = array_values( array_unique( array_merge( ...array_values( $tries ) ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one batched lookup per page, stored afterwards; one %s placeholder per file.
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM %i WHERE meta_key = '_wp_attached_file' AND meta_value IN (" . implode( ',', array_fill( 0, count( $files ), '%s' ) ) . ')', array_merge( array( $wpdb->postmeta ), $files ) ) );
			$found = array();
			foreach ( (array) $rows as $row ) {
				$found[ $row->meta_value ] = (int) $row->post_id;
			}
			$new = array();
			foreach ( $tries as $path => $list ) {
				$new[ $path ] = 0;
				foreach ( $list as $file ) {
					if ( isset( $found[ $file ] ) ) {
						$new[ $path ] = $found[ $file ];
						break;
					}
				}
			}
			// Merge into the latest stored map (another page may have saved
			// in the meantime), so neither page's answers are lost.
			wp_cache_delete( self::ALT_MAP, 'options' );
			$latest = get_option( self::ALT_MAP, array() );
			$map    = is_array( $latest ) ? $latest : array();
			foreach ( $new as $path => $id ) {
				$map[ $path ] = $id;
			}
			if ( count( $map ) > 5000 ) {
				$map = array_slice( $map, -5000, null, true );
			}
			update_option( self::ALT_MAP, $map, false );
		}
		return array_intersect_key( $map, array_flip( $paths ) );
	}

	/**
	 * Media Library item for one image address on this site (0 when unknown).
	 *
	 * @param string $src Image address.
	 * @return int
	 */
	public static function attachment_from_src( $src ) {
		$path = self::upload_path( $src );
		if ( '' === $path ) {
			return 0;
		}
		$map = self::attachments_for( array( $src ) );
		return isset( $map[ $path ] ) ? (int) $map[ $path ] : 0;
	}

	/**
	 * Forgets the stored image map after media changes.
	 */
	public static function forget_alt_map() {
		delete_option( self::ALT_MAP );
	}

	/**
	 * A file was replaced (for example by an image editor): forget the map.
	 *
	 * @param string $file File path, passed through unchanged.
	 * @return string
	 */
	public static function attached_file_changed( $file ) {
		self::forget_alt_map();
		return $file;
	}

	/**
	 * Viewport content with zoom allowed.
	 *
	 * @param string $content Original.
	 * @return string
	 */
	public static function viewport_content( $content ) {
		$parts = array();
		foreach ( explode( ',', $content ) as $part ) {
			$key = strtolower( trim( strtok( $part, '=' ) ) );
			if ( 'user-scalable' === $key || 'maximum-scale' === $key ) {
				continue;
			}
			if ( '' !== trim( $part ) ) {
				$parts[] = trim( $part );
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Name icon-only links and clarify generic "Read more" links.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function fix_links( $html ) {
		if ( false === stripos( $html, '<a' ) ) {
			return $html;
		}
		// First pass: read every link (its attributes and the text inside it)
		// with the HTML API. Script, style, textarea and title contents are
		// single tokens there, so code is never mistaken for links.
		$p        = new WP_HTML_Tag_Processor( $html );
		$labels   = array();
		$index    = -1;
		$link     = null;
		$template = 0;
		$hidden   = null;
		$depth    = 0;
		while ( $p->next_token() ) {
			if ( '#tag' !== $p->get_token_type() ) {
				if ( $link && ! $hidden && '#text' === $p->get_token_type() ) {
					$link['text'] .= $p->get_modifiable_text();
				}
				continue;
			}
			$tag    = $p->get_tag();
			$closer = $p->is_tag_closer();
			if ( 'TEMPLATE' === $tag ) {
				$template += $closer ? -1 : 1;
				$template  = max( 0, $template );
				continue;
			}
			if ( 'A' === $tag ) {
				if ( $link ) {
					$labels = $this->link_label( $link, $labels );
				}
				$link   = null;
				$hidden = null;
				if ( $closer ) {
					continue;
				}
				++$index;
				if ( 0 === $template ) {
					$link = array(
						'index' => $index,
						'href'  => $p->get_attribute( 'href' ),
						'label' => trim( (string) $p->get_attribute( 'aria-label' ) . (string) $p->get_attribute( 'aria-labelledby' ) ),
						'title' => trim( (string) $p->get_attribute( 'title' ) ),
						'text'  => '',
					);
				}
				continue;
			}
			if ( ! $link ) {
				continue;
			}
			// Skip what is hidden from screen readers (aria-hidden="true").
			if ( $hidden ) {
				if ( $tag === $hidden ) {
					$depth += $closer ? -1 : 1;
					if ( 0 === $depth ) {
						$hidden = null;
					}
				}
				continue;
			}
			if ( $closer ) {
				continue;
			}
			if ( 'true' === strtolower( (string) $p->get_attribute( 'aria-hidden' ) ) ) {
				if ( ! in_array( $tag, array( 'IMG', 'INPUT', 'BR', 'HR', 'WBR', 'SOURCE', 'USE', 'PATH' ), true ) && ! $p->has_self_closing_flag() ) {
					$hidden = $tag;
					$depth  = 1;
				}
				continue;
			}
			$label = $p->get_attribute( 'aria-label' );
			if ( is_string( $label ) ) {
				$link['text'] .= ' ' . $label . ' ';
			}
			if ( 'IMG' === $tag ) {
				$link['text'] .= ' ' . (string) $p->get_attribute( 'alt' ) . ' ';
			} elseif ( 'TITLE' === $tag ) {
				$link['text'] .= ' ' . $p->get_modifiable_text() . ' ';
			}
		}
		if ( $link ) {
			$labels = $this->link_label( $link, $labels );
		}
		if ( ! $labels ) {
			return $html;
		}
		// Second pass: add the names, counting links the same way.
		$p     = new WP_HTML_Tag_Processor( $html );
		$index = -1;
		while ( $p->next_tag( 'A' ) ) {
			++$index;
			if ( isset( $labels[ $index ] ) ) {
				$p->set_attribute( 'aria-label', $labels[ $index ] );
			}
		}
		return $p->get_updated_html();
	}

	/**
	 * Works out the name one link needs, if any.
	 *
	 * @param array $link   Link: index, href, label, title, text.
	 * @param array $labels Names so far, by link position.
	 * @return array
	 */
	private function link_label( $link, $labels ) {
		$name = $this->link_fix( $link['href'], $link['label'], $link['title'], $link['text'] );
		if ( '' !== $name ) {
			$labels[ $link['index'] ] = $name;
		}
		return $labels;
	}

	/**
	 * The aria-label one link should get ('' when it needs none).
	 *
	 * @param string|null $href  Address (decoded, as the HTML API gives it).
	 * @param string      $label Existing aria-label/aria-labelledby.
	 * @param string      $title Title attribute.
	 * @param string      $text  Text inside the link (decoded).
	 * @return string
	 */
	public function link_fix( $href, $label, $title, $text ) {
		if ( ! is_string( $href ) || '' !== $label ) {
			return '';
		}
		$url  = trim( $href );
		$text = trim( (string) preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', $text ) );
		if ( '' === $text ) {
			if ( '' !== $title || ! Settings::fix_on( 'link_names' ) ) {
				return ''; // A title names it already.
			}
			return self::service_name( $url );
		}
		if ( Settings::fix_on( 'read_more' ) && preg_match( '/^(read more|continue reading|learn more|more|read on|keep reading|find out more|view more|weiterlesen|lire la suite|leer más|और पढ़ें)\W*$/iu', $text ) ) {
			$post_id = self::internal_post( $url );
			$name    = $post_id ? wp_strip_all_tags( get_the_title( $post_id ) ) : '';
			if ( '' !== $name ) {
				// Starts with the visible words, so speech control still works (WCAG 2.5.3).
				/* translators: 1: visible link text such as "Read more", 2: post title */
				return sprintf( __( '%1$s: %2$s', 'orbitstem-accessibility' ), preg_replace( '/[\s.:…>»→›]+$/u', '', $text ), $name );
			}
		}
		return '';
	}

	/**
	 * Name of a well-known service from a link address ('' when unknown).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function service_name( $url ) {
		if ( 0 === stripos( $url, 'mailto:' ) ) {
			return __( 'Send an email', 'orbitstem-accessibility' );
		}
		if ( 0 === stripos( $url, 'tel:' ) ) {
			return __( 'Call us', 'orbitstem-accessibility' );
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host = preg_replace( '/^(www|m|web|mobile)\./', '', $host );
		$map  = array(
			'facebook.com'    => 'Facebook',
			'fb.com'          => 'Facebook',
			'instagram.com'   => 'Instagram',
			'twitter.com'     => 'X (Twitter)',
			'x.com'           => 'X (Twitter)',
			'linkedin.com'    => 'LinkedIn',
			'youtube.com'     => 'YouTube',
			'youtu.be'        => 'YouTube',
			'pinterest.com'   => 'Pinterest',
			'tiktok.com'      => 'TikTok',
			'github.com'      => 'GitHub',
			'wa.me'           => 'WhatsApp',
			'whatsapp.com'    => 'WhatsApp',
			't.me'            => 'Telegram',
			'telegram.me'     => 'Telegram',
			'threads.net'     => 'Threads',
			'bsky.app'        => 'Bluesky',
			'mastodon.social' => 'Mastodon',
			'reddit.com'      => 'Reddit',
			'snapchat.com'    => 'Snapchat',
			'vimeo.com'       => 'Vimeo',
			'tumblr.com'      => 'Tumblr',
			'discord.gg'      => 'Discord',
			'discord.com'     => 'Discord',
			'spotify.com'     => 'Spotify',
			'dribbble.com'    => 'Dribbble',
			'behance.net'     => 'Behance',
			'medium.com'      => 'Medium',
			'flickr.com'      => 'Flickr',
			'maps.google.com' => 'Google Maps',
		);
		foreach ( $map as $domain => $name ) {
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				return $name;
			}
		}
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' !== $host && preg_replace( '/^www\./', '', $home ) === $host && in_array( untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ), array( '', '/' ), true ) ) {
			return __( 'Home', 'orbitstem-accessibility' );
		}
		return '';
	}

	/**
	 * Post id for an address on this site (0 when none).
	 *
	 * @param string $url URL.
	 * @return int
	 */
	private static function internal_post( $url ) {
		static $cache = array();
		if ( isset( $cache[ $url ] ) ) {
			return $cache[ $url ];
		}
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host      = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && $host !== $home_host ) {
			$cache[ $url ] = 0;
			return 0;
		}
		$cache[ $url ] = count( $cache ) < 50 ? (int) url_to_postid( $url ) : 0;
		return $cache[ $url ];
	}

	/**
	 * Inserts a skip link when the page has none.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function add_skip_link( $html ) {
		if ( ! preg_match( '#<body\b[^>]*>#i', $html, $body, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}
		$start = $body[0][1] + strlen( $body[0][0] );
		// Theme already has one among its first links.
		if ( preg_match_all( '#<a\b[^>]*\shref\s*=\s*["\']([^"\']*)["\']#i', substr( $html, $start, 20000 ), $links ) ) {
			foreach ( array_slice( $links[1], 0, 3 ) as $href ) {
				if ( strlen( $href ) > 1 && '#' === $href[0] ) {
					return $html;
				}
			}
		}
		$target = '';
		$p      = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag() ) {
			$tag  = $p->get_tag();
			$role = strtolower( (string) $p->get_attribute( 'role' ) );
			$id   = (string) $p->get_attribute( 'id' );
			if ( 'MAIN' === $tag || 'main' === $role || in_array( $id, array( 'content', 'primary', 'main', 'main-content', 'maincontent' ), true ) ) {
				if ( '' === $id ) {
					$id = 'oa11y-main';
					$p->set_attribute( 'id', $id );
				}
				if ( null === $p->get_attribute( 'tabindex' ) ) {
					$p->set_attribute( 'tabindex', '-1' );
				}
				$target = $id;
				break;
			}
		}
		if ( '' === $target ) {
			return $html;
		}
		$html = $p->get_updated_html();
		preg_match( '#<body\b[^>]*>#i', $html, $body, PREG_OFFSET_CAPTURE );
		$link = '<a class="oa11y-skip-link" href="#' . esc_attr( $target ) . '">' . esc_html__( 'Skip to content', 'orbitstem-accessibility' ) . '</a>';
		return substr_replace( $html, $link, $body[0][1] + strlen( $body[0][0] ), 0 );
	}

	/**
	 * "Read more" in content with the post title for screen readers.
	 *
	 * @param string $link Link HTML.
	 * @return string
	 */
	public function more_link( $link ) {
		if ( false !== strpos( $link, 'screen-reader-text' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $link;
		}
		$title = wp_strip_all_tags( get_the_title() );
		$text  = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $link ), ENT_QUOTES, 'UTF-8' ) ) );
		$text  = (string) preg_replace( '/^[\s(\[]+|[\s.:…>»→›)\]]+$/u', '', $text );
		if ( '' === $title || '' === $text ) {
			return $link;
		}
		$p = new WP_HTML_Tag_Processor( $link );
		if ( $p->next_tag( 'A' ) && null === $p->get_attribute( 'aria-label' ) && null === $p->get_attribute( 'aria-labelledby' ) ) {
			// Same form as the page-level fix: visible words first (WCAG 2.5.3).
			/* translators: 1: visible link text such as "Read more", 2: post title */
			$p->set_attribute( 'aria-label', sprintf( __( '%1$s: %2$s', 'orbitstem-accessibility' ), $text, $title ) );
		}
		return $p->get_updated_html();
	}

	/**
	 * Excerpt "more" text.
	 *
	 * @param string $more More text.
	 * @return string
	 */
	public function excerpt_more( $more ) {
		if ( false === strpos( (string) $more, '</a>' ) ) {
			return $more;
		}
		return $this->more_link( $more );
	}
}
