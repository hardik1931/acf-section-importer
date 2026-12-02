<?php
/**
 * Find & Replace inside layouts.
 *
 * @package ACFSI
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="acfsi-app" data-acfsi-page="replace">
	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">1</span> <?php esc_html_e( 'What to find', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p><?php esc_html_e( 'Only text fields inside the chosen layouts are searched: text, text area, WYSIWYG, email, URL and link title/URL — including repeaters and groups inside the layout.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-grid-2">
			<label class="acfsi-field">
				<span><?php esc_html_e( 'Old value', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<textarea rows="2" data-find class="acfsi-code" placeholder="<?php esc_attr_e( 'Text to search for', 'flexible-content-layout-importer-for-acf' ); ?>"></textarea>
			</label>
			<label class="acfsi-field">
				<span><?php esc_html_e( 'New value', 'flexible-content-layout-importer-for-acf' ); ?></span>
				<textarea rows="2" data-replace class="acfsi-code" placeholder="<?php esc_attr_e( 'Replacement text (may be empty)', 'flexible-content-layout-importer-for-acf' ); ?>"></textarea>
				<small><?php esc_html_e( 'Leave empty to delete the matched text — you will be asked to confirm.', 'flexible-content-layout-importer-for-acf' ); ?></small>
			</label>
		</div>
		<div class="acfsi-options" style="margin:14px 0 0">
			<label class="acfsi-check"><input type="checkbox" data-match-case checked> <span><strong><?php esc_html_e( 'Match case', 'flexible-content-layout-importer-for-acf' ); ?></strong> — <?php esc_html_e( 'exact match (recommended). Untick to ignore upper/lower case.', 'flexible-content-layout-importer-for-acf' ); ?></span></label>
		</div>
	</section>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">2</span> <?php esc_html_e( 'Layouts', 'flexible-content-layout-importer-for-acf' ); ?></h2>
			<p data-layout-help><?php esc_html_e( 'Tick the layouts to search in.', 'flexible-content-layout-importer-for-acf' ); ?></p>
		</div>
		<div class="acfsi-stack">
			<div class="acfsi-options" style="margin:0">
				<label class="acfsi-check"><input type="checkbox" data-all-layouts> <span><strong><?php esc_html_e( 'All layouts', 'flexible-content-layout-importer-for-acf' ); ?></strong> — <?php esc_html_e( 'then tick layouts to exclude', 'flexible-content-layout-importer-for-acf' ); ?></span></label>
				<label class="acfsi-field" style="flex:1;min-width:220px">
					<input type="text" data-layout-search placeholder="<?php esc_attr_e( 'Search layouts…', 'flexible-content-layout-importer-for-acf' ); ?>" autocomplete="off" aria-label="<?php esc_attr_e( 'Search layouts', 'flexible-content-layout-importer-for-acf' ); ?>">
				</label>
			</div>
			<ul class="acfsi-layout-list" data-layout-list data-mode="multi" aria-label="<?php esc_attr_e( 'Layouts', 'flexible-content-layout-importer-for-acf' ); ?>">
				<li class="acfsi-muted" style="padding:10px 12px"><?php esc_html_e( 'Loading layouts…', 'flexible-content-layout-importer-for-acf' ); ?></li>
			</ul>
		</div>
	</section>

	<section class="acfsi-card">
		<div class="acfsi-card-head">
			<h2><span class="acfsi-badge-num">3</span> <?php esc_html_e( 'Where', 'flexible-content-layout-importer-for-acf' ); ?></h2>
		</div>
		<fieldset class="acfsi-segment">
			<legend class="screen-reader-text"><?php esc_html_e( 'Scope', 'flexible-content-layout-importer-for-acf' ); ?></legend>
			<label><input type="radio" name="acfsi-scope" value="site" checked> <span><strong><?php esc_html_e( 'Whole site', 'flexible-content-layout-importer-for-acf' ); ?></strong><small><?php esc_html_e( 'All pages, posts and custom post types (published, draft, pending, private, scheduled).', 'flexible-content-layout-importer-for-acf' ); ?></small></span></label>
			<label><input type="radio" name="acfsi-scope" value="urls"> <span><strong><?php esc_html_e( 'Only these URLs', 'flexible-content-layout-importer-for-acf' ); ?></strong><small><?php esc_html_e( 'Paste page or post URLs (or IDs), one per line.', 'flexible-content-layout-importer-for-acf' ); ?></small></span></label>
		</fieldset>
		<label class="acfsi-field" data-urls-wrap hidden style="margin-top:14px">
			<span><?php esc_html_e( 'URLs', 'flexible-content-layout-importer-for-acf' ); ?></span>
			<textarea rows="4" data-urls class="acfsi-code" placeholder="<?php echo esc_attr( home_url( '/sample-page/' ) ); ?>"></textarea>
		</label>
		<div data-messages></div>
		<div class="acfsi-card-foot">
			<span class="acfsi-muted"><?php esc_html_e( 'The dry run shows every change and saves nothing.', 'flexible-content-layout-importer-for-acf' ); ?></span>
			<button type="button" class="button button-primary" data-dry-run><?php esc_html_e( 'Run dry run', 'flexible-content-layout-importer-for-acf' ); ?></button>
		</div>
	</section>

	<section class="acfsi-card" data-results-card hidden>
		<div class="acfsi-progress" data-progress hidden><span></span></div>
		<div data-results-messages></div>
		<div data-results></div>
	</section>
</div>
