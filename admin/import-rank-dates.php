<?php
/**
 * Import: rank dates from a Scoutbook Report Builder export (0.4.42).
 *
 * The report has one row per scout: name, "BSA Member #", "Current Rank
 * Date", then one column per rank ("Scout", "Tenderfoot", ... "Eagle Scout")
 * holding "Awarded 3/28/26", "Approved 12/12/26", "In Progress" or
 * "Not Started". Columns are found by their heading.
 *
 * What it does, after a preview where nothing is saved yet:
 *   - Each Awarded rank (and Approved, unless that box is unticked) becomes a
 *     row in trp_scout_ranks for the scout's BSA ID, with that date.
 *   - A rank already on record with the same date is left alone; one with a
 *     different date is updated (unless that box is unticked).
 *   - Nothing is deleted: a rank on record that the report shows as In
 *     Progress stays.
 *   - Ranks are kept by BSA ID, so a scout who isn't on the roster yet keeps
 *     them and they show once that BSA ID is added.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_rkd_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-rank-dates' ) );
}

function trp_rkd_transient() {
	return 'trp_rkd_' . get_current_user_id();
}

/* ----- Menu ----- */

/** Hidden page, reached from TroopPress > Import. */
function trp_rkd_menu() {
	$hook = add_submenu_page( '', __( 'Import Rank Dates', 'troop_press' ), __( 'Import Rank Dates', 'troop_press' ), trp_admin_capability(), 'trp-import-rank-dates', 'trp_rkd_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Rank Dates', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_rkd_menu', 20 );

function trp_rkd_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-rank-dates' === $plugin_page ) {
		$submenu_file = 'trp-imports'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_rkd_parent_file', 30 );

add_filter(
	'trp_importers',
	function ( $list ) {
		$list['rank_dates'] = array(
			'title'  => __( 'Rank dates', 'troop_press' ),
			'source' => __( 'Scoutbook Report Builder: a report with BSA Member # and the rank columns (Scout through Eagle Scout), exported as CSV.', 'troop_press' ),
			'what'   => __( 'The date each scout earned each rank. Adds new ranks and fixes dates; never removes any.', 'troop_press' ),
			'url'    => trp_rkd_page_url(),
		);
		return $list;
	}
);

/* ----- Reading ----- */

/**
 * A heading or rank name reduced for matching: "Star Scout" → "star",
 * "Second Class" → "secondclass", "Scout" stays "scout".
 *
 * @param string $s Text.
 * @return string
 */
function trp_rkd_key( $s ) {
	$k = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) );
	return ( 'scout' !== $k && 'scout' === substr( $k, -5 ) ) ? substr( $k, 0, -5 ) : $k;
}

/**
 * "Awarded 3/28/26" → array( 'awarded', '2026-03-28' ); null for In Progress,
 * Not Started, blank or a date that can't be read.
 *
 * @param string $cell Cell text.
 * @return array|null
 */
function trp_rkd_cell( $cell ) {
	if ( ! preg_match( '/^(awarded|approved)\s+(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/i', trim( (string) $cell ), $m ) ) {
		return null;
	}
	$y = (int) $m[4];
	if ( $y < 100 ) {
		$y += 2000; // Scoutbook writes two-digit years; scouts' ranks are all after 2000.
	}
	if ( ! checkdate( (int) $m[2], (int) $m[3], $y ) ) {
		return null;
	}
	return array( strtolower( $m[1] ), sprintf( '%04d-%02d-%02d', $y, $m[2], $m[3] ) );
}

/**
 * Read the report.
 *
 * @param string $path File path.
 * @return array|WP_Error { scouts: bsa => { name, ranks: level => [status, date] }, warnings: string[], columns: level => heading }
 */
