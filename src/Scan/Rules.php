<?php
/**
 * The rule catalogue: one place for every check's title, WCAG reference,
 * type, score weight, explanation and fix. The PHP checker, the browser
 * engine, the score and every screen read from here.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Types:
 * - problem: fails WCAG; costs the full weight.
 * - warning: very likely a problem; costs half the weight.
 * - review:  a person must look; never costs points.
 */
class Rules {

	/**
	 * Cached catalogue.
	 *
	 * @var array|null
	 */
	private static $rules = null;

	/**
	 * All rules keyed by id.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		if ( null === self::$rules ) {
			self::$rules = self::build();
		}
		return self::$rules;
	}

	/**
	 * One rule (null if unknown).
	 *
	 * @param string $id Rule id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Plain label for a type.
	 *
	 * @param string $type problem|warning|review.
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = array(
			'problem' => __( 'Problem', 'orbitstem-accessibility' ),
			'warning' => __( 'Likely problem', 'orbitstem-accessibility' ),
			'review'  => __( 'Check by hand', 'orbitstem-accessibility' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
	}

	/**
	 * Link to the WCAG "Understanding" page for a criterion.
	 *
	 * @param string $wcag Criterion like 1.4.3 ('' for best practice).
	 * @return string
	 */
	public static function wcag_url( $wcag ) {
		$slugs = array(
			'1.1.1' => 'non-text-content',
			'1.2.2' => 'captions-prerecorded',
			'1.3.1' => 'info-and-relationships',
			'1.3.5' => 'identify-input-purpose',
			'1.4.1' => 'use-of-color',
			'1.4.2' => 'audio-control',
			'1.4.3' => 'contrast-minimum',
			'1.4.4' => 'resize-text',
			'1.4.8' => 'visual-presentation',
			'2.1.1' => 'keyboard',
			'2.2.1' => 'timing-adjustable',
			'2.2.2' => 'pause-stop-hide',
			'2.4.1' => 'bypass-blocks',
			'2.4.2' => 'page-titled',
			'2.4.3' => 'focus-order',
			'2.4.4' => 'link-purpose-in-context',
			'2.4.6' => 'headings-and-labels',
			'2.4.7' => 'focus-visible',
			'2.5.3' => 'label-in-name',
			'2.5.8' => 'target-size-minimum',
			'3.1.1' => 'language-of-page',
			'3.2.5' => 'change-on-request',
			'3.3.2' => 'labels-or-instructions',
			'3.3.8' => 'accessible-authentication-minimum',
			'4.1.2' => 'name-role-value',
		);
		return isset( $slugs[ $wcag ] ) ? 'https://www.w3.org/WAI/WCAG22/Understanding/' . $slugs[ $wcag ] . '.html' : '';
	}

