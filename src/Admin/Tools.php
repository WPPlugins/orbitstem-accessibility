<?php
/**
 * Tool screens: automatic fixes, image text, toolbar, statement, settings.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Admin;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Fix\Fixes;
use Orbitstem\Accessibility\Front\Statement;
use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Rules;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tool screens.
 */
class Tools {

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
	 * Opens a settings form.
	 *
	 * @param string $section Section.
	 */
	private function form_open( $section ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="oa11y-form">';
		wp_nonce_field( 'oa11y_save' );
		echo '<input type="hidden" name="action" value="oa11y_save"><input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
	}

	/**
	 * Automatic fixes.
	 */
	public function fixes() {
		$counts = array();
		foreach ( $this->plugin->store->groups() as $g ) {
			$rule = Rules::get( $g['rule'] );
			if ( $rule && '' !== $rule['autofix'] ) {
				$counts[ $rule['autofix'] ] = ( isset( $counts[ $rule['autofix'] ] ) ? $counts[ $rule['autofix'] ] : 0 ) + 1;
			}
		}
		?>
		<p class="oa11y-lead"><?php esc_html_e( 'These fixes change each page as it is sent to visitors. Your posts, pages and theme files are not changed, so turning a fix off undoes it straight away. They fix the most common problems safely; problems that need a person (like describing an image) are listed under Problems.', 'orbitstem-accessibility' ); ?></p>
		<?php $this->form_open( 'fixes' ); ?>
		<fieldset class="oa11y-fixes">
			<legend class="screen-reader-text"><?php esc_html_e( 'Automatic fixes', 'orbitstem-accessibility' ); ?></legend>
			<?php foreach ( Settings::fixes() as $key => $fix ) : ?>
				<div class="oa11y-fix">
					<input type="checkbox" id="oa11y-fix-<?php echo esc_attr( $key ); ?>" name="oa11y[fixes][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( Settings::fix_on( $key ) ); ?> aria-describedby="oa11y-fix-<?php echo esc_attr( $key ); ?>-desc">
					<div>
						<label for="oa11y-fix-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $fix[0] ); ?></label>
						<p id="oa11y-fix-<?php echo esc_attr( $key ); ?>-desc" class="description">
							<?php echo esc_html( $fix[1] ); ?>
							<span class="oa11y-wcag">WCAG <?php echo esc_html( $fix[2] ); ?></span>
							<?php if ( ! empty( $counts[ $key ] ) ) : ?>
								<strong class="oa11y-fix__found">
									<?php
									/* translators: %d: number of problems */
									echo esc_html( sprintf( _n( 'Your last check found %d problem this fixes.', 'Your last check found %d problems this fixes.', $counts[ $key ], 'orbitstem-accessibility' ), $counts[ $key ] ) );
									?>
								</strong>
							<?php endif; ?>
							<?php if ( ! Fixes::available( $key ) ) : ?>
								<strong class="oa11y-fix__found"><?php esc_html_e( 'Needs WordPress 6.9 or later: update WordPress to use this fix.', 'orbitstem-accessibility' ); ?></strong>
							<?php endif; ?>
						</p>
						<?php if ( 'focus_outline' === $key ) : ?>
							<p class="oa11y-fix__sub">
								<input type="checkbox" id="oa11y-focus-smart" name="oa11y[focus_smart]" value="1" <?php checked( (bool) Settings::get( 'focus_smart' ) ); ?> aria-describedby="oa11y-focus-smart-desc">
								<label for="oa11y-focus-smart"><?php esc_html_e( 'Only when the browser check finds a problem (recommended)', 'orbitstem-accessibility' ); ?></label>
								<span id="oa11y-focus-smart-desc" class="description">
									<?php
									$summary = $this->plugin->store->summary();
									if ( Fixes::focus_problem_found() ) {
										$focus_note = __( 'Your browser check found focus that cannot be seen, so the outline is used.', 'orbitstem-accessibility' );
									} elseif ( empty( $summary['visual'] ) ) {
										$focus_note = __( 'Waiting for a browser check: nothing changes until one runs. Press "Run browser checks" on the Overview screen, or untick this box to use the outline everywhere now.', 'orbitstem-accessibility' );
									} else {
										$focus_note = __( 'Your browser check found no hidden focus, so your theme\'s own focus style is kept.', 'orbitstem-accessibility' );
									}
									echo esc_html( $focus_note );
									?>
								</span>
							</p>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</fieldset>
		<p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save fixes', 'orbitstem-accessibility' ); ?></button>
			<button type="button" class="button" id="oa11y-fixes-all"><?php esc_html_e( 'Select all', 'orbitstem-accessibility' ); ?></button>
		</p>
		</form>
		<?php
	}

