<?php
/**
 * The structural checker: runs every server rule on a page or a fragment.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

/**
 * One instance checks one HTML document. Issues are plain arrays:
 * [ rule, selector, snippet, detail, ref, fingerprint ].
 *
 * The browser marks every element with data-oa11y-idx before sending a live
 * page; issues carry that index back ("ref") so the live view highlights the
 * exact element. Stored scans use the CSS selector instead.
 */
class Checker {

	const REF_ATTR = 'data-oa11y-idx';

	/**
	 * Document.
	 *
	 * @var DOMDocument
	 */
	private $dom;

	/**
	 * XPath.
	 *
	 * @var DOMXPath
	 */
	private $xpath;

	/**
	 * Full page (true) or a content fragment (false).
	 *
	 * @var bool
	 */
	private $page = true;

	/**
	 * Found issues.
	 *
	 * @var array
	 */
	private $issues = array();

	/**
	 * Count of elements per id attribute value.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	/**
	 * Cached nth-of-type positions for the current document.
	 *
	 * @var \SplObjectStorage|null
	 */
	private $nth = null;

	/**
	 * Checks HTML and returns the issues.
	 *
	 * @param string $html HTML.
	 * @param bool   $page Full page (page-level rules run) or a fragment.
	 * @return array[]
	 */
	public function check( $html, $page = true ) {
		$this->page   = (bool) $page;
		$this->issues = array();
		$this->dom    = $this->load( (string) $html );
		$this->xpath  = new DOMXPath( $this->dom );
		$this->ids    = array();
		$this->nth    = null;
		foreach ( $this->xpath->query( '//*[@id]' ) as $el ) {
			$id               = $el->getAttribute( 'id' );
			$this->ids[ $id ] = ( isset( $this->ids[ $id ] ) ? $this->ids[ $id ] : 0 ) + 1;
		}

		if ( $this->page ) {
			$this->check_page();
		}
		$this->check_images();
		$this->check_links_buttons();
		$this->check_forms();
		$this->check_headings();
		$this->check_structure();
		$this->check_aria();
		$this->check_media();
		$this->check_inline_contrast();

		/**
		 * Filters the issues found in one document.
		 *
		 * @param array       $issues Issues.
		 * @param DOMDocument $dom    Parsed document.
		 * @param bool        $page   Full page or fragment.
		 */
		return (array) apply_filters( 'orbitstem_a11y_check_issues', $this->issues, $this->dom, $this->page );
	}

	// Parsing and helpers.

