<?php
/**
 * Import: adult training from my.scouting (0.4.43), the Training report
 * ("RosterReport_MultiUnit_Adult_Training_….csv").
 *
 * The file starts with a title line, then the headings. Each row is one adult:
 * "BSA Number", "Training" (courses as "CODE Name", separated by |) and
 * "Expiration Date" (the same number of items: "(does not expire)" or
 * MM/DD/YYYY). Columns are found by their heading.
 *
 * What it does, after a preview where nothing is saved yet:
 *   - Each course a person has is added to trp_training, unless the same
 *     course with the same expiry is already there. A renewal (new expiry)
 *     is a new row; the old one stays as history.
 *   - Course names go to trp_training_courses (new courses are added).
 *   - Nothing is deleted or changed, including training added by hand.
 *   - Training is kept by BSA ID, so someone not on the roster keeps it.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_trn_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-training' ) );
}

function trp_trn_transient() {
	return 'trp_trn_' . get_current_user_id();
}

/* ----- Menu ----- */

function trp_trn_menu() {
	$hook = add_submenu_page( '', __( 'Import Training', 'troop_press' ), __( 'Import Training', 'troop_press' ), trp_admin_capability(), 'trp-import-training', 'trp_trn_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Training', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_trn_menu', 20 );

function trp_trn_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-training' === $plugin_page ) {
		$submenu_file = 'trp-imports'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_trn_parent_file', 30 );

add_filter(
	'trp_importers',
	function ( $list ) {
		$list['training'] = array(
			'title'  => __( 'Adult training', 'troop_press' ),
			'source' => __( 'my.scouting: Member Manager > Reports > Training (Adult), exported as CSV ("RosterReport_MultiUnit_Adult_Training").', 'troop_press' ),
			'what'   => __( 'Each adult\'s training and when it expires, including Safeguarding Youth. Adds new and renewed training; never removes any.', 'troop_press' ),
			'url'    => trp_trn_page_url(),
		);
		return $list;
	}
);

/* ----- Reading ----- */

/** A heading reduced for matching: "BSA Number" → "bsanumber". */
function trp_trn_key( $s ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) );
}

/**
 * "05/18/2027" → "2027-05-18"; "(does not expire)" or blank → null; anything else → false.
 *
 * @param string $s Text.
 * @return string|null|false
 */
function trp_trn_date( $s ) {
	$s = trim( (string) $s );
	if ( '' === $s || false !== stripos( $s, 'not expire' ) ) {
		return null;
	}
	if ( preg_match( '/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $s, $m ) && checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
		return sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] );
	}
	return false;
}

/**
 * Read the report.
 *
 * @param string $path File path.
 * @return array|WP_Error { people: bsa => { name, items: [ [code, expires|null], … ] }, courses: code => [name, expires], warnings }
 */