	/**
	 * Count of images without alt text (and not decorative).
	 *
	 * @return int
	 */
	public static function missing_alt_count() {
		$cached = wp_cache_get( 'missing_alt', 'orbitstem_a11y' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$q = new WP_Query( self::missing_alt_args( 1, 1 ) );
		wp_cache_set( 'missing_alt', (int) $q->found_posts, 'orbitstem_a11y', 300 );
		return (int) $q->found_posts;
	}

	/**
	 * Query args for images without alt text.
	 *
	 * @param int $paged    Page.
	 * @param int $per_page Per page.
	 * @return array
	 */
	private static function missing_alt_args( $paged, $per_page ) {
		return array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => $per_page,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen, paged.
				'relation' => 'AND',
				array(
					'relation' => 'OR',
					array(
						'key'     => '_wp_attachment_image_alt',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => '_wp_attachment_image_alt',
						'value' => '',
					),
				),
				array(
					'key'     => Fixes::DECORATIVE_META,
					'compare' => 'NOT EXISTS',
				),
			),
		);
	}

	/**
	 * Text suggestion from a file name ("red-bike_2.jpg" → "Red bike").
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function suggest( $file ) {
		$name = preg_replace( '/\.[a-z0-9]+$/i', '', wp_basename( (string) $file ) );
		$name = preg_replace( '/-(\d+x\d+|scaled|rotated|e\d{10,})$/i', '', $name );
		$name = preg_replace( '/[_\-.+]+/', ' ', $name );
		$name = preg_replace( '/\b(img|dsc|dscn|pxl|image|photo|screenshot|untitled|copy|final|edited)\b/i', ' ', $name );
		$name = preg_replace( '/\b\d+\b/', ' ', $name );
		$name = trim( preg_replace( '/\s+/', ' ', $name ) );
		if ( strlen( $name ) < 3 ) {
			return '';
		}
		return ucfirst( function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name ) );
	}

	/**
	 * Image text manager.
	 */
	public function images() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters only.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$show  = isset( $_GET['show'] ) && 'all' === $_GET['show'] ? 'all' : 'missing';
		// phpcs:enable
		$args    = 'all' === $show ? array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => 20,
			'paged'          => $paged,
		) : self::missing_alt_args( $paged, 20 );
		$q       = new WP_Query( $args );
		$missing = self::missing_alt_count();
		$base    = admin_url( 'admin.php?page=orbitstem-a11y-images' );
		?>
		<p class="oa11y-lead"><?php esc_html_e( 'Every image that shows something needs a short text description (alt text) for people who cannot see it. Images that are only decoration should be marked decorative so screen readers skip them. Text saved here is used wherever the image appears; with the "Use the image text from the Media Library" fix on, it is also added to images already placed in posts.', 'orbitstem-accessibility' ); ?></p>
		<?php if ( ! Settings::fix_on( 'media_alt' ) ) : ?>
			<div class="notice notice-info inline"><p><?php echo View::fix_button( Rules::get( 'img_alt_missing' ), 'orbitstem-a11y-images' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?></p></div>
		<?php endif; ?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $base ); ?>"<?php echo 'missing' === $show ? ' class="current" aria-current="page"' : ''; ?>>
				<?php
				/* translators: %d: number of images */
				echo esc_html( sprintf( __( 'Missing text (%d)', 'orbitstem-accessibility' ), $missing ) );
				?>
			</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'show', 'all', $base ) ); ?>"<?php echo 'all' === $show ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All images', 'orbitstem-accessibility' ); ?></a></li>
		</ul>
		<div class="clear"></div>
		<?php if ( ! $q->have_posts() ) : ?>
			<p class="oa11y-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Every image has a text description or is marked decorative.', 'orbitstem-accessibility' ); ?></p>
			<?php
			return;
		endif;
		?>
		<p id="oa11y-alt-tips" class="description"><?php esc_html_e( 'Tips: say what the image shows and why it is there, in about 5–15 words. Do not start with "image of". If the image is a link, describe where the link goes.', 'orbitstem-accessibility' ); ?></p>
		<table class="widefat striped oa11y-table oa11y-images">
			<thead><tr>
				<th scope="col" class="oa11y-col-thumb"><?php esc_html_e( 'Image', 'orbitstem-accessibility' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Text description', 'orbitstem-accessibility' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $q->posts as $att ) :
				$id         = (int) $att->ID;
				$alt        = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
				$decorative = (bool) get_post_meta( $id, Fixes::DECORATIVE_META, true );
				$file       = wp_basename( (string) get_attached_file( $id ) );
				$suggest    = '' === $alt ? self::suggest( $file ) : '';
				$parent     = $att->post_parent ? get_post( $att->post_parent ) : null;
				?>
				<tr class="oa11y-alt-row" data-id="<?php echo (int) $id; ?>">
					<td class="oa11y-col-thumb">
						<?php echo wp_get_attachment_image( $id, array( 96, 96 ), false, array( 'alt' => '' ) ); ?>
						<span class="oa11y-file"><?php echo esc_html( $file ); ?></span>
						<?php if ( $parent ) : ?>
							<span class="description">
								<?php
								/* translators: %s: post title */
								echo esc_html( sprintf( __( 'In: %s', 'orbitstem-accessibility' ), get_the_title( $parent ) ) );
								?>
							</span>
						<?php endif; ?>
					</td>
					<td>
						<label class="screen-reader-text" for="oa11y-alt-<?php echo (int) $id; ?>">
							<?php
							/* translators: %s: file name */
							echo esc_html( sprintf( __( 'Text description for %s', 'orbitstem-accessibility' ), $file ) );
							?>
						</label>
						<input type="text" class="large-text oa11y-alt-input" id="oa11y-alt-<?php echo (int) $id; ?>" value="<?php echo esc_attr( $alt ); ?>" aria-describedby="oa11y-alt-tips" <?php disabled( $decorative ); ?> maxlength="300">
						<div class="oa11y-alt-actions">
							<label><input type="checkbox" class="oa11y-alt-decorative" <?php checked( $decorative ); ?>> <?php esc_html_e( 'Decorative (screen readers skip it)', 'orbitstem-accessibility' ); ?></label>
							<?php if ( '' !== $suggest ) : ?>
								<button type="button" class="button-link oa11y-alt-suggest" data-text="<?php echo esc_attr( $suggest ); ?>">
									<?php
									/* translators: %s: suggested text */
									echo esc_html( sprintf( __( 'Use “%s”', 'orbitstem-accessibility' ), $suggest ) );
									?>
								</button>
							<?php endif; ?>
							<button type="button" class="button button-primary oa11y-alt-save"><?php esc_html_e( 'Save', 'orbitstem-accessibility' ); ?></button>
							<span class="oa11y-alt-status" role="status"></span>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $q->max_num_pages > 1 ) {
			echo '<nav class="oa11y-paging" aria-label="' . esc_attr__( 'Pages of images', 'orbitstem-accessibility' ) . '">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', 'all' === $show ? add_query_arg( 'show', 'all', $base ) : $base ),
						'format'  => '',
						'current' => $paged,
						'total'   => $q->max_num_pages,
					)
				)
			);
			echo '</nav>';
		}
	}

	/**
	 * Visitor toolbar settings.
	 */
	public function toolbar() {
		$tb = Settings::get( 'toolbar' );
		?>
		<p class="oa11y-lead"><?php esc_html_e( 'An optional button that lets each visitor change how your site looks for them: bigger text, more spacing, an easy-to-read font, high contrast and more. Choices are saved in their browser. It helps people with low vision, dyslexia or motion sensitivity, but it does not make a site accessible by itself: fix the problems the checks find, too.', 'orbitstem-accessibility' ); ?></p>
		<?php $this->form_open( 'toolbar' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show the toolbar', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[toolbar][enabled]" value="1" <?php checked( $tb['enabled'] ); ?>> <?php esc_html_e( 'Show the accessibility button to visitors', 'orbitstem-accessibility' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Position', 'orbitstem-accessibility' ); ?></th>
				<td>
					<fieldset><legend class="screen-reader-text"><?php esc_html_e( 'Position', 'orbitstem-accessibility' ); ?></legend>
						<label><input type="radio" name="oa11y[toolbar][position]" value="right" <?php checked( $tb['position'], 'right' ); ?>> <?php esc_html_e( 'Bottom right', 'orbitstem-accessibility' ); ?></label><br>
						<label><input type="radio" name="oa11y[toolbar][position]" value="left" <?php checked( $tb['position'], 'left' ); ?>> <?php esc_html_e( 'Bottom left', 'orbitstem-accessibility' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="oa11y-tb-color"><?php esc_html_e( 'Button colour', 'orbitstem-accessibility' ); ?></label></th>
				<td><input type="color" id="oa11y-tb-color" name="oa11y[toolbar][color]" value="<?php echo esc_attr( $tb['color'] ); ?>"> <span class="description"><?php esc_html_e( 'The icon colour (black or white) is picked automatically for good contrast.', 'orbitstem-accessibility' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Options offered', 'orbitstem-accessibility' ); ?></th>
				<td>
					<fieldset><legend class="screen-reader-text"><?php esc_html_e( 'Options offered', 'orbitstem-accessibility' ); ?></legend>
						<?php foreach ( Settings::toolbar_features() as $key => $label ) : ?>
							<label><input type="checkbox" name="oa11y[toolbar][features][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $tb['features'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Statement link', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[toolbar][statement_link]" value="1" <?php checked( $tb['statement_link'] ); ?>> <?php esc_html_e( 'Link to the published accessibility statement', 'orbitstem-accessibility' ); ?></label></td>
			</tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save toolbar', 'orbitstem-accessibility' ); ?></button>
		<?php if ( $tb['enabled'] ) : ?>
			<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'See it on your site', 'orbitstem-accessibility' ); ?></a>
		<?php endif; ?>
		</p>
		</form>
		<?php
	}

	/**
	 * Accessibility statement.
	 */
	public function statement() {
		$st     = Settings::get( 'statement' );
		$page   = ! empty( $st['page_id'] ) ? get_post( (int) $st['page_id'] ) : null;
		$status = $page ? get_post_status( $page ) : false;
		?>
		<p class="oa11y-lead"><?php esc_html_e( 'An accessibility statement tells visitors how accessible your site is, what you are doing about it and how to contact you about barriers. Many laws (for example in the EU and UK) expect one. The statement page uses a shortcode, so the "last checked" date and score stay current on their own.', 'orbitstem-accessibility' ); ?></p>
		<div class="oa11y-card">
			<?php if ( $page && 'trash' !== $status ) : ?>
				<p>
					<?php
					echo esc_html( 'publish' === $status ? __( 'Your statement page is published.', 'orbitstem-accessibility' ) : __( 'Your statement page is a draft. Publish it when you are happy with it.', 'orbitstem-accessibility' ) );
					?>
					<a href="<?php echo esc_url( (string) get_edit_post_link( $page ) ); ?>"><?php esc_html_e( 'Edit page', 'orbitstem-accessibility' ); ?></a> ·
					<a href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>"><?php esc_html_e( 'View page', 'orbitstem-accessibility' ); ?></a>
				</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'oa11y_statement_page' ); ?>
					<input type="hidden" name="action" value="oa11y_statement_page">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Create statement page (draft)', 'orbitstem-accessibility' ); ?></button>
				</form>
			<?php endif; ?>
			<p class="description">
				<?php
				/* translators: %s: shortcode */
				echo esc_html( sprintf( __( 'Or add %s to any page.', 'orbitstem-accessibility' ), '[' . Statement::SHORTCODE . ']' ) );
				?>
			</p>
		</div>
		<?php $this->form_open( 'statement' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="oa11y-st-org"><?php esc_html_e( 'Organisation name', 'orbitstem-accessibility' ); ?></label></th>
				<td><input type="text" class="regular-text" id="oa11y-st-org" name="oa11y[statement][organization]" value="<?php echo esc_attr( $st['organization'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="oa11y-st-email"><?php esc_html_e( 'Contact email', 'orbitstem-accessibility' ); ?></label></th>
				<td><input type="email" class="regular-text" id="oa11y-st-email" name="oa11y[statement][email]" value="<?php echo esc_attr( $st['email'] ); ?>" autocomplete="email"></td></tr>
			<tr><th scope="row"><label for="oa11y-st-phone"><?php esc_html_e( 'Contact phone', 'orbitstem-accessibility' ); ?></label></th>
				<td><input type="tel" class="regular-text" id="oa11y-st-phone" name="oa11y[statement][phone]" value="<?php echo esc_attr( $st['phone'] ); ?>" autocomplete="tel"></td></tr>
			<tr><th scope="row"><label for="oa11y-st-standard"><?php esc_html_e( 'Standard', 'orbitstem-accessibility' ); ?></label></th>
				<td><select id="oa11y-st-standard" name="oa11y[statement][standard]">
					<?php foreach ( array( 'WCAG 2.2 AA', 'WCAG 2.1 AA', 'WCAG 2.2 A' ) as $std ) : ?>
						<option value="<?php echo esc_attr( $std ); ?>" <?php selected( $st['standard'], $std ); ?>><?php echo esc_html( $std ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'How well does the site meet it?', 'orbitstem-accessibility' ); ?></th>
				<td><fieldset><legend class="screen-reader-text"><?php esc_html_e( 'How well does the site meet it?', 'orbitstem-accessibility' ); ?></legend>
					<label><input type="radio" name="oa11y[statement][status]" value="full" <?php checked( $st['status'], 'full' ); ?>> <?php esc_html_e( 'Fully (only choose this after a full manual review)', 'orbitstem-accessibility' ); ?></label><br>
					<label><input type="radio" name="oa11y[statement][status]" value="partial" <?php checked( $st['status'], 'partial' ); ?>> <?php esc_html_e( 'Partly', 'orbitstem-accessibility' ); ?></label><br>
					<label><input type="radio" name="oa11y[statement][status]" value="none" <?php checked( $st['status'], 'none' ); ?>> <?php esc_html_e( 'Not yet', 'orbitstem-accessibility' ); ?></label>
				</fieldset></td></tr>
			<tr><th scope="row"><label for="oa11y-st-measures"><?php esc_html_e( 'Other things you do', 'orbitstem-accessibility' ); ?></label></th>
				<td><textarea id="oa11y-st-measures" class="large-text" rows="3" name="oa11y[statement][measures]" aria-describedby="oa11y-st-lines"><?php echo esc_textarea( $st['measures'] ); ?></textarea></td></tr>
			<tr><th scope="row"><label for="oa11y-st-limits"><?php esc_html_e( 'Known limitations', 'orbitstem-accessibility' ); ?></label></th>
				<td><textarea id="oa11y-st-limits" class="large-text" rows="4" name="oa11y[statement][limitations]" aria-describedby="oa11y-st-lines"><?php echo esc_textarea( $st['limitations'] ); ?></textarea>
				<p class="description" id="oa11y-st-lines"><?php esc_html_e( 'One item per line. Example: "Older PDF documents may not be fully accessible."', 'orbitstem-accessibility' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Latest check', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[statement][show_score]" value="1" <?php checked( $st['show_score'] ); ?>> <?php esc_html_e( 'Show the date and score of the latest automatic check', 'orbitstem-accessibility' ); ?></label></td></tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save statement', 'orbitstem-accessibility' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * General settings, ignored items and data.
	 */
	public function settings() {
		$s       = Settings::all();
		$types   = Settings::scannable_post_types();
		$ignores = $this->plugin->store->ignore_list();
		$this->form_open( 'settings' );
		?>
		<h2><?php esc_html_e( 'What to check', 'orbitstem-accessibility' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Content types', 'orbitstem-accessibility' ); ?></th>
				<td><fieldset><legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'orbitstem-accessibility' ); ?></legend>
					<?php foreach ( $types as $slug => $label ) : ?>
						<label><input type="checkbox" name="oa11y[post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( ! $s['post_types'] || in_array( $slug, $s['post_types'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
					<?php endforeach; ?>
				</fieldset></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Archive pages', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[include_archives]" value="1" <?php checked( $s['include_archives'] ); ?>> <?php esc_html_e( 'Also check listing pages such as the shop or blog archive', 'orbitstem-accessibility' ); ?></label></td></tr>
			<tr><th scope="row"><label for="oa11y-schedule"><?php esc_html_e( 'Check automatically', 'orbitstem-accessibility' ); ?></label></th>
				<td><select id="oa11y-schedule" name="oa11y[schedule]">
					<option value="off" <?php selected( $s['schedule'], 'off' ); ?>><?php esc_html_e( 'Never', 'orbitstem-accessibility' ); ?></option>
					<option value="daily" <?php selected( $s['schedule'], 'daily' ); ?>><?php esc_html_e( 'Every day', 'orbitstem-accessibility' ); ?></option>
					<option value="weekly" <?php selected( $s['schedule'], 'weekly' ); ?>><?php esc_html_e( 'Every week', 'orbitstem-accessibility' ); ?></option>
					<option value="monthly" <?php selected( $s['schedule'], 'monthly' ); ?>><?php esc_html_e( 'Every month', 'orbitstem-accessibility' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Pages are also checked again a few seconds after you publish or update them.', 'orbitstem-accessibility' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Email summary', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[email_enabled]" value="1" <?php checked( $s['email_enabled'] ); ?>> <?php esc_html_e( 'Email me the score after each automatic check', 'orbitstem-accessibility' ); ?></label><br>
				<label for="oa11y-email"><?php esc_html_e( 'Send to', 'orbitstem-accessibility' ); ?></label>
				<input type="text" class="regular-text" id="oa11y-email" name="oa11y[email]" value="<?php echo esc_attr( $s['email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" aria-describedby="oa11y-email-desc">
				<p class="description" id="oa11y-email-desc"><?php esc_html_e( 'Separate several addresses with commas. Empty means the site admin email.', 'orbitstem-accessibility' ); ?></p></td></tr>
		</table>
		<h2><?php esc_html_e( 'While writing', 'orbitstem-accessibility' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Editor checks', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[editor_checks]" value="1" <?php checked( $s['editor_checks'] ); ?>> <?php esc_html_e( 'Check content in the block editor while it is written, and before publishing', 'orbitstem-accessibility' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Lists of posts', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[list_column]" value="1" <?php checked( $s['list_column'] ); ?>> <?php esc_html_e( 'Show an Accessibility score column on the Posts and Pages lists', 'orbitstem-accessibility' ); ?></label></td></tr>
		</table>
		<h2><?php esc_html_e( 'When the plugin is deleted', 'orbitstem-accessibility' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Data', 'orbitstem-accessibility' ); ?></th>
				<td><label><input type="checkbox" name="oa11y[delete_data]" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Also delete settings, "not a problem" choices and decorative image marks', 'orbitstem-accessibility' ); ?></label>
				<p class="description"><?php esc_html_e( 'Check results are always removed. Image text you wrote is part of your Media Library and always stays.', 'orbitstem-accessibility' ); ?></p></td></tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'orbitstem-accessibility' ); ?></button></p>
		</form>

		<h2 id="oa11y-ignored"><?php esc_html_e( 'Marked as not a problem', 'orbitstem-accessibility' ); ?></h2>
		<?php if ( ! $ignores ) : ?>
			<p><?php esc_html_e( 'Nothing yet. Use "Not a problem" next to a result when a check is wrong about your site.', 'orbitstem-accessibility' ); ?></p>
		<?php else : ?>
			<table class="widefat striped oa11y-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Check', 'orbitstem-accessibility' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Element', 'orbitstem-accessibility' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Where', 'orbitstem-accessibility' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'orbitstem-accessibility' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $ignores as $row ) :
					$rule = Rules::get( $row['rule'] );
					$user = get_userdata( (int) $row['user_id'] );
					?>
					<tr>
						<td><?php echo esc_html( $rule ? $rule['title'] : $row['rule'] ); ?></td>
						<td class="oa11y-td-code"><?php echo View::code( $row['snippet'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?></td>
						<td>
							<?php echo esc_html( '' === $row['url_hash'] ? __( 'Everywhere', 'orbitstem-accessibility' ) : __( 'One page', 'orbitstem-accessibility' ) ); ?>
							<br><span class="description">
							<?php
							/* translators: 1: user name, 2: time ago */
							echo esc_html( sprintf( __( 'By %1$s, %2$s', 'orbitstem-accessibility' ), $user ? $user->display_name : '–', View::ago( $row['created_at'] ) ) );
							?>
							</span>
						</td>
						<td><button type="button" class="button button-small oa11y-unignore" data-id="<?php echo (int) $row['id']; ?>"><?php esc_html_e( 'Report again', 'orbitstem-accessibility' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Results', 'orbitstem-accessibility' ); ?></h2>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oa11y_export' ), 'oa11y_export' ) ); ?>"><?php esc_html_e( 'Download all results (CSV)', 'orbitstem-accessibility' ); ?></a>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="oa11y-inline-form oa11y-confirm" data-confirm="<?php esc_attr_e( 'Remove all check results? Your settings and "not a problem" choices stay.', 'orbitstem-accessibility' ); ?>">
			<?php wp_nonce_field( 'oa11y_clear' ); ?>
			<input type="hidden" name="action" value="oa11y_clear">
			<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Remove all results', 'orbitstem-accessibility' ); ?></button>
		</form>
		<?php
	}
}
