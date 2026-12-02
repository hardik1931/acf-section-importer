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
				<h2><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download sample data JSON', 'flexible-content-layout-importer-for-acf' ); ?></h2>
				<p><?php esc_html_e( 'Generated from the real ACF field group — every field name, including nested repeaters, with placeholder values.', 'flexible-content-layout-importer-for-acf' ); ?></p>
			</div>
			<div class="acfsi-stack">
				<label class="acfsi-field"><span><?php esc_html_e( 'Flexible Content field', 'flexible-content-layout-importer-for-acf' ); ?></span><select data-fc-select="sample"></select></label>
				<label class="acfsi-field"><span><?php esc_html_e( 'Layout', 'flexible-content-layout-importer-for-acf' ); ?></span><select data-layout-select="sample"></select></label>
			</div>
			<div class="acfsi-card-foot">
				<span></span>
				<button type="button" class="button button-primary" data-download="sample"><?php esc_html_e( 'Download sample JSON', 'flexible-content-layout-importer-for-acf' ); ?></button>
			</div>
		</section>

		<?php if ( current_user_can( \ACFSI\Plugin::admin_cap() ) ) : ?>
		<section class="acfsi-card">
			<div class="acfsi-card-head">
				<h2><span class="dashicons dashicons-media-code" aria-hidden="true"></span> <?php esc_html_e( 'Export layout definition', 'flexible-content-layout-importer-for-acf' ); ?></h2>
				<p><?php esc_html_e( 'Download a layout as layout JSON — re-import it on another site with Import Layout.', 'flexible-content-layout-importer-for-acf' ); ?></p>
			</div>
			<div class="acfsi-stack">
				<label class="acfsi-field"><span><?php esc_html_e( 'Flexible Content field', 'flexible-content-layout-importer-for-acf' ); ?></span><select data-fc-select="export"></select></label>
				<label class="acfsi-field"><span><?php esc_html_e( 'Layout', 'flexible-content-layout-importer-for-acf' ); ?></span><select data-layout-select="export" data-no-all></select></label>
			</div>
			<div class="acfsi-card-foot">
				<span></span>
				<button type="button" class="button button-primary" data-download="export"><?php esc_html_e( 'Download layout JSON', 'flexible-content-layout-importer-for-acf' ); ?></button>
			</div>
		</section>
		<?php endif; ?>
	</div>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Validate JSON against layout', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Lists missing fields (in the layout but not in your JSON) and extra fields (in your JSON but not in the layout).', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<label class="acfsi-field acfsi-field-narrow"><span><?php esc_html_e( 'Flexible Content field', 'flexible-content-layout-importer-for-acf' ); ?></span><select data-fc-select="validate"></select></label>
		<?php require __DIR__ . '/partial-json-input.php'; ?>
		<div data-messages></div>
		<div data-validate-results></div>
		<div class="acfsi-card-foot">
			<span></span>
			<button type="button" class="button button-primary" data-validate><?php esc_html_e( 'Validate', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>
</div>
