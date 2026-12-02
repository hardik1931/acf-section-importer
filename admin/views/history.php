<?php
/**
 * Import History.
 *
 * @package ACFSI
 * @var array  $items History rows.
 * @var int    $total Total rows.
 * @var int    $paged Current page.
 * @var int    $per   Per page.
 * @var string $type      Filter.
 * @var bool   $all_types Whether the viewer may see layout imports.
 */

defined( 'ABSPATH' ) || exit;

$acfsi_base  = admin_url( 'admin.php?page=acfsi-history' );
$acfsi_pages = (int) ceil( $total / $per );
?>
<div class="acfsi-app" data-acfsi-page="history">
	<section class="acfsi-card acfsi-card-flush">
		<div class="acfsi-table-head">
			<?php if ( $all_types ) : ?>
			<div class="acfsi-filter">
				<a href="<?php echo esc_url( $acfsi_base ); ?>" class="<?php echo '' === $type ? 'is-active' : ''; ?>"><?php esc_html_e( 'All', 'flexible-content-layout-importer-for-acf' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'data', $acfsi_base ) ); ?>" class="<?php echo 'data' === $type ? 'is-active' : ''; ?>"><?php esc_html_e( 'Data imports', 'flexible-content-layout-importer-for-acf' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'layout', $acfsi_base ) ); ?>" class="<?php echo 'layout' === $type ? 'is-active' : ''; ?>"><?php esc_html_e( 'Layout imports', 'flexible-content-layout-importer-for-acf' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'replace', $acfsi_base ) ); ?>" class="<?php echo 'replace' === $type ? 'is-active' : ''; ?>"><?php esc_html_e( 'Replacements', 'flexible-content-layout-importer-for-acf' ); ?></a>
			</div>
			<?php endif; ?>
			<?php /* translators: %d: count */ ?>
			<span class="acfsi-muted"><?php echo esc_html( sprintf( _n( '%d import', '%d imports', $total, 'flexible-content-layout-importer-for-acf' ), $total ) ); ?></span>
		</div>

		<?php if ( ! $items ) : ?>
			<div class="acfsi-empty">
				<span class="dashicons dashicons-backup" aria-hidden="true"></span>
				<p><?php esc_html_e( 'No imports yet. Every import you run is listed here with a one-click Revert.', 'flexible-content-layout-importer-for-acf' ); ?></p>
			</div>
		<?php else : ?>
			<div class="acfsi-table-wrap">
				<table class="acfsi-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th><?php esc_html_e( 'Type', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th><?php esc_html_e( 'Target', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th><?php esc_html_e( 'Sections / layouts', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th><?php esc_html_e( 'User', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th><?php esc_html_e( 'Status', 'flexible-content-layout-importer-for-acf' ); ?></th>
							<th class="acfsi-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'flexible-content-layout-importer-for-acf' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $items as $acfsi_item ) : ?>
						<?php
						$acfsi_user    = get_userdata( (int) $acfsi_item['user_id'] );
						$acfsi_can     = 'layout' === $acfsi_item['type'] ? current_user_can( \ACFSI\Plugin::admin_cap() ) : current_user_can( 'edit_post', (int) $acfsi_item['object_id'] );
						$acfsi_counts  = isset( $acfsi_item['report']['counts'] ) ? $acfsi_item['report']['counts'] : null;
						if ( ! $all_types && ! $acfsi_can ) {
							continue; // Non-admins never see entries for posts they cannot edit.
						}
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Date', 'flexible-content-layout-importer-for-acf' ); ?>">
								<?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $acfsi_item['created_at'] ) ); ?>
								<div class="acfsi-muted">#<?php echo (int) $acfsi_item['id']; ?></div>
							</td>
							<td data-label="<?php esc_attr_e( 'Type', 'flexible-content-layout-importer-for-acf' ); ?>"><span class="acfsi-pill acfsi-pill-<?php echo esc_attr( $acfsi_item['type'] ); ?>"><?php echo 'layout' === $acfsi_item['type'] ? esc_html__( 'Layout', 'flexible-content-layout-importer-for-acf' ) : ( 'replace' === $acfsi_item['type'] ? esc_html__( 'Replace', 'flexible-content-layout-importer-for-acf' ) : esc_html__( 'Data', 'flexible-content-layout-importer-for-acf' ) ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Target', 'flexible-content-layout-importer-for-acf' ); ?>">
								<?php if ( in_array( $acfsi_item['type'], array( 'data', 'replace' ), true ) && get_edit_post_link( (int) $acfsi_item['object_id'] ) ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( (int) $acfsi_item['object_id'] ) ); ?>"><?php echo esc_html( $acfsi_item['object_label'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $acfsi_item['object_label'] ); ?>
								<?php endif; ?>
								<?php if ( $acfsi_counts ) : ?>
									<?php /* translators: 1: rows 2: fields updated 3: fields skipped */ ?>
									<div class="acfsi-muted"><?php echo esc_html( sprintf( __( '%1$d rows · %2$d fields updated · %3$d skipped', 'flexible-content-layout-importer-for-acf' ), $acfsi_counts['rows'], $acfsi_counts['updated'], $acfsi_counts['skipped'] ) ); ?></div>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Sections', 'flexible-content-layout-importer-for-acf' ); ?>"><div class="acfsi-summary-lines"><?php echo nl2br( esc_html( $acfsi_item['summary'] ) ); ?></div></td>
							<td data-label="<?php esc_attr_e( 'User', 'flexible-content-layout-importer-for-acf' ); ?>"><?php echo esc_html( $acfsi_user ? $acfsi_user->display_name : '—' ); ?></td>
							<td data-label="<?php esc_attr_e( 'Status', 'flexible-content-layout-importer-for-acf' ); ?>">
								<?php if ( 'reverted' === $acfsi_item['status'] ) : ?>
									<span class="acfsi-pill acfsi-pill-muted"><?php esc_html_e( 'Reverted', 'flexible-content-layout-importer-for-acf' ); ?></span>
								<?php else : ?>
									<span class="acfsi-pill acfsi-pill-ok"><?php esc_html_e( 'Applied', 'flexible-content-layout-importer-for-acf' ); ?></span>
								<?php endif; ?>
							</td>
							<td class="acfsi-col-actions">
								<?php if ( 'applied' === $acfsi_item['status'] && $acfsi_can ) : ?>
									<button type="button" class="button button-small" data-revert="<?php echo (int) $acfsi_item['id']; ?>"><span class="dashicons dashicons-undo" aria-hidden="true"></span> <?php esc_html_e( 'Revert', 'flexible-content-layout-importer-for-acf' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( $acfsi_pages > 1 ) : ?>
				<div class="acfsi-pagination">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', $type ? add_query_arg( 'type', $type, $acfsi_base ) : $acfsi_base ),
								'format'  => '',
								'current' => $paged,
								'total'   => $acfsi_pages,
							)
						)
					);
					?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