function trp_trn_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_trn', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$col      = null;
	$people   = array();
	$courses  = array();
	$warnings = array();
	$line     = 0;

	while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
		++$line;
		$cells = array_map( 'trim', array_map( 'strval', $cells ) );
		if ( 1 === $line ) {
			$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $cells[0] );
		}
		if ( ! array_filter( $cells, 'strlen' ) ) {
			continue;
		}
		if ( null === $col ) {
			$found = array();
			foreach ( $cells as $i => $head ) {
				$k = trp_trn_key( $head );
				if ( in_array( $k, array( 'bsanumber', 'bsamember', 'memberid', 'bsaid', 'membernumber' ), true ) ) {
					$found['bsa'] = $i;
				} elseif ( in_array( $k, array( 'training', 'trainings', 'courses' ), true ) ) {
					$found['training'] = $i;
				} elseif ( in_array( $k, array( 'expirationdate', 'expiration', 'expires' ), true ) ) {
					$found['expires'] = $i;
				} elseif ( 'firstname' === $k ) {
					$found['first'] = $i;
				} elseif ( 'lastname' === $k ) {
					$found['last'] = $i;
				}
			}
			if ( isset( $found['bsa'], $found['training'], $found['expires'] ) ) {
				$col = $found;
			}
			continue;
		}
		$name = trim( ( isset( $col['first'], $cells[ $col['first'] ] ) ? $cells[ $col['first'] ] : '' ) . ' ' . ( isset( $col['last'], $cells[ $col['last'] ] ) ? $cells[ $col['last'] ] : '' ) );
		$bsa  = isset( $cells[ $col['bsa'] ] ) ? preg_replace( '/\D/', '', $cells[ $col['bsa'] ] ) : '';
		if ( '' === $bsa || (int) $bsa < 1 || (int) $bsa > 2147483647 ) {
			/* translators: 1: line number, 2: name */
			$warnings[] = sprintf( __( 'Line %1$d (%2$s): skipped, no BSA Number.', 'troop_press' ), $line, $name );
			continue;
		}
		$t     = isset( $cells[ $col['training'] ] ) ? trim( $cells[ $col['training'] ] ) : '';
		$e     = isset( $cells[ $col['expires'] ] ) ? trim( $cells[ $col['expires'] ] ) : '';
		$names = '' === $t ? array() : array_map( 'trim', explode( '|', $t ) );
		$dates = '' === $e ? array() : array_map( 'trim', explode( '|', $e ) );
		if ( $names && count( $names ) !== count( $dates ) ) {
			/* translators: 1: line, 2: name, 3: courses, 4: dates */
			$warnings[] = sprintf( __( 'Line %1$d (%2$s): %3$d courses but %4$d expiration dates. Skipped, as the dates can\'t be matched to the courses.', 'troop_press' ), $line, $name, count( $names ), count( $dates ) );
			continue;
		}
		$items = array();
		foreach ( $names as $n => $item ) {
			if ( ! preg_match( '/^([A-Za-z0-9_\-]+)\s*(.*)$/u', $item, $m ) ) {
				continue;
			}
			$code = trp_tr_clean_code( $m[1] );
			$exp  = trp_trn_date( $dates[ $n ] );
			if ( false === $exp ) {
				/* translators: 1: line, 2: name, 3: course, 4: text */
				$warnings[] = sprintf( __( 'Line %1$d (%2$s): %3$s skipped, the date "%4$s" can\'t be read.', 'troop_press' ), $line, $name, $code, $dates[ $n ] );
				continue;
			}
			$items[ $code . '|' . $exp ] = array( $code, $exp ); // The report repeats some courses: once each.
			if ( ! isset( $courses[ $code ] ) ) {
				$courses[ $code ] = array( trim( $m[2] ), false );
			}
			if ( $exp ) {
				$courses[ $code ][1] = true;
			}
		}
		if ( isset( $people[ (int) $bsa ] ) ) {
			$people[ (int) $bsa ]['items'] += $items;
		} else {
			$people[ (int) $bsa ] = array(
				'name'  => $name,
				'items' => $items,
			);
		}
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	if ( null === $col ) {
		return new WP_Error( 'trp_trn', __( 'This doesn\'t look like the Training report: no "BSA Number", "Training" and "Expiration Date" columns were found.', 'troop_press' ) );
	}
	foreach ( $people as &$p ) {
		$p['items'] = array_values( $p['items'] );
	}
	unset( $p );
	return array(
		'people'   => $people,
		'courses'  => $courses,
		'warnings' => $warnings,
	);
}

/* ----- Plan and apply ----- */

/**
 * What the import would add.
 *
 * @param array $parsed From trp_trn_parse_csv().
 * @return array { rows: bsa => { name, roster, add: [ [code, exp] ], same }, new_courses: code => name, counts }
 */