	/**
	 * Parses HTML as UTF-8.
	 *
	 * @param string $html HTML.
	 * @return DOMDocument
	 */
	private function load( $html ) {
		$html5 = $this->load_html5( $html );
		if ( $html5 ) {
			return $html5;
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument( '1.0', 'UTF-8' );
		if ( $this->page ) {
			$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_PARSEHUGE );
		} else {
			$dom->loadHTML( '<?xml encoding="UTF-8"><div id="oa11y-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_PARSEHUGE );
		}
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return $dom;
	}

	/**
	 * Whether the HTML5 parser is used (PHP 8.4+).
	 *
	 * @return bool
	 */
	public static function html5_available() {
		/**
		 * Whether to read pages with PHP's HTML5 parser when it exists (PHP 8.4+).
		 *
		 * @param bool $use Use it.
		 */
		return class_exists( '\Dom\HTMLDocument' ) && (bool) apply_filters( 'orbitstem_a11y_html5_parser', true );
	}

	/**
	 * Parses HTML the way browsers do (PHP 8.4's HTML5 parser), then copies
	 * the tree into a DOMDocument so every check works unchanged. Returns
	 * null when the parser is not available or fails; the older parser is
	 * used then.
	 *
	 * The older libxml parser follows HTML 4 rules and can build a different
	 * tree from modern markup (for example it may close a link before a
	 * block inside it); the HTML5 parser builds the tree a browser builds.
	 *
	 * @param string $html HTML.
	 * @return DOMDocument|null
	 */
	private function load_html5( $html ) {
		if ( ! self::html5_available() ) {
			return null;
		}
		try {
			$source = $this->page ? $html : '<!DOCTYPE html><html><head></head><body><div id="oa11y-root">' . $html . '</div></body></html>';
			// LIBXML_NOERROR: real pages are rarely error-free; the parser recovers like a browser.
			$doc  = call_user_func( array( '\Dom\HTMLDocument', 'createFromString' ), $source, LIBXML_NOERROR, 'UTF-8' );
			$root = $this->page ? $doc->documentElement : $doc->getElementById( 'oa11y-root' );
			if ( ! $root ) {
				return null;
			}
			$dom = new DOMDocument( '1.0', 'UTF-8' );
			// Copy without recursion (deeply nested pages are common).
			$stack = array( array( $root, $dom ) );
			while ( $stack ) {
				list( $node, $parent ) = array_pop( $stack );
				$copy                  = $this->copy_node( $node, $dom );
				if ( ! $copy ) {
					continue;
				}
				$parent->appendChild( $copy );
				if ( $copy instanceof DOMElement ) {
					// Template contents live in a separate fragment, as in a browser: not part of the page.
					$children = array();
					foreach ( $node->childNodes as $child ) {
						$children[] = $child;
					}
					foreach ( array_reverse( $children ) as $child ) {
						$stack[] = array( $child, $copy );
					}
				}
			}
			return $dom->documentElement ? $dom : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Copies one HTML5 parser node (element, text or comment) into the DOMDocument.
	 *
	 * @param object      $node Node from \Dom\HTMLDocument.
	 * @param DOMDocument $dom  Target document.
	 * @return DOMNode|null
	 */
	private function copy_node( $node, DOMDocument $dom ) {
		switch ( $node->nodeType ) {
			case XML_ELEMENT_NODE:
				$name = strtolower( (string) $node->localName );
				try {
					$el = $dom->createElement( $name );
				} catch ( \Throwable $e ) {
					$el = $dom->createElement( 'oa11y-unknown' );
				}
				foreach ( $node->attributes as $attr ) {
					$attr_name = strtolower( (string) $attr->name );
					try {
						$el->setAttribute( $attr_name, (string) $attr->value );
					} catch ( \Throwable $e ) {
						// "@click" is not a valid XML name; it is Alpine.js shorthand for x-on:click.
						if ( 0 === strpos( $attr_name, '@' ) ) {
							try {
								$el->setAttribute( 'x-on:' . substr( $attr_name, 1 ), (string) $attr->value );
							} catch ( \Throwable $e2 ) {
								continue;
							}
						}
					}
				}
				return $el;
			case XML_TEXT_NODE:
			case XML_CDATA_SECTION_NODE:
				return $dom->createTextNode( (string) $node->data );
			case XML_COMMENT_NODE:
				return $dom->createComment( (string) $node->data );
		}
		return null;
	}

	/**
	 * Elements by tag in document order, minus skipped ones.
	 *
	 * @param string $expr XPath expression.
	 * @return DOMElement[]
	 */
	private function find( $expr ) {
		$out = array();
		foreach ( $this->xpath->query( $expr ) as $el ) {
			if ( $el instanceof DOMElement && ! $this->skipped( $el ) ) {
				$out[] = $el;
			}
		}
		return $out;
	}

	/**
	 * Whether an element belongs to tools, not the page (admin bar, our own UI,
	 * debug panels) or to non-rendered markup.
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function skipped( DOMElement $el ) {
		for ( $n = $el; $n instanceof DOMElement; $n = $n->parentNode ) {
			$tag = strtolower( $n->nodeName );
			if ( in_array( $tag, array( 'template', 'noscript', 'script', 'style' ), true ) ) {
				return true;
			}
			if ( $n !== $el && in_array( $tag, array( 'textarea', 'title', 'option' ), true ) ) {
				return true; // Text-only elements: markup inside them is just text.
			}
			if ( $n->hasAttribute( 'data-oa11y-ui' ) ) {
				return true;
			}
			$id = $n->getAttribute( 'id' );
			if ( 'wpadminbar' === $id || 'query-monitor-main' === $id || 'qm' === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an element is not rendered (hidden attribute, inline display:none).
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function not_rendered( DOMElement $el ) {
		for ( $n = $el; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( $n->hasAttribute( 'hidden' ) ) {
				return true;
			}
			$style = strtolower( str_replace( ' ', '', $n->getAttribute( 'style' ) ) );
			if ( '' !== $style && ( false !== strpos( $style, 'display:none' ) || false !== strpos( $style, 'visibility:hidden' ) ) ) {
				return true;
			}
			if ( 'input' === strtolower( $n->nodeName ) && 'hidden' === strtolower( $n->getAttribute( 'type' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether screen readers ignore the element (not rendered or aria-hidden).
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function hidden_from_at( DOMElement $el ) {
		if ( $this->not_rendered( $el ) ) {
			return true;
		}
		for ( $n = $el; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( 'true' === strtolower( trim( $n->getAttribute( 'aria-hidden' ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalises whitespace (including no-break spaces).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		return trim( preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', (string) $text ) );
	}

	/**
	 * Text of the elements an aria-labelledby value points to.
	 *
	 * @param string $ids Space-separated ids.
	 * @return string
	 */
	private function labelledby_text( $ids ) {
		$parts = array();
		foreach ( preg_split( '/\s+/', trim( $ids ) ) as $id ) {
			if ( '' === $id ) {
				continue;
			}
			$target = $this->by_id( $id );
			if ( $target ) {
				$aria    = self::clean( $target->getAttribute( 'aria-label' ) );
				$parts[] = '' !== $aria ? $aria : $this->content_text( $target, true );
			}
		}
		return self::clean( implode( ' ', $parts ) );
	}

	/**
	 * First element with an id.
	 *
	 * @param string $id Id.
	 * @return DOMElement|null
	 */
	private function by_id( $id ) {
		if ( ! isset( $this->ids[ $id ] ) ) {
			return null;
		}
		$quoted = false === strpos( $id, '"' ) ? '"' . $id . '"' : "'" . $id . "'";
		$list   = $this->xpath->query( '//*[@id=' . $quoted . ']' );
		return $list && $list->length ? $list->item( 0 ) : null;
	}

	/**
	 * Name from content: text, image alts, SVG titles, child aria-labels.
	 *
	 * @param DOMNode $node      Node.
	 * @param bool    $include_hidden Include aria-hidden content (aria-labelledby targets).
	 * @return string
	 */
	private function content_text( DOMNode $node, $include_hidden = false ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) {
				$out .= $child->nodeValue;
				continue;
			}
			if ( ! $child instanceof DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->nodeName );
			if ( in_array( $tag, array( 'script', 'style', 'template', 'noscript' ), true ) ) {
				continue;
			}
			if ( ! $include_hidden && ( 'true' === strtolower( $child->getAttribute( 'aria-hidden' ) ) || $child->hasAttribute( 'hidden' ) ) ) {
				continue;
			}
			$aria = self::clean( $child->getAttribute( 'aria-label' ) );
			if ( '' !== $aria ) {
				$out .= ' ' . $aria . ' ';
				continue;
			}
			if ( 'img' === $tag || ( 'input' === $tag && 'image' === strtolower( $child->getAttribute( 'type' ) ) ) || 'area' === $tag ) {
				$out .= ' ' . $child->getAttribute( 'alt' ) . ' ';
				continue;
			}
			if ( 'svg' === $tag ) {
				foreach ( $child->childNodes as $svg_child ) {
					if ( $svg_child instanceof DOMElement && 'title' === strtolower( $svg_child->nodeName ) ) {
						$out .= ' ' . $svg_child->textContent . ' ';
					}
				}
				continue;
			}
			$out .= ' ' . $this->content_text( $child, $include_hidden ) . ' ';
		}
		return self::clean( $out );
	}

	/**
	 * Label text for a form control ('' when none).
	 *
	 * @param DOMElement $el Control.
	 * @return string
	 */
	private function control_label( DOMElement $el ) {
		$id = $el->getAttribute( 'id' );
		if ( '' !== $id && isset( $this->ids[ $id ] ) ) {
			foreach ( $this->dom->getElementsByTagName( 'label' ) as $label ) {
				if ( $label->getAttribute( 'for' ) === $id ) {
					$text = $this->content_text( $label, false );
					if ( '' !== $text ) {
						return $text;
					}
				}
			}
		}
		for ( $n = $el->parentNode; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( 'label' === strtolower( $n->nodeName ) ) {
				// Text of the label without the control itself.
				$copy = $n->cloneNode( true );
				foreach ( iterator_to_array( $copy->getElementsByTagName( strtolower( $el->nodeName ) ) ) as $inner ) {
					$inner->parentNode->removeChild( $inner );
				}
				return $this->content_text( $copy, false );
			}
		}
		return '';
	}

	/**
	 * Accessible name (simplified W3C accname: labelledby, aria-label, native, content, title).
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	public function name( DOMElement $el ) {
		$labelledby = trim( $el->getAttribute( 'aria-labelledby' ) );
		if ( '' !== $labelledby ) {
			$text = $this->labelledby_text( $labelledby );
			if ( '' !== $text ) {
				return $text;
			}
		}
		$aria = self::clean( $el->getAttribute( 'aria-label' ) );
		if ( '' !== $aria ) {
			return $aria;
		}
		$tag  = strtolower( $el->nodeName );
		$type = strtolower( $el->getAttribute( 'type' ) );
		if ( 'img' === $tag || 'area' === $tag || ( 'input' === $tag && 'image' === $type ) ) {
			$alt = self::clean( $el->getAttribute( 'alt' ) );
			if ( '' !== $alt ) {
				return $alt;
			}
		} elseif ( 'input' === $tag && in_array( $type, array( 'submit', 'reset', 'button' ), true ) ) {
			$value = self::clean( $el->getAttribute( 'value' ) );
			if ( '' !== $value ) {
				return $value;
			}
			if ( 'submit' === $type ) {
				return 'Submit';
			}
			if ( 'reset' === $type ) {
				return 'Reset';
			}
		} elseif ( in_array( $tag, array( 'input', 'select', 'textarea' ), true ) ) {
			$label = $this->control_label( $el );
			if ( '' !== $label ) {
				return $label;
			}
		} elseif ( 'svg' === $tag ) {
			foreach ( $el->childNodes as $child ) {
				if ( $child instanceof DOMElement && 'title' === strtolower( $child->nodeName ) && '' !== self::clean( $child->textContent ) ) {
					return self::clean( $child->textContent );
				}
			}
		} elseif ( 'iframe' !== $tag ) {
			$text = $this->content_text( $el, false );
			if ( '' !== $text ) {
				return $text;
			}
		}
		$title = self::clean( $el->getAttribute( 'title' ) );
		if ( '' === $title && ( self::bound( $el, 'aria-label' ) || self::bound( $el, 'aria-labelledby' ) ) ) {
			return '…'; // Set by a script when the page runs (WordPress Interactivity API, Alpine.js); the live check sees the real value.
		}
		return $title;
	}

	/**
	 * Whether a script framework sets an attribute at runtime.
	 *
	 * @param DOMElement $el   Element.
	 * @param string     $attr Attribute.
	 * @return bool
	 */
	private static function bound( DOMElement $el, $attr ) {
		return $el->hasAttribute( 'data-wp-bind--' . $attr ) || $el->hasAttribute( 'x-bind:' . $attr ) || $el->hasAttribute( ':' . $attr ) || $el->hasAttribute( 'v-bind:' . $attr );
	}

	/**
	 * A CSS selector that finds the element again in a browser.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	public function selector( DOMElement $el ) {
		$parts = array();
		for ( $n = $el; $n instanceof DOMElement; $n = $n->parentNode ) {
			$tag = strtolower( $n->nodeName );
			if ( 'html' === $tag || 'oa11y-root' === $n->getAttribute( 'id' ) ) {
				break;
			}
			$id = $n->getAttribute( 'id' );
			if ( '' !== $id && preg_match( '/^[A-Za-z][\w-]*$/', $id ) && 1 === $this->ids[ $id ] ) {
				array_unshift( $parts, '#' . $id );
				break;
			}
			if ( 'body' === $tag ) {
				array_unshift( $parts, 'body' );
				break;
			}
			$index = $this->nth_of_type( $n );
			if ( 'tbody' === $tag && 1 === $index && 1 === $this->xpath->query( './tbody', $n->parentNode )->length ) {
				// Same text whether the HTML had the <tbody> or the parser added it (HTML5).
				array_unshift( $parts, 'tbody' );
				continue;
			}
			array_unshift( $parts, preg_match( '/^[a-z][a-z0-9-]*$/', $tag ) ? $tag . ':nth-of-type(' . $index . ')' : '*' );
			// Browsers put table rows into a <tbody> the HTML may not have.
			if ( 'tr' === $tag && $n->parentNode instanceof DOMElement && 'table' === strtolower( $n->parentNode->nodeName ) ) {
				array_unshift( $parts, 'tbody' );
			}
		}
		return implode( ' > ', $parts );
	}

	/**
	 * The element's position among siblings of the same tag (1-based). All
	 * children of a parent are numbered in one pass and cached, so pages with
	 * thousands of siblings stay linear.
	 *
	 * @param DOMElement $el Element.
	 * @return int
	 */
	private function nth_of_type( DOMElement $el ) {
		if ( ! $this->nth ) {
			$this->nth = new \SplObjectStorage();
		}
		if ( ! $this->nth->contains( $el ) ) {
			$parent = $el->parentNode;
			if ( ! $parent ) {
				return 1;
			}
			$counts = array();
			foreach ( $parent->childNodes as $child ) {
				if ( $child instanceof DOMElement ) {
					$tag                 = strtolower( $child->nodeName );
					$counts[ $tag ]      = isset( $counts[ $tag ] ) ? $counts[ $tag ] + 1 : 1;
					$this->nth[ $child ] = $counts[ $tag ];
				}
			}
		}
		return (int) $this->nth[ $el ];
	}

	/**
	 * Short HTML of the element for reports.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	public function snippet( DOMElement $el ) {
		$html = (string) $this->dom->saveHTML( $el );
		$html = preg_replace( '/\s' . self::REF_ATTR . '="\d*"/', '', $html );
		$html = self::clean( $html );
		if ( strlen( $html ) > 300 ) {
			$end  = strpos( $html, '>' );
			$open = false !== $end && $end < 290 ? substr( $html, 0, $end + 1 ) : substr( $html, 0, 290 );
			$html = $open . '…';
		}
		return $html;
	}

	/**
	 * Records an issue.
	 *
	 * @param string          $rule   Rule id.
	 * @param DOMElement|null $el     Element (null for page-level).
	 * @param string          $detail Extra detail (plain text).
	 */
	private function add( $rule, $el = null, $detail = '' ) {
		if ( $el instanceof DOMElement ) {
			$snippet  = $this->snippet( $el );
			$selector = $this->selector( $el );
			$ref      = $el->getAttribute( self::REF_ATTR );
		} else {
			$snippet  = '';
			$selector = 'html';
			$ref      = '';
		}
		$this->issues[] = array(
			'rule'        => $rule,
			'selector'    => $selector,
			'snippet'     => $snippet,
			'detail'      => $detail,
			'ref'         => $ref,
			'fingerprint' => self::fingerprint( $rule, $snippet, $detail ),
		);
	}

	/**
	 * Fingerprint of an issue: the same element on many pages (header, footer)
	 * shares one fingerprint, so it is counted and ignored once.
	 *
	 * @param string $rule    Rule.
	 * @param string $snippet Snippet.
	 * @param string $detail  Detail.
	 * @return string
	 */
	public static function fingerprint( $rule, $snippet, $detail = '' ) {
		$normal = preg_replace( '/\s' . self::REF_ATTR . '="\d*"/', '', (string) $snippet );
		$normal = strtolower( preg_replace( '/\s+/', ' ', $normal ) );
		return md5( $rule . '|' . $normal . '|' . ( '' === $normal ? $detail : '' ) );
	}

	// Checks.

	/**
	 * Page-level checks: language, title, zoom, refresh, landmarks, skip link, H1.
	 */
	private function check_page() {
		$html = $this->dom->documentElement;
		$lang = $html instanceof DOMElement ? trim( $html->getAttribute( 'lang' ) ) : '';
		if ( '' === $lang && $html instanceof DOMElement ) {
			$lang = trim( $html->getAttribute( 'xml:lang' ) );
		}
		if ( '' === $lang ) {
			$this->add( 'html_lang_missing' );
		} elseif ( ! preg_match( '/^[a-z]{2,3}(-[a-z0-9]{1,8})*$/i', $lang ) ) {
			$this->add( 'html_lang_invalid', null, 'lang="' . $lang . '"' );
		}

		$title = $this->xpath->query( '//head/title' );
		if ( ! $title->length || '' === self::clean( $title->item( 0 )->textContent ) ) {
			$this->add( 'page_title_missing' );
		}

		foreach ( $this->xpath->query( '//meta[@name]' ) as $meta ) {
			if ( 'viewport' !== strtolower( $meta->getAttribute( 'name' ) ) ) {
				continue;
			}
			$content = strtolower( str_replace( ' ', '', $meta->getAttribute( 'content' ) ) );
			$blocked = (bool) preg_match( '/user-scalable=(no|0)(?![\d.])/', $content );
			if ( preg_match( '/maximum-scale=([\d.]+)/', $content, $m ) && (float) $m[1] < 2 ) {
				$blocked = true;
			}
			if ( $blocked ) {
				$this->add( 'viewport_zoom_disabled', $meta );
			}
		}

		foreach ( $this->xpath->query( '//meta[@http-equiv]' ) as $meta ) {
			if ( 'refresh' === strtolower( $meta->getAttribute( 'http-equiv' ) ) && preg_match( '/^\s*(\d+)/', $meta->getAttribute( 'content' ), $m ) && (int) $m[1] > 0 ) {
				$this->add( 'meta_refresh', $meta );
			}
		}

		if ( ! $this->find( '//main|//*[@role="main"]' ) ) {
			$this->add( 'main_missing' );
		}

		if ( ! $this->has_skip_link() ) {
			$this->add( 'skip_link_missing' );
		}

		$h1 = array_filter(
			$this->find( '//h1|//*[@role="heading" and @aria-level="1"]' ),
			function ( $el ) {
				return ! $this->not_rendered( $el );
			}
		);
		if ( ! $h1 ) {
			$this->add( 'h1_missing' );
		} elseif ( count( $h1 ) > 1 ) {
			$this->add( 'h1_multiple', null, (string) count( $h1 ) );
		}
	}

	/**
	 * Whether one of the first focusable items is an in-page link.
	 *
	 * @return bool
	 */
	private function has_skip_link() {
		$seen = 0;
		foreach ( $this->find( '//body//a[@href]|//body//button|//body//input|//body//select|//body//textarea' ) as $el ) {
			if ( $this->not_rendered( $el ) && 'a' !== strtolower( $el->nodeName ) ) {
				continue;
			}
			$href = trim( $el->getAttribute( 'href' ) );
			if ( 'a' === strtolower( $el->nodeName ) && strlen( $href ) > 1 && '#' === $href[0] ) {
				return true;
			}
			if ( ++$seen >= 4 ) {
				break;
			}
		}
		return false;
	}

	/**
	 * Image checks.
	 */
	private function check_images() {
		foreach ( $this->find( '//img' ) as $img ) {
			if ( $this->hidden_from_at( $img ) ) {
				continue;
			}
			$role = strtolower( trim( $img->getAttribute( 'role' ) ) );
			if ( ! $img->hasAttribute( 'alt' ) ) {
				if ( in_array( $role, array( 'presentation', 'none' ), true ) ) {
					continue;
				}
				if ( '' !== self::clean( $img->getAttribute( 'aria-label' ) ) || '' !== trim( $img->getAttribute( 'aria-labelledby' ) ) || '' !== self::clean( $img->getAttribute( 'title' ) ) ) {
					continue;
				}
				$this->add( 'img_alt_missing', $img );
				continue;
			}
			$alt = self::clean( $img->getAttribute( 'alt' ) );
			if ( '' === $alt ) {
				continue;
			}
			if ( preg_match( '/\.(jpe?g|png|gif|webp|svg|avif|bmp|tiff?|heic)$/i', $alt ) || preg_match( '/^(img|dsc|dscn|dcim|pxl|screenshot|screen shot|image|photo|untitled)[\s_-]?\d*([\s_-]\d+)*$/i', $alt ) ) {
				$this->add( 'img_alt_filename', $img, $alt );
			} elseif ( preg_match( '/^(an?\s+)?(image|picture|photo|photograph|graphic|img|pic)\s+(of|showing)\b/i', $alt ) ) {
				$this->add( 'img_alt_redundant', $img, $alt );
			}
			if ( function_exists( 'mb_strlen' ) ? mb_strlen( $alt ) > 150 : strlen( $alt ) > 150 ) {
				$this->add( 'img_alt_long', $img );
			}
		}

		foreach ( $this->find( '//input[@type]' ) as $input ) {
			if ( 'image' === strtolower( $input->getAttribute( 'type' ) ) && ! $this->hidden_from_at( $input ) && '' === $this->name( $input ) ) {
				$this->add( 'input_image_alt', $input );
			}
		}

		foreach ( $this->find( '//area[@href]' ) as $area ) {
			if ( '' === $this->name( $area ) ) {
				$this->add( 'area_alt_missing', $area );
			}
		}

		foreach ( $this->find( '//svg[@role]' ) as $svg ) {
			if ( 'img' === strtolower( trim( $svg->getAttribute( 'role' ) ) ) && ! $this->hidden_from_at( $svg ) && '' === $this->name( $svg ) ) {
				$this->add( 'svg_img_no_name', $svg );
			}
		}
	}

	/**
	 * Generic link phrases (lower case, no punctuation).
	 *
	 * @return string[]
	 */
	private static function generic_phrases() {
		$list = array( 'click here', 'click', 'here', 'read more', 'more', 'learn more', 'continue', 'continue reading', 'link', 'this', 'this link', 'details', 'more details', 'more info', 'more information', 'info', 'go', 'this page', 'find out more', 'read on', 'view', 'view more', 'see more', 'see details', 'click this', 'tap here', 'download', 'mehr', 'weiterlesen', 'lire la suite', 'en savoir plus', 'leer más', 'saber más', 'aur padhein', 'और पढ़ें', 'यहाँ क्लिक करें' );
		/**
		 * Filters link texts treated as "does not say where it goes".
		 *
		 * @param string[] $list Lower-case phrases.
		 */
		return (array) apply_filters( 'orbitstem_a11y_generic_link_text', $list );
	}

	/**
	 * Links, buttons, nested controls and click handlers.
	 */
	private function check_links_buttons() {
		$generic = array_flip( self::generic_phrases() );
		$targets = array(); // Plain link name => first normalised address.
		$named   = array(); // Names already reported as going to different pages.

		foreach ( $this->find( '//a[@href]' ) as $a ) {
			if ( $this->hidden_from_at( $a ) ) {
				continue;
			}
			$name = $this->name( $a );
			if ( '' === $name ) {
				$this->add( 'link_empty', $a, trim( $a->getAttribute( 'href' ) ) );
				continue;
			}
			$plain = self::plain( $name );
			if ( isset( $generic[ $plain ] ) ) {
				$this->add( 'link_generic', $a, $name );
			} elseif ( '…' !== $name && self::text_length( $plain ) >= 2 ) {
				$href = self::link_target( $a->getAttribute( 'href' ) );
				if ( '' !== $href ) {
					if ( ! isset( $targets[ $plain ] ) ) {
						$targets[ $plain ] = $href;
					} elseif ( $targets[ $plain ] !== $href && ! isset( $named[ $plain ] ) ) {
						$named[ $plain ] = true;
						$this->add( 'link_same_name', $a, $name );
					}
				}
			}
			$this->label_in_name( $a, $name );
			$described = $this->labelledby_text( $a->getAttribute( 'aria-describedby' ) );
			if ( '_blank' === strtolower( trim( $a->getAttribute( 'target' ) ) ) && ! preg_match( '/new (tab|window)|opens in|external|नए टैब/iu', $name . ' ' . $described . ' ' . $a->getAttribute( 'title' ) ) ) {
				$this->add( 'link_new_window', $a );
			}
			$path = (string) wp_parse_url( $a->getAttribute( 'href' ), PHP_URL_PATH );
			if ( preg_match( '/\.(pdf|docx?|xlsx?|pptx?|odt|ods|odp|rtf|zip|csv)$/i', $path, $m ) && false === stripos( $name, $m[1] ) && ! preg_match( '/\b(pdf|word|excel|powerpoint|download)\b/i', $name ) ) {
				$this->add( 'link_to_file', $a, strtoupper( $m[1] ) );
			}
			if ( $this->find_inside( $a, './/a[@href]|.//button|.//input[not(@type="hidden")]|.//select|.//textarea' ) ) {
				$this->add( 'nested_interactive', $a );
			}
		}

		foreach ( $this->find( '//button|//*[@role="button"]|//input[@type="submit" or @type="button" or @type="reset"]' ) as $btn ) {
			if ( $this->hidden_from_at( $btn ) || ( 'a' === strtolower( $btn->nodeName ) && $btn->hasAttribute( 'href' ) ) ) {
				continue; // Links are checked above.
			}
			if ( $btn->parentNode instanceof DOMElement && 'select' === strtolower( $btn->parentNode->nodeName ) ) {
				continue; // Customisable <select>: its button shows the chosen option and is named by the select.
			}
			$btn_name = $this->name( $btn );
			if ( '' === $btn_name ) {
				$this->add( 'button_empty', $btn );
			} elseif ( 'input' !== strtolower( $btn->nodeName ) ) {
				$this->label_in_name( $btn, $btn_name );
			}
			if ( 'button' === strtolower( $btn->nodeName ) && $this->find_inside( $btn, './/a[@href]|.//button|.//input[not(@type="hidden")]|.//select|.//textarea' ) ) {
				$this->add( 'nested_interactive', $btn );
			}
		}

		foreach ( $this->find( '//details/summary' ) as $summary ) {
			if ( ! $this->hidden_from_at( $summary ) && '' === $this->name( $summary ) ) {
				$this->add( 'summary_empty', $summary );
			}
		}

		$native = array( 'a', 'button', 'input', 'select', 'textarea', 'summary', 'label', 'option', 'body', 'html', 'details', 'video', 'audio', 'iframe', 'form' );
		$roles  = array( 'button', 'link', 'checkbox', 'menuitem', 'menuitemcheckbox', 'menuitemradio', 'tab', 'switch', 'option', 'radio', 'slider', 'treeitem', 'gridcell', 'combobox', 'textbox', 'searchbox' );
		foreach ( $this->find( '//*[@onclick]' ) as $el ) {
			if ( in_array( strtolower( $el->nodeName ), $native, true ) || $this->hidden_from_at( $el ) ) {
				continue;
			}
			$role     = strtolower( trim( $el->getAttribute( 'role' ) ) );
			$tabindex = $el->getAttribute( 'tabindex' );
			if ( ! in_array( $role, $roles, true ) || '' === $tabindex || (int) $tabindex < 0 ) {
				$this->add( 'click_no_keyboard', $el );
			}
		}
	}

	/**
	 * Lower case, letters and numbers only, single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^\p{L}\p{N}\p{M}\s]+/u', ' ', $text ) ) );
	}

	/**
	 * Character length (multibyte safe).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/**
	 * A link address reduced to what decides the destination ('' for in-page and script links).
	 *
	 * @param string $href Address.
	 * @return string
	 */
	private static function link_target( $href ) {
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] || preg_match( '/^(javascript|mailto|tel):/i', $href ) ) {
			return '';
		}
		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$host  = isset( $parts['host'] ) ? strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) ) : '';
		$path  = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		$home  = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( $host === $home ) {
			$host = '';
		}
		return $host . $path . $query;
	}

	/**
	 * WCAG 2.5.3: when an aria-label replaces visible text, the label must contain that text.
	 *
	 * @param DOMElement $el   Link or button.
	 * @param string     $name Its accessible name.
	 */
	private function label_in_name( DOMElement $el, $name ) {
		if ( '…' === $name || ( '' === trim( $el->getAttribute( 'aria-label' ) ) && '' === trim( $el->getAttribute( 'aria-labelledby' ) ) ) ) {
			return;
		}
		$visible = self::plain( $this->content_text( $el, false ) );
		// Only real words count: icons, arrows and single letters are not visible labels.
		if ( self::text_length( $visible ) < 2 || ! preg_match( '/\p{L}{2,}/u', $visible ) ) {
			return;
		}
		if ( false === strpos( ' ' . self::plain( $name ) . ' ', ' ' . $visible . ' ' ) ) {
			$this->add( 'label_in_name', $el, $this->content_text( $el, false ) . ' ≠ ' . $name );
		}
	}

	/**
	 * Descendant query relative to an element.
	 *
	 * @param DOMElement $el   Context.
	 * @param string     $expr Relative XPath.
	 * @return bool
	 */
	private function find_inside( DOMElement $el, $expr ) {
		$list = $this->xpath->query( $expr, $el );
		return $list && $list->length > 0;
	}

	/**
	 * Form fields, labels, groups and autocomplete.
	 */
	private function check_forms() {
		$skip_types = array( 'hidden', 'submit', 'button', 'reset', 'image' );
		$radios     = array();

		foreach ( $this->find( '//input|//select|//textarea' ) as $field ) {
			$type = strtolower( $field->getAttribute( 'type' ) );
			if ( in_array( $type, $skip_types, true ) || $this->hidden_from_at( $field ) ) {
				continue;
			}
			if ( '' === $this->name( $field ) ) {
				if ( '' !== self::clean( $field->getAttribute( 'placeholder' ) ) ) {
					$this->add( 'form_placeholder_only', $field );
				} else {
					$this->add( 'form_label_missing', $field );
				}
			}

			if ( ( 'radio' === $type || 'checkbox' === $type ) && '' !== $field->getAttribute( 'name' ) ) {
				$radios[ $type . '|' . $field->getAttribute( 'name' ) ][] = $field;
			}

			$auto = strtolower( trim( $field->getAttribute( 'autocomplete' ) ) );
			if ( '' !== $auto && ! self::valid_autocomplete( $auto ) ) {
				$this->add( 'autocomplete_invalid', $field, $auto );
			}
		}

		foreach ( $this->find( '//*[@onpaste]' ) as $el ) {
			if ( preg_match( '/return\s+false|preventDefault|returnValue\s*=\s*false/i', $el->getAttribute( 'onpaste' ) ) ) {
				$this->add( 'paste_blocked', $el );
			}
		}

		foreach ( $radios as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			foreach ( $group as $field ) {
				if ( ! $this->in_group( $field ) ) {
					$this->add( 'radio_no_group', $field );
					break;
				}
			}
		}

		foreach ( $this->find( '//label[@for]' ) as $label ) {
			$for = trim( $label->getAttribute( 'for' ) );
			if ( '' !== $for && ! isset( $this->ids[ $for ] ) ) {
				$this->add( 'label_orphan', $label, 'for="' . $for . '"' );
			}
		}
	}

	/**
	 * Whether a choice input sits in a fieldset with legend or an ARIA group.
	 *
	 * @param DOMElement $el Input.
	 * @return bool
	 */
	private function in_group( DOMElement $el ) {
		for ( $n = $el->parentNode; $n instanceof DOMElement; $n = $n->parentNode ) {
			$tag  = strtolower( $n->nodeName );
			$role = strtolower( trim( $n->getAttribute( 'role' ) ) );
			if ( 'fieldset' === $tag || 'radiogroup' === $role || 'group' === $role ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an autocomplete value is valid (or a common "turn autofill off" value).
	 *
	 * @param string $value Lower-case value.
	 * @return bool
	 */
	private static function valid_autocomplete( $value ) {
		static $fields = null;
		if ( null === $fields ) {
			$fields = array_flip( explode( ' ', 'on off name honorific-prefix given-name additional-name family-name honorific-suffix nickname email username new-password current-password one-time-code organization-title organization street-address address-line1 address-line2 address-line3 address-level4 address-level3 address-level2 address-level1 country country-name postal-code cc-name cc-given-name cc-additional-name cc-family-name cc-number cc-exp cc-exp-month cc-exp-year cc-csc cc-type transaction-currency transaction-amount language bday bday-day bday-month bday-year sex url photo tel tel-country-code tel-national tel-area-code tel-local tel-local-prefix tel-local-suffix tel-extension impp webauthn' ) );
		}
		$tokens = preg_split( '/\s+/', $value );
		$last   = array_pop( $tokens );
		if ( 'webauthn' === $last && $tokens ) {
			$last = array_pop( $tokens );
		}
		if ( ! isset( $fields[ $last ] ) ) {
			// Values used only to stop browser autofill are not about input purpose.
			return (bool) preg_match( '/^(nope|no|false|none|disabled?|chrome-off|off-.*|new-.*|random.*|disable.*)$/', $last );
		}
		foreach ( $tokens as $token ) {
			if ( ! in_array( $token, array( 'shipping', 'billing', 'home', 'work', 'mobile', 'fax', 'pager' ), true ) && 0 !== strpos( $token, 'section-' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Headings: empty and skipped levels.
	 */
	private function check_headings() {
		$previous = $this->page ? 0 : 1; // In post content the theme's H1 is the title.
		foreach ( $this->find( '//h1|//h2|//h3|//h4|//h5|//h6|//*[@role="heading"]' ) as $h ) {
			if ( $this->not_rendered( $h ) ) {
				continue;
			}
			$tag = strtolower( $h->nodeName );
			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$level = (int) $m[1];
			} else {
				$level = max( 1, (int) $h->getAttribute( 'aria-level' ) );
				if ( ! $h->hasAttribute( 'aria-level' ) ) {
					$level = 2;
				}
			}
			if ( preg_match( '/^h[1-6]$/', $tag ) && in_array( strtolower( trim( $h->getAttribute( 'role' ) ) ), array( 'presentation', 'none' ), true ) ) {
				continue;
			}
			if ( '' === $this->name( $h ) && 'true' !== strtolower( $h->getAttribute( 'aria-hidden' ) ) ) {
				$this->add( 'heading_empty', $h );
				continue;
			}
			if ( $previous > 0 && $level > $previous + 1 ) {
				$this->add( 'heading_skip', $h, 'H' . $previous . ' → H' . $level );
			}
			$previous = $level;
		}
	}

	/**
	 * Lists, tables, frames, duplicate ids.
	 */
	private function check_structure() {
		foreach ( $this->find( '//ul|//ol' ) as $list ) {
			$role = strtolower( trim( $list->getAttribute( 'role' ) ) );
			if ( '' !== $role && ! in_array( $role, array( 'list' ), true ) ) {
				continue;
			}
			foreach ( $list->childNodes as $child ) {
				if ( $child instanceof DOMElement && ! in_array( strtolower( $child->nodeName ), array( 'li', 'script', 'template' ), true ) && 'listitem' !== strtolower( $child->getAttribute( 'role' ) ) ) {
					$this->add( 'list_invalid', $list, '<' . strtolower( $child->nodeName ) . '>' );
					break;
				}
			}
		}

		foreach ( $this->find( '//table' ) as $table ) {
			$role = strtolower( trim( $table->getAttribute( 'role' ) ) );
			if ( in_array( $role, array( 'presentation', 'none' ), true ) || $this->hidden_from_at( $table ) ) {
				continue;
			}
			$rows = $this->xpath->query( './tr|./thead/tr|./tbody/tr|./tfoot/tr', $table );
			$max  = 0;
			foreach ( $rows as $row ) {
				$max = max( $max, $this->xpath->query( './td|./th', $row )->length );
			}
			if ( $rows->length < 2 || $max < 2 ) {
				continue; // Layout or single-cell table.
			}
			if ( ! $this->find_inside( $table, './/th|.//*[@role="columnheader" or @role="rowheader"]' ) ) {
				$this->add( 'table_no_headers', $table );
			}
		}

		foreach ( $this->find( '//th' ) as $th ) {
			if ( ! $this->hidden_from_at( $th ) && '' === $this->name( $th ) ) {
				$this->add( 'th_empty', $th );
			}
		}

		// Repeated landmarks of one kind need different names to be told apart.
		$landmarks = array(
			'navigation'    => '//nav|//*[@role="navigation"]',
			'complementary' => '//aside|//*[@role="complementary"]',
			'region'        => '//*[@role="region"]',
			'search'        => '//search|//*[@role="search"]',
		);
		foreach ( $landmarks as $kind => $expr ) {
			$seen = array();
			foreach ( $this->find( $expr ) as $el ) {
				$role = strtolower( trim( $el->getAttribute( 'role' ) ) );
				if ( $this->hidden_from_at( $el ) || ( '' !== $role && $kind !== $role ) ) {
					continue; // A <nav role="none"> or similar is not this landmark.
				}
				// Only the element's own label counts; text inside it is not its name.
				$label = self::plain( '' !== trim( $el->getAttribute( 'aria-labelledby' ) ) ? $this->labelledby_text( $el->getAttribute( 'aria-labelledby' ) ) : $el->getAttribute( 'aria-label' ) );
				if ( '' === $label && ( self::bound( $el, 'aria-label' ) || self::bound( $el, 'aria-labelledby' ) ) ) {
					continue;
				}
				// A region without a name is not a landmark at all.
				if ( 'region' === $kind && '' === $label ) {
					continue;
				}
				// Themes often print the same menu twice (desktop and mobile) and
				// hide one with CSS, which the server cannot see. Copies with the
				// same links are treated as one menu.
				$links = array();
				foreach ( $this->xpath->query( './/a[@href]', $el ) as $a ) {
					$links[] = $this->link_target( $a->getAttribute( 'href' ) );
				}
				$links = array_unique( $links );
				sort( $links );
				$copy = implode( "\n", $links );
				if ( isset( $seen[ $label ] ) ) {
					if ( '' !== $copy && in_array( $copy, $seen[ $label ], true ) ) {
						continue;
					}
					$this->add( 'landmark_unlabeled', $el, $kind );
					break;
				}
				$seen[ $label ] = array( $copy );
			}
		}

		foreach ( $this->find( '//iframe' ) as $frame ) {
			if ( $this->hidden_from_at( $frame ) || '0' === trim( $frame->getAttribute( 'width' ) ) || '0' === trim( $frame->getAttribute( 'height' ) ) ) {
				continue;
			}
			if ( '' === self::clean( $frame->getAttribute( 'title' ) ) && '' === self::clean( $frame->getAttribute( 'aria-label' ) ) && '' === $this->labelledby_text( $frame->getAttribute( 'aria-labelledby' ) ) ) {
				$this->add( 'iframe_no_title', $frame );
			}
		}

		$referenced = array();
		foreach ( $this->find( '//label[@for]|//*[@aria-labelledby]|//*[@aria-describedby]|//*[@aria-controls]|//*[@aria-owns]|//*[@aria-activedescendant]' ) as $el ) {
			foreach ( array( 'for', 'aria-labelledby', 'aria-describedby', 'aria-controls', 'aria-owns', 'aria-activedescendant' ) as $attr ) {
				foreach ( preg_split( '/\s+/', trim( $el->getAttribute( $attr ) ) ) as $id ) {
					if ( '' !== $id ) {
						$referenced[ $id ] = true;
					}
				}
			}
		}
		foreach ( $this->ids as $id => $count ) {
			if ( $count > 1 && isset( $referenced[ $id ] ) ) {
				$all = $this->xpath->query( '//*[@id=' . ( false === strpos( $id, '"' ) ? '"' . $id . '"' : "'" . $id . "'" ) . ']' );
				if ( $all->length > 1 && ! $this->skipped( $all->item( 1 ) ) ) {
					$this->add( 'id_duplicate_ref', $all->item( 1 ), 'id="' . $id . '"' );
				}
			}
		}
	}

	/**
	 * ARIA: broken references, hidden focusable content, unknown roles and attributes, tabindex.
	 */
	private function check_aria() {
		foreach ( $this->find( '//*[@aria-labelledby]|//*[@aria-describedby]' ) as $el ) {
			foreach ( array( 'aria-labelledby', 'aria-describedby' ) as $attr ) {
				foreach ( preg_split( '/\s+/', trim( $el->getAttribute( $attr ) ) ) as $id ) {
					if ( '' !== $id && ! isset( $this->ids[ $id ] ) ) {
						$this->add( 'aria_ref_missing', $el, $attr . '="' . $id . '"' );
						break 2;
					}
				}
			}
		}

		$focusable = './/a[@href]|.//button[not(@disabled)]|.//input[not(@type="hidden") and not(@disabled)]|.//select[not(@disabled)]|.//textarea[not(@disabled)]|.//*[@tabindex]|.//*[@contenteditable="true"]';
		foreach ( $this->find( '//*[@aria-hidden="true"]' ) as $el ) {
			if ( $this->not_rendered( $el ) || self::bound( $el, 'aria-hidden' ) ) {
				continue; // Toggled by a script together with focusability.
			}
			$candidates = array( $el );
			foreach ( $this->xpath->query( $focusable, $el ) as $inner ) {
				$candidates[] = $inner;
			}
			foreach ( $candidates as $c ) {
				if ( $this->is_focusable( $c ) && ! $this->not_rendered( $c ) && ! self::bound( $c, 'tabindex' ) ) {
					$this->add( 'aria_hidden_focus', $el );
					break;
				}
			}
		}

		$valid_roles = array_flip( explode( ' ', 'alert alertdialog application article banner blockquote button caption cell checkbox code columnheader combobox comment complementary contentinfo definition deletion dialog directory document emphasis feed figure form generic grid gridcell group heading img image insertion link list listbox listitem log main mark marquee math menu menubar menuitem menuitemcheckbox menuitemradio meter navigation none note option paragraph presentation progressbar radio radiogroup region row rowgroup rowheader scrollbar search searchbox separator slider spinbutton status strong subscript suggestion superscript switch tab table tablist tabpanel term textbox time timer toolbar tooltip tree treegrid treeitem' ) );
		foreach ( $this->find( '//*[@role]' ) as $el ) {
			$tokens = preg_split( '/\s+/', strtolower( trim( $el->getAttribute( 'role' ) ) ) );
			$ok     = false;
			foreach ( $tokens as $token ) {
				if ( '' === $token || isset( $valid_roles[ $token ] ) || 0 === strpos( $token, 'doc-' ) || 0 === strpos( $token, 'graphics-' ) ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				$this->add( 'aria_role_invalid', $el, 'role="' . implode( ' ', $tokens ) . '"' );
			}
		}

		// Popups need a name of their own (content is not used as a dialog's name).
		foreach ( $this->find( '//dialog|//*[@role="dialog" or @role="alertdialog"]' ) as $el ) {
			$own = '' !== trim( $el->getAttribute( 'aria-labelledby' ) ) ? $this->labelledby_text( $el->getAttribute( 'aria-labelledby' ) ) : '';
			$own = '' !== $own ? $own : self::clean( $el->getAttribute( 'aria-label' ) . ' ' . $el->getAttribute( 'title' ) );
			if ( '' === $own && ! self::bound( $el, 'aria-label' ) && ! self::bound( $el, 'aria-labelledby' ) && 'true' !== strtolower( $el->getAttribute( 'aria-hidden' ) ) ) {
				$this->add( 'dialog_no_name', $el );
			}
		}

		// aria-label on elements with no role is ignored (ARIA 1.2: naming prohibited on generic).
		$generic_tags = array( 'div', 'span', 'p', 'b', 'i', 'em', 'strong', 'small', 'u', 's', 'code', 'pre', 'sub', 'sup', 'font', 'mark', 'del', 'ins' );
		$name_from    = 'ancestor::a[@href] or ancestor::button or ancestor::summary or ancestor::label or ancestor::h1 or ancestor::h2 or ancestor::h3 or ancestor::h4 or ancestor::h5 or ancestor::h6 or ancestor::*[@role="button" or @role="link" or @role="tab" or @role="menuitem" or @role="option" or @role="treeitem" or @role="heading" or @role="cell" or @role="gridcell"]';
		$ignored_on   = array( '', 'generic', 'none', 'presentation', 'paragraph', 'caption', 'code', 'deletion', 'emphasis', 'insertion', 'mark', 'strong', 'subscript', 'superscript' );
		foreach ( $this->find( '//*[@aria-label]|//*[@aria-labelledby]' ) as $el ) {
			$tag  = strtolower( $el->nodeName );
			$role = strtolower( trim( $el->getAttribute( 'role' ) ) );
			if ( ! in_array( $tag, $generic_tags, true ) || ! in_array( $role, $ignored_on, true ) || '' === self::clean( $el->getAttribute( 'aria-label' ) . $el->getAttribute( 'aria-labelledby' ) ) ) {
				continue;
			}
			if ( $this->hidden_from_at( $el ) || $el->hasAttribute( 'tabindex' ) || $el->hasAttribute( 'onclick' ) ) {
				continue; // Focusable or clickable: reported by other checks if it lacks a role.
			}
			if ( $this->xpath->evaluate( 'boolean(' . $name_from . ')', $el ) ) {
				continue; // Inside a link, button or heading the label is read as part of its name.
			}
			$this->add( 'aria_label_ignored', $el );
		}

		// Items that only work inside a container with a matching role.
		$parents = array(
			'tab'              => array( 'tablist' ),
			'option'           => array( 'listbox', 'group' ),
			'menuitem'         => array( 'menu', 'menubar', 'group' ),
			'menuitemcheckbox' => array( 'menu', 'menubar', 'group' ),
			'menuitemradio'    => array( 'menu', 'menubar', 'group' ),
			'treeitem'         => array( 'tree', 'group' ),
			'listitem'         => array( 'list', 'directory' ),
			'row'              => array( 'table', 'grid', 'treegrid', 'rowgroup' ),
			'cell'             => array( 'row' ),
			'gridcell'         => array( 'row' ),
			'columnheader'     => array( 'row' ),
			'rowheader'        => array( 'row' ),
		);
		$owned   = array();
		foreach ( $this->find( '//*[@aria-owns]' ) as $owner ) {
			foreach ( preg_split( '/\s+/', trim( $owner->getAttribute( 'aria-owns' ) ) ) as $id ) {
				$owned[ $id ] = true;
			}
		}
		foreach ( $this->find( '//*[@role]' ) as $el ) {
			$role = strtolower( strtok( trim( $el->getAttribute( 'role' ) ), " \t\n" ) );
			if ( ! isset( $parents[ $role ] ) || isset( $owned[ $el->getAttribute( 'id' ) ] ) || $this->hidden_from_at( $el ) ) {
				continue;
			}
			$context = $this->context_role( $el );
			if ( null !== $context && ! in_array( $context, $parents[ $role ], true ) ) {
				$this->add( 'aria_parent_missing', $el, 'role="' . $role . '" needs role="' . $parents[ $role ][0] . '"' );
			}
		}

		$valid_attrs = array_flip( explode( ' ', 'activedescendant atomic autocomplete braillelabel brailleroledescription busy checked colcount colindex colindextext colspan controls current describedby description details disabled dropeffect errormessage expanded flowto grabbed haspopup hidden invalid keyshortcuts label labelledby level live modal multiline multiselectable orientation owns placeholder posinset pressed readonly relevant required roledescription rowcount rowindex rowindextext rowspan selected setsize sort valuemax valuemin valuenow valuetext' ) );
		foreach ( $this->find( '//*[@*[starts-with(name(), "aria-")]]' ) as $el ) {
			foreach ( $el->attributes as $attr ) {
				$name = strtolower( $attr->nodeName );
				if ( 0 === strpos( $name, 'aria-' ) && ! isset( $valid_attrs[ substr( $name, 5 ) ] ) ) {
					$this->add( 'aria_attr_invalid', $el, $name );
					break;
				}
			}
		}

		foreach ( $this->find( '//*[@tabindex]' ) as $el ) {
			if ( (int) trim( $el->getAttribute( 'tabindex' ) ) > 0 ) {
				$this->add( 'tabindex_positive', $el, 'tabindex="' . (int) $el->getAttribute( 'tabindex' ) . '"' );
			}
		}
	}

	/**
	 * Role of the nearest ancestor that has one, skipping elements without
	 * meaning (div, span, role="none"). '' when only <body> is above it;
	 * null when a script framework may set the role at runtime.
	 *
	 * @param DOMElement $el Element.
	 * @return string|null
	 */
	private function context_role( DOMElement $el ) {
		$implicit = array(
			'ul'       => 'list',
			'ol'       => 'list',
			'menu'     => 'list',
			'table'    => 'table',
			'thead'    => 'rowgroup',
			'tbody'    => 'rowgroup',
			'tfoot'    => 'rowgroup',
			'tr'       => 'row',
			'select'   => 'listbox',
			'datalist' => 'listbox',
			'optgroup' => 'group',
			'fieldset' => 'group',
			'li'       => 'listitem',
			'nav'      => 'navigation',
			'main'     => 'main',
			'form'     => 'form',
			'button'   => 'button',
			'a'        => 'link',
		);
		for ( $n = $el->parentNode; $n instanceof DOMElement; $n = $n->parentNode ) {
			$tag = strtolower( $n->nodeName );
			if ( 'body' === $tag || 'oa11y-root' === $n->getAttribute( 'id' ) ) {
				return '';
			}
			if ( self::bound( $n, 'role' ) ) {
				return null;
			}
			$role = strtolower( strtok( trim( $n->getAttribute( 'role' ) ), " \t\n" ) );
			if ( in_array( $role, array( 'none', 'presentation', 'generic' ), true ) ) {
				continue;
			}
			if ( '' !== $role ) {
				return $role;
			}
			if ( 'li' === $tag && $n->parentNode instanceof DOMElement && ! in_array( strtolower( trim( $n->parentNode->getAttribute( 'role' ) ) ), array( '', 'list' ), true ) ) {
				continue; // <li> inside <ul role="menu"> has no role of its own.
			}
			if ( isset( $implicit[ $tag ] ) ) {
				return $implicit[ $tag ];
			}
		}
		return '';
	}

	/**
	 * Whether keyboard focus can land on an element.
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function is_focusable( DOMElement $el ) {
		$tabindex = trim( $el->getAttribute( 'tabindex' ) );
		if ( '' !== $tabindex ) {
			return (int) $tabindex >= 0;
		}
		$tag = strtolower( $el->nodeName );
		if ( 'a' === $tag ) {
			return $el->hasAttribute( 'href' );
		}
		if ( in_array( $tag, array( 'button', 'select', 'textarea' ), true ) ) {
			return ! $el->hasAttribute( 'disabled' );
		}
		if ( 'input' === $tag ) {
			return 'hidden' !== strtolower( $el->getAttribute( 'type' ) ) && ! $el->hasAttribute( 'disabled' );
		}
		return 'true' === strtolower( $el->getAttribute( 'contenteditable' ) );
	}

	/**
	 * Autoplay, captions, moving text.
	 */
	private function check_media() {
		foreach ( $this->find( '//video|//audio' ) as $media ) {
			$autoplay = $media->hasAttribute( 'autoplay' );
			$muted    = $media->hasAttribute( 'muted' );
			if ( $autoplay && ! $muted ) {
				$this->add( 'media_autoplay', $media );
			}
			if ( 'video' === strtolower( $media->nodeName ) && ! ( $autoplay && $muted ) && ! $this->hidden_from_at( $media ) && ! $this->find_inside( $media, './track[@kind="captions" or @kind="subtitles"]' ) ) {
				$this->add( 'video_no_captions', $media );
			}
		}
		foreach ( $this->find( '//iframe[@src]' ) as $frame ) {
			if ( preg_match( '#(youtube(-nocookie)?\.com|youtu\.be|vimeo\.com|dailymotion\.com|wistia\.)#i', $frame->getAttribute( 'src' ) ) && ! $this->hidden_from_at( $frame ) ) {
				$this->add( 'video_no_captions', $frame );
			}
		}
		foreach ( $this->find( '//marquee|//blink' ) as $el ) {
			$this->add( 'blink_marquee', $el );
		}
	}

	/**
	 * Contrast where both colours are written inline (content blocks with custom colours).
	 * Theme colours need a browser: assets/engine.js checks those.
	 */
	private function check_inline_contrast() {
		foreach ( $this->find( '//*[contains(@style, "color")]' ) as $el ) {
			if ( $this->not_rendered( $el ) || ! $this->has_own_text( $el ) ) {
				continue;
			}
			$fg = Color::parse( self::style_value( $el->getAttribute( 'style' ), 'color' ) );
			if ( ! $fg ) {
				continue;
			}
			$bg = null;
			for ( $n = $el; $n instanceof DOMElement; $n = $n->parentNode ) {
				$style = $n->getAttribute( 'style' );
				if ( preg_match( '/background(-image)?\s*:[^;]*(url\(|gradient\()/i', $style ) ) {
					$bg = false;
					break;
				}
				$color = Color::parse( self::style_value( $style, 'background-color' ) );
				if ( ! $color ) {
					$shorthand = self::style_value( $style, 'background' );
					$color     = Color::parse( $shorthand );
				}
				if ( $color && $color[3] > 0 ) {
					$bg = $color;
					break;
				}
			}
			if ( ! $bg ) {
				continue; // Unknown or image background: the browser check decides.
			}
			if ( $fg[3] < 1 ) {
				$fg = Color::blend( $fg, $bg );
			}
			$ratio = Color::ratio( $fg, $bg );
			$size  = self::style_value( $el->getAttribute( 'style' ), 'font-size' );
			$px    = preg_match( '/^([\d.]+)px$/', $size, $m ) ? (float) $m[1] : ( preg_match( '/^([\d.]+)(r?em)$/', $size, $m ) ? 16 * (float) $m[1] : 0 );
			$bold  = preg_match( '/^(bold|[6-9]00)$/', self::style_value( $el->getAttribute( 'style' ), 'font-weight' ) ) || in_array( strtolower( $el->nodeName ), array( 'strong', 'b', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th' ), true );
			$large = $px >= 24 || ( $bold && $px >= 18.66 ) || ( 0.0 === $px && in_array( strtolower( $el->nodeName ), array( 'h1', 'h2' ), true ) );
			$need  = $large ? 3.0 : 4.5;
			if ( $ratio + 0.005 < $need ) {
				$this->add( 'contrast', $el, sprintf( '%1$.2f:1 (%2$s on %3$s, needs %4$s:1)', $ratio, Color::hex( $fg ), Color::hex( $bg ), $large ? '3' : '4.5' ) );
			}
		}
	}

	/**
	 * Whether an element has non-blank text of its own.
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function has_own_text( DOMElement $el ) {
		foreach ( $el->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType && '' !== self::clean( $child->nodeValue ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One property from an inline style (last one wins).
	 *
	 * @param string $style Style attribute.
	 * @param string $prop  Property.
	 * @return string
	 */
	private static function style_value( $style, $prop ) {
		$value = '';
		foreach ( explode( ';', (string) $style ) as $decl ) {
			$pos = strpos( $decl, ':' );
			if ( false === $pos ) {
				continue;
			}
			if ( strtolower( trim( substr( $decl, 0, $pos ) ) ) === $prop ) {
				$value = trim( substr( $decl, $pos + 1 ) );
			}
		}
		return preg_replace( '/\s*!important$/i', '', $value );
	}
}
