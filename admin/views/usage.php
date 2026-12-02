<?php
/**
 * Layout Usage.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="acfsi-app" data-acfsi-page="usage">
	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">1</span> <?php esc_html_e( 'Choose a layout', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Search by layout name or label. Layouts are listed per Flexible Content field.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-stack">
			<label class="acfsi-field acfsi-field-narrow">
				<span><?php esc_html_e( 'Search layouts', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<input type="text" data-layout-search placeholder="<?php esc_attr_e( 'e.g. hero', 'flexible-content-layout-importer-for-acf' ); ?>" autocomplete="off">
			</label>
			<ul class="acfsi-layout-list" data-layout-list data-mode="single" aria-label="<?php esc_attr_e( 'Layouts', 'flexible-content-layout-importer-for-acf' ); ?>">
				<li class="acfsi-muted" style="padding:10px 12px"><?php esc_html_e( 'Loading layouts…', 'flexible-content-layout-importer-for-acf' ); ?></li>
			</ul>
		</div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<span class="acfsi-muted" data-selected-label></span>
			<button type="button" class="button button-primary" data-find-usage><?php esc_html_e( 'Find usage', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>

	<section class="acfsi-card acfsi-card-flush" data-results-card hidden>
		<div class="acfsi-table-head">
			<strong data-results-title></strong>
			<a class="button button-small" href="#" data-to-replace hidden><?php esc_html_e( 'Use in Find & Replace', 'flexible-content-layout-importer-for-acf' ); ?> →</a>
		</div>
		<div style="padding:0 16px"><div class="acfsi-progress" data-progress hidden><span></span></div></div>
		<div data-results></div>
	</section>
</div>
