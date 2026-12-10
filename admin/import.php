<?php
/**
 * Roster CSV import for the BSA roster export.
 *
 * The file has sections, each a heading row ("ADULT MEMBERS", "YOUTH MEMBERS",
 * "DEN CHIEF MEMBERS") followed by a column header row and data rows. Adult and
 * youth sections are imported; any other section (den chiefs) is ignored.
 *
 * Flow:
 *   1. Upload: the file is parsed and the rows are kept in a per-user transient.
 *   2. Preview: compared with the current roster. Nothing is written yet. People
 *      in the roster but not in the file are listed with a "still active?" choice.
 *   3. Import: new people are added; existing people (matched by BSA number,
 *      else by name) only have blank fields filled in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Roster fields the import can fill in. */
function trp_import_fields() {
	return array( 'first_name', 'middle_name', 'last_name', 'suffix', 'goes_by', 'bsa_id', 'dob' );
}

function trp_import_transient() {
	return 'trp_import_' . get_current_user_id();
}

function trp_import_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import' ) );
}

/* ----- Menu ----- */

/**
 * Registered with an empty parent so it has a URL but no menu item;
 * it is reached from the "Import CSV" button on the Roster screen.
 */
function trp_import_menu() {
	$hook = add_submenu_page(
		'',
		__( 'Import Roster', 'troop_press' ),
		__( 'Import Roster', 'troop_press' ),
		trp_admin_capability(),
		'trp-import',
		'trp_import_render_page'
	);

	// Hidden pages get no browser-tab title from the menu, so set it here.
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Roster', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_import_menu', 20 );

/**
 * Keep TroopPress > Roster highlighted in the menu while importing.
 */
function trp_import_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import' === $plugin_page ) {
		$submenu_file = 'trp-roster'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-roster';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_import_parent_file' );

/* ----- Parsing ----- */

/**
 * Tidy a name: trim, collapse spaces, and fix ALL CAPS or all lowercase.
 *
 * @param string $name Raw name.
 * @return string
 */
function trp_import_clean_name( $name ) {
	$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
	if ( preg_match( '/\p{L}/u', $name ) && ( mb_strtoupper( $name ) === $name || mb_strtolower( $name ) === $name ) ) {
		$name = ucwords( mb_strtolower( $name ), " -'" );
	}
	return $name;
}

/**
 * Read a BSA roster export.
 *
 * @param string $path File path.
 * @return array|WP_Error { rows: array[], warnings: string[] }
 */
