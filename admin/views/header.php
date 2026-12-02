<?php
/**
 * Common page header + navigation.
 *
 * @package ACFSI
 * @var string $title  Page title.
 * @var string $intro  Intro text.
 * @var string $active Active view.
 */

defined( 'ABSPATH' ) || exit;

$acfsi_tabs = array(
	'import'   => array( 'acfsi', __( 'Import Data', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'layout'   => array( 'acfsi-layout', __( 'Import Layout', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::admin_cap() ),
	'bulk'     => array( 'acfsi-bulk', __( 'Bulk Apply', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'tools'    => array( 'acfsi-tools', __( 'Tools', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'usage'    => array( 'acfsi-usage', __( 'Layout Usage', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'replace'  => array( 'acfsi-replace', __( 'Find & Replace', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'history'  => array( 'acfsi-history', __( 'History', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::data_cap() ),
	'settings' => array( 'acfsi-settings', __( 'Settings', 'flexible-content-layout-importer-for-acf' ), \ACFSI\Plugin::admin_cap() ),
);
?>
<div class="wrap acfsi-wrap">
	<header class="acfsi-header">
		<div class="acfsi-brand">
			<span class="dashicons dashicons-database-import" aria-hidden="true"></span>
			<div>
				<h1><?php echo esc_html( $title ); ?></h1>
				<?php if ( $intro ) : ?>
					<p class="acfsi-intro"><?php echo esc_html( $intro ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<nav class="acfsi-tabs" aria-label="<?php esc_attr_e( 'Layout Importer navigation', 'flexible-content-layout-importer-for-acf' ); ?>">
			<?php foreach ( $acfsi_tabs as $acfsi_view => $acfsi_tab ) : ?>
				<?php
				if ( ! current_user_can( $acfsi_tab[2] ) ) {
					continue;
				}
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $acfsi_tab[0] ) ); ?>" class="<?php echo $acfsi_view === $active ? 'is-active' : ''; ?>" <?php echo $acfsi_view === $active ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $acfsi_tab[1] ); ?></a>
			<?php endforeach; ?>
		</nav>
	</header>
	<hr class="wp-header-end">