function trp_trn_plan( $parsed ) {
	global $wpdb;
	$have   = array();
	$roster = array();
	$ids    = array_map( 'intval', array_keys( $parsed['people'] ) );
	if ( $ids ) {
		$in = implode( ',', $ids );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		foreach ( $wpdb->get_results( 'SELECT bsa_id, code, expires_on FROM ' . trp_tr_table() . " WHERE bsa_id IN ({$in})", ARRAY_A ) as $r ) {
			$have[ $r['bsa_id'] . '|' . $r['code'] . '|' . $r['expires_on'] ] = true;
		}
		foreach ( $wpdb->get_results( "SELECT id, bsa_id FROM {$wpdb->prefix}trp_roster WHERE bsa_id IN ({$in})", ARRAY_A ) as $r ) {
			$roster[ (int) $r['bsa_id'] ] = (int) $r['id'];
		}
		// phpcs:enable
	}
	$known  = trp_tr_courses();
	$rows   = array();
	$counts = array(
		'people'   => count( $parsed['people'] ),
		'add'      => 0,
		'same'     => 0,
		'noroster' => 0,
		'empty'    => 0,
	);
	foreach ( $parsed['people'] as $bsa => $p ) {
		$row = array(
			'name'   => $p['name'],
			'roster' => isset( $roster[ $bsa ] ) ? $roster[ $bsa ] : 0,
			'add'    => array(),
			'same'   => 0,
		);
		if ( ! $p['items'] ) {
			++$counts['empty'];
		}
		foreach ( $p['items'] as $it ) {
			if ( isset( $have[ $bsa . '|' . $it[0] . '|' . (string) $it[1] ] ) ) {
				++$row['same'];
			} else {
				$row['add'][] = $it;
			}
		}
		$counts['add']  += count( $row['add'] );
		$counts['same'] += $row['same'];
		if ( $row['add'] && ! $row['roster'] ) {
			++$counts['noroster'];
		}
		$rows[ $bsa ] = $row;
	}
	$new = array();
	foreach ( $parsed['courses'] as $code => $c ) {
		if ( ! isset( $known[ $code ] ) ) {
			$new[ $code ] = $c[0];
		}
	}
	return array(
		'rows'        => $rows,
		'new_courses' => $new,
		'counts'      => $counts,
	);
}

/**
 * Save it.
 *
 * @param array $parsed From trp_trn_parse_csv().
 * @return array { added, courses, errors[] }
 */
function trp_trn_apply( $parsed ) {
	$plan   = trp_trn_plan( $parsed );
	$result = array(
		'added'   => 0,
		'courses' => count( $plan['new_courses'] ),
		'errors'  => array(),
	);
	foreach ( $parsed['courses'] as $code => $c ) {
		trp_tr_save_course( $code, $c[0], $c[1] );
	}
	foreach ( $plan['rows'] as $bsa => $row ) {
		foreach ( $row['add'] as $it ) {
			$r = trp_tr_add( (int) $bsa, $it[0], $it[1], null, 'training' );
			if ( 'added' === $r ) {
				++$result['added'];
			} elseif ( 'error' === $r ) {
				/* translators: 1: name, 2: course */
				$result['errors'][] = sprintf( __( '%1$s: %2$s could not be saved.', 'troop_press' ), $row['name'], $it[0] );
			}
		}
	}
	return $result;
}

/* ----- Handlers ----- */

