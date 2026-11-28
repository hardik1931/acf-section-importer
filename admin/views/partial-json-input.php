<?php
/**
 * Reusable JSON input: file drop zone + textarea + toolbar.
 *
 * @package ACFSI
 * @var string $acfsi_json_id      Unique id.
 * @var string $acfsi_json_example Example JSON (optional).
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="acfsi-json" data-json-input>
	<label class="acfsi-drop" for="<?php echo esc_attr( $acfsi_json_id ); ?>-file">
		<span class="dashicons dashicons-upload" aria-hidden="true"></span>
		<span><strong><?php esc_html_e( 'Drop a .json file here', 'flexifill-for-acf' ); ?></strong> <?php esc_html_e( 'or click to browse', 'flexifill-for-acf' ); ?></span>
		<span class="acfsi-drop-file" data-file-name></span>
		<input type="file" id="<?php echo esc_attr( $acfsi_json_id ); ?>-file" accept=".json,application/json" class="screen-reader-text" data-file>
	</label>
	<div class="acfsi-or"><span><?php esc_html_e( 'or paste JSON', 'flexifill-for-acf' ); ?></span></div>
	<label for="<?php echo esc_attr( $acfsi_json_id ); ?>" class="screen-reader-text"><?php esc_html_e( 'JSON', 'flexifill-for-acf' ); ?></label>
	<textarea id="<?php echo esc_attr( $acfsi_json_id ); ?>" class="acfsi-code" rows="14" spellcheck="false" placeholder="{ ... }" data-textarea></textarea>
	<div class="acfsi-toolbar">
		<button type="button" class="button button-small" data-format><?php esc_html_e( 'Format JSON', 'flexifill-for-acf' ); ?></button>
		<?php if ( ! empty( $acfsi_json_example ) ) : ?>
			<button type="button" class="button button-small" data-example="<?php echo esc_attr( $acfsi_json_example ); ?>"><?php esc_html_e( 'Load example', 'flexifill-for-acf' ); ?></button>
		<?php endif; ?>
		<button type="button" class="button button-small button-link-delete" data-clear><?php esc_html_e( 'Clear', 'flexifill-for-acf' ); ?></button>
		<span class="acfsi-json-status" data-status aria-live="polite"></span>
	</div>
</div>