function trp_import_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_import', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}

	$sections = array(
		'ADULT MEMBERS' => 'adult',
		'YOUTH MEMBERS' => 'youth',
	);
	$suffixes = array( 'jr', 'jr.', 'junior', 'sr', 'sr.', 'senior', 'ii', 'iii', 'iv', 'v', 'vi' );

	$rows       = array();
	$warnings   = array();
	$seen_bsa   = array();
	$section    = '';
	$columns    = null;
	$line       = 0;
	$found_head = false;

	while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
		++$line;
		$cells = array_map(
			function ( $cell ) {
				return trim( (string) $cell );
			},
			$cells
		);
		if ( 1 === $line ) {
			$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $cells[0] ); // UTF-8 BOM.
		}

		$filled = array_values( array_filter( $cells, 'strlen' ) );
		if ( ! $filled ) {
			continue;
		}

		// Section heading, e.g. [" ", "ADULT MEMBERS"].
		if ( count( $filled ) <= 2 && preg_match( '/^[A-Z ]+ MEMBERS$/', strtoupper( end( $filled ) ) ) ) {
			$heading    = strtoupper( end( $filled ) );
			$section    = isset( $sections[ $heading ] ) ? $sections[ $heading ] : 'skip';
			$columns    = null;
			$found_head = $found_head || 'skip' !== $section;
			continue;
		}

		// Column header row.
		$lower = array_map( 'strtolower', $cells );
		if ( in_array( 'first name', $lower, true ) ) {
			$columns = array_flip( $lower );
			continue;
		}

		if ( 'adult' !== $section && 'youth' !== $section ) {
			continue;
		}
		if ( ! $columns ) {
			continue;
		}

		$get = function ( $name ) use ( $cells, $columns ) {
			return isset( $columns[ $name ], $cells[ $columns[ $name ] ] ) ? $cells[ $columns[ $name ] ] : '';
		};

		$first = trp_import_clean_name( $get( 'first name' ) );
		$last  = trp_import_clean_name( $get( 'last name' ) );
		/* translators: 1: line number, 2: person's name */
		$where = sprintf( __( 'Line %1$d (%2$s)', 'troop_press' ), $line, trim( $first . ' ' . $last ) );

		if ( '' === $first || '' === $last ) {
			/* translators: %d: line number */
			$warnings[] = sprintf( __( 'Line %d: skipped, first or last name is missing.', 'troop_press' ), $line );
			continue;
		}

		// BSA number.
		$bsa = preg_replace( '/\s+/', '', $get( 'bsa number' ) );
		if ( '' !== $bsa && ( ! ctype_digit( $bsa ) || (int) $bsa < 1 || (int) $bsa > 2147483647 ) ) {
			/* translators: 1: line and name, 2: the value */
			$warnings[] = sprintf( __( '%1$s: BSA number "%2$s" is not valid, so it was left out.', 'troop_press' ), $where, $bsa );
			$bsa        = '';
		}
		if ( '' !== $bsa && isset( $seen_bsa[ $bsa ] ) ) {
			/* translators: 1: line and name, 2: BSA number, 3: earlier line number */
			$warnings[] = sprintf( __( '%1$s: skipped, BSA number %2$s already appears on line %3$d.', 'troop_press' ), $where, $bsa, $seen_bsa[ $bsa ] );
			continue;
		}
		if ( '' !== $bsa ) {
			$seen_bsa[ $bsa ] = $line;
		}

		// Date of birth: MM/DD/YYYY (or YYYY-MM-DD).
		$dob = null;
		$raw = $get( 'date of birth' );
		if ( '' !== $raw ) {
			if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m ) && checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
				$dob = sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] );
			} elseif ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$dob = $raw;
			} else {
				/* translators: 1: line and name, 2: the value */
				$warnings[] = sprintf( __( '%1$s: date of birth "%2$s" is not valid, so it was left out.', 'troop_press' ), $where, $raw );
			}
		}

		// Suffix. Anything that is not a real suffix (e.g. "Sam") is treated as a nickname.
		$suffix  = trim( $get( 'suffix' ) );
		$goes_by = trp_import_clean_name( $get( 'nick name' ) );
		if ( '' !== $suffix && ! in_array( strtolower( $suffix ), $suffixes, true ) ) {
			if ( '' === $goes_by ) {
				$goes_by = trp_import_clean_name( $suffix );
			}
			/* translators: 1: line and name, 2: the value */
			$warnings[] = sprintf( __( '%1$s: "%2$s" in the Suffix column is not a suffix, so it was used as the "goes by" name.', 'troop_press' ), $where, $suffix );
			$suffix = '';
		}

		$rows[] = array(
			'line'        => $line,
			'member_type' => $section,
			'first_name'  => mb_substr( $first, 0, 100 ),
			'middle_name' => '' !== $get( 'middle name' ) ? mb_substr( trp_import_clean_name( $get( 'middle name' ) ), 0, 100 ) : null,
			'last_name'   => mb_substr( $last, 0, 100 ),
			'suffix'      => '' !== $suffix ? mb_substr( $suffix, 0, 15 ) : null,
			'goes_by'     => '' !== $goes_by ? mb_substr( $goes_by, 0, 45 ) : null,
			'bsa_id'      => '' !== $bsa ? (int) $bsa : null,
			'dob'         => $dob,
		);
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	if ( ! $found_head || ! $rows ) {
		return new WP_Error( 'trp_import', __( 'No adult or youth members were found. Is this the roster export with ADULT MEMBERS and YOUTH MEMBERS sections?', 'troop_press' ) );
	}

	return array(
		'rows'     => $rows,
		'warnings' => $warnings,
	);
}

/* ----- Comparing with the roster ----- */

function trp_import_name_key( $first, $last, $type ) {
	return mb_strtolower( trim( $first ) . '|' . trim( $last ) . '|' . $type );
}

/**
 * Work out what the import would do, against the roster as it is now.
 *
 * @param array[] $rows Parsed rows.
 * @return array
 */