function trp_rkd_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_rkd', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$by_key = array();
	foreach ( trp_ranks() as $level => $name ) {
		$by_key[ trp_rkd_key( $name ) ] = (int) $level;
	}
	$cols     = null; // level => column index.
	$id_col   = null;
	$name_col = 0;
	$scouts   = array();
	$warnings = array();
	$line     = 0;
	$today    = current_time( 'Y-m-d' );

	while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
		++$line;
		$cells = array_map( 'trim', array_map( 'strval', $cells ) );
		if ( 1 === $line ) {
			$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $cells[0] );
		}
		if ( ! array_filter( $cells, 'strlen' ) ) {
			continue;
		}
		if ( null === $cols ) {
			$found = array();
			foreach ( $cells as $i => $head ) {
				$k = trp_rkd_key( $head );
				if ( in_array( $k, array( 'bsamember', 'bsamemberid', 'memberid', 'bsaid' ), true ) ) {
					$id_col = $i;
				} elseif ( isset( $by_key[ $k ] ) && $by_key[ $k ] > 0 ) {
					$found[ $by_key[ $k ] ] = $i;
				} elseif ( in_array( $k, array( 'name', 'scoutname', 'fullname' ), true ) ) {
					$name_col = $i;
				}
			}
			if ( null !== $id_col && $found ) {
				$cols = $found;
				ksort( $cols );
			}
			continue;
		}
		$bsa = isset( $cells[ $id_col ] ) ? preg_replace( '/\D/', '', $cells[ $id_col ] ) : '';
		if ( '' === $bsa || (int) $bsa < 1 || (int) $bsa > 2147483647 ) {
			/* translators: %d: line number */
			$warnings[] = sprintf( __( 'Line %d: skipped, no BSA Member #.', 'troop_press' ), $line );
			continue;
		}
		$name  = isset( $cells[ $name_col ] ) ? html_entity_decode( $cells[ $name_col ], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
		$ranks = array();
		foreach ( $cols as $level => $i ) {
			$v = isset( $cells[ $i ] ) ? trp_rkd_cell( $cells[ $i ] ) : null;
			if ( ! $v ) {
				continue;
			}
			if ( $v[1] > $today ) {
				/* translators: 1: line, 2: name, 3: rank, 4: date */
				$warnings[] = sprintf( __( 'Line %1$d (%2$s): %3$s skipped, the date %4$s is in the future.', 'troop_press' ), $line, $name, trp_ranks()[ $level ], $v[1] );
				continue;
			}
			$ranks[ $level ] = $v;
		}
		$scouts[ (int) $bsa ] = array(
			'name'  => $name,
			'ranks' => $ranks,
		);
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	if ( null === $cols ) {
		return new WP_Error( 'trp_rkd', __( 'This doesn\'t look like a rank report: no "BSA Member #" column and rank columns (Scout, Tenderfoot, … Eagle Scout) were found.', 'troop_press' ) );
	}
	return array(
		'scouts'   => $scouts,
		'warnings' => $warnings,
	);
}

/* ----- Plan and apply ----- */

/**
 * What the import would change.
 *
 * @param array $scouts   From trp_rkd_parse_csv().
 * @param bool  $approved Count Approved ranks (not yet awarded).
 * @return array { rows: bsa => { name, roster (id|0), add: level => date, change: level => [old, new], same: int }, counts }
 */
function trp_rkd_plan( $scouts, $approved = true ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$have   = array();
	$roster = array();
	$ids    = array_map( 'intval', array_keys( $scouts ) );
	if ( $ids ) {
		$in = implode( ',', $ids );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		foreach ( $wpdb->get_results( "SELECT bsa_id, rank_level, rank_date FROM {$P}trp_scout_ranks WHERE bsa_id IN ({$in})", ARRAY_A ) as $r ) {
			$have[ (int) $r['bsa_id'] ][ (int) $r['rank_level'] ] = $r['rank_date'];
		}
		foreach ( $wpdb->get_results( "SELECT id, bsa_id FROM {$P}trp_roster WHERE bsa_id IN ({$in})", ARRAY_A ) as $r ) {
			$roster[ (int) $r['bsa_id'] ] = (int) $r['id'];
		}
		// phpcs:enable
	}
	$rows   = array();
	$counts = array(
		'scouts'   => count( $scouts ),
		'add'      => 0,
		'change'   => 0,
		'same'     => 0,
		'approved' => 0,
		'noroster' => 0,
	);
	foreach ( $scouts as $bsa => $s ) {
		$row = array(
			'name'   => $s['name'],
			'roster' => isset( $roster[ $bsa ] ) ? $roster[ $bsa ] : 0,
			'add'    => array(),
			'change' => array(),
			'same'   => 0,
		);
		foreach ( $s['ranks'] as $level => $v ) {
			if ( 'approved' === $v[0] ) {
				++$counts['approved'];
				if ( ! $approved ) {
					continue;
				}
			}
			$old = isset( $have[ $bsa ][ $level ] ) ? $have[ $bsa ][ $level ] : null;
			if ( null === $old ) {
				$row['add'][ $level ] = $v[1];
			} elseif ( $old !== $v[1] ) {
				$row['change'][ $level ] = array( $old, $v[1] );
			} else {
				++$row['same'];
			}
		}
		$counts['add']    += count( $row['add'] );
		$counts['change'] += count( $row['change'] );
		$counts['same']   += $row['same'];
		if ( ( $row['add'] || $row['change'] ) && ! $row['roster'] ) {
			++$counts['noroster'];
		}
		$rows[ $bsa ] = $row;
	}
	return array(
		'rows'   => $rows,
		'counts' => $counts,
	);
}

