<?php
/**
 * TroopPress > Import: one page listing every import, with where to get the
 * file and when it was last imported. Each import keeps its own page.
 *
 * Add one with the trp_importers filter.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

const TRP_IMPORT_LOG_OPTION = 'trp_import_log';

function trp_imports_url() {
	return admin_url( 'admin.php?page=trp-imports' );
}

/**
 * Remember the last import of a kind (shown on the Import page).
 *
 * @param string $key    Importer key.
 * @param string $file   File name.
 * @param string $report Report date, as written in the file (optional).
 */
function trp_import_log( $key, $file, $report = '' ) {
	$log         = get_option( TRP_IMPORT_LOG_OPTION, array() );
	$log         = is_array( $log ) ? $log : array();
	$log[ $key ] = array(
		'at'     => current_time( 'mysql' ),
		'file'   => $file,
		'report' => $report,
		'user'   => get_current_user_id(),
	);
	update_option( TRP_IMPORT_LOG_OPTION, $log, false );
}

/**
 * The imports, in the order shown.
 *
 * @return array[] key => title, source, what, url, button
 */
function trp_importers() {
	return apply_filters(
		'trp_importers',
		array(
			'msr'        => array(
				'title'  => __( 'Roster Report', 'troop_press' ),
				'source' => __( 'my.scouting.org: Member Manager (Legacy) > Roster Report, exported as CSV.', 'troop_press' ),
				'what'   => __( 'Members, registration and YPT expiry, auto-renewal opt-out, adult emails and phones, adult BSA positions.', 'troop_press' ),
				'url'    => admin_url( 'admin.php?page=trp-import-msr' ),
			),
			'roster'     => array(
				'title'  => __( 'Scoutbook roster export', 'troop_press' ),
				'source' => __( 'Scoutbook roster export (ADULT MEMBERS and YOUTH MEMBERS sections).', 'troop_press' ),
				'what'   => __( 'Members, with date of birth and nickname. Only fills in blank fields.', 'troop_press' ),
				'url'    => admin_url( 'admin.php?page=trp-import' ),
			),
			'doubleknot' => array(
				'title'  => __( 'Doubleknot registrations', 'troop_press' ),
				'source' => __( "An event's registration export from Doubleknot (CSV).", 'troop_press' ),
				'what'   => __( 'Who registered for an event. Upload it on the event page.', 'troop_press' ),
				'url'    => trp_admin_url( 'events' ),
				'button' => __( 'Go to Events', 'troop_press' ),
			),
			'history'    => array(
				'title'  => __( 'Event history (old site)', 'troop_press' ),
				'source' => __( 'The T55Events and T55Attendance tables in this database.', 'troop_press' ),
				'what'   => __( 'Past events and attendance. Usually needed once.', 'troop_press' ),
				'url'    => admin_url( 'admin.php?page=trp-history-import' ),
			),
		)
	);
}

function trp_imports_menu() {
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Import', 'troop_press' ), __( 'Import', 'troop_press' ), trp_admin_capability(), 'trp-imports', 'trp_imports_render_page' );
}
add_action( 'admin_menu', 'trp_imports_menu', 15 );

/** Keep TroopPress > Import highlighted on the import pages. */
function trp_imports_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-msr' === $plugin_page ) {
		$submenu_file = 'trp-imports'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_imports_parent_file', 30 );

function trp_imports_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$log = get_option( TRP_IMPORT_LOG_OPTION, array() );
	?>
	<div class="wrap trp-imports">
		<h1><?php esc_html_e( 'Import', 'troop_press' ); ?></h1>
		<p><?php esc_html_e( 'Reports from other systems that keep TroopPress up to date. Each import shows what would change before anything is saved.', 'troop_press' ); ?></p>
		<div class="trp-imports-grid">
			<?php foreach ( trp_importers() as $key => $imp ) : ?>
				<?php $last = is_array( $log ) && isset( $log[ $key ] ) ? $log[ $key ] : null; ?>
				<section class="trp-imports-card">
					<h2><?php echo esc_html( $imp['title'] ); ?></h2>
					<p><strong><?php esc_html_e( 'File:', 'troop_press' ); ?></strong> <?php echo esc_html( $imp['source'] ); ?></p>
					<p><strong><?php esc_html_e( 'Brings in:', 'troop_press' ); ?></strong> <?php echo esc_html( $imp['what'] ); ?></p>
					<p class="trp-imports-last">
						<?php
						if ( $last ) {
							$user = get_userdata( (int) $last['user'] );
							echo esc_html(
								sprintf(
									/* translators: 1: date, 2: file, 3: user */
									__( 'Last imported %1$s: %2$s, by %3$s', 'troop_press' ),
									mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['at'] ),
									$last['file'] . ( $last['report'] ? ' (' . sprintf( /* translators: %s: date */ __( 'report of %s', 'troop_press' ), $last['report'] ) . ')' : '' ),
									$user ? $user->display_name : '?'
								)
							);
						} else {
							esc_html_e( 'Not imported yet.', 'troop_press' );
						}
						?>
					</p>
					<p><a class="button button-primary" href="<?php echo esc_url( $imp['url'] ); ?>"><?php echo esc_html( isset( $imp['button'] ) ? $imp['button'] : __( 'Import', 'troop_press' ) ); ?></a></p>
				</section>
			<?php endforeach; ?>
		</div>
	</div>
	<style>
		.trp-imports-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; max-width: 1200px; }
		.trp-imports-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 4px 16px 8px; }
		.trp-imports-card h2 { font-size: 15px; margin: 12px 0 8px; }
		.trp-imports-last { color: #646970; }
	</style>
	<?php
}