function trp_import_build_plan( $rows ) {
	global $wpdb;

	$table  = $wpdb->prefix . 'trp_roster';
	$people = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Match by BSA number first; fall back to name + member type for people
	// who have no BSA number on file yet.
	$by_bsa  = array();
	$by_name = array();
	foreach ( (array) $people as $person ) {
		if ( null !== $person['bsa_id'] && '' !== $person['bsa_id'] ) {
			$by_bsa[ (int) $person['bsa_id'] ] = $person;
		} else {
			$by_name[ trp_import_name_key( $person['first_name'], $person['last_name'], $person['member_type'] ) ][] = $person;
		}
	}

	$plan    = array(
		'new'        => array(),
		'update'     => array(),
		'unchanged'  => 0,
		'reactivate' => array(),
		'missing'    => array(),
	);
	$matched = array();

	foreach ( $rows as $row ) {
		$match = null;

		if ( null !== $row['bsa_id'] && isset( $by_bsa[ $row['bsa_id'] ] ) ) {
			$match = $by_bsa[ $row['bsa_id'] ];
		} else {
			$key = trp_import_name_key( $row['first_name'], $row['last_name'], $row['member_type'] );
			foreach ( isset( $by_name[ $key ] ) ? $by_name[ $key ] : array() as $candidate ) {
				$dob_ok = empty( $candidate['dob'] ) || empty( $row['dob'] ) || $candidate['dob'] === $row['dob'];
				if ( ! isset( $matched[ $candidate['id'] ] ) && $dob_ok ) {
					$match = $candidate;
					break;
				}
			}
		}

		if ( ! $match ) {
			$plan['new'][] = $row;
			continue;
		}

		$id             = (int) $match['id'];
		$matched[ $id ] = true;

		$changes = array();
		foreach ( trp_import_fields() as $field ) {
			$blank_now = null === $match[ $field ] || '' === $match[ $field ];
			if ( $blank_now && null !== $row[ $field ] && '' !== $row[ $field ] ) {
				$changes[ $field ] = $row[ $field ];
			}
		}
		if ( $changes ) {
			$plan['update'][ $id ] = array(
				'person'  => $match,
				'changes' => $changes,
			);
		} else {
			++$plan['unchanged'];
		}

		if ( 'active' !== $match['status'] ) {
			$plan['reactivate'][ $id ] = $match;
		}
	}

	// Active youth and adults who are not in the file. Parents are never in
	// the BSA export, so they are left alone.
	foreach ( (array) $people as $person ) {
		if ( ! isset( $matched[ (int) $person['id'] ] ) && 'active' === $person['status'] && 'parent' !== $person['member_type'] ) {
			$plan['missing'][ (int) $person['id'] ] = $person;
		}
	}

	return $plan;
}

/**
 * Write the import.
 *
 * @param array[] $rows       Parsed rows.
 * @param array   $missing    Roster ID => keep|inactive|alumni.
 * @param int[]   $reactivate Roster IDs to mark active again.
 * @return array Counts and errors.
 */
