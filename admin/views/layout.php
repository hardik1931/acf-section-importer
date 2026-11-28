<?php
/**
 * Import Layout wizard.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;

$acfsi_json_id      = 'acfsi-layout-json';
$acfsi_json_example = wp_json_encode(
	array(
		'format'  => 'acf-layout',
		'version' => 1,
		'layouts' => array(
			array(
				'name'       => 'cta_banner',
				'label'      => 'CTA Banner',
				'display'    => 'block',
				'sub_fields' => array(
					array(
						'key'   => 'field_cta_title',
						'label' => 'Title',
						'name'  => 'cta_title',
						'type'  => 'text',
					),
					array(
						'label'        => 'Text',
						'name'         => 'cta_text',
						'type'         => 'wysiwyg',
						'media_upload' => 0,
					),
					array(
						'label'         => 'Button',
						'name'          => 'cta_button',
						'type'          => 'link',
						'return_format' => 'array',
					),
					array(
						'label'      => 'Features',
						'name'       => 'cta_features',
						'type'       => 'repeater',
						'layout'     => 'table',
						'sub_fields' => array(
							array(
								'label' => 'Feature',
								'name'  => 'feature_text',
								'type'  => 'text',
							),
						),
					),
				),
			),
		),
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);
?>
<div class="acfsi-app" data-acfsi-page="layout">

	<ol class="acfsi-stepper" data-stepper>
		<li data-step="1" class="is-active"><span class="acfsi-stepper-num">1</span><span><?php esc_html_e( 'Layout JSON', 'acf-section-importer' ); ?></span></li>
		<li data-step="2"><span class="acfsi-stepper-num">2</span><span><?php esc_html_e( 'Flexible Content field', 'acf-section-importer' ); ?></span></li>
		<li data-step="3"><span class="acfsi-stepper-num">3</span><span><?php esc_html_e( 'Review changes', 'acf-section-importer' ); ?></span></li>
		<li data-step="4"><span class="acfsi-stepper-num">4</span><span><?php esc_html_e( 'Done', 'acf-section-importer' ); ?></span></li>
	</ol>

	<section class="acfsi-card acfsi-step is-active" data-step-panel="1">
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Upload or paste your layout JSON', 'acf-section-importer' ); ?></h2>
			<p><?php esc_html_e( 'Accepted: { "format": "acf-layout", "version": 1, "layouts": [...] }, a single layout object, an array of layouts, or an ACF field group export.', 'acf-section-importer' ); ?></p>
		</div>
		<?php require __DIR__ . '/partial-json-input.php'; ?>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<span></span>
			<button type="button" class="button button-primary" data-next="1"><?php esc_html_e( 'Validate & continue', 'acf-section-importer' ); ?> →</button>
		</div>
	</section>

	<section class="acfsi-card acfsi-step" data-step-panel="2" hidden>
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Select the Flexible Content field', 'acf-section-importer' ); ?></h2>
			<p><?php esc_html_e( 'The layouts will be added to this field. Next you will see any duplicates and every change before anything is saved.', 'acf-section-importer' ); ?></p>
		</div>
		<div data-fc-list></div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<button type="button" class="button" data-back="2">← <?php esc_html_e( 'Back', 'acf-section-importer' ); ?></button>
			<button type="button" class="button button-primary" data-next="2"><?php esc_html_e( 'Check for duplicates', 'acf-section-importer' ); ?> →</button>
		</div>
	</section>

	<section class="acfsi-card acfsi-step" data-step-panel="3" hidden>
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Review duplicates and changes', 'acf-section-importer' ); ?></h2>
			<p><?php esc_html_e( 'Nothing is deleted: fields that exist but are not in your JSON stay as they are. A backup is saved so you can revert from History.', 'acf-section-importer' ); ?></p>
		</div>
		<div data-plan></div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<button type="button" class="button" data-back="3">← <?php esc_html_e( 'Back', 'acf-section-importer' ); ?></button>
			<button type="button" class="button button-primary" data-apply disabled><?php esc_html_e( 'Confirm & add layouts', 'acf-section-importer' ); ?></button>
		</div>
	</section>

	<section class="acfsi-card acfsi-step" data-step-panel="4" hidden>
		<div data-report></div>
		<div class="acfsi-card-foot">
			<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=acf-field-group' ) ); ?>"><?php esc_html_e( 'Open ACF Field Groups', 'acf-section-importer' ); ?></a>
			<button type="button" class="button button-primary" data-restart><?php esc_html_e( 'Import another layout', 'acf-section-importer' ); ?></button>
		</div>
	</section>
</div>
