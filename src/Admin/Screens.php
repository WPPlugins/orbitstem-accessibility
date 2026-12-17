<?php
/**
 * Results screens: Overview, Problems, Pages and page reports.
 *
 * @package OrbitstemAccessibility
 */

namespace Orbitstem\Accessibility\Admin;

use Orbitstem\Accessibility\Core\Settings;
use Orbitstem\Accessibility\Plugin;
use Orbitstem\Accessibility\Scan\Rules;
use Orbitstem\Accessibility\Scan\Score;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the result screens.
 */
class Screens {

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
	 * Scan controls (buttons + progress), shared by Overview and Pages.
	 *
	 * @param array $summary Summary.
	 */
	private function scan_controls( array $summary ) {
		$status = $this->plugin->scanner->status();
		?>
		<div class="oa11y-scan" data-running="<?php echo $status['running'] ? '1' : '0'; ?>" data-done="<?php echo (int) $status['done']; ?>" data-total="<?php echo (int) $status['total']; ?>">
			<div class="oa11y-scan__buttons">
				<button type="button" class="button button-primary button-hero" id="oa11y-scan-start"><?php echo $status['running'] ? esc_html__( 'Continue the check', 'orbitstem-accessibility' ) : esc_html__( 'Check whole site', 'orbitstem-accessibility' ); ?></button>
				<button type="button" class="button button-hero" id="oa11y-visual-start" <?php disabled( 0 === $summary['pages'] ); ?>><?php esc_html_e( 'Run browser checks', 'orbitstem-accessibility' ); ?></button>
				<button type="button" class="button-link" id="oa11y-scan-cancel" <?php echo $status['running'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Stop', 'orbitstem-accessibility' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( '"Check whole site" opens every page like a visitor and checks its HTML (about 40 checks). "Run browser checks" then opens each page in a hidden frame in this browser to measure real colour contrast, link colours, tap target sizes and keyboard focus. Keep this tab open while it runs.', 'orbitstem-accessibility' ); ?></p>
			<div class="oa11y-progress" hidden>
				<progress max="100" value="0" aria-labelledby="oa11y-progress-text"></progress>
				<p id="oa11y-progress-text" role="status" aria-live="polite"></p>
			</div>
			<div class="oa11y-frame-host" aria-hidden="true"></div>
		</div>
		<?php
	}

	/**
	 * Overview.
	 */
	public function overview() {
		$store   = $this->plugin->store;
		$summary = $store->summary();
		$last    = get_option( 'orbitstem_a11y_last_run' );
		?>
		<div class="oa11y-hero">
			<div class="oa11y-hero__score">
				<?php echo View::ring( $summary['score'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
				<div>
					<p class="oa11y-hero__label"><?php esc_html_e( 'Site score', 'orbitstem-accessibility' ); ?></p>
					<p class="oa11y-hero__band"><?php echo esc_html( Score::band_label( Score::band( $summary['score'] ) ) ); ?></p>
				</div>
			</div>
			<ul class="oa11y-stats">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-pages' ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $summary['pages'] ) ); ?></strong> <?php echo esc_html( _n( 'page checked', 'pages checked', $summary['pages'], 'orbitstem-accessibility' ) ); ?></a></li>
				<li class="oa11y-stats--problem"><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-problems&type=problem' ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $summary['problems'] ) ); ?></strong> <?php echo esc_html( _n( 'problem', 'problems', $summary['problems'], 'orbitstem-accessibility' ) ); ?></a></li>
				<li class="oa11y-stats--warning"><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-problems&type=warning' ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $summary['warnings'] ) ); ?></strong> <?php echo esc_html( _n( 'likely problem', 'likely problems', $summary['warnings'], 'orbitstem-accessibility' ) ); ?></a></li>
				<li class="oa11y-stats--review"><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-problems&type=review' ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $summary['reviews'] ) ); ?></strong> <?php esc_html_e( 'to check by hand', 'orbitstem-accessibility' ); ?></a></li>
			</ul>
			<p class="oa11y-hero__meta">
				<?php
				if ( $summary['pages'] ) {
					/* translators: %s: time ago */
					echo esc_html( sprintf( __( 'Last checked %s.', 'orbitstem-accessibility' ), View::ago( $summary['last'] ) ) ) . ' ';
					/* translators: 1: pages with browser checks, 2: all pages */
					echo esc_html( sprintf( _n( 'Browser checks done on %1$s of %2$s page.', 'Browser checks done on %1$s of %2$s pages.', $summary['pages'], 'orbitstem-accessibility' ), number_format_i18n( $summary['visual'] ), number_format_i18n( $summary['pages'] ) ) );
					if ( is_array( $last ) && ! empty( $last['content'] ) ) {
						/* translators: %s: number of pages */
						echo ' ' . esc_html( sprintf( _n( '%s page could not be opened like a visitor, so only its content was checked.', '%s pages could not be opened like a visitor, so only their content was checked.', (int) $last['content'], 'orbitstem-accessibility' ), number_format_i18n( (int) $last['content'] ) ) );
					}
				}
				?>
			</p>
		</div>
		<?php
		$this->scan_controls( $summary );

		if ( ! $summary['pages'] ) {
			echo '<div class="oa11y-empty"><span class="dashicons dashicons-search" aria-hidden="true"></span><h2>' . esc_html__( 'Find out how accessible your site is', 'orbitstem-accessibility' ) . '</h2><p>' . esc_html__( 'Press "Check whole site". Nothing on your site is changed by a check. You can also open any page while logged in and choose Accessibility › Check this page in the top bar.', 'orbitstem-accessibility' ) . '</p></div>';
			$this->cards();
			return;
		}

		$groups = $store->groups();
		usort(
			$groups,
			static function ( $a, $b ) {
				$order = array(
					'problem' => 0,
					'warning' => 1,
					'review'  => 2,
				);
				$ra    = Rules::get( $a['rule'] );
				$rb    = Rules::get( $b['rule'] );
				if ( $order[ $ra['type'] ] !== $order[ $rb['type'] ] ) {
					return $order[ $ra['type'] ] - $order[ $rb['type'] ];
				}
				if ( $a['pages'] !== $b['pages'] ) {
					return $b['pages'] - $a['pages'];
				}
				return $rb['weight'] - $ra['weight'];
			}
		);
		// One line per rule: the biggest wins first.
		$by_rule = array();
		foreach ( $groups as $g ) {
			$rule = Rules::get( $g['rule'] );
			if ( 'review' === $rule['type'] ) {
				continue;
			}
			if ( ! isset( $by_rule[ $g['rule'] ] ) ) {
				$by_rule[ $g['rule'] ] = array(
					'elements' => 0,
					'pages'    => 0,
					'theme'    => 0,
				);
			}
			++$by_rule[ $g['rule'] ]['elements'];
			$by_rule[ $g['rule'] ]['pages'] = max( $by_rule[ $g['rule'] ]['pages'], $g['pages'] );
			if ( $g['pages'] >= max( 3, (int) ( 0.5 * $summary['pages'] ) ) ) {
				++$by_rule[ $g['rule'] ]['theme'];
			}
		}
		?>
		<section class="oa11y-card" aria-labelledby="oa11y-first">
			<h2 id="oa11y-first"><?php esc_html_e( 'Fix these first', 'orbitstem-accessibility' ); ?></h2>
			<?php if ( ! $by_rule ) : ?>
				<p class="oa11y-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'No problems found by automatic checks. Automatic checks find about a third of accessibility problems, so also try your site with only a keyboard.', 'orbitstem-accessibility' ); ?></p>
			<?php else : ?>
				<ol class="oa11y-first">
					<?php
					foreach ( array_slice( $by_rule, 0, 8, true ) as $id => $info ) :
						$rule = Rules::get( $id );
						?>
						<li>
							<div class="oa11y-first__main">
								<?php echo View::type_badge( $rule['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
								<a class="oa11y-first__title" href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-problems&rule=' . $id ) ); ?>"><?php echo esc_html( $rule['title'] ); ?></a>
								<span class="oa11y-first__meta">
									<?php
									/* translators: %d: number of distinct elements */
									$oa11y_elements = sprintf( _n( '%d element', '%d elements', $info['elements'], 'orbitstem-accessibility' ), number_format_i18n( $info['elements'] ) );
									$oa11y_pages    = $info['pages'] <= 1
										? __( 'on 1 page', 'orbitstem-accessibility' )
										/* translators: %s: number of pages */
										: sprintf( _n( 'on up to %s page', 'on up to %s pages', $info['pages'], 'orbitstem-accessibility' ), number_format_i18n( $info['pages'] ) );
									/* translators: 1: number of elements, such as 3 elements. 2: where they are, such as on up to 5 pages. */
									echo esc_html( sprintf( __( '%1$s, %2$s', 'orbitstem-accessibility' ), $oa11y_elements, $oa11y_pages ) );
									if ( $info['theme'] ) {
										echo ' · ' . esc_html__( 'in your theme or a template (fix once, fixed everywhere)', 'orbitstem-accessibility' );
									}
									?>
								</span>
							</div>
							<div class="oa11y-first__action"><?php echo View::fix_button( $rule, Admin::SLUG ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?></div>
						</li>
					<?php endforeach; ?>
				</ol>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-problems' ) ); ?>"><?php esc_html_e( 'See all problems', 'orbitstem-accessibility' ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
		$this->cards();
	}

	/**
	 * Status cards for the other tools.
	 */
	private function cards() {
		$on        = count( array_filter( (array) Settings::get( 'fixes' ) ) );
		$all       = count( Settings::fixes() );
		$missing   = Tools::missing_alt_count();
		$tb        = Settings::get( 'toolbar' );
		$st        = Settings::get( 'statement' );
		$st_status = ! empty( $st['page_id'] ) ? get_post_status( (int) $st['page_id'] ) : false;
		$cards     = array(
			array(
				'orbitstem-a11y-fixes',
				'dashicons-admin-tools',
				__( 'Automatic fixes', 'orbitstem-accessibility' ),
				/* translators: 1: fixes on, 2: all fixes */
				sprintf( __( '%1$d of %2$d turned on', 'orbitstem-accessibility' ), $on, $all ),
			),
			array(
				'orbitstem-a11y-images',
				'dashicons-format-image',
				__( 'Image text', 'orbitstem-accessibility' ),
				/* translators: %d: number of images */
				$missing ? sprintf( _n( '%d image has no text description', '%d images have no text description', $missing, 'orbitstem-accessibility' ), $missing ) : __( 'Every image has a text description', 'orbitstem-accessibility' ),
			),
			array(
				'orbitstem-a11y-toolbar',
				'dashicons-universal-access',
				__( 'Visitor toolbar', 'orbitstem-accessibility' ),
				! empty( $tb['enabled'] ) ? __( 'Shown to visitors', 'orbitstem-accessibility' ) : __( 'Off', 'orbitstem-accessibility' ),
			),
			array(
				'orbitstem-a11y-statement',
				'dashicons-media-text',
				__( 'Accessibility statement', 'orbitstem-accessibility' ),
				'publish' === $st_status ? __( 'Published', 'orbitstem-accessibility' ) : ( $st_status ? __( 'Draft, not published yet', 'orbitstem-accessibility' ) : __( 'Not created yet', 'orbitstem-accessibility' ) ),
			),
		);
		echo '<ul class="oa11y-cards">';
		foreach ( $cards as $c ) {
			printf(
				'<li><a href="%1$s"><span class="dashicons %2$s" aria-hidden="true"></span><strong>%3$s</strong><span>%4$s</span></a></li>',
				esc_url( admin_url( 'admin.php?page=' . $c[0] ) ),
				esc_attr( $c[1] ),
				esc_html( $c[2] ),
				esc_html( $c[3] )
			);
		}
		echo '</ul>';
	}

	/**
	 * Problems grouped by check and element.
	 */
	public function problems() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters only.
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$rule = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( $_GET['rule'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $type, array( 'problem', 'warning', 'review' ), true ) ) {
			$type = '';
		}
		if ( '' !== $rule && ! Rules::get( $rule ) ) {
			$rule = '';
		}
		$store   = $this->plugin->store;
		$summary = $store->summary();
		if ( ! $summary['pages'] ) {
			echo '<div class="oa11y-empty"><p>' . esc_html__( 'No results yet. Go to Overview and press "Check whole site".', 'orbitstem-accessibility' ) . '</p></div>';
			return;
		}
		$groups  = $store->groups( $type, $rule );
		$by_rule = array();
		foreach ( $groups as $g ) {
			$by_rule[ $g['rule'] ][] = $g;
		}
		uksort(
			$by_rule,
			static function ( $a, $b ) {
				$order = array(
					'problem' => 0,
					'warning' => 1,
					'review'  => 2,
				);
				$ra    = Rules::get( $a );
				$rb    = Rules::get( $b );
				return $order[ $ra['type'] ] !== $order[ $rb['type'] ] ? $order[ $ra['type'] ] - $order[ $rb['type'] ] : $rb['weight'] - $ra['weight'];
			}
		);
		$base = admin_url( 'admin.php?page=orbitstem-a11y-problems' );
		?>
		<div class="oa11y-filters">
			<ul class="subsubsub">
				<?php
				$tabs = array(
					''        => __( 'All', 'orbitstem-accessibility' ),
					'problem' => Rules::type_label( 'problem' ),
					'warning' => Rules::type_label( 'warning' ),
					'review'  => Rules::type_label( 'review' ),
				);
				$i    = 0;
				foreach ( $tabs as $key => $label ) {
					printf(
						'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>',
						esc_url( '' === $key ? $base : add_query_arg( 'type', $key, $base ) ),
						$key === $type && '' === $rule ? ' class="current" aria-current="page"' : '',
						esc_html( $label ),
						++$i < count( $tabs ) ? ' |' : ''
					);
				}
				?>
			</ul>
			<form method="get" class="oa11y-rule-filter">
				<input type="hidden" name="page" value="orbitstem-a11y-problems">
				<label for="oa11y-rule-select"><?php esc_html_e( 'Check', 'orbitstem-accessibility' ); ?></label>
				<select name="rule" id="oa11y-rule-select">
					<option value=""><?php esc_html_e( 'All checks', 'orbitstem-accessibility' ); ?></option>
					<?php foreach ( Rules::all() as $id => $r ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $rule, $id ); ?>><?php echo esc_html( $r['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Show', 'orbitstem-accessibility' ); ?></button>
			</form>
			<a class="button oa11y-export" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oa11y_export' ), 'oa11y_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'orbitstem-accessibility' ); ?></a>
		</div>
		<?php
		if ( ! $by_rule ) {
			echo '<p class="oa11y-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'Nothing to show here.', 'orbitstem-accessibility' ) . '</p>';
			return;
		}
		foreach ( $by_rule as $id => $items ) {
			$def   = Rules::get( $id );
			$limit = '' === $rule ? 10 : 500;
			$pages = 0;
			foreach ( $items as $g ) {
				$pages = max( $pages, $g['pages'] );
			}
			?>
			<section class="oa11y-rule oa11y-rule--<?php echo esc_attr( $def['type'] ); ?>" aria-labelledby="oa11y-rule-<?php echo esc_attr( $id ); ?>">
				<header class="oa11y-rule__head">
					<h2 id="oa11y-rule-<?php echo esc_attr( $id ); ?>"><?php echo View::type_badge( $def['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?> <?php echo esc_html( $def['title'] ); ?></h2>
					<span class="oa11y-rule__meta">
						<?php
						/* translators: %d: number of distinct elements */
						echo esc_html( sprintf( _n( '%d element', '%d elements', count( $items ), 'orbitstem-accessibility' ), count( $items ) ) );
						?>
						· <?php echo View::wcag( $def ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
					</span>
				</header>
				<div class="oa11y-rule__help">
					<p><strong><?php esc_html_e( 'Why it matters:', 'orbitstem-accessibility' ); ?></strong> <?php echo esc_html( $def['why'] ); ?></p>
					<p><strong><?php esc_html_e( 'How to fix:', 'orbitstem-accessibility' ); ?></strong> <?php echo esc_html( $def['fix'] ); ?></p>
					<?php echo View::fix_button( $def, 'orbitstem-a11y-problems' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
				</div>
				<table class="widefat striped oa11y-table">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Element', 'orbitstem-accessibility' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Where', 'orbitstem-accessibility' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'orbitstem-accessibility' ); ?></span></th>
					</tr></thead>
					<tbody>
					<?php foreach ( array_slice( $items, 0, $limit ) as $g ) : ?>
						<tr data-fingerprint="<?php echo esc_attr( $g['fingerprint'] ); ?>">
							<td class="oa11y-td-code">
								<?php if ( '' !== $g['detail'] ) : ?>
									<p class="oa11y-detail"><?php echo esc_html( $g['detail'] ); ?></p>
								<?php endif; ?>
								<?php echo View::code( $g['snippet'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
							</td>
							<td>
								<?php
								if ( $g['pages'] > 1 ) {
									/* translators: %d: number of pages */
									echo '<strong>' . esc_html( sprintf( _n( 'On %d page', 'On %d pages', $g['pages'], 'orbitstem-accessibility' ), $g['pages'] ) ) . '</strong>';
									if ( $g['pages'] >= max( 3, (int) ( 0.5 * $summary['pages'] ) ) ) {
										echo '<br><span class="description">' . esc_html__( 'Part of your theme or a template: fix it once there.', 'orbitstem-accessibility' ) . '</span>';
									}
									echo '<br>';
								}
								?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-pages&report=' . (int) $g['page_id'] ) ); ?>"><?php echo esc_html( '' !== $g['title'] ? $g['title'] : $g['url'] ); ?></a>
							</td>
							<td class="oa11y-actions">
								<?php if ( 'html' !== $g['selector'] && '' !== $g['snippet'] ) : ?>
									<a class="button button-small" href="<?php echo esc_url( View::live_url( $g['url'], $g['fingerprint'] ) ); ?>"><?php esc_html_e( 'Show on page', 'orbitstem-accessibility' ); ?></a>
								<?php endif; ?>
								<button type="button" class="button button-small button-link oa11y-ignore" data-fingerprint="<?php echo esc_attr( $g['fingerprint'] ); ?>" data-rule="<?php echo esc_attr( $g['rule'] ); ?>" data-scope="site" data-snippet="<?php echo esc_attr( $g['snippet'] ); ?>"><?php esc_html_e( 'Not a problem', 'orbitstem-accessibility' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( count( $items ) > $limit ) : ?>
					<p><a href="<?php echo esc_url( add_query_arg( 'rule', $id, $base ) ); ?>">
						<?php
						/* translators: %d: number */
						echo esc_html( sprintf( __( 'Show all %d', 'orbitstem-accessibility' ), count( $items ) ) );
						?>
					</a></p>
				<?php endif; ?>
			</section>
			<?php
		}
	}

	/**
	 * Pages list, or one page report.
	 */
	public function pages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters only.
		$report = isset( $_GET['report'] ) ? absint( $_GET['report'] ) : 0;
		if ( $report ) {
			$this->report( $report );
			return;
		}
		$args = array(
			'search'  => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'orderby' => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'score',
			'order'   => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'asc',
			'paged'   => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'band'    => isset( $_GET['band'] ) ? sanitize_key( wp_unslash( $_GET['band'] ) ) : '',
		);
		// phpcs:enable
		$result = $this->plugin->store->pages( $args + array( 'per_page' => 50 ) );
		$base   = admin_url( 'admin.php?page=orbitstem-a11y-pages' );
		$this->scan_controls( $this->plugin->store->summary() );
		?>
		<form method="get" class="oa11y-filters">
			<input type="hidden" name="page" value="orbitstem-a11y-pages">
			<label for="oa11y-band"><?php esc_html_e( 'Show', 'orbitstem-accessibility' ); ?></label>
			<select name="band" id="oa11y-band">
				<option value=""><?php esc_html_e( 'All pages', 'orbitstem-accessibility' ); ?></option>
				<option value="poor" <?php selected( $args['band'], 'poor' ); ?>><?php esc_html_e( 'Poor (below 70)', 'orbitstem-accessibility' ); ?></option>
				<option value="fair" <?php selected( $args['band'], 'fair' ); ?>><?php esc_html_e( 'Needs work (70–89)', 'orbitstem-accessibility' ); ?></option>
				<option value="good" <?php selected( $args['band'], 'good' ); ?>><?php esc_html_e( 'Good (90+)', 'orbitstem-accessibility' ); ?></option>
			</select>
			<label for="oa11y-search" class="screen-reader-text"><?php esc_html_e( 'Search pages', 'orbitstem-accessibility' ); ?></label>
			<input type="search" id="oa11y-search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php esc_attr_e( 'Title or address', 'orbitstem-accessibility' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'orbitstem-accessibility' ); ?></button>
		</form>
		<table class="widefat striped oa11y-table oa11y-pages">
			<thead><tr>
				<?php
				$cols = array(
					'title'      => __( 'Page', 'orbitstem-accessibility' ),
					'score'      => __( 'Score', 'orbitstem-accessibility' ),
					'problems'   => __( 'Problems', 'orbitstem-accessibility' ),
					'scanned_at' => __( 'Checked', 'orbitstem-accessibility' ),
				);
				foreach ( $cols as $key => $label ) {
					$is   = $args['orderby'] === $key;
					$next = $is && 'asc' === strtolower( $args['order'] ) ? 'desc' : 'asc';
					printf(
						'<th scope="col"%1$s><a href="%2$s">%3$s%4$s</a></th>',
						$is ? ' aria-sort="' . ( 'asc' === strtolower( $args['order'] ) ? 'ascending' : 'descending' ) . '"' : '',
						esc_url(
							add_query_arg(
								array(
									'orderby' => $key,
									'order'   => $next,
									'band'    => $args['band'],
									's'       => $args['search'],
								),
								$base
							)
						),
						esc_html( $label ),
						$is ? ' <span aria-hidden="true">' . ( 'asc' === strtolower( $args['order'] ) ? '▲' : '▼' ) . '</span>' : ''
					);
				}
				?>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'orbitstem-accessibility' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $result['rows'] ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No pages yet. Press "Check whole site".', 'orbitstem-accessibility' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $result['rows'] as $row ) : ?>
				<tr>
					<td>
						<a class="row-title" href="<?php echo esc_url( add_query_arg( 'report', (int) $row['id'], $base ) ); ?>"><?php echo esc_html( '' !== $row['title'] ? $row['title'] : $row['url'] ); ?></a>
						<br><span class="oa11y-url"><?php echo esc_html( $row['url'] ); ?></span>
					</td>
					<td><?php echo View::score_badge( null === $row['score'] ? null : (int) $row['score'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?></td>
					<td>
						<?php
						/* translators: 1: problems, 2: likely problems, 3: to check by hand */
						echo esc_html( sprintf( __( 'Problems: %1$d · Likely: %2$d · Check by hand: %3$d', 'orbitstem-accessibility' ), $row['problems'], $row['warnings'], $row['reviews'] ) );
						?>
					</td>
					<td>
						<?php echo esc_html( View::ago( $row['scanned_at'] ) ); ?>
						<?php if ( 'member' === $row['kind'] ) : ?>
							<br><span class="description"><?php esc_html_e( 'Logged-in view', 'orbitstem-accessibility' ); ?></span>
						<?php elseif ( 'content' === $row['mode'] ) : ?>
							<br><span class="description"><?php esc_html_e( 'Content only', 'orbitstem-accessibility' ); ?></span>
						<?php elseif ( empty( $row['visual_at'] ) ) : ?>
							<br><span class="description"><?php esc_html_e( 'No browser check yet', 'orbitstem-accessibility' ); ?></span>
						<?php endif; ?>
					</td>
					<td class="oa11y-actions">
						<a class="button button-small" href="<?php echo esc_url( View::live_url( $row['url'] ) ); ?>"><?php esc_html_e( 'Check live', 'orbitstem-accessibility' ); ?></a>
						<?php if ( $row['post_id'] && current_user_can( 'edit_post', (int) $row['post_id'] ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( (string) get_edit_post_link( (int) $row['post_id'] ) ); ?>"><?php esc_html_e( 'Edit', 'orbitstem-accessibility' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $result['total'] / 50 );
		if ( $pages > 1 ) {
			echo '<nav class="oa11y-paging" aria-label="' . esc_attr__( 'Pages of results', 'orbitstem-accessibility' ) . '">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg(
							'paged',
							'%#%',
							add_query_arg(
								array(
									'orderby' => $args['orderby'],
									'order'   => $args['order'],
									'band'    => $args['band'],
									's'       => $args['search'],
								),
								$base
							)
						),
						'format'  => '',
						'current' => $args['paged'],
						'total'   => $pages,
					)
				)
			);
			echo '</nav>';
		}
	}

	/**
	 * One page's report.
	 *
	 * @param int $id Page id.
	 */
	private function report( $id ) {
		$store = $this->plugin->store;
		$page  = $store->page( $id );
		if ( ! $page ) {
			echo '<p>' . esc_html__( 'That page is not in the results anymore.', 'orbitstem-accessibility' ) . '</p>';
			return;
		}
		$issues = $store->issues( $id, true );
		usort(
			$issues,
			static function ( $a, $b ) {
				$order = array(
					'problem' => 0,
					'warning' => 1,
					'review'  => 2,
				);
				$ra    = Rules::get( $a['rule'] );
				$rb    = Rules::get( $b['rule'] );
				if ( ! $ra || ! $rb ) {
					return 0;
				}
				return $order[ $ra['type'] ] !== $order[ $rb['type'] ] ? $order[ $ra['type'] ] - $order[ $rb['type'] ] : strcmp( $a['rule'], $b['rule'] );
			}
		);
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=orbitstem-a11y-pages' ) ); ?>">&larr; <?php esc_html_e( 'All pages', 'orbitstem-accessibility' ); ?></a></p>
		<div class="oa11y-hero oa11y-hero--page">
			<div class="oa11y-hero__score">
				<?php echo View::ring( null === $page['score'] ? null : (int) $page['score'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
				<div>
					<h2 class="oa11y-hero__title"><?php echo esc_html( '' !== $page['title'] ? $page['title'] : $page['url'] ); ?></h2>
					<p class="oa11y-url"><a href="<?php echo esc_url( $page['url'] ); ?>"><?php echo esc_html( $page['url'] ); ?></a></p>
					<p class="description">
						<?php
						/* translators: %s: time ago */
						echo esc_html( sprintf( __( 'Checked %s.', 'orbitstem-accessibility' ), View::ago( $page['scanned_at'] ) ) ) . ' ';
						echo esc_html( empty( $page['visual_at'] ) ? __( 'Browser checks (contrast, focus, tap size) not run yet for this page.', 'orbitstem-accessibility' ) : __( 'Includes browser checks.', 'orbitstem-accessibility' ) );
						if ( 'member' === $page['kind'] ) {
							echo ' ' . esc_html__( 'This is the page as a logged-in person sees it. The site check runs logged out, so it does not change or remove this result; use "Check live" again after changes.', 'orbitstem-accessibility' );
						} elseif ( 'content' === $page['mode'] ) {
							echo ' ' . esc_html__( 'Only the content was checked because the page could not be opened like a visitor.', 'orbitstem-accessibility' );
						}
						?>
					</p>
				</div>
			</div>
			<div class="oa11y-hero__actions">
				<a class="button button-primary" href="<?php echo esc_url( View::live_url( $page['url'] ) ); ?>"><?php esc_html_e( 'Check live on the page', 'orbitstem-accessibility' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="oa11y-inline-form">
					<?php wp_nonce_field( 'oa11y_rescan' ); ?>
					<input type="hidden" name="action" value="oa11y_rescan">
					<input type="hidden" name="page_id" value="<?php echo (int) $id; ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Check again', 'orbitstem-accessibility' ); ?></button>
				</form>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oa11y_export&page_id=' . (int) $id ), 'oa11y_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'orbitstem-accessibility' ); ?></a>
				<?php if ( $page['post_id'] && current_user_can( 'edit_post', (int) $page['post_id'] ) ) : ?>
					<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( (int) $page['post_id'] ) ); ?>"><?php esc_html_e( 'Edit page', 'orbitstem-accessibility' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( ! $issues ) : ?>
			<p class="oa11y-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'No problems found on this page by automatic checks.', 'orbitstem-accessibility' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped oa11y-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Problem', 'orbitstem-accessibility' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Element', 'orbitstem-accessibility' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'orbitstem-accessibility' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $issues as $issue ) :
				$def = Rules::get( $issue['rule'] );
				if ( ! $def ) {
					continue;
				}
				?>
				<tr class="<?php echo $issue['ignored'] ? 'oa11y-is-ignored' : ''; ?>">
					<td>
						<?php echo View::type_badge( $def['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
						<strong><?php echo esc_html( $def['title'] ); ?></strong>
						<br><?php echo View::wcag( $def ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
						<details class="oa11y-how"><summary><?php esc_html_e( 'How to fix', 'orbitstem-accessibility' ); ?></summary><p><?php echo esc_html( $def['why'] ); ?></p><p><?php echo esc_html( $def['fix'] ); ?></p><?php echo View::fix_button( $def, 'orbitstem-a11y-pages' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?></details>
					</td>
					<td class="oa11y-td-code">
						<?php if ( '' !== $issue['detail'] ) : ?>
							<p class="oa11y-detail"><?php echo esc_html( $issue['detail'] ); ?></p>
						<?php endif; ?>
						<?php echo View::code( $issue['snippet'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View. ?>
						<?php if ( $issue['ignored'] ) : ?>
							<p class="description"><?php esc_html_e( 'Marked as not a problem.', 'orbitstem-accessibility' ); ?></p>
						<?php endif; ?>
					</td>
					<td class="oa11y-actions">
						<?php if ( 'html' !== $issue['selector'] && '' !== $issue['snippet'] ) : ?>
							<a class="button button-small" href="<?php echo esc_url( View::live_url( $page['url'], $issue['fingerprint'] ) ); ?>"><?php esc_html_e( 'Show on page', 'orbitstem-accessibility' ); ?></a>
						<?php endif; ?>
						<?php if ( ! $issue['ignored'] ) : ?>
							<button type="button" class="button button-small button-link oa11y-ignore" data-fingerprint="<?php echo esc_attr( $issue['fingerprint'] ); ?>" data-rule="<?php echo esc_attr( $issue['rule'] ); ?>" data-scope="page" data-url="<?php echo esc_attr( $page['url'] ); ?>" data-snippet="<?php echo esc_attr( $issue['snippet'] ); ?>"><?php esc_html_e( 'Not a problem here', 'orbitstem-accessibility' ); ?></button>
							<button type="button" class="button button-small button-link oa11y-ignore" data-fingerprint="<?php echo esc_attr( $issue['fingerprint'] ); ?>" data-rule="<?php echo esc_attr( $issue['rule'] ); ?>" data-scope="site" data-snippet="<?php echo esc_attr( $issue['snippet'] ); ?>"><?php esc_html_e( 'Not a problem anywhere', 'orbitstem-accessibility' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
