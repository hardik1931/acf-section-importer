<?php
/**
 * Bulk Apply.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;

$acfsi_json_id      = 'acfsi-bulk-json';
$acfsi_json_example = '';
?>
<div class="acfsi-app" data-acfsi-page="bulk">
	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">1</span> <?php esc_html_e( 'Data JSON', 'flexible-content-layout-importer-for-acf' ); ?></h2>
		</div>
		<?php require __DIR__ . '/partial-json-input.php'; ?>
	</section>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">2</span> <?php esc_html_e( 'Target pages', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Add as many pages or posts as you need (max 200 per run).', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-picker" data-post-picker data-multiple="1"></div>
	</section>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">3</span> <?php esc_html_e( 'Options', 'flexible-content-layout-importer-for-acf' ); ?></h2>
		</div>
		<div class="acfsi-grid-2">
			<label class="acfsi-field">
				<span><?php esc_html_e( 'Flexible Content field', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<select data-fc-name><option value=""><?php esc_html_e( 'First Flexible Content field on each post', 'flexible-content-layout-importer-for-acf' ); ?></option></select>
			</label>
			<label class="acfsi-field">
				<span><?php esc_html_e( 'Section placement', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<select data-strategy>
					<option value="auto"><?php esc_html_e( 'Update the matching row (same layout), else add at the end', 'flexible-content-layout-importer-for-acf' ); ?></option>
					<option value="append"><?php esc_html_e( 'Always add as new rows at the end', 'flexible-content-layout-importer-for-acf' ); ?></option>
				</select>
			</label>
			<label class="acfsi-field">
				<span><?php esc_html_e( 'Mode', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<select data-bulk-mode>
					<option value="overwrite"><?php esc_html_e( 'Overwrite all fields', 'flexible-content-layout-importer-for-acf' ); ?></option>
					<option value="fill-empty"><?php esc_html_e( 'Fill only empty fields', 'flexible-content-layout-importer-for-acf' ); ?></option>
				</select>
			</label>
			<label class="acfsi-check acfsi-check-inline"><input type="checkbox" data-dry-run checked> <span><strong><?php esc_html_e( 'Dry run first', 'flexible-content-layout-importer-for-acf' ); ?></strong> — <?php esc_html_e( 'recommended', 'flexible-content-layout-importer-for-acf' ); ?></span></label>
		</div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<span></span>
			<button type="button" class="button button-primary" data-run><?php esc_html_e( 'Run bulk import', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>

	<section class="acfsi-card" data-results-card hidden>
		<div data-results></div>
	</section>
</div>
