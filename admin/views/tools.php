<?php
/**
 * Tools.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;

$acfsi_json_id      = 'acfsi-validate-json';
$acfsi_json_example = '';
?>
<div class="acfsi-app" data-acfsi-page="tools">
	<div class="acfsi-grid-2 acfsi-grid-cards">
		<section class="acfsi-card">
			<div class="acfsi-card-head">
				<h2><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download sample data JSON', 'acf-section-importer' ); ?></h2>
				<p><?php esc_html_e( 'Generated from the real ACF field group — every field name, including nested repeaters, with placeholder values.', 'acf-section-importer' ); ?></p>
			</div>
			<div class="acfsi-stack">
				<label class="acfsi-field"><span><?php esc_html_e( 'Flexible Content field', 'acf-section-importer' ); ?></span><select data-fc-select="sample"></select></label>
				<label class="acfsi-field"><span><?php esc_html_e( 'Layout', 'acf-section-importer' ); ?></span><select data-layout-select="sample"></select></label>
			</div>
			<div class="acfsi-card-foot">
				<span></span>
				<button type="button" class="button button-primary" data-download="sample"><?php esc_html_e( 'Download sample JSON', 'acf-section-importer' ); ?></button>
			</div>
		</section>

		<?php if ( current_user_can( \ACFSI\Plugin::admin_cap() ) ) : ?>
		<section class="acfsi-card">
			<div class="acfsi-card-head">
				<h2><span class="dashicons dashicons-media-code" aria-hidden="true"></span> <?php esc_html_e( 'Export layout definition', 'acf-section-importer' ); ?></h2>
				<p><?php esc_html_e( 'Download a layout as layout JSON — re-import it on another site with Import Layout.', 'acf-section-importer' ); ?></p>
			</div>
			<div class="acfsi-stack">
				<label class="acfsi-field"><span><?php esc_html_e( 'Flexible Content field', 'acf-section-importer' ); ?></span><select data-fc-select="export"></select></label>
				<label class="acfsi-field"><span><?php esc_html_e( 'Layout', 'acf-section-importer' ); ?></span><select data-layout-select="export" data-no-all></select></label>
			</div>
			<div class="acfsi-card-foot">
				<span></span>
				<button type="button" class="button button-primary" data-download="export"><?php esc_html_e( 'Download layout JSON', 'acf-section-importer' ); ?></button>
			</div>
		</section>
		<?php endif; ?>
	</div>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Validate JSON against layout', 'acf-section-importer' ); ?></h2>
			<p><?php esc_html_e( 'Lists missing fields (in the layout but not in your JSON) and extra fields (in your JSON but not in the layout).', 'acf-section-importer' ); ?></p>
		</div>
		<label class="acfsi-field acfsi-field-narrow"><span><?php esc_html_e( 'Flexible Content field', 'acf-section-importer' ); ?></span><select data-fc-select="validate"></select></label>
		<?php require __DIR__ . '/partial-json-input.php'; ?>
		<div data-messages></div>
		<div data-validate-results></div>
		<div class="acfsi-card-foot">
			<span></span>
			<button type="button" class="button button-primary" data-validate><?php esc_html_e( 'Validate', 'acf-section-importer' ); ?></button>
		</div>
	</section>
</div>
