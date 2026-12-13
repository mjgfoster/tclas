<?php
/**
 * Newsletter admin — Issues dashboard, Posts list column/filter, ACF helpers
 *
 * Provides:
 *  • "Newsletter" top-level admin menu with an Issues overview table
 *  • "Issue" column on the Posts list screen (click-to-filter)
 *  • Filter dropdown on Posts list to scope articles to one issue
 *  • Sortable column by issue date
 *  • "Manage issues" link to the issue records (inc/magazine-issues.php)
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }


// ════════════════════════════════════════════════════════════════════════════
//  Admin menu
// ════════════════════════════════════════════════════════════════════════════

add_action( 'admin_menu', 'tclas_nl_register_admin_menu' );

function tclas_nl_register_admin_menu(): void {
	add_menu_page(
		__( 'Newsletter', 'tclas' ),
		__( 'Newsletter', 'tclas' ),
		'edit_posts',
		'tclas-newsletter',
		'tclas_nl_issues_page',
		'dashicons-email-alt2',
		6 // just after Posts (5)
	);

	// Rename the auto-created first submenu to "Issues"
	add_submenu_page(
		'tclas-newsletter',
		__( 'Newsletter Issues', 'tclas' ),
		__( 'Issues', 'tclas' ),
		'edit_posts',
		'tclas-newsletter',
		'tclas_nl_issues_page'
	);

	add_submenu_page(
		'tclas-newsletter',
		__( 'Manage issues', 'tclas' ),
		__( 'Manage issues', 'tclas' ),
		'manage_categories',
		'edit-tags.php?taxonomy=tclas_issue&post_type=post'
	);
}

// Keep the Newsletter menu highlighted on the Manage issues screen.
add_filter( 'parent_file', function ( $parent ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return ( $screen && 'tclas_issue' === $screen->taxonomy ) ? 'tclas-newsletter' : $parent;
} );


// ════════════════════════════════════════════════════════════════════════════
//  Issues dashboard page
// ════════════════════════════════════════════════════════════════════════════

function tclas_nl_issues_page(): void {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT
		     pm.meta_value                                                AS issue_date,
		     COUNT(DISTINCT p.ID)                                         AS total,
		     SUM(CASE WHEN p.post_status = 'publish' THEN 1 ELSE 0 END)  AS published,
		     SUM(CASE WHEN p.post_status = 'draft'   THEN 1 ELSE 0 END)  AS drafts
		 FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key   = %s
		   AND pm.meta_value != ''
		   AND p.post_type   = 'post'
		 GROUP BY pm.meta_value
		 ORDER BY pm.meta_value DESC",
		'tclas_issue_date'
	) );
	// phpcs:enable
	?>

	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Newsletter Issues', 'tclas' ); ?></h1>
		<a href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>" class="page-title-action">
			<?php esc_html_e( 'Add Article', 'tclas' ); ?>
		</a>
		<hr class="wp-header-end">

		<?php if ( empty( $rows ) ) : ?>

			<p><?php esc_html_e( 'No issues with articles yet. Add an issue under Manage issues, then choose it on each article.', 'tclas' ); ?></p>

		<?php else : ?>

		<table class="wp-list-table widefat fixed striped" style="margin-top:1rem;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Issue', 'tclas' ); ?></th>
					<th style="width:90px"><?php esc_html_e( 'Articles', 'tclas' ); ?></th>
					<th style="width:90px"><?php esc_html_e( 'Published', 'tclas' ); ?></th>
					<th style="width:90px"><?php esc_html_e( 'Drafts', 'tclas' ); ?></th>
					<th style="width:80px"><?php esc_html_e( 'Cover', 'tclas' ); ?></th>
					<th style="width:40%"><?php esc_html_e( 'Actions', 'tclas' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) :
					$label      = tclas_issue_label( $row->issue_date );

					// Cover = the welcome letter's (Wëllkomm) featured image
					$cover_ids  = get_posts( [
						'post_type'      => 'post',
						'post_status'    => [ 'publish', 'draft', 'pending', 'future' ],
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => [ [ 'key' => 'tclas_issue_date', 'value' => $row->issue_date ] ],
						'tax_query'      => [ [ 'taxonomy' => 'tclas_department', 'field' => 'slug', 'terms' => 'wellkomm' ] ],
					] );
					$issue_term  = tclas_issue_by_month( $row->issue_date );
					$unpublished = (int) $row->total - (int) $row->published;
					$has_cover  = ! empty( $cover_ids ) && has_post_thumbnail( $cover_ids[0] );

					$filter_url = admin_url( 'edit.php?post_type=post&tclas_issue_date=' . rawurlencode( $row->issue_date ) );
					$view_url   = tclas_issue_url( $row->issue_date );
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $label ); ?></strong><br>
						<code style="color:#888;font-size:.8em;"><?php echo esc_html( $row->issue_date ); ?></code>
					</td>
					<td><?php echo (int) $row->total; ?></td>
					<td><?php echo (int) $row->published; ?></td>
					<td>
						<?php if ( (int) $row->drafts > 0 ) : ?>
							<span style="color:#d63638;font-weight:600;"><?php echo (int) $row->drafts; ?></span>
						<?php else : ?>
							0
						<?php endif; ?>
					</td>
					<td style="font-size:1.2em;text-align:center;">
						<?php echo $has_cover
							? '<span style="color:#00a32a;" title="' . esc_attr__( 'Welcome letter has a cover image', 'tclas' ) . '">✓</span>'
							: '<span style="color:#d63638;" title="' . esc_attr__( 'No cover: give the welcome letter a featured image', 'tclas' ) . '">✗</span>'; ?>
					</td>
					<td>
						<a href="<?php echo esc_url( $filter_url ); ?>"><?php esc_html_e( 'Edit articles', 'tclas' ); ?></a>
						&nbsp;|&nbsp;
						<a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo $unpublished > 0 ? esc_html__( 'Preview', 'tclas' ) : esc_html__( 'View live', 'tclas' ); ?></a>
						<?php if ( $unpublished > 0 && $issue_term ) : ?>
						<p style="margin:.6em 0 0;">
							<label for="tclas-preview-<?php echo (int) $issue_term->term_id; ?>"><?php esc_html_e( 'Preview link for the board (no login needed):', 'tclas' ); ?></label><br>
							<input type="text" readonly class="large-text code" id="tclas-preview-<?php echo (int) $issue_term->term_id; ?>" value="<?php echo esc_attr( tclas_issue_preview_url( $issue_term ) ); ?>" onfocus="this.select();">
						</p>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="description" style="margin-top:1rem;">
			<?php esc_html_e( 'To start a new issue: add it under Manage issues, then choose it in the Magazine issue field on each article. Keep the articles as drafts until the issue goes out; the preview link above lets the board read it first.', 'tclas' ); ?>
		</p>

		<?php endif; ?>
	</div>
	<?php
}


// ════════════════════════════════════════════════════════════════════════════
//  Posts list — "Issue" column
// ════════════════════════════════════════════════════════════════════════════

add_filter( 'manage_posts_columns', 'tclas_nl_add_issue_column' );

function tclas_nl_add_issue_column( array $cols ): array {
	$out = [];
	foreach ( $cols as $key => $val ) {
		$out[ $key ] = $val;
		if ( $key === 'title' ) {
			$out['tclas_issue_date'] = __( 'Issue', 'tclas' );
		}
	}
	return $out;
}

add_action( 'manage_posts_custom_column', 'tclas_nl_render_issue_column', 10, 2 );

function tclas_nl_render_issue_column( string $col, int $post_id ): void {
	if ( $col !== 'tclas_issue_date' ) { return; }

	$date = get_post_meta( $post_id, 'tclas_issue_date', true );
	if ( ! $date ) {
		echo '<span style="color:#ddd;">—</span>';
		return;
	}

	$label = tclas_issue_label( $date );
	$url   = admin_url( 'edit.php?post_type=post&tclas_issue_date=' . rawurlencode( $date ) );

	echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

add_filter( 'manage_edit-post_sortable_columns', 'tclas_nl_sortable_issue_column' );

function tclas_nl_sortable_issue_column( array $cols ): array {
	$cols['tclas_issue_date'] = 'tclas_issue_date';
	return $cols;
}


// ════════════════════════════════════════════════════════════════════════════
//  Posts list — filter dropdown + query integration
// ════════════════════════════════════════════════════════════════════════════

add_action( 'restrict_manage_posts', 'tclas_nl_issue_filter_dropdown' );

function tclas_nl_issue_filter_dropdown( string $post_type ): void {
	if ( $post_type !== 'post' ) { return; }

	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$dates = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT meta_value FROM {$wpdb->postmeta}
		 WHERE meta_key = %s AND meta_value != ''
		 ORDER BY meta_value DESC",
		'tclas_issue_date'
	) );
	// phpcs:enable

	if ( empty( $dates ) ) { return; }

	$current = sanitize_text_field( wp_unslash( $_GET['tclas_issue_date'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification

	echo '<select name="tclas_issue_date" id="filter-by-issue-date">';
	echo '<option value="">' . esc_html__( 'All issues', 'tclas' ) . '</option>';
	foreach ( $dates as $d ) {
		$dt  = DateTime::createFromFormat( 'Y-m', $d );
		$lbl = $dt ? $dt->format( 'F Y' ) : $d;
		printf(
			'<option value="%s"%s>%s</option>',
			esc_attr( $d ),
			selected( $current, $d, false ),
			esc_html( $lbl )
		);
	}
	echo '</select>';
}

add_action( 'pre_get_posts', 'tclas_nl_filter_and_sort_posts' );

function tclas_nl_filter_and_sort_posts( WP_Query $q ): void {
	global $pagenow;
	if ( ! is_admin() || ! $q->is_main_query() || $pagenow !== 'edit.php' ) { return; }

	// Filter by issue date from dropdown
	$date = sanitize_text_field( wp_unslash( $_GET['tclas_issue_date'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $date && preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
		$meta   = (array) $q->get( 'meta_query' );
		$meta[] = [ 'key' => 'tclas_issue_date', 'value' => $date ];
		$q->set( 'meta_query', $meta );
	}

	// Sortable column
	if ( $q->get( 'orderby' ) === 'tclas_issue_date' ) {
		$q->set( 'meta_key', 'tclas_issue_date' );
		$q->set( 'orderby', 'meta_value' );
	}
}