function trp_import_apply( $rows, $missing, $reactivate ) {
	global $wpdb;

	$table  = $wpdb->prefix . 'trp_roster';
	$plan   = trp_import_build_plan( $rows ); // Recomputed in case the roster changed since the preview.
	$now    = current_time( 'mysql', true );
	$result = array(
		'added'       => 0,
		'updated'     => 0,
		'reactivated' => 0,
		'deactivated' => 0,
		'errors'      => array(),
	);

	$format = function ( $data ) {
		$formats = array();
		foreach ( array_keys( $data ) as $field ) {
			$formats[] = 'bsa_id' === $field ? '%d' : '%s';
		}
		return $formats;
	};

	foreach ( $plan['new'] as $row ) {
		$data = array(
			'member_type' => $row['member_type'],
			'status'      => 'active',
			'created_at'  => $now,
			'updated_at'  => $now,
		);
		foreach ( trp_import_fields() as $field ) {
			$data[ $field ] = $row[ $field ];
		}
		if ( $wpdb->insert( $table, $data, $format( $data ) ) ) {
			++$result['added'];
		} else {
			/* translators: 1: name, 2: database error */
			$result['errors'][] = sprintf( __( 'Could not add %1$s: %2$s', 'troop_press' ), $row['first_name'] . ' ' . $row['last_name'], $wpdb->last_error );
		}
	}

	foreach ( $plan['update'] as $id => $update ) {
		$data = $update['changes'] + array( 'updated_at' => $now );
		if ( false !== $wpdb->update( $table, $data, array( 'id' => $id ), $format( $data ), array( '%d' ) ) ) {
			++$result['updated'];
		} else {
			/* translators: 1: name, 2: database error */
			$result['errors'][] = sprintf( __( 'Could not update %1$s: %2$s', 'troop_press' ), $update['person']['first_name'] . ' ' . $update['person']['last_name'], $wpdb->last_error );
		}
	}

	$set_status = function ( $id, $status ) use ( $wpdb, $table, $now ) {
		return false !== $wpdb->update(
			$table,
			array(
				'status'     => $status,
				'updated_at' => $now,
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	};

	foreach ( array_keys( $plan['reactivate'] ) as $id ) {
		if ( in_array( $id, $reactivate, true ) && $set_status( $id, 'active' ) ) {
			++$result['reactivated'];
		}
	}

	foreach ( array_keys( $plan['missing'] ) as $id ) {
		$choice = isset( $missing[ $id ] ) ? $missing[ $id ] : 'keep';
		if ( in_array( $choice, array( 'inactive', 'alumni' ), true ) && $set_status( $id, $choice ) ) {
			++$result['deactivated'];
		}
	}

	return $result;
}

/* ----- Request handlers ----- */

function trp_import_fail( $message ) {
	set_transient( 'trp_import_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_import_page_url() );
	exit;
}

function trp_import_handle_upload() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_import_upload' );

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['roster_csv'] ) ? $_FILES['roster_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_import_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_import_fail( __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 2 * MB_IN_BYTES ) {
		trp_import_fail( __( 'The file is too large (2 MB maximum).', 'troop_press' ) );
	}
	// phpcs:enable

	$parsed = trp_import_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_import_fail( $parsed->get_error_message() );
	}

	set_transient(
		trp_import_transient(),
		array(
			'token'    => wp_generate_password( 20, false ),
			'file'     => sanitize_file_name( $file['name'] ),
			'rows'     => $parsed['rows'],
			'warnings' => $parsed['warnings'],
		),
		HOUR_IN_SECONDS
	);

	wp_safe_redirect( trp_import_page_url( array( 'step' => 'preview' ) ) );
	exit;
}
add_action( 'admin_post_trp_import_upload', 'trp_import_handle_upload' );