/**
 * Save the plan.
 *
 * @param array $scouts   From trp_rkd_parse_csv().
 * @param bool  $approved Count Approved ranks.
 * @param bool  $fix      Update dates that differ.
 * @return array { added, changed, errors[] }
 */
function trp_rkd_apply( $scouts, $approved, $fix ) {
	global $wpdb;
	$table  = $wpdb->prefix . 'trp_scout_ranks';
	$plan   = trp_rkd_plan( $scouts, $approved );
	$result = array(
		'added'   => 0,
		'changed' => 0,
		'errors'  => array(),
	);
	foreach ( $plan['rows'] as $bsa => $row ) {
		foreach ( $row['add'] as $level => $date ) {
			$ok = $wpdb->insert(
				$table,
				array(
					'bsa_id'     => (int) $bsa,
					'rank_level' => (int) $level,
					'rank_date'  => $date,
				),
				array( '%d', '%d', '%s' )
			);
			if ( $ok ) {
				++$result['added'];
			} else {
				/* translators: 1: name, 2: rank */
				$result['errors'][] = sprintf( __( '%1$s: %2$s could not be saved.', 'troop_press' ), $row['name'], trp_ranks()[ $level ] );
			}
		}
		if ( ! $fix ) {
			continue;
		}
		foreach ( $row['change'] as $level => $d ) {
			if ( false !== $wpdb->update( $table, array( 'rank_date' => $d[1] ), array( 'bsa_id' => (int) $bsa, 'rank_level' => (int) $level ), array( '%s' ), array( '%d', '%d' ) ) ) {
				++$result['changed'];
			}
		}
	}
	if ( $result['added'] || $result['changed'] ) {
		delete_transient( 'trp_rank_medians' );
	}
	return $result;
}

/* ----- Handlers ----- */

