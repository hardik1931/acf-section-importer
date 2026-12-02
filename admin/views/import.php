<?php
/**
 * Import Data wizard.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;

$acfsi_json_id      = 'acfsi-data-json';
$acfsi_json_example = wp_json_encode(
	array(
		'format'   => 'acf-section-data',
		'version'  => 1,
		'sections' => array(
			array(
				'layout' => 'hero_section',
				'fields' => array(
					'hero_title'       => 'Text here',
					'hero_description' => '<p>WYSIWYG html</p>',
					'hero_image'       => 'https://example.com/image.jpg',
					'hero_button'      => array(
						'url'    => 'https://example.com',
						'title'  => 'Learn more',
						'target' => '_blank',
					),
					'stats_rows'       => array(
						array(
							'stats_number' => '10+',
							'stats_label'  => 'Years',
						),
					),
					'additional_class' => '',
					'section_divider'  => false,
				),
			),
		),
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);
?>
<div class="acfsi-app" data-acfsi-page="import">

	<ol class="acfsi-stepper" data-stepper>
		<li data-step="1" class="is-active"><span class="acfsi-stepper-num">1</span><span><?php esc_html_e( 'Data JSON', 'flexible-content-layout-importer-for-acf' ); ?></span></li>
		<li data-step="2"><span class="acfsi-stepper-num">2</span><span><?php esc_html_e( 'Target page', 'flexible-content-layout-importer-for-acf' ); ?></span></li>
		<li data-step="3"><span class="acfsi-stepper-num">3</span><span><?php esc_html_e( 'Map sections', 'flexible-content-layout-importer-for-acf' ); ?></span></li>
		<li data-step="4"><span class="acfsi-stepper-num">4</span><span><?php esc_html_e( 'Preview & apply', 'flexible-content-layout-importer-for-acf' ); ?></span></li>
	</ol>

	<!-- Step 1 -->
	<section class="acfsi-card acfsi-step is-active" data-step-panel="1">
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Upload or paste your data JSON', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Format: "acf-section-data", version 1. Fields are matched by field name inside each layout.', 'flexible-content-layout-importer-for-acf' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=acfsi-tools' ) ); ?>"><?php esc_html_e( 'Get a sample JSON for your layout', 'flexible-content-layout-importer-for-acf' ); ?></a></p>
		</div>
		<?php require __DIR__ . '/partial-json-input.php'; ?>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<span></span>
			<button type="button" class="button button-primary button-hero-sm" data-next="1"><?php esc_html_e( 'Validate & continue', 'flexible-content-layout-importer-for-acf' ); ?> →</button>
		</div>
	</section>

	<!-- Step 2 -->
	<section class="acfsi-card acfsi-step" data-step-panel="2" hidden>
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Select the target page or post', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Search by title or type an ID. Pages, posts and public custom post types are listed.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-picker" data-post-picker data-multiple="0"></div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<button type="button" class="button" data-back="2">← <?php esc_html_e( 'Back', 'flexible-content-layout-importer-for-acf' ); ?></button>
			<button type="button" class="button button-primary" data-next="2"><?php esc_html_e( 'Continue', 'flexible-content-layout-importer-for-acf' ); ?> →</button>
		</div>
	</section>

	<!-- Step 3 -->
	<section class="acfsi-card acfsi-step" data-step-panel="3" hidden>
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Choose the Flexible Content field and map sections', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Each JSON section is auto-matched to an existing row with the same layout. Change any mapping, exclude sections, or add them as new rows.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div data-step3></div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<button type="button" class="button" data-back="3">← <?php esc_html_e( 'Back', 'flexible-content-layout-importer-for-acf' ); ?></button>
			<button type="button" class="button button-primary" data-next="3"><?php esc_html_e( 'Preview changes', 'flexible-content-layout-importer-for-acf' ); ?> →</button>
		</div>
	</section>

	<!-- Step 4 -->
	<section class="acfsi-card acfsi-step" data-step-panel="4" hidden>
		<div class="acfsi-card-head">
			<h2><?php esc_html_e( 'Preview, then apply', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Only the selected rows change. All other rows stay untouched. A backup is saved automatically.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-options">
			<fieldset class="acfsi-segment">
				<legend><?php esc_html_e( 'Mode', 'flexible-content-layout-importer-for-acf' ); ?></legend>
				<label><input type="radio" name="acfsi_mode" value="overwrite" data-mode checked> <span><strong><?php esc_html_e( 'Overwrite all fields', 'flexible-content-layout-importer-for-acf' ); ?></strong><small><?php esc_html_e( 'Every field in the JSON replaces the current value.', 'flexible-content-layout-importer-for-acf' ); ?></small></span></label>
				<label><input type="radio" name="acfsi_mode" value="fill-empty" data-mode> <span><strong><?php esc_html_e( 'Fill only empty fields', 'flexible-content-layout-importer-for-acf' ); ?></strong><small><?php esc_html_e( 'Fields that already have content are kept.', 'flexible-content-layout-importer-for-acf' ); ?></small></span></label>
			</fieldset>
			<label class="acfsi-check"><input type="checkbox" data-dry-run> <span><strong><?php esc_html_e( 'Dry run', 'flexible-content-layout-importer-for-acf' ); ?></strong> — <?php esc_html_e( 'produce the report without saving anything', 'flexible-content-layout-importer-for-acf' ); ?></span></label>
		</div>
		<div data-preview></div>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<button type="button" class="button" data-back="4">← <?php esc_html_e( 'Back', 'flexible-content-layout-importer-for-acf' ); ?></button>
			<button type="button" class="button button-primary" data-apply><?php esc_html_e( 'Apply import', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>

	<!-- Report -->
	<section class="acfsi-card acfsi-step" data-step-panel="5" hidden>
		<div data-report></div>
		<div class="acfsi-card-foot">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=acfsi-history' ) ); ?>"><?php esc_html_e( 'View history', 'flexible-content-layout-importer-for-acf' ); ?></a>
			<button type="button" class="button button-primary" data-restart><?php esc_html_e( 'Start a new import', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>
</div>