function trp_import_handle_run() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_import_run' );

	$pending = get_transient( trp_import_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_import_fail( __( 'That import has expired or was replaced by a newer upload. Please upload the file again.', 'troop_press' ) );
	}

	$missing = array();
	if ( isset( $_POST['missing'] ) && is_array( $_POST['missing'] ) ) {
		foreach ( wp_unslash( $_POST['missing'] ) as $id => $choice ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized here.
			$missing[ absint( $id ) ] = sanitize_key( $choice );
		}
	}
	$reactivate = isset( $_POST['reactivate'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['reactivate'] ) ) : array();

	$result         = trp_import_apply( $pending['rows'], $missing, $reactivate );
	$result['file'] = $pending['file'];
	trp_import_log( 'roster', $pending['file'] );

	delete_transient( trp_import_transient() );
	set_transient( 'trp_import_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );

	wp_safe_redirect( trp_import_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_import_run', 'trp_import_handle_run' );

/* ----- Screens ----- */

function trp_import_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}

	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Import Roster', 'troop_press' ) . '</h1>';

	$message = get_transient( 'trp_import_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_import_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}

	if ( 'preview' === $step ) {
		trp_import_render_preview();
	} elseif ( 'done' === $step ) {
		trp_import_render_done();
	} else {
		trp_import_render_upload();
	}
	echo '</div>';
}

function trp_import_render_upload() {
	$pending = get_transient( trp_import_transient() );
	?>
	<p><?php esc_html_e( 'Upload the roster report CSV exported from Scoutbook. Adult and youth members are imported; the den chief list is ignored.', 'troop_press' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'New people are added as active.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'People already in the roster are matched by BSA number (or by name if they have none). Only their blank fields are filled in; nothing you have entered is overwritten.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'You will see a preview and can decide what to do with people who are not in the file before anything is saved.', 'troop_press' ); ?></li>
	</ul>

	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline">
			<p>
				<?php
				/* translators: %s: file name */
				printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
				?>
				<a href="<?php echo esc_url( trp_import_page_url( array( 'step' => 'preview' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_import_upload">
		<?php wp_nonce_field( 'trp_import_upload' ); ?>
		<p>
			<label for="trp-roster-csv" class="screen-reader-text"><?php esc_html_e( 'Roster CSV file', 'troop_press' ); ?></label>
			<input type="file" id="trp-roster-csv" name="roster_csv" accept=".csv,text/csv" required>
		</p>
		<?php submit_button( __( 'Upload and Preview', 'troop_press' ) ); ?>
	</form>
	<?php
}

/**
 * One-line description of a roster row for the preview tables.
 *
 * @param array $person Roster or CSV row.
 * @return string Plain text.
 */
function trp_import_person_label( $person ) {
	$label = $person['last_name'] . ', ' . $person['first_name'];
	if ( ! empty( $person['middle_name'] ) ) {
		$label .= ' ' . $person['middle_name'];
	}
	if ( ! empty( $person['suffix'] ) ) {
		$label .= ' ' . $person['suffix'];
	}
	return $label;
}

function trp_import_type_label( $type ) {
	$options = trp_admin_entities()['roster']['fields']['member_type']['options'];
	return isset( $options[ $type ] ) ? $options[ $type ] : $type;
}

function trp_import_render_preview() {
	$pending = get_transient( trp_import_transient() );
	if ( ! is_array( $pending ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'There is no upload waiting for review. It may have expired after an hour.', 'troop_press' ) . '</p></div>';
		trp_import_render_upload();
		return;
	}

	$plan   = trp_import_build_plan( $pending['rows'] );
	$fields = trp_admin_entities()['roster']['fields'];
	$counts = array_count_values( wp_list_pluck( $pending['rows'], 'member_type' ) );
	$date   = get_option( 'date_format' );
	?>
	<p>
		<?php
		printf(
			/* translators: 1: file name, 2: adult count, 3: youth count */
			esc_html__( '%1$s contains %2$d adults and %3$d youth. Nothing has been saved yet: review the changes below, then click Import.', 'troop_press' ),
			'<strong>' . esc_html( $pending['file'] ) . '</strong>',
			isset( $counts['adult'] ) ? (int) $counts['adult'] : 0,
			isset( $counts['youth'] ) ? (int) $counts['youth'] : 0
		);
		?>
	</p>

	<table class="widefat striped" style="max-width:420px;margin-bottom:1.5em;">
		<tbody>
			<tr><td><?php esc_html_e( 'New people to add', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['new'] ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Existing people with blank fields to fill', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['update'] ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Existing people already up to date', 'troop_press' ); ?></td><td><strong><?php echo (int) $plan['unchanged']; ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Inactive people who are back on the roster', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['reactivate'] ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Active people not in this file', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['missing'] ); ?></strong></td></tr>
		</tbody>
	</table>

	<?php if ( $pending['warnings'] ) : ?>
		<div class="notice notice-warning inline">
			<p><strong><?php esc_html_e( 'Notes about the file:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $pending['warnings'] as $warning ) : ?>
					<li><?php echo esc_html( $warning ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_import_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_import_run' ); ?>

		<?php if ( $plan['missing'] ) : ?>
			<h2><?php esc_html_e( 'Not in this file: are they still active?', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'These people are marked active in the roster but are not in the uploaded file. Choose what to do with each one.', 'troop_press' ); ?></p>
			<p>
				<label for="trp-missing-all"><?php esc_html_e( 'Set all to:', 'troop_press' ); ?></label>
				<select id="trp-missing-all" onchange="if(this.value){document.querySelectorAll('.trp-missing-choice').forEach(function(s){s.value=this.value;},this);}">
					<option value=""><?php esc_html_e( '—', 'troop_press' ); ?></option>
					<option value="keep"><?php esc_html_e( 'Still active', 'troop_press' ); ?></option>
					<option value="inactive"><?php esc_html_e( 'Mark inactive', 'troop_press' ); ?></option>
					<option value="alumni"><?php esc_html_e( 'Mark alumni', 'troop_press' ); ?></option>
				</select>
			</p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Still active?', 'troop_press' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $plan['missing'] as $id => $person ) : ?>
						<tr>
							<td><?php echo esc_html( trp_import_person_label( $person ) ); ?></td>
							<td><?php echo esc_html( trp_import_type_label( $person['member_type'] ) ); ?></td>
							<td><?php echo esc_html( $person['bsa_id'] ? $person['bsa_id'] : '—' ); ?></td>
							<td>
								<select class="trp-missing-choice" name="missing[<?php echo (int) $id; ?>]" aria-label="<?php echo esc_attr( trp_import_person_label( $person ) ); ?>">
									<option value="keep"><?php esc_html_e( 'Still active', 'troop_press' ); ?></option>
									<option value="inactive"><?php esc_html_e( 'Mark inactive', 'troop_press' ); ?></option>
									<option value="alumni"><?php esc_html_e( 'Mark alumni', 'troop_press' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['reactivate'] ) : ?>
			<h2><?php esc_html_e( 'Back on the roster', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'These people are in the file but are not marked active. Ticked people will be marked active.', 'troop_press' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th class="check-column"></th>
						<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Current status', 'troop_press' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $plan['reactivate'] as $id => $person ) : ?>
						<tr>
							<th scope="row" class="check-column"><input type="checkbox" name="reactivate[]" value="<?php echo (int) $id; ?>" checked aria-label="<?php echo esc_attr( trp_import_person_label( $person ) ); ?>"></th>
							<td><?php echo esc_html( trp_import_person_label( $person ) ); ?></td>
							<td><?php echo esc_html( ucfirst( $person['status'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['update'] ) : ?>
			<h2>
				<?php
				/* translators: %d: number of people */
				printf( esc_html__( 'Blank fields to fill in (%d)', 'troop_press' ), count( $plan['update'] ) );
				?>
			</h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Will be filled in', 'troop_press' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $plan['update'] as $update ) : ?>
						<tr>
							<td><?php echo esc_html( trp_import_person_label( $update['person'] ) ); ?></td>
							<td>
								<?php
								$parts = array();
								foreach ( $update['changes'] as $field => $value ) {
									$shown   = 'dob' === $field ? mysql2date( $date, $value ) : $value;
									$parts[] = $fields[ $field ]['label'] . ': ' . $shown;
								}
								echo esc_html( implode( '; ', $parts ) );
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['new'] ) : ?>
			<details style="margin-top:1.5em;">
				<summary style="cursor:pointer;">
					<strong>
						<?php
						/* translators: %d: number of people */
						printf( esc_html__( 'New people to add (%d)', 'troop_press' ), count( $plan['new'] ) );
						?>
					</strong>
				</summary>
				<table class="widefat striped" style="margin-top:.5em;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Date of birth', 'troop_press' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $plan['new'] as $row ) : ?>
							<tr>
								<td><?php echo esc_html( trp_import_person_label( $row ) . ( $row['goes_by'] ? ' "' . $row['goes_by'] . '"' : '' ) ); ?></td>
								<td><?php echo esc_html( trp_import_type_label( $row['member_type'] ) ); ?></td>
								<td><?php echo esc_html( $row['bsa_id'] ? $row['bsa_id'] : '—' ); ?></td>
								<td><?php echo esc_html( $row['dob'] ? mysql2date( $date, $row['dob'] ) : '—' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		<?php endif; ?>

		<p class="submit">
			<?php submit_button( __( 'Import', 'troop_press' ), 'primary', 'submit', false ); ?>
			<a href="<?php echo esc_url( trp_import_page_url() ); ?>" class="button button-secondary"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a>
		</p>
	</form>
	<?php
}

function trp_import_render_done() {
	$key    = 'trp_import_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		trp_import_render_upload();
		return;
	}
	delete_transient( $key );

	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d person added.', '%d people added.', $result['added'], 'troop_press' ), $result['added'] ),
		/* translators: %d: count */
		sprintf( _n( '%d person had blank fields filled in.', '%d people had blank fields filled in.', $result['updated'], 'troop_press' ), $result['updated'] ),
		/* translators: %d: count */
		sprintf( _n( '%d person marked active again.', '%d people marked active again.', $result['reactivated'], 'troop_press' ), $result['reactivated'] ),
		/* translators: %d: count */
		sprintf( _n( '%d person marked inactive or alumni.', '%d people marked inactive or alumni.', $result['deactivated'], 'troop_press' ), $result['deactivated'] ),
	);
	?>
	<div class="notice notice-success">
		<p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'Imported %s.', 'troop_press' ), '<strong>' . esc_html( $result['file'] ) . '</strong>' );
			?>
		</p>
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( $lines as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>

	<?php if ( $result['errors'] ) : ?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Some rows could not be saved:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $result['errors'] as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<p>
		<a href="<?php echo esc_url( trp_admin_url( 'roster' ) ); ?>" class="button button-primary"><?php esc_html_e( 'View Roster', 'troop_press' ); ?></a>
		<a href="<?php echo esc_url( trp_import_page_url() ); ?>" class="button"><?php esc_html_e( 'Import Another File', 'troop_press' ); ?></a>
	</p>
	<?php
}