	/**
	 * Builds the catalogue.
	 *
	 * @return array<string,array>
	 */
	private static function build() {
		$r = array();

		$add = static function ( $id, $title, $wcag, $level, $type, $weight, $why, $fix, $extra = array() ) use ( &$r ) {
			$r[ $id ] = array_merge(
				array(
					'id'      => $id,
					'title'   => $title,
					'wcag'    => $wcag,
					'level'   => $level,
					'type'    => $type,
					'weight'  => $weight,
					'why'     => $why,
					'fix'     => $fix,
					'source'  => 'server',
					'scope'   => 'element',
					'autofix' => '',
				),
				$extra
			);
		};

		// Page.
		$add(
			'html_lang_missing',
			__( 'Page language is not set', 'orbitstem-accessibility' ),
			'3.1.1',
			'A',
			'problem',
			6,
			__( 'Screen readers use the page language to pick the right voice. Without it, text may be read with the wrong pronunciation.', 'orbitstem-accessibility' ),
			__( 'Add lang="…" to the <html> tag (your theme should use language_attributes()), or turn on the "Set the page language" fix.', 'orbitstem-accessibility' ),
			array(
				'scope'   => 'page',
				'autofix' => 'html_lang',
			)
		);
		$add( 'html_lang_invalid', __( 'Page language code is not valid', 'orbitstem-accessibility' ), '3.1.1', 'A', 'problem', 4, __( 'A language code that is not real (for example "english") is ignored by screen readers.', 'orbitstem-accessibility' ), __( 'Use a real language code such as "en", "en-GB" or "hi".', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );
		$add( 'page_title_missing', __( 'Page has no title', 'orbitstem-accessibility' ), '2.4.2', 'A', 'problem', 6, __( 'The page title is the first thing a screen reader says and what people see in their browser tabs.', 'orbitstem-accessibility' ), __( 'Make sure your theme supports "title-tag" and the page has a title.', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );
		$add(
			'viewport_zoom_disabled',
			__( 'Zooming is blocked on phones', 'orbitstem-accessibility' ),
			'1.4.4',
			'AA',
			'problem',
			6,
			__( 'People with low vision zoom in to read. The page tells phones not to allow that.', 'orbitstem-accessibility' ),
			__( 'Remove "user-scalable=no" and "maximum-scale" from the viewport meta tag, or turn on the "Allow zooming on phones" fix.', 'orbitstem-accessibility' ),
			array(
				'scope'   => 'page',
				'autofix' => 'viewport_zoom',
			)
		);
		$add( 'meta_refresh', __( 'Page reloads or moves by itself', 'orbitstem-accessibility' ), '2.2.1', 'A', 'problem', 4, __( 'A timed refresh or redirect can move people away before they finish reading.', 'orbitstem-accessibility' ), __( 'Remove the <meta http-equiv="refresh"> tag; use a server redirect instead.', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );
		$add( 'main_missing', __( 'No main content area marked', 'orbitstem-accessibility' ), '1.3.1', '', 'warning', 3, __( 'Screen reader users jump straight to the main content using the <main> landmark.', 'orbitstem-accessibility' ), __( 'Wrap the page content in a <main> element (most modern themes do this).', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );
		$add(
			'skip_link_missing',
			__( 'No "Skip to content" link', 'orbitstem-accessibility' ),
			'2.4.1',
			'A',
			'review',
			0,
			__( 'Keyboard users must press Tab through the whole menu on every page unless there is a way to skip it.', 'orbitstem-accessibility' ),
			__( 'Add a "Skip to content" link as the first link on the page, or turn on the "Add a Skip to content link" fix.', 'orbitstem-accessibility' ),
			array(
				'scope'   => 'page',
				'autofix' => 'skip_link',
			)
		);
		$add( 'h1_missing', __( 'Page has no main heading (H1)', 'orbitstem-accessibility' ), '1.3.1', '', 'warning', 3, __( 'The main heading tells everyone, and screen readers in particular, what the page is about.', 'orbitstem-accessibility' ), __( 'Give the page one H1 heading, usually its title.', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );
		$add( 'h1_multiple', __( 'More than one main heading (H1)', 'orbitstem-accessibility' ), '1.3.1', '', 'review', 0, __( 'Several H1 headings are allowed, but one is easier to understand when moving through headings.', 'orbitstem-accessibility' ), __( 'Keep one H1 for the page title and use H2–H6 for sections.', 'orbitstem-accessibility' ), array( 'scope' => 'page' ) );

		// Images.
		$add( 'img_alt_missing', __( 'Image has no text description', 'orbitstem-accessibility' ), '1.1.1', 'A', 'problem', 10, __( 'Blind visitors hear the file name or nothing at all instead of what the image shows.', 'orbitstem-accessibility' ), __( 'Add alt text that says what the image shows. If it is only decoration, mark it decorative (empty alt). The "Image text" screen lists them all.', 'orbitstem-accessibility' ), array( 'autofix' => 'media_alt' ) );
		$add( 'img_alt_filename', __( 'Image text is a file name', 'orbitstem-accessibility' ), '1.1.1', 'A', 'problem', 5, __( 'Text like "IMG_2041.jpg" tells nobody what the image shows.', 'orbitstem-accessibility' ), __( 'Replace it with a short description of the image.', 'orbitstem-accessibility' ) );
		$add( 'img_alt_redundant', __( 'Image text starts with "image of"', 'orbitstem-accessibility' ), '1.1.1', '', 'review', 0, __( 'Screen readers already say "image", so "image of" is heard twice.', 'orbitstem-accessibility' ), __( 'Remove words like "image of", "picture of" or "photo of".', 'orbitstem-accessibility' ) );
		$add( 'img_alt_long', __( 'Image text is very long', 'orbitstem-accessibility' ), '1.1.1', '', 'review', 0, __( 'Very long alt text is tiring to listen to and cannot be paused or skimmed.', 'orbitstem-accessibility' ), __( 'Keep alt text short (about 150 characters). Put long descriptions in the page text or a caption.', 'orbitstem-accessibility' ) );
		$add( 'input_image_alt', __( 'Image button has no text', 'orbitstem-accessibility' ), '1.1.1', 'A', 'problem', 6, __( 'An image used as a button needs text so people know what it does.', 'orbitstem-accessibility' ), __( 'Add an alt attribute to the <input type="image">, for example alt="Search".', 'orbitstem-accessibility' ) );
		$add( 'area_alt_missing', __( 'Image map area has no text', 'orbitstem-accessibility' ), '1.1.1', 'A', 'problem', 4, __( 'Each clickable area of an image map needs text to say where it goes.', 'orbitstem-accessibility' ), __( 'Add an alt attribute to every <area>.', 'orbitstem-accessibility' ) );
		$add( 'svg_img_no_name', __( 'Graphic has no text description', 'orbitstem-accessibility' ), '1.1.1', 'A', 'problem', 4, __( 'An SVG marked as an image needs a name, or screen readers announce an unlabelled graphic.', 'orbitstem-accessibility' ), __( 'Add aria-label="…" or a <title> inside the SVG. If it is decoration, use aria-hidden="true" instead of role="img".', 'orbitstem-accessibility' ) );

		// Links and buttons.
		$add( 'link_empty', __( 'Link has no text', 'orbitstem-accessibility' ), '2.4.4', 'A', 'problem', 10, __( 'Screen readers announce just "link" (or the web address), so people cannot tell where it goes. Common with icon links.', 'orbitstem-accessibility' ), __( 'Add visible text, alt text on the image inside it, or aria-label="…" that says where the link goes.', 'orbitstem-accessibility' ), array( 'autofix' => 'link_names' ) );
		$add( 'link_generic', __( 'Link text does not say where it goes', 'orbitstem-accessibility' ), '2.4.4', 'A', 'warning', 6, __( 'Screen reader users often list all links on a page. "Click here" or "Read more" repeated many times means nothing on its own.', 'orbitstem-accessibility' ), __( 'Use text that names the destination, such as "Read our pricing guide".', 'orbitstem-accessibility' ), array( 'autofix' => 'read_more' ) );
		$add( 'link_new_window', __( 'Link opens a new tab without warning', 'orbitstem-accessibility' ), '3.2.5', 'AAA', 'review', 0, __( 'A new tab can confuse people because the Back button stops working.', 'orbitstem-accessibility' ), __( 'Say "(opens in a new tab)" in the link, or turn on the "Say when a link opens a new tab" fix.', 'orbitstem-accessibility' ), array( 'autofix' => 'new_window_warning' ) );
		$add( 'link_to_file', __( 'Link to a document does not say so', 'orbitstem-accessibility' ), '2.4.4', '', 'review', 0, __( 'People should know a link downloads a PDF or Word file before they press it. Check that the document itself is accessible too.', 'orbitstem-accessibility' ), __( 'Add the file type and size to the link text, for example "Annual report (PDF, 2 MB)".', 'orbitstem-accessibility' ) );
		$add( 'button_empty', __( 'Button has no text', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 10, __( 'Screen readers announce just "button", so people cannot tell what it does. Common with icon buttons.', 'orbitstem-accessibility' ), __( 'Add text inside the button or aria-label="…" (for example aria-label="Open menu").', 'orbitstem-accessibility' ) );
		$add( 'nested_interactive', __( 'Clickable item inside another clickable item', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 4, __( 'A button inside a link (or the other way round) behaves unpredictably with keyboards and screen readers.', 'orbitstem-accessibility' ), __( 'Use either a link or a button, not one inside the other.', 'orbitstem-accessibility' ) );
		$add( 'label_in_name', __( 'Spoken name does not match the visible text', 'orbitstem-accessibility' ), '2.5.3', 'A', 'warning', 4, __( 'Voice control users say what they see ("click Contact"). If the hidden label says something else ("Email us"), nothing happens.', 'orbitstem-accessibility' ), __( 'Start the aria-label with the visible text, for example aria-label="Contact us by email", or remove the aria-label.', 'orbitstem-accessibility' ) );
		$add( 'link_same_name', __( 'Same link text goes to different pages', 'orbitstem-accessibility' ), '2.4.4', 'A', 'review', 0, __( 'In a list of links, two "Shoes" links that go to different pages cannot be told apart.', 'orbitstem-accessibility' ), __( 'Make each link text unique ("Men\'s shoes", "Women\'s shoes"), or check that the text around them makes the difference clear.', 'orbitstem-accessibility' ) );
		$add( 'summary_empty', __( 'Expandable section has no title', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 5, __( 'The <summary> of a <details> box is the button that opens it. Empty, it is announced as just "button".', 'orbitstem-accessibility' ), __( 'Put text inside the <summary>, for example the question in an FAQ.', 'orbitstem-accessibility' ) );
		$add( 'click_no_keyboard', __( 'Clickable item cannot be used with a keyboard', 'orbitstem-accessibility' ), '2.1.1', 'A', 'warning', 6, __( 'An element with a click action but no button role or tab stop cannot be reached by keyboard users.', 'orbitstem-accessibility' ), __( 'Use a real <button> or <a href>, or add role="button" and tabindex="0" plus keyboard handling.', 'orbitstem-accessibility' ) );

		// Forms.
		$add( 'form_label_missing', __( 'Form field has no label', 'orbitstem-accessibility' ), '1.3.1', 'A', 'problem', 10, __( 'Screen reader users hear "edit text" without knowing what to type.', 'orbitstem-accessibility' ), __( 'Add a <label for="field-id"> with visible text, or aria-label="…" when a visible label is not possible.', 'orbitstem-accessibility' ) );
		$add( 'form_placeholder_only', __( 'Form field uses only a placeholder as its label', 'orbitstem-accessibility' ), '3.3.2', 'A', 'warning', 5, __( 'Placeholder text disappears when typing starts and is often too pale to read.', 'orbitstem-accessibility' ), __( 'Add a visible <label> above the field and keep the placeholder as an example only.', 'orbitstem-accessibility' ) );
		$add( 'label_orphan', __( 'Label points to a field that does not exist', 'orbitstem-accessibility' ), '1.3.1', 'A', 'warning', 3, __( 'A <label for="…"> whose field id is missing labels nothing.', 'orbitstem-accessibility' ), __( 'Make the label\'s for="…" match the id of its field.', 'orbitstem-accessibility' ) );
		$add( 'radio_no_group', __( 'Choice buttons are not grouped', 'orbitstem-accessibility' ), '1.3.1', 'A', 'warning', 3, __( 'Without a group and a legend, screen reader users hear "Yes" or "No" without the question.', 'orbitstem-accessibility' ), __( 'Wrap related radio buttons or checkboxes in <fieldset> with a <legend> that asks the question.', 'orbitstem-accessibility' ) );
		$add( 'paste_blocked', __( 'Pasting into a field is blocked', 'orbitstem-accessibility' ), '3.3.8', 'AA', 'problem', 5, __( 'Password managers and people who cannot type or remember passwords need to paste. Blocking it can lock them out.', 'orbitstem-accessibility' ), __( 'Remove the onpaste="return false" (or the script that cancels pasting).', 'orbitstem-accessibility' ) );
		$add( 'autocomplete_invalid', __( 'Form field has a wrong autocomplete value', 'orbitstem-accessibility' ), '1.3.5', 'AA', 'warning', 3, __( 'Correct autocomplete values let browsers fill in names and addresses for people who find typing hard.', 'orbitstem-accessibility' ), __( 'Use a standard value such as "name", "email", "tel" or "street-address", or remove the attribute.', 'orbitstem-accessibility' ) );

		// Structure.
		$add( 'heading_empty', __( 'Heading has no text', 'orbitstem-accessibility' ), '2.4.6', 'AA', 'problem', 5, __( 'Screen reader users jump between headings; an empty one is announced as just "heading".', 'orbitstem-accessibility' ), __( 'Add text to the heading or remove it. Use spacing settings instead of empty headings for space.', 'orbitstem-accessibility' ) );
		$add( 'heading_skip', __( 'Heading levels are skipped', 'orbitstem-accessibility' ), '1.3.1', '', 'warning', 4, __( 'Jumping from H2 to H4 makes people think part of the page is missing.', 'orbitstem-accessibility' ), __( 'Go down one level at a time (H2, then H3). Change the look with styles, not the level.', 'orbitstem-accessibility' ) );
		$add( 'list_invalid', __( 'List is built incorrectly', 'orbitstem-accessibility' ), '1.3.1', 'A', 'warning', 3, __( 'Screen readers say how many items a list has. Items outside <li> break that count.', 'orbitstem-accessibility' ), __( 'Put every item of a <ul> or <ol> directly inside an <li>.', 'orbitstem-accessibility' ) );
		$add( 'table_no_headers', __( 'Table has no header cells', 'orbitstem-accessibility' ), '1.3.1', 'A', 'warning', 4, __( 'Without header cells, screen readers cannot say which column a value belongs to.', 'orbitstem-accessibility' ), __( 'Mark the first row (or column) as a header. In the block editor: select the table and turn on "Header section".', 'orbitstem-accessibility' ) );
		$add( 'th_empty', __( 'Table header cell is empty', 'orbitstem-accessibility' ), '1.3.1', 'A', 'warning', 2, __( 'Screen readers read the header with every cell below it. An empty header gives those cells no context.', 'orbitstem-accessibility' ), __( 'Write the column name in the header cell. For an empty corner cell, use <td> instead of <th>.', 'orbitstem-accessibility' ) );
		$add( 'landmark_unlabeled', __( 'Several menus or areas with the same name', 'orbitstem-accessibility' ), '1.3.1', '', 'warning', 2, __( 'Screen readers list areas like "navigation, navigation". People cannot tell the main menu from the footer menu.', 'orbitstem-accessibility' ), __( 'Give each one a unique aria-label, for example <nav aria-label="Main"> and <nav aria-label="Footer">. In the block editor: Navigation block, Advanced, "Menu name".', 'orbitstem-accessibility' ) );
		$add( 'iframe_no_title', __( 'Embedded content has no title', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 5, __( 'Screen readers announce a frame by its title. Without one, people cannot tell a video from a map or a form.', 'orbitstem-accessibility' ), __( 'Add title="…" to the <iframe>, or turn on the "Name embedded content" fix.', 'orbitstem-accessibility' ), array( 'autofix' => 'iframe_titles' ) );
		$add( 'id_duplicate_ref', __( 'Duplicate id used by a label or ARIA', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 4, __( 'When two elements share an id that a label or ARIA attribute points to, the wrong element can be announced.', 'orbitstem-accessibility' ), __( 'Give every element a unique id.', 'orbitstem-accessibility' ) );

		// ARIA.
		$add( 'aria_ref_missing', __( 'ARIA points to something that does not exist', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 5, __( 'aria-labelledby or aria-describedby names an id that is not on the page, so the element loses its name or description.', 'orbitstem-accessibility' ), __( 'Fix the id it points to, or use aria-label instead.', 'orbitstem-accessibility' ) );
		$add( 'aria_hidden_focus', __( 'Hidden from screen readers but still reachable by keyboard', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 6, __( 'Keyboard focus lands on something screen readers say nothing about.', 'orbitstem-accessibility' ), __( 'Remove aria-hidden="true", or also remove the items inside from the tab order (tabindex="-1" or disabled).', 'orbitstem-accessibility' ) );
		$add( 'aria_role_invalid', __( 'ARIA role does not exist', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 4, __( 'Screen readers ignore made-up roles, so the element is not announced as intended.', 'orbitstem-accessibility' ), __( 'Use a real ARIA role, or better, the matching HTML element (for example <button>).', 'orbitstem-accessibility' ) );
		$add( 'dialog_no_name', __( 'Popup has no name', 'orbitstem-accessibility' ), '4.1.2', 'A', 'problem', 4, __( 'When a popup opens, screen readers announce its name. Without one, people hear just "dialog" and do not know what it is for.', 'orbitstem-accessibility' ), __( 'Add aria-labelledby pointing to the popup\'s heading, or aria-label="…".', 'orbitstem-accessibility' ) );
		$add( 'aria_label_ignored', __( 'Label on an element that cannot have one', 'orbitstem-accessibility' ), '4.1.2', 'A', 'warning', 3, __( 'aria-label on a plain <span>, <div> or <p> is ignored by most screen readers, so the text is never heard.', 'orbitstem-accessibility' ), __( 'Put the text in the page (it can be visually hidden), or give the element a real role such as role="img".', 'orbitstem-accessibility' ) );
		$add( 'aria_parent_missing', __( 'ARIA item is missing its container', 'orbitstem-accessibility' ), '1.3.1', 'A', 'problem', 4, __( 'Items like role="tab" or role="menuitem" only work inside their container (role="tablist", role="menu"). Alone, screen readers cannot say "tab 1 of 3".', 'orbitstem-accessibility' ), __( 'Wrap the items in an element with the matching role, for example <div role="tablist">.', 'orbitstem-accessibility' ) );
		$add( 'aria_attr_invalid', __( 'ARIA attribute does not exist', 'orbitstem-accessibility' ), '4.1.2', 'A', 'warning', 3, __( 'Misspelled ARIA attributes (for example aria-lable) do nothing.', 'orbitstem-accessibility' ), __( 'Correct the spelling of the aria-… attribute.', 'orbitstem-accessibility' ) );
		$add( 'tabindex_positive', __( 'Keyboard order is forced', 'orbitstem-accessibility' ), '2.4.3', 'A', 'warning', 4, __( 'A tabindex above 0 makes the keyboard jump around the page in an unexpected order.', 'orbitstem-accessibility' ), __( 'Use tabindex="0" or remove it, and put elements in a logical order in the HTML. Or turn on the "Fix a jumbled keyboard order" fix.', 'orbitstem-accessibility' ), array( 'autofix' => 'positive_tabindex' ) );

		// Media and motion.
		$add( 'media_autoplay', __( 'Sound plays by itself', 'orbitstem-accessibility' ), '1.4.2', 'A', 'problem', 6, __( 'Sound that starts on its own talks over screen readers and startles people.', 'orbitstem-accessibility' ), __( 'Remove autoplay, or make the video muted. Or turn on the "Stop sound that plays by itself" fix.', 'orbitstem-accessibility' ), array( 'autofix' => 'stop_autoplay' ) );
		$add( 'video_no_captions', __( 'Video may have no captions', 'orbitstem-accessibility' ), '1.2.2', 'A', 'review', 0, __( 'Deaf and hard-of-hearing visitors need captions to follow speech in videos.', 'orbitstem-accessibility' ), __( 'Add a captions file (<track kind="captions">). For YouTube or Vimeo, turn on captions there.', 'orbitstem-accessibility' ) );
		$add( 'blink_marquee', __( 'Moving or blinking text', 'orbitstem-accessibility' ), '2.2.2', 'A', 'problem', 5, __( 'Text that moves or blinks is hard to read and cannot be paused.', 'orbitstem-accessibility' ), __( 'Remove <marquee> and <blink> elements.', 'orbitstem-accessibility' ) );

		// Colour and visual (browser checks).
		$add( 'contrast', __( 'Text is hard to read (low contrast)', 'orbitstem-accessibility' ), '1.4.3', 'AA', 'problem', 10, __( 'Pale text on a light background (or dark on dark) is hard to read for people with low vision and on phones in sunlight.', 'orbitstem-accessibility' ), __( 'Make the text darker or the background lighter until the contrast is at least 4.5:1 (3:1 for large text).', 'orbitstem-accessibility' ), array( 'source' => 'visual' ) );
		$add( 'text_over_image', __( 'Text on top of an image or gradient', 'orbitstem-accessibility' ), '1.4.3', 'AA', 'review', 0, __( 'Contrast cannot be measured automatically when text sits on a picture.', 'orbitstem-accessibility' ), __( 'Check the text is readable everywhere on the image, or add a solid or dark overlay behind it.', 'orbitstem-accessibility' ), array( 'source' => 'visual' ) );
		$add(
			'link_color_only',
			__( 'Links are shown only by colour', 'orbitstem-accessibility' ),
			'1.4.1',
			'A',
			'problem',
			5,
			__( 'People who cannot see colour differences cannot find links that are not underlined.', 'orbitstem-accessibility' ),
			__( 'Underline links inside text, or turn on the "Underline links in text" fix.', 'orbitstem-accessibility' ),
			array(
				'source'  => 'visual',
				'autofix' => 'underline_links',
			)
		);
		$add( 'target_small', __( 'Button or link is too small to tap', 'orbitstem-accessibility' ), '2.5.8', 'AA', 'warning', 4, __( 'Small targets close together are hard to hit for people with shaky hands or on phones.', 'orbitstem-accessibility' ), __( 'Make it at least 24 × 24 pixels, or leave more space around it.', 'orbitstem-accessibility' ), array( 'source' => 'visual' ) );
		$add(
			'focus_not_visible',
			__( 'Keyboard focus is invisible', 'orbitstem-accessibility' ),
			'2.4.7',
			'AA',
			'warning',
			6,
			__( 'Keyboard users cannot see where they are on the page when nothing changes on focus.', 'orbitstem-accessibility' ),
			__( 'Do not remove the focus outline in CSS, or turn on the "Always show where keyboard focus is" fix. Confirm by pressing Tab on the page.', 'orbitstem-accessibility' ),
			array(
				'source'  => 'visual',
				'autofix' => 'focus_outline',
			)
		);
		$add( 'text_small', __( 'Very small text', 'orbitstem-accessibility' ), '1.4.4', '', 'review', 0, __( 'Text smaller than 12 pixels is hard for many people to read.', 'orbitstem-accessibility' ), __( 'Use at least 14–16 pixels for normal text.', 'orbitstem-accessibility' ), array( 'source' => 'visual' ) );
		$add( 'paste_blocked_script', __( 'A script blocks pasting into a password field', 'orbitstem-accessibility' ), '3.3.8', 'AA', 'problem', 5, __( 'Password managers and people who cannot type or remember passwords need to paste. Blocking it can lock them out.', 'orbitstem-accessibility' ), __( 'Find the script that cancels the paste event on this field (often a "security" or form plugin setting) and turn it off.', 'orbitstem-accessibility' ), array( 'source' => 'visual' ) );

		/**
		 * Filters the rule catalogue.
		 *
		 * @param array $r Rules keyed by id.
		 */
		return (array) apply_filters( 'orbitstem_a11y_rules', $r );
	}

	/**
	 * Data the browser scripts need (no long texts).
	 *
	 * @return array<string,array>
	 */
	public static function for_js() {
		$out = array();
		foreach ( self::all() as $id => $rule ) {
			$out[ $id ] = array(
				'title'  => $rule['title'],
				'type'   => $rule['type'],
				'weight' => (int) $rule['weight'],
				'wcag'   => $rule['wcag'],
				'level'  => $rule['level'],
				'why'    => $rule['why'],
				'fix'    => $rule['fix'],
				'source' => $rule['source'],
				'url'    => self::wcag_url( $rule['wcag'] ),
			);
		}
		return $out;
	}
}