function trp_rkd_fail( $message ) {
	set_transient( 'trp_rkd_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_rkd_page_url() );
	exit;
}

function trp_rkd_check( $nonce ) {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( $nonce );
}

function trp_rkd_handle_upload() {
	trp_rkd_check( 'trp_rkd_upload' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['rkd_csv'] ) ? $_FILES['rkd_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_rkd_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_rkd_fail( __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 5 * MB_IN_BYTES ) {
		trp_rkd_fail( __( 'The file is too large (5 MB maximum).', 'troop_press' ) );
	}
	// phpcs:enable
	$parsed = trp_rkd_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_rkd_fail( $parsed->get_error_message() );
	}
	$name   = sanitize_file_name( $file['name'] );
	$report = preg_match( '/(20\d\d)(\d\d)(\d\d)/', $name, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
	set_transient(
		trp_rkd_transient(),
		$parsed + array(
			'token'  => wp_generate_password( 20, false ),
			'file'   => $name,
			'report' => $report,
		),
		HOUR_IN_SECONDS
	);
	wp_safe_redirect( trp_rkd_page_url( array( 'step' => 'preview' ) ) );
	exit;
}
add_action( 'admin_post_trp_rkd_upload', 'trp_rkd_handle_upload' );

function trp_rkd_handle_run() {
	trp_rkd_check( 'trp_rkd_run' );
	$pending = get_transient( trp_rkd_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_rkd_fail( __( 'That import has expired or was replaced by a newer upload. Please upload the file again.', 'troop_press' ) );
	}
	$result         = trp_rkd_apply( $pending['scouts'], ! empty( $_POST['approved'] ), ! empty( $_POST['fix'] ) );
	$result['file'] = $pending['file'];
	trp_import_log( 'rank_dates', $pending['file'], $pending['report'] ? mysql2date( get_option( 'date_format' ), $pending['report'] ) : '' );
	delete_transient( trp_rkd_transient() );
	set_transient( 'trp_rkd_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_rkd_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_rkd_run', 'trp_rkd_handle_run' );

/** Re-show the preview with the Approved box changed (nothing saved). */
function trp_rkd_handle_refresh() {
	trp_rkd_check( 'trp_rkd_run' );
	wp_safe_redirect(
		trp_rkd_page_url(
			array(
				'step'     => 'preview',
				'approved' => empty( $_POST['approved'] ) ? 0 : 1,
				'fix'      => empty( $_POST['fix'] ) ? 0 : 1,
			)
		)
	);
	exit;
}
add_action( 'admin_post_trp_rkd_refresh', 'trp_rkd_handle_refresh' );

/* ----- Screens ----- */

function trp_rkd_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-rkd">';
	echo '<p><a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( '← Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Rank Dates (Scoutbook)', 'troop_press' ) . '</h1>';
	$message = get_transient( 'trp_rkd_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_rkd_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	if ( 'preview' === $step && is_array( get_transient( trp_rkd_transient() ) ) ) {
		trp_rkd_render_preview();
	} elseif ( 'done' !== $step || ! trp_rkd_render_done() ) {
		trp_rkd_render_upload();
	}
	echo '</div>';
	echo '<style>.trp-rkd h2{margin-top:1.6em}.trp-rkd .widefat{max-width:1000px}.trp-rkd-sum{max-width:460px!important;margin-bottom:1em}.trp-rkd-muted{color:#646970}.trp-rkd-old{text-decoration:line-through;color:#646970}</style>';
}

function trp_rkd_render_upload() {
	$pending = get_transient( trp_rkd_transient() );
	?>
	<p><?php esc_html_e( 'In Scoutbook, run a Report Builder report with the BSA Member # and the rank columns (Scout, Tenderfoot, Second Class, First Class, Star Scout, Life Scout, Eagle Scout), export it as CSV and upload it here. Nothing is saved until you have reviewed the changes.', 'troop_press' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Scouts are matched by BSA ID. Awarded ranks are added with their date; Approved ranks too, unless you untick that on the next screen.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Where TroopPress already has a rank with a different date, the report\'s date is used (you can turn that off).', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Nothing is removed. Upload a fresh report any time to bring in newly earned ranks.', 'troop_press' ); ?></li>
	</ul>
	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
			?>
			<a href="<?php echo esc_url( trp_rkd_page_url( array( 'step' => 'preview' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_rkd_upload">
		<?php wp_nonce_field( 'trp_rkd_upload' ); ?>
		<p><label for="trp-rkd-csv" class="screen-reader-text"><?php esc_html_e( 'Rank report CSV', 'troop_press' ); ?></label>
			<input type="file" id="trp-rkd-csv" name="rkd_csv" accept=".csv,text/csv" required></p>
		<?php submit_button( __( 'Upload and Preview', 'troop_press' ) ); ?>
	</form>
	<?php
}

function trp_rkd_render_preview() {
	$pending = get_transient( trp_rkd_transient() );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display options only.
	$approved = isset( $_GET['approved'] ) ? (bool) absint( $_GET['approved'] ) : true;
	$fix      = isset( $_GET['fix'] ) ? (bool) absint( $_GET['fix'] ) : true;
	// phpcs:enable
	$plan  = trp_rkd_plan( $pending['scouts'], $approved );
	$c     = $plan['counts'];
	$ranks = trp_ranks();
	$work  = array_filter(
		$plan['rows'],
		function ( $r ) {
			return $r['add'] || $r['change'];
		}
	);
	uasort(
		$work,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);
	$fmt = function ( $d ) {
		return mysql2date( get_option( 'date_format' ), $d );
	};
	?>
	<p>
		<?php
		/* translators: 1: file, 2: scouts */
		echo esc_html( sprintf( __( '%1$s: %2$d scouts. Nothing has been saved yet.', 'troop_press' ), $pending['file'], $c['scouts'] ) );
		?>
	</p>
	<table class="widefat striped trp-rkd-sum"><tbody>
		<tr><td><?php esc_html_e( 'Ranks to add', 'troop_press' ); ?></td><td><strong><?php echo (int) $c['add']; ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Dates that differ from TroopPress', 'troop_press' ); ?></td><td><strong><?php echo (int) $c['change']; ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Already on record (same date)', 'troop_press' ); ?></td><td><?php echo (int) $c['same']; ?></td></tr>
		<tr><td><?php esc_html_e( 'Approved, not yet awarded', 'troop_press' ); ?></td><td><?php echo (int) $c['approved']; ?></td></tr>
	</tbody></table>
	<?php if ( $c['noroster'] ) : ?>
		<p class="trp-rkd-muted">
			<?php
			/* translators: %d: count */
			echo esc_html( sprintf( _n( '%d scout with changes isn\'t on the roster with that BSA ID. Their ranks are still saved, and show once the BSA ID is on the roster.', '%d scouts with changes aren\'t on the roster with that BSA ID. Their ranks are still saved, and show once the BSA ID is on the roster.', $c['noroster'], 'troop_press' ), $c['noroster'] ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( $pending['warnings'] ) : ?>
		<div class="notice notice-warning inline"><ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( $pending['warnings'] as $w ) : ?>
				<li><?php echo esc_html( $w ); ?></li>
			<?php endforeach; ?>
		</ul></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_rkd_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_rkd_run' ); ?>
		<p><label><input type="checkbox" name="approved" value="1" <?php checked( $approved ); ?>> <?php esc_html_e( 'Include ranks that are Approved but not yet awarded (Scoutbook counts them in the current rank)', 'troop_press' ); ?></label></p>
		<p><label><input type="checkbox" name="fix" value="1" <?php checked( $fix ); ?>> <?php esc_html_e( 'Where the dates differ, use the report\'s date', 'troop_press' ); ?></label></p>
		<p><button type="submit" class="button" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" name="action" value="trp_rkd_refresh"><?php esc_html_e( 'Update preview', 'troop_press' ); ?></button></p>

		<?php if ( $work ) : ?>
			<h2><?php esc_html_e( 'Changes', 'troop_press' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th><th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th><th><?php esc_html_e( 'Add', 'troop_press' ); ?></th><th><?php esc_html_e( 'Date changes', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $work as $bsa => $r ) : ?>
					<tr>
						<td>
							<?php
							echo esc_html( $r['name'] );
							if ( ! $r['roster'] ) {
								echo ' <span class="trp-rkd-muted">' . esc_html__( '(not on roster)', 'troop_press' ) . '</span>';
							}
							?>
						</td>
						<td><?php echo (int) $bsa; ?></td>
						<td>
							<?php
							$bits = array();
							foreach ( $r['add'] as $level => $d ) {
								$bits[] = esc_html( $ranks[ $level ] . ' ' . $fmt( $d ) );
							}
							echo implode( '<br>', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
							?>
						</td>
						<td>
							<?php
							$bits = array();
							foreach ( $r['change'] as $level => $d ) {
								$bits[] = esc_html( $ranks[ $level ] . ' ' ) . '<span class="trp-rkd-old">' . esc_html( $fmt( $d[0] ) ) . '</span> → ' . esc_html( $fmt( $d[1] ) );
							}
							echo implode( '<br>', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="submit"><?php submit_button( __( 'Import rank dates', 'troop_press' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( trp_rkd_page_url() ); ?>"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a></p>
		<?php else : ?>
			<p><strong><?php esc_html_e( 'Nothing to change: TroopPress already has every rank in this report with the same date.', 'troop_press' ); ?></strong></p>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * @return bool True if a result was shown.
 */
function trp_rkd_render_done() {
	$key    = 'trp_rkd_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		return false;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d rank added.', '%d ranks added.', $result['added'], 'troop_press' ), $result['added'] ),
		/* translators: %d: count */
		sprintf( _n( '%d date updated.', '%d dates updated.', $result['changed'], 'troop_press' ), $result['changed'] ),
	);
	?>
	<div class="notice <?php echo $result['errors'] ? 'notice-warning' : 'notice-success'; ?>">
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( array_merge( $lines, $result['errors'] ) as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<p><a class="button" href="<?php echo esc_url( trp_imports_url() ); ?>"><?php esc_html_e( 'Back to Import', 'troop_press' ); ?></a></p>
	<?php
	return true;
}
