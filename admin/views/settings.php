<?php
/**
 * Settings.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;

$acfsi_opts = wp_parse_args(
	get_option( 'acfsi_settings', array() ),
	array(
		'history_limit'       => 200,
		'default_mode'        => 'overwrite',
		'delete_on_uninstall' => 0,
	)
);
?>
<div class="acfsi-app" data-acfsi-page="settings">
	<section class="acfsi-card">
		<form method="post" action="options.php">
			<?php settings_fields( 'acfsi_settings' ); ?>
			<div class="acfsi-stack">
				<label class="acfsi-field acfsi-field-narrow">
					<span><?php esc_html_e( 'Keep the last N imports in history', 'flexible-content-layout-importer-for-acf' ); ?></span>
					<input type="number" min="0" max="5000" name="acfsi_settings[history_limit]" value="<?php echo esc_attr( $acfsi_opts['history_limit'] ); ?>">
					<small><?php esc_html_e( '0 = keep everything. Older backups are removed automatically.', 'flexible-content-layout-importer-for-acf' ); ?></small>
				</label>
				<label class="acfsi-field acfsi-field-narrow">
					<span><?php esc_html_e( 'Default import mode', 'flexible-content-layout-importer-for-acf' ); ?></span>
					<select name="acfsi_settings[default_mode]">
						<option value="overwrite" <?php selected( $acfsi_opts['default_mode'], 'overwrite' ); ?>><?php esc_html_e( 'Overwrite all fields', 'flexible-content-layout-importer-for-acf' ); ?></option>
						<option value="fill-empty" <?php selected( $acfsi_opts['default_mode'], 'fill-empty' ); ?>><?php esc_html_e( 'Fill only empty fields', 'flexible-content-layout-importer-for-acf' ); ?></option>
					</select>
				</label>
				<label class="acfsi-check">
					<input type="checkbox" name="acfsi_settings[delete_on_uninstall]" value="1" <?php checked( $acfsi_opts['delete_on_uninstall'], 1 ); ?>>
					<span><?php esc_html_e( 'Delete import history and settings when the plugin is uninstalled', 'flexible-content-layout-importer-for-acf' ); ?></span>
				</label>
			</div>
			<div class="acfsi-card-foot">
				<span></span>
				<?php submit_button( __( 'Save settings', 'flexible-content-layout-importer-for-acf' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
	</section>
</div>