function trp_trn_fail( $message ) {
	set_transient( 'trp_trn_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_trn_page_url() );
	exit;
}

function trp_trn_check( $nonce ) {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( $nonce );
}

function trp_trn_handle_upload() {
	trp_trn_check( 'trp_trn_upload' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['trn_csv'] ) ? $_FILES['trn_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_trn_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_trn_fail( __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 5 * MB_IN_BYTES ) {
		trp_trn_fail( __( 'The file is too large (5 MB maximum).', 'troop_press' ) );
	}
	// phpcs:enable
	$parsed = trp_trn_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_trn_fail( $parsed->get_error_message() );
	}
	$name   = sanitize_file_name( $file['name'] );
	$report = preg_match( '/(20\d\d)(\d\d)(\d\d)/', $name, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
	set_transient(
		trp_trn_transient(),
		$parsed + array(
			'token'  => wp_generate_password( 20, false ),
			'file'   => $name,
			'report' => $report,
		),
		HOUR_IN_SECONDS
	);
	wp_safe_redirect( trp_trn_page_url( array( 'step' => 'preview' ) ) );
	exit;
}
add_action( 'admin_post_trp_trn_upload', 'trp_trn_handle_upload' );

function trp_trn_handle_run() {
	trp_trn_check( 'trp_trn_run' );
	$pending = get_transient( trp_trn_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_trn_fail( __( 'That import has expired or was replaced by a newer upload. Please upload the file again.', 'troop_press' ) );
	}
	$result         = trp_trn_apply( $pending );
	$result['file'] = $pending['file'];
	trp_import_log( 'training', $pending['file'], $pending['report'] ? mysql2date( get_option( 'date_format' ), $pending['report'] ) : '' );
	delete_transient( trp_trn_transient() );
	set_transient( 'trp_trn_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_trn_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_trn_run', 'trp_trn_handle_run' );

/* ----- Screens ----- */

function trp_trn_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-trn">';
	echo '<p><a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( '← Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Adult Training (my.scouting)', 'troop_press' ) . '</h1>';
	$message = get_transient( 'trp_trn_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_trn_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	if ( 'preview' === $step && is_array( get_transient( trp_trn_transient() ) ) ) {
		trp_trn_render_preview();
	} elseif ( 'done' !== $step || ! trp_trn_render_done() ) {
		trp_trn_render_upload();
	}
	echo '</div>';
	echo '<style>.trp-trn h2{margin-top:1.6em}.trp-trn .widefat{max-width:1000px}.trp-trn-sum{max-width:460px!important;margin-bottom:1em}.trp-trn-muted{color:#646970}</style>';
}

function trp_trn_render_upload() {
	$pending = get_transient( trp_trn_transient() );
	?>
	<p><?php esc_html_e( 'In my.scouting, open Member Manager > Reports, run the Training report for adults, export it as CSV and upload it here. Nothing is saved until you have reviewed the changes.', 'troop_press' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Adults are matched by BSA Number. Each course is added with its expiration date; a renewal adds a new row and the expired one stays as history.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Nothing is removed or changed, including training added by hand on a profile.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Choose which courses show on campout pages in Settings > Training.', 'troop_press' ); ?></li>
	</ul>
	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
			?>
			<a href="<?php echo esc_url( trp_trn_page_url( array( 'step' => 'preview' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_trn_upload">
		<?php wp_nonce_field( 'trp_trn_upload' ); ?>
		<p><label for="trp-trn-csv" class="screen-reader-text"><?php esc_html_e( 'Training report CSV', 'troop_press' ); ?></label>
			<input type="file" id="trp-trn-csv" name="trn_csv" accept=".csv,text/csv" required></p>
		<?php submit_button( __( 'Upload and Preview', 'troop_press' ) ); ?>
	</form>
	<?php
}

function trp_trn_render_preview() {
	$pending = get_transient( trp_trn_transient() );
	$plan    = trp_trn_plan( $pending );
	$c       = $plan['counts'];
	$work    = array_filter(
		$plan['rows'],
		function ( $r ) {
			return (bool) $r['add'];
		}
	);
	uasort(
		$work,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);
	$fmt = function ( $d ) {
		return $d ? mysql2date( get_option( 'date_format' ), $d ) : __( 'does not expire', 'troop_press' );
	};
	?>
	<p>
		<?php
		/* translators: 1: file, 2: adults, 3: courses */
		echo esc_html( sprintf( __( '%1$s: %2$d adults, %3$d different courses. Nothing has been saved yet.', 'troop_press' ), $pending['file'], $c['people'], count( $pending['courses'] ) ) );
		?>
	</p>
	<table class="widefat striped trp-trn-sum"><tbody>
		<tr><td><?php esc_html_e( 'Training to add (new or renewed)', 'troop_press' ); ?></td><td><strong><?php echo (int) $c['add']; ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Already on record', 'troop_press' ); ?></td><td><?php echo (int) $c['same']; ?></td></tr>
		<tr><td><?php esc_html_e( 'New courses', 'troop_press' ); ?></td><td><?php echo count( $plan['new_courses'] ); ?></td></tr>
		<tr><td><?php esc_html_e( 'Adults with no training listed', 'troop_press' ); ?></td><td><?php echo (int) $c['empty']; ?></td></tr>
	</tbody></table>
	<?php if ( $c['noroster'] ) : ?>
		<p class="trp-trn-muted">
			<?php
			/* translators: %d: count */
			echo esc_html( sprintf( _n( '%d adult with new training isn\'t on the roster with that BSA ID. Their training is still saved, and shows once the BSA ID is on the roster.', '%d adults with new training aren\'t on the roster with that BSA ID. Their training is still saved, and shows once the BSA ID is on the roster.', $c['noroster'], 'troop_press' ), $c['noroster'] ) );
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
		<input type="hidden" name="action" value="trp_trn_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_trn_run' ); ?>

		<?php if ( $plan['new_courses'] ) : ?>
			<details>
				<summary><strong><?php esc_html_e( 'New courses', 'troop_press' ); ?></strong> (<?php echo count( $plan['new_courses'] ); ?>)</summary>
				<p><?php echo esc_html( implode( ' · ', array_map( function ( $code, $name ) { return $code . ' ' . $name; }, array_keys( $plan['new_courses'] ), $plan['new_courses'] ) ) ); ?></p>
			</details>
		<?php endif; ?>

		<?php if ( $work ) : ?>
			<h2><?php esc_html_e( 'Training to add', 'troop_press' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Adult', 'troop_press' ); ?></th><th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th><th><?php esc_html_e( 'Add', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $work as $bsa => $r ) : ?>
					<tr>
						<td>
							<?php
							echo esc_html( $r['name'] );
							if ( ! $r['roster'] ) {
								echo ' <span class="trp-trn-muted">' . esc_html__( '(not on roster)', 'troop_press' ) . '</span>';
							}
							?>
						</td>
						<td><?php echo (int) $bsa; ?></td>
						<td>
							<?php
							$bits = array();
							foreach ( $r['add'] as $it ) {
								$bits[] = esc_html( $it[0] ) . ( $it[1] ? ' <span class="trp-trn-muted">' . esc_html( $fmt( $it[1] ) ) . '</span>' : '' );
							}
							echo implode( ', ', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="submit"><?php submit_button( __( 'Import training', 'troop_press' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( trp_trn_page_url() ); ?>"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a></p>
		<?php else : ?>
			<p><strong><?php esc_html_e( 'Nothing to add: TroopPress already has all the training in this report.', 'troop_press' ); ?></strong></p>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * @return bool True if a result was shown.
 */
function trp_trn_render_done() {
	$key    = 'trp_trn_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		return false;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d training record added.', '%d training records added.', $result['added'], 'troop_press' ), $result['added'] ),
		/* translators: %d: count */
		sprintf( _n( '%d new course.', '%d new courses.', $result['courses'], 'troop_press' ), $result['courses'] ),
	);
	?>
	<div class="notice <?php echo $result['errors'] ? 'notice-warning' : 'notice-success'; ?>">
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( array_merge( $lines, $result['errors'] ) as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<p>
		<a class="button" href="<?php echo esc_url( trp_imports_url() ); ?>"><?php esc_html_e( 'Back to Import', 'troop_press' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#training' ) ); ?>"><?php esc_html_e( 'Campout icons (Settings > Training)', 'troop_press' ); ?></a>
	</p>
	<?php
	return true;
}
