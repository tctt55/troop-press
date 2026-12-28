<?php
/**
 * Import: the Roster Report from my.scouting.org (Member Manager > Roster
 * Report, exported as CSV).
 *
 * The file starts with a few "Key: value" lines (report name, unit, date
 * generated), then a header row (memberid, firstname, ...) and one row per
 * person per registered position, so an adult with three BSA positions has
 * three rows. Columns are found by their heading.
 *
 * What it does, after a preview where nothing is saved yet:
 *   - People are matched by Member ID (= BSA ID), else by name and type.
 *     New people can be added; names only fill blank fields.
 *   - Registration details always take the report's values: registration
 *     expiry (the latest, for adults with several positions), registration
 *     status, Safeguarding Youth Training status and expiry, auto-renewal
 *     opt-out and its reason.
 *   - Adults' primary email and phone go in trp_contacts with source 'bsa';
 *     those are replaced on each import, anything entered by hand is kept.
 *     Youth contact details (the parent's) are not imported here.
 *   - Adults' BSA positions are mapped to TroopPress adult positions through
 *     a lookup kept in the option trp_msr_position_map (BSA name => position
 *     ID, or 0 to ignore, e.g. "MBC List"). New BSA names must be mapped before
 *     the import can run. Each adult gets an assignment in the current term
 *     for each mapped position; a current-term assignment to a mapped
 *     position that the report no longer has is offered for removal.
 *   - Active people not in the report: keep, mark inactive or alumni.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

const TRP_MSR_MAP_OPTION = 'trp_msr_position_map';

function trp_msr_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-msr' ) );
}

function trp_msr_transient() {
	return 'trp_msr_' . get_current_user_id();
}

/* ----- Menu ----- */

/** Hidden page, reached from TroopPress > Import. */
function trp_msr_menu() {
	$hook = add_submenu_page( '', __( 'Import Roster Report', 'troop_press' ), __( 'Import Roster Report', 'troop_press' ), trp_admin_capability(), 'trp-import-msr', 'trp_msr_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Roster Report', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_msr_menu', 20 );

/* ----- Position lookup ----- */

/**
 * Suggested handling of BSA position names the first time they are seen:
 * an array (title, abbreviation, allows multiple) to create or reuse that
 * TroopPress position, or 'ignore' for registration types and website
 * permissions that are not troop roles.
 *
 * @return array
 */
function trp_msr_position_defaults() {
	return apply_filters(
		'trp_msr_position_defaults',
		array(
			'Scoutmaster'                                    => array( 'Scoutmaster', 'SM', 0 ),
			'Assistant Scoutmaster'                          => array( 'Assistant Scoutmaster', 'ASM', 1 ),
			'Committee Chair'                                => array( 'Committee Chair', 'CC', 0 ),
			'Committee Member'                               => array( 'Committee Member', 'MC', 1 ),
			'Chartered Organization Rep.'                    => array( 'Chartered Organization Representative', 'COR', 0 ),
			'Unit Treasurer'                                 => array( 'Treasurer', 'TRS', 0 ),
			'Unit Chaplain'                                  => array( 'Chaplain', 'CH', 0 ),
			'Unit Advancement Chair'                         => array( 'Advancement Chair', 'UAC', 0 ),
			'Executive Officer'                              => array( 'Executive Officer', 'EO', 0 ),
			'Unit Scouter Reserve'                           => 'ignore',
			'Unit College Scouter Reserve'                   => 'ignore',
			'Advancement Approver'                           => 'ignore',
			'Advancement Editor (includes Youth Leadership)' => 'ignore',
			'Advancement Awarder'                            => 'ignore',
			'MBC List'                                       => 'ignore',
			'Registration Inquiry'                           => 'ignore',
			'Key 3 Delegate'                                 => 'ignore',
			'COR/CUR Delegate'                               => 'ignore',
			'P.O. Creator/Editor'                            => 'ignore',
		)
	);
}

/** @return array BSA name => TroopPress position ID (0 = ignore). */
function trp_msr_position_map() {
	$map = get_option( TRP_MSR_MAP_OPTION, array() );
	return is_array( $map ) ? array_map( 'intval', $map ) : array();
}

/** @return array Adult positions: ID => title. */
function trp_msr_adult_positions() {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT id, title, abbreviation FROM {$wpdb->prefix}trp_positions WHERE category = 'adult' ORDER BY sort_order, title", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[ (int) $row['id'] ] = $row['title'] . ( $row['abbreviation'] ? ' (' . $row['abbreviation'] . ')' : '' );
	}
	return $out;
}

/**
 * Find or create the adult position a default suggests.
 *
 * @param array $def Title, abbreviation, allows multiple.
 * @return int Position ID.
 */
function trp_msr_ensure_position( $def ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE category = 'adult' AND ( title = %s OR ( abbreviation <> '' AND abbreviation = %s ) ) ORDER BY id LIMIT 1", $def[0], $def[1] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $id ) {
		return $id;
	}
	$sort = (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order), 100) FROM {$table} WHERE category = 'adult'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->insert(
		$table,
		array(
			'title'                => $def[0],
			'abbreviation'         => $def[1],
			'category'             => 'adult',
			'sort_order'           => $sort + 10,
			'allows_multiple'      => (int) $def[2],
			'is_active'            => 1,
			'selection_method'     => 'coordinator',
			'accepts_applications' => 0,
		),
		array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d' )
	);
	return (int) $wpdb->insert_id;
}

/**
 * A person was deleted from the roster: remove their contact details.
 *
 * @param int $id Roster ID.
 */
function trp_roster_on_delete( $id ) {
	global $wpdb;
	$wpdb->delete( $wpdb->prefix . 'trp_contacts', array( 'roster_id' => (int) $id ), array( '%d' ) );
	// Registrations matched to them go back to Not matched (0.4.36).
	if ( function_exists( 'trp_reg_people_table' ) ) {
		$wpdb->update( trp_reg_people_table(), array( 'roster_id' => null, 'match_method' => null ), array( 'roster_id' => (int) $id ) );
	}
}

/* ----- Parsing ----- */

/**
 * mm/dd/yyyy (or yyyy-mm-dd) to Y-m-d, or null.
 *
 * @param string $raw Cell.
 * @return string|null
 */
function trp_msr_date( $raw ) {
	$raw = trim( (string) $raw );
	if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m ) && checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
		return sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] );
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return $raw;
	}
	return null;
}

/**
 * Tidy a phone number: US numbers become 713-555-0100; anything else is
 * kept as typed. The report writes them several ways ("1-713-...",
 * "001-(713)-...", "~~7135550100").
 *
 * @param string $raw Cell.
 * @return string
 */
function trp_msr_phone( $raw ) {
	$raw = trim( str_replace( '~', '', (string) $raw ), " -\t" );
	if ( '' === $raw ) {
		return '';
	}
	$main   = preg_split( '/\s*(x|ext\.?)\s*/i', $raw )[0];
	$digits = preg_replace( '/\D/', '', $main );
	if ( 13 === strlen( $digits ) && 0 === strpos( $digits, '001' ) ) {
		$digits = substr( $digits, 3 );
	} elseif ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
		$digits = substr( $digits, 1 );
	}
	return 10 === strlen( $digits ) ? substr( $digits, 0, 3 ) . '-' . substr( $digits, 3, 3 ) . '-' . substr( $digits, 6 ) : $raw;
}

/**
 * Read the report.
 *
 * @param string $path File path.
 * @return array|WP_Error { people: array (by BSA ID), meta: array, warnings: string[] }
 */
function trp_msr_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_msr', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$suffixes = array( 'jr', 'jr.', 'junior', 'sr', 'sr.', 'senior', 'ii', 'iii', 'iv', 'v', 'vi' );
	$cols     = null;
	$meta     = array();
	$people   = array();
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
		if ( null === $cols ) {
			$heads = array_map(
				function ( $c ) {
					return preg_replace( '/[^a-z0-9]/', '', strtolower( $c ) );
				},
				$cells
			);
			if ( in_array( 'memberid', $heads, true ) && in_array( 'firstname', $heads, true ) && in_array( 'lastname', $heads, true ) ) {
				$cols = array_flip( $heads );
			} elseif ( preg_match( '/^([A-Za-z ]+):\s*(.*)$/', $cells[0], $m ) ) {
				$meta[ strtolower( trim( $m[1] ) ) ] = trim( $m[2] . ( count( $cells ) > 1 ? ', ' . implode( ', ', array_slice( $cells, 1 ) ) : '' ), ' ,' );
			}
			continue;
		}

		$get   = function ( $name ) use ( $cells, $cols ) {
			return isset( $cols[ $name ], $cells[ $cols[ $name ] ] ) ? $cells[ $cols[ $name ] ] : '';
		};
		$bsa   = preg_replace( '/\D/', '', $get( 'memberid' ) );
		$first = trp_import_clean_name( $get( 'firstname' ) );
		$last  = trp_import_clean_name( $get( 'lastname' ) );
		if ( '' === $bsa || (int) $bsa < 1 || (int) $bsa > 2147483647 || '' === $first || '' === $last ) {
			/* translators: %d: line number */
			$warnings[] = sprintf( __( 'Line %d: skipped, the member ID or name is missing.', 'troop_press' ), $line );
			continue;
		}
		$bsa      = (int) $bsa;
		$position = $get( 'positionname' );

		if ( ! isset( $people[ $bsa ] ) ) {
			$suffix  = $get( 'suffix' );
			$goes_by = '';
			if ( '' !== $suffix && ! in_array( strtolower( $suffix ), $suffixes, true ) ) {
				$goes_by = trp_import_clean_name( $suffix );
				/* translators: 1: line number, 2: name, 3: the value */
				$warnings[] = sprintf( __( 'Line %1$d (%2$s): "%3$s" in the Suffix column is not a suffix, so it is used as the "goes by" name.', 'troop_press' ), $line, $first . ' ' . $last, $suffix );
				$suffix = '';
			}
			$opt             = strtolower( $get( 'cisautorenewaloptedout' ) );
			$people[ $bsa ] = array(
				'line'                 => $line,
				'bsa_id'               => $bsa,
				'member_type'          => 'adult',
				'first_name'           => mb_substr( $first, 0, 100 ),
				'middle_name'          => '' !== $get( 'middlename' ) ? mb_substr( trp_import_clean_name( $get( 'middlename' ) ), 0, 100 ) : null,
				'last_name'            => mb_substr( $last, 0, 100 ),
				'suffix'               => '' !== $suffix ? mb_substr( $suffix, 0, 15 ) : null,
				'goes_by'              => '' !== $goes_by ? mb_substr( $goes_by, 0, 45 ) : null,
				'positions'            => array(),
				'email'                => strtolower( sanitize_email( $get( 'primaryemail' ) ) ),
				'phone'                => trp_msr_phone( $get( 'primaryphone' ) ),
				'reg_expires'          => trp_msr_date( $get( 'expirydtstr' ) ),
				'reg_status'           => '' !== $get( 'registrationstatus' ) ? mb_substr( $get( 'registrationstatus' ), 0, 40 ) : null,
				'ypt_status'           => '' !== $get( 'yptstatus' ) ? mb_substr( $get( 'yptstatus' ), 0, 20 ) : null,
				'ypt_expires'          => trp_msr_date( $get( 'stryptexpirationdate' ) ),
				'renew_opt_out'        => 'yes' === $opt ? 1 : ( 'no' === $opt ? 0 : null ),
				'renew_opt_out_reason' => '' !== $get( 'renewaloptoutreasonsname' ) ? mb_substr( $get( 'renewaloptoutreasonsname' ), 0, 100 ) : null,
				'grade'                => $get( 'gradename' ),
				'age'                  => $get( 'age' ),
			);
		}
		$p = &$people[ $bsa ];
		if ( 'youth member' === strtolower( $position ) ) {
			$p['member_type'] = 'youth';
		} elseif ( '' !== $position && ! in_array( $position, $p['positions'], true ) ) {
			$p['positions'][] = $position;
		}
		// Adults with several positions can have a different expiry on each; keep the latest.
		$exp = trp_msr_date( $get( 'expirydtstr' ) );
		if ( $exp && ( ! $p['reg_expires'] || $exp > $p['reg_expires'] ) ) {
			$p['reg_expires'] = $exp;
		}
		unset( $p );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	if ( null === $cols ) {
		return new WP_Error( 'trp_msr', __( 'No header row with memberid, firstname and lastname was found. Is this the Roster Report CSV from my.scouting.org?', 'troop_press' ) );
	}
	if ( ! $people ) {
		return new WP_Error( 'trp_msr', __( 'The file has no members in it.', 'troop_press' ) );
	}
	foreach ( $people as &$p ) {
		if ( 'youth' === $p['member_type'] ) {
			$p['positions'] = array(); // A youth's other rows (if any) are not adult roles.
			$p['email']     = '';
			$p['phone']     = '';
		}
	}
	unset( $p );
	return array(
		'people'   => $people,
		'meta'     => $meta,
		'warnings' => $warnings,
	);
}

/* ----- Plan ----- */

/** Registration fields, always taken from the report. */
function trp_msr_reg_fields() {
	// return array( 'reg_expires', 'reg_status', 'ypt_status', 'ypt_expires', 'renew_opt_out', 'renew_opt_out_reason' );
	return array( 'reg_expires', 'reg_status', 'renew_opt_out', 'renew_opt_out_reason' ); // YPT is a training row now (includes/training.php).
}

function trp_msr_name_key( $first, $last, $type ) {
	return strtolower( remove_accents( trim( $first ) . '|' . trim( $last ) . '|' . $type ) );
}

/**
 * Work out what the import would do, against the database as it is now.
 *
 * @param array $people Parsed people, by BSA ID.
 * @return array
 */
function trp_msr_build_plan( $people ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$roster = $wpdb->get_results( "SELECT * FROM {$P}trp_roster", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$by_bsa = array();
	$by_key = array();
	foreach ( $roster as $r ) {
		if ( $r['bsa_id'] ) {
			$by_bsa[ (int) $r['bsa_id'] ] = $r;
		} else {
			$by_key[ trp_msr_name_key( $r['first_name'], $r['last_name'], $r['member_type'] ) ][] = $r;
		}
	}
	$map      = trp_msr_position_map();
	$managed  = array_values( array_unique( array_filter( $map ) ) );
	$term     = trp_term_current()['start'];
	$plan     = array(
		'new'        => array(),
		'fill'       => array(),
		'reg'        => array(),
		'ypt'        => array(), // BSA ID => a YPT expiry not yet in the training table.
		'unchanged'  => 0,
		'reactivate' => array(),
		'type'       => array(),
		'missing'    => array(),
		'unmapped'   => array(),
		'assign'     => array(),
		'unassign'   => array(),
		'contact'    => array(
			'add'    => array(),
			'remove' => array(),
		),
		'match'      => array(),
		'term'       => $term,
	);
	$matched  = array();

	// YPT dates already recorded in the training table, 'bsa|date'.
	$ypt_have = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( 'SELECT bsa_id, expires_on FROM ' . trp_tr_table() . " WHERE code = 'Y01' AND expires_on IS NOT NULL", ARRAY_A ) as $y ) {
		$ypt_have[ $y['bsa_id'] . '|' . $y['expires_on'] ] = true;
	}

	foreach ( $people as $bsa => $row ) {
		if ( $row['ypt_expires'] && ! isset( $ypt_have[ $bsa . '|' . $row['ypt_expires'] ] ) ) {
			$plan['ypt'][ $bsa ] = $row['ypt_expires']; // Everyone in the report, on the roster or not (like ranks).
		}
		foreach ( $row['positions'] as $name ) {
			if ( ! array_key_exists( $name, $map ) ) {
				$plan['unmapped'][ $name ] = isset( $plan['unmapped'][ $name ] ) ? $plan['unmapped'][ $name ] + 1 : 1;
			}
		}
		$match = isset( $by_bsa[ $bsa ] ) ? $by_bsa[ $bsa ] : null;
		if ( ! $match ) {
			foreach ( isset( $by_key[ trp_msr_name_key( $row['first_name'], $row['last_name'], $row['member_type'] ) ] ) ? $by_key[ trp_msr_name_key( $row['first_name'], $row['last_name'], $row['member_type'] ) ] : array() as $cand ) {
				if ( ! isset( $matched[ (int) $cand['id'] ] ) ) {
					$match = $cand;
					break;
				}
			}
		}
		if ( ! $match ) {
			$plan['new'][ $bsa ] = $row;
			continue;
		}
		$id                    = (int) $match['id'];
		$matched[ $id ]        = true;
		$plan['match'][ $bsa ] = $id;

		$fill = array();
		foreach ( array( 'first_name', 'middle_name', 'last_name', 'suffix', 'goes_by', 'bsa_id' ) as $f ) {
			if ( ( null === $match[ $f ] || '' === $match[ $f ] ) && null !== $row[ $f ] && '' !== $row[ $f ] ) {
				$fill[ $f ] = $row[ $f ];
			}
		}
		if ( $fill ) {
			$plan['fill'][ $id ] = array(
				'person'  => $match,
				'changes' => $fill,
			);
		}
		$reg = array();
		foreach ( trp_msr_reg_fields() as $f ) {
			$now = null === $match[ $f ] ? null : (string) $match[ $f ];
			$new = null === $row[ $f ] ? null : (string) $row[ $f ];
			if ( $now !== $new ) {
				$reg[ $f ] = $row[ $f ];
			}
		}
		if ( $reg ) {
			$plan['reg'][ $id ] = array(
				'person'  => $match,
				'changes' => $reg,
			);
		}
		if ( ! $fill && ! $reg ) {
			++$plan['unchanged'];
		}
		if ( 'active' !== $match['status'] ) {
			// $plan['reactivate'][ $id ] = $match;
			// TroopPress's status wins: shown for review, changed only if ticked. Keep the report's registration details to show.
			$plan['reactivate'][ $id ] = $match + array(
				'report_reg_status'  => $row['reg_status'],
				'report_reg_expires' => $row['reg_expires'],
			);
		}
		if ( $match['member_type'] !== $row['member_type'] && 'parent' !== $match['member_type'] ) {
			$plan['type'][ $id ] = array(
				'person' => $match,
				'to'     => $row['member_type'],
			);
		}
	}

	foreach ( $roster as $r ) {
		if ( ! isset( $matched[ (int) $r['id'] ] ) && 'active' === $r['status'] && 'parent' !== $r['member_type'] ) {
			$plan['missing'][ (int) $r['id'] ] = $r;
		}
	}

	// Contacts (adults only): the report's email and phone, source 'bsa'.
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$have = array();
	foreach ( $wpdb->get_results( "SELECT id, roster_id, type, value, source FROM {$P}trp_contacts", ARRAY_A ) as $c ) {
		$have[ (int) $c['roster_id'] ][] = $c;
	}
	foreach ( $plan['match'] as $bsa => $id ) {
		$row  = $people[ $bsa ];
		$want = array();
		if ( 'adult' === $row['member_type'] ) {
			if ( $row['email'] ) {
				$want[ 'email|' . $row['email'] ] = array( 'email', $row['email'] );
			}
			if ( $row['phone'] ) {
				$want[ 'phone|' . $row['phone'] ] = array( 'phone', $row['phone'] );
			}
		}
		$existing = isset( $have[ $id ] ) ? $have[ $id ] : array();
		foreach ( $want as $k => $w ) {
			$found = false;
			foreach ( $existing as $c ) {
				if ( $c['type'] === $w[0] && strtolower( $c['value'] ) === strtolower( $w[1] ) ) {
					$found = true;
				}
			}
			if ( ! $found ) {
				$plan['contact']['add'][] = array( $id, $w[0], $w[1] );
			}
		}
		foreach ( $existing as $c ) {
			if ( 'bsa' === $c['source'] && 'youth' !== $row['member_type'] && ! isset( $want[ $c['type'] . '|' . strtolower( $c['value'] ) ] ) ) {
				$plan['contact']['remove'][] = $c;
			}
		}
	}

	// Adult positions this term.
	$current = array();
	if ( $managed ) {
		// foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, roster_id, position_id FROM {$P}trp_assignments WHERE term_start = %s AND position_id IN (" . implode( ',', array_map( 'intval', $managed ) ) . ')', $term ), ARRAY_A ) as $a ) {
		// Held in the term: ongoing runs that began earlier count (includes/ongoing.php).
		foreach ( $wpdb->get_results( "SELECT a.id, a.roster_id, a.position_id FROM {$P}trp_assignments a WHERE a.position_id IN (" . implode( ',', array_map( 'intval', $managed ) ) . ') AND ' . trp_assignment_in_term_sql( $term, 'a' ), ARRAY_A ) as $a ) {
			$current[ (int) $a['roster_id'] ][ (int) $a['position_id'] ] = (int) $a['id'];
		}
	}
	// phpcs:enable
	foreach ( $plan['match'] as $bsa => $id ) {
		$row  = $people[ $bsa ];
		$want = array();
		foreach ( $row['positions'] as $name ) {
			if ( ! empty( $map[ $name ] ) ) {
				$want[ $map[ $name ] ] = $name;
			}
		}
		foreach ( $want as $pos => $name ) {
			if ( ! isset( $current[ $id ][ $pos ] ) ) {
				$plan['assign'][] = array( $id, $pos, $name );
			}
		}
		foreach ( isset( $current[ $id ] ) ? $current[ $id ] : array() as $pos => $aid ) {
			if ( ! isset( $want[ $pos ] ) ) {
				$plan['unassign'][ $aid ] = array( $id, $pos );
			}
		}
	}
	return $plan;
}

/* ----- Apply ----- */

/**
 * Write the import.
 *
 * @param array $people  Parsed people.
 * @param array $choices add (BSA IDs), missing (ID => keep|inactive|alumni), reactivate, type, unassign (assignment IDs).
 * @return array Counts.
 */
function trp_msr_apply( $people, $choices ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$table  = $P . 'trp_roster';
	$now    = current_time( 'mysql', true );
	$result = array(
		'added'       => 0,
		'filled'      => 0,
		'reg'         => 0,
		'ypt'         => 0,
		'reactivated' => 0,
		'deactivated' => 0,
		'type'        => 0,
		'contacts'    => 0,
		'assigned'    => 0,
		'unassigned'  => 0,
		'errors'      => array(),
	);

	// 1. New people (ticked ones), then plan again so they are matched like everyone else.
	$plan = trp_msr_build_plan( $people );
	if ( $plan['unmapped'] ) {
		$result['errors'][] = __( 'Some BSA positions are not mapped yet. Nothing was imported.', 'troop_press' );
		return $result;
	}
	foreach ( $plan['new'] as $bsa => $row ) {
		if ( ! in_array( (int) $bsa, $choices['add'], true ) ) {
			continue;
		}
		$data = array(
			'member_type' => $row['member_type'],
			'status'      => 'active',
			'created_at'  => $now,
			'updated_at'  => $now,
		);
		foreach ( array( 'first_name', 'middle_name', 'last_name', 'suffix', 'goes_by', 'bsa_id' ) as $f ) {
			$data[ $f ] = $row[ $f ];
		}
		if ( $wpdb->insert( $table, $data ) ) {
			++$result['added'];
		} else {
			/* translators: 1: name, 2: database error */
			$result['errors'][] = sprintf( __( 'Could not add %1$s: %2$s', 'troop_press' ), $row['first_name'] . ' ' . $row['last_name'], $wpdb->last_error );
		}
	}
	$old_missing = $plan['missing'];
	$old_react   = $plan['reactivate'];
	$old_type    = $plan['type'];
	$old_unasg   = $plan['unassign'];
	$plan        = trp_msr_build_plan( $people );

	// 2. Names (blank fields only) and registration details.
	foreach ( $plan['fill'] as $id => $u ) {
		if ( false !== $wpdb->update( $table, $u['changes'] + array( 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			++$result['filled'];
		}
	}
	foreach ( $plan['match'] as $bsa => $id ) {
		$data = array( 'bsa_synced_at' => $now );
		if ( isset( $plan['reg'][ $id ] ) ) {
			$data += $plan['reg'][ $id ]['changes'];
			++$result['reg'];
		}
		$wpdb->update( $table, $data, array( 'id' => $id ) );
	}

	// YPT dates become Safeguarding Youth (Y01) training rows.
	foreach ( $plan['ypt'] as $bsa => $date ) {
		if ( 'added' === trp_tr_add( (int) $bsa, 'Y01', $date, null, 'msr' ) ) {
			++$result['ypt'];
		}
	}

	// 3. Status and type.
	foreach ( $old_react as $id => $person ) {
		if ( in_array( $id, $choices['reactivate'], true ) && $wpdb->update( $table, array( 'status' => 'active', 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			++$result['reactivated'];
		}
	}
	foreach ( $old_missing as $id => $person ) {
		$c = isset( $choices['missing'][ $id ] ) ? $choices['missing'][ $id ] : 'keep';
		if ( in_array( $c, array( 'inactive', 'alumni' ), true ) && $wpdb->update( $table, array( 'status' => $c, 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			++$result['deactivated'];
		}
	}
	foreach ( $old_type as $id => $t ) {
		if ( in_array( $id, $choices['type'], true ) && $wpdb->update( $table, array( 'member_type' => $t['to'], 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			++$result['type'];
		}
	}

	// 4. Contacts.
	foreach ( $plan['contact']['remove'] as $c ) {
		$wpdb->delete( $P . 'trp_contacts', array( 'id' => (int) $c['id'] ), array( '%d' ) );
		++$result['contacts'];
	}
	foreach ( $plan['contact']['add'] as $c ) {
		$wpdb->insert(
			$P . 'trp_contacts',
			array(
				'roster_id'  => $c[0],
				'type'       => $c[1],
				'value'      => $c[2],
				'label'      => 'primary',
				'source'     => 'bsa',
				'created_at' => $now,
			)
		);
		++$result['contacts'];
	}

	// 5. Adult positions this term.
	foreach ( $plan['assign'] as $a ) {
		if ( $wpdb->insert(
			$P . 'trp_assignments',
			array(
				'term_start'  => $plan['term'],
				'roster_id'   => $a[0],
				'position_id' => $a[1],
			)
		) ) {
			++$result['assigned'];
		}
	}
	foreach ( $choices['unassign'] as $aid ) {
		// if ( isset( $old_unasg[ $aid ], $plan['unassign'][ $aid ] ) && $wpdb->delete( $P . 'trp_assignments', array( 'id' => $aid ), array( '%d' ) ) ) {
		// A run that began before this term ends before it instead of being deleted (includes/ongoing.php).
		$asg_row = isset( $old_unasg[ $aid ], $plan['unassign'][ $aid ] ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$P}trp_assignments WHERE id = %d", $aid ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $asg_row && trp_assignment_leave_term( $asg_row, $plan['term'] ) ) {
			++$result['unassigned'];
		}
	}
	return $result;
}

/* ----- Handlers ----- */

function trp_msr_fail( $message ) {
	set_transient( 'trp_msr_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_msr_page_url() );
	exit;
}

function trp_msr_check( $nonce ) {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( $nonce );
}

function trp_msr_handle_upload() {
	trp_msr_check( 'trp_msr_upload' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['msr_csv'] ) ? $_FILES['msr_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_msr_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_msr_fail( __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 5 * MB_IN_BYTES ) {
		trp_msr_fail( __( 'The file is too large (5 MB maximum).', 'troop_press' ) );
	}
	// phpcs:enable
	$parsed = trp_msr_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_msr_fail( $parsed->get_error_message() );
	}
	set_transient(
		trp_msr_transient(),
		$parsed + array(
			'token' => wp_generate_password( 20, false ),
			'file'  => sanitize_file_name( $file['name'] ),
		),
		HOUR_IN_SECONDS
	);
	wp_safe_redirect( trp_msr_page_url( array( 'step' => 'preview' ) ) );
	exit;
}
add_action( 'admin_post_trp_msr_upload', 'trp_msr_handle_upload' );

/** Save the BSA position lookup (from the main page or the preview). */
function trp_msr_handle_map() {
	trp_msr_check( 'trp_msr_map' );
	$map      = trp_msr_position_map();
	$defaults = trp_msr_position_defaults();
	$posted   = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
	foreach ( $posted as $name => $choice ) {
		$name   = sanitize_text_field( $name );
		$choice = sanitize_key( $choice );
		if ( '' === $name ) {
			continue;
		}
		if ( 'new' === $choice ) {
			$def          = isset( $defaults[ $name ] ) && is_array( $defaults[ $name ] ) ? $defaults[ $name ] : array( mb_substr( $name, 0, 150 ), '', 1 );
			$map[ $name ] = trp_msr_ensure_position( $def );
		} else {
			$map[ $name ] = absint( $choice );
		}
	}
	update_option( TRP_MSR_MAP_OPTION, $map, false );
	$back = isset( $_POST['back'] ) && 'preview' === $_POST['back'] ? array( 'step' => 'preview' ) : array( 'saved' => 1 );
	wp_safe_redirect( trp_msr_page_url( $back ) );
	exit;
}
add_action( 'admin_post_trp_msr_map', 'trp_msr_handle_map' );

function trp_msr_handle_run() {
	trp_msr_check( 'trp_msr_run' );
	$pending = get_transient( trp_msr_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_msr_fail( __( 'That import has expired or was replaced by a newer upload. Please upload the file again.', 'troop_press' ) );
	}
	$ints    = function ( $key ) {
		return isset( $_POST[ $key ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ $key ] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_msr_check().
	};
	$missing = array();
	if ( isset( $_POST['missing'] ) && is_array( $_POST['missing'] ) ) {
		foreach ( wp_unslash( $_POST['missing'] ) as $id => $c ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized here.
			$missing[ absint( $id ) ] = sanitize_key( $c );
		}
	}
	$result = trp_msr_apply(
		$pending['people'],
		array(
			'add'        => $ints( 'add' ),
			'missing'    => $missing,
			'reactivate' => $ints( 'reactivate' ),
			'type'       => $ints( 'type' ),
			'unassign'   => $ints( 'unassign' ),
		)
	);
	$result['file'] = $pending['file'];
	if ( ! $result['errors'] || $result['added'] ) {
		trp_import_log( 'msr', $pending['file'], isset( $pending['meta']['date report generated'] ) ? $pending['meta']['date report generated'] : '' );
	}
	delete_transient( trp_msr_transient() );
	set_transient( 'trp_msr_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_msr_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_msr_run', 'trp_msr_handle_run' );

/* ----- Screens ----- */

function trp_msr_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-msr">';
	echo '<p><a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( '← Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Roster Report (my.scouting.org)', 'troop_press' ) . '</h1>';
	$message = get_transient( 'trp_msr_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_msr_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Position mapping saved.', 'troop_press' ) . '</p></div>';
	}
	if ( 'preview' === $step ) {
		trp_msr_render_preview();
	} elseif ( 'done' === $step ) {
		trp_msr_render_done();
	} else {
		trp_msr_render_upload();
	}
	echo '</div>';
	echo '<style>.trp-msr h2{margin-top:1.6em}.trp-msr .widefat{max-width:1000px}.trp-msr-sum{max-width:460px!important;margin-bottom:1em}.trp-msr-muted{color:#646970}</style>';
}

function trp_msr_render_upload() {
	$pending = get_transient( trp_msr_transient() );
	?>
	<p><?php esc_html_e( 'In my.scouting.org, open Member Manager (Legacy) > Roster Report for the unit and export it as CSV, then upload it here. Nothing is saved until you have reviewed the changes.', 'troop_press' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'People are matched by Member ID (BSA ID). New members can be added; names only fill in blank fields.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Registration expiry and status, Safeguarding Youth Training status and expiry, and the auto-renewal opt-out are updated from the report.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'TroopPress\'s Active / Inactive / Alumni status is kept. Where the report disagrees, the difference is shown and you choose whether to change it.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( "Adults' primary email and phone are saved as contacts. Youth contact details are not imported here.", 'troop_press' ); ?></li>
		<li><?php esc_html_e( "Adults' BSA positions become TroopPress adult positions for the current term, using the mapping below.", 'troop_press' ); ?></li>
	</ul>
	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
			?>
			<a href="<?php echo esc_url( trp_msr_page_url( array( 'step' => 'preview' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_msr_upload">
		<?php wp_nonce_field( 'trp_msr_upload' ); ?>
		<p><label for="trp-msr-csv" class="screen-reader-text"><?php esc_html_e( 'Roster Report CSV', 'troop_press' ); ?></label>
			<input type="file" id="trp-msr-csv" name="msr_csv" accept=".csv,text/csv" required></p>
		<?php submit_button( __( 'Upload and Preview', 'troop_press' ) ); ?>
	</form>
	<?php
	$map = trp_msr_position_map();
	if ( $map ) {
		echo '<h2>' . esc_html__( 'BSA position mapping', 'troop_press' ) . '</h2>';
		echo '<p>' . esc_html__( 'How each BSA registration position is recorded in TroopPress. "Ignore" is for registration types and website permissions that are not troop roles.', 'troop_press' ) . '</p>';
		ksort( $map );
		trp_msr_map_form( array_keys( $map ), 'main' );
	}
}

/**
 * The BSA position lookup form.
 *
 * @param string[] $names BSA names to show.
 * @param string   $back  main|preview.
 * @param array    $counts Optional name => number of adults.
 */
function trp_msr_map_form( $names, $back, $counts = array() ) {
	$map       = trp_msr_position_map();
	$defaults  = trp_msr_position_defaults();
	$positions = trp_msr_adult_positions();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_msr_map">
		<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
		<?php wp_nonce_field( 'trp_msr_map' ); ?>
		<table class="widefat striped" style="max-width:820px">
			<thead><tr><th><?php esc_html_e( 'BSA position', 'troop_press' ); ?></th><th><?php esc_html_e( 'Record in TroopPress as', 'troop_press' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $names as $name ) : ?>
				<?php
				if ( array_key_exists( $name, $map ) ) {
					$sel = (string) $map[ $name ];
				} elseif ( isset( $defaults[ $name ] ) && is_array( $defaults[ $name ] ) ) {
					$sel = 'new';
					foreach ( $positions as $pid => $label ) {
						if ( 0 === strpos( $label, $defaults[ $name ][0] ) ) {
							$sel = (string) $pid; // Already exists.
						}
					}
				} else {
					$sel = '0';
				}
				$new_label = isset( $defaults[ $name ] ) && is_array( $defaults[ $name ] ) ? $defaults[ $name ][0] . ( $defaults[ $name ][1] ? ' (' . $defaults[ $name ][1] . ')' : '' ) : $name;
				?>
				<tr>
					<td><?php echo esc_html( $name ); ?>
						<?php if ( isset( $counts[ $name ] ) ) : ?>
							<span class="trp-msr-muted">
							<?php
							/* translators: %d: number of adults */
							echo esc_html( sprintf( _n( '%d adult', '%d adults', $counts[ $name ], 'troop_press' ), $counts[ $name ] ) );
							?>
							</span>
						<?php endif; ?>
					</td>
					<td>
						<select name="map[<?php echo esc_attr( $name ); ?>]" aria-label="<?php echo esc_attr( $name ); ?>">
							<option value="0" <?php selected( $sel, '0' ); ?>><?php esc_html_e( 'Ignore (not a troop role)', 'troop_press' ); ?></option>
							<?php foreach ( $positions as $pid => $label ) : ?>
								<option value="<?php echo (int) $pid; ?>" <?php selected( $sel, (string) $pid ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
							<option value="new" <?php selected( $sel, 'new' ); ?>>
								<?php
								/* translators: %s: position title */
								echo esc_html( sprintf( __( 'New adult position: %s', 'troop_press' ), $new_label ) );
								?>
							</option>
						</select>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php submit_button( __( 'Save Position Mapping', 'troop_press' ), 'secondary' ); ?>
	</form>
	<?php
}

/**
 * Plain-text name for the tables.
 *
 * @param array $p Roster or report row.
 * @return string
 */
function trp_msr_name( $p ) {
	return trp_import_person_label( $p );
}

function trp_msr_value( $field, $value ) {
	if ( null === $value || '' === $value ) {
		return '—';
	}
	if ( in_array( $field, array( 'reg_expires', 'ypt_expires' ), true ) ) {
		return mysql2date( get_option( 'date_format' ), $value );
	}
	if ( 'renew_opt_out' === $field ) {
		return $value ? __( 'Opted out', 'troop_press' ) : __( 'No', 'troop_press' );
	}
	return (string) $value;
}

function trp_msr_render_preview() {
	$pending = get_transient( trp_msr_transient() );
	if ( ! is_array( $pending ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'There is no upload waiting for review. It may have expired after an hour.', 'troop_press' ) . '</p></div>';
		trp_msr_render_upload();
		return;
	}
	$people = $pending['people'];
	$plan   = trp_msr_build_plan( $people );
	$counts = array_count_values( wp_list_pluck( $people, 'member_type' ) );
	$labels = array(
		'reg_expires'          => __( 'Registration expires', 'troop_press' ),
		'reg_status'           => __( 'Registration status', 'troop_press' ),
		'ypt_status'           => __( 'YPT status', 'troop_press' ),
		'ypt_expires'          => __( 'YPT expires', 'troop_press' ),
		'renew_opt_out'        => __( 'Auto-renewal', 'troop_press' ),
		'renew_opt_out_reason' => __( 'Opt-out reason', 'troop_press' ),
	);
	$posl   = trp_msr_adult_positions();
	$who    =function ( $id ) {
		global $wpdb;
		static $cache = array();
		if ( ! isset( $cache[ $id ] ) ) {
			$cache[ $id ] = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, middle_name, last_name, suffix FROM {$wpdb->prefix}trp_roster WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $cache[ $id ] ? trp_msr_name( $cache[ $id ] ) : '#' . $id;
	};
	?>
	<p>
		<?php
		printf(
			/* translators: 1: file name, 2: adults, 3: youth, 4: report date */
			esc_html__( '%1$s: %2$d adults and %3$d youth%4$s. Nothing has been saved yet.', 'troop_press' ),
			'<strong>' . esc_html( $pending['file'] ) . '</strong>',
			isset( $counts['adult'] ) ? (int) $counts['adult'] : 0,
			isset( $counts['youth'] ) ? (int) $counts['youth'] : 0,
			! empty( $pending['meta']['date report generated'] ) ? esc_html( sprintf( /* translators: %s: date */ __( ', report generated %s', 'troop_press' ), $pending['meta']['date report generated'] ) ) : ''
		);
		?>
	</p>

	<?php if ( $plan['unmapped'] ) : ?>
		<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'First, choose how these BSA positions are recorded.', 'troop_press' ); ?></strong>
			<?php esc_html_e( 'They have not been seen before. Your choices are remembered for future imports, and you can change them on the import page.', 'troop_press' ); ?></p></div>
		<?php
		trp_msr_map_form( array_keys( $plan['unmapped'] ), 'preview', $plan['unmapped'] );
		echo '<p><a href="' . esc_url( trp_msr_page_url() ) . '">' . esc_html__( 'Upload a different file', 'troop_press' ) . '</a></p>';
		return;
	endif;
	?>

	<table class="widefat striped trp-msr-sum"><tbody>
		<tr><td><?php esc_html_e( 'New people', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['new'] ); ?></strong></td></tr>
		<?php /* <tr><td><?php esc_html_e( 'Registration or YPT details changed', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['reg'] ); ?></strong></td></tr> */ ?>
		<tr><td><?php esc_html_e( 'Registration details changed', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['reg'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'New Safeguarding Youth dates (saved as training)', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['ypt'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Blank name fields to fill in', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['fill'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Adult emails and phones to add / remove', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['contact']['add'] ) . ' / ' . count( $plan['contact']['remove'] ); ?></strong></td></tr>
		<tr><td>
			<?php
			/* translators: %s: term */
			echo esc_html( sprintf( __( 'Adult positions to add / remove (%s)', 'troop_press' ), trp_term_label( $plan['term'] ) ) );
			?>
		</td><td><strong><?php echo count( $plan['assign'] ) . ' / ' . count( $plan['unassign'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Not active here but in the report (kept unless ticked)', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['reactivate'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Active here but not in the report', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['missing'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Already up to date', 'troop_press' ); ?></td><td><strong><?php echo (int) $plan['unchanged']; ?></strong></td></tr>
	</tbody></table>

	<?php if ( $pending['warnings'] ) : ?>
		<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Notes about the file:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $pending['warnings'] as $w ) : ?>
					<li><?php echo esc_html( $w ); ?></li>
				<?php endforeach; ?>
			</ul></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_msr_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_msr_run' ); ?>

		<?php if ( $plan['new'] ) : ?>
			<h2><?php esc_html_e( 'New people', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'Ticked people are added to the roster as active.', 'troop_press' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th class="check-column"></th><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'Type', 'troop_press' ); ?></th><th><?php esc_html_e( 'Member ID', 'troop_press' ); ?></th><th><?php esc_html_e( 'BSA positions / grade', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['new'] as $bsa => $row ) : ?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" name="add[]" value="<?php echo (int) $bsa; ?>" checked aria-label="<?php echo esc_attr( trp_msr_name( $row ) ); ?>"></th>
						<td><?php echo esc_html( trp_msr_name( $row ) . ( $row['goes_by'] ? ' "' . $row['goes_by'] . '"' : '' ) ); ?></td>
						<td><?php echo esc_html( trp_import_type_label( $row['member_type'] ) ); ?></td>
						<td><?php echo (int) $bsa; ?></td>
						<td><?php echo esc_html( 'youth' === $row['member_type'] ? $row['grade'] : implode( ', ', $row['positions'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['missing'] ) : ?>
			<h2><?php esc_html_e( 'Active here but not in the report', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'TroopPress\'s status is kept: they stay active unless you choose otherwise.', 'troop_press' ); ?></p>
			<p>
				<label for="trp-msr-missing-all"><?php esc_html_e( 'Set all to:', 'troop_press' ); ?></label>
				<select id="trp-msr-missing-all" onchange="if(this.value){document.querySelectorAll('.trp-msr-missing').forEach(function(s){s.value=this.value;},this);}">
					<option value="">—</option>
					<option value="keep"><?php esc_html_e( 'Still active', 'troop_press' ); ?></option>
					<option value="inactive"><?php esc_html_e( 'Mark inactive', 'troop_press' ); ?></option>
					<option value="alumni"><?php esc_html_e( 'Mark alumni', 'troop_press' ); ?></option>
				</select>
			</p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'Type', 'troop_press' ); ?></th><th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th><th><?php esc_html_e( 'Still active?', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['missing'] as $id => $p ) : ?>
					<tr>
						<td><?php echo esc_html( trp_msr_name( $p ) ); ?></td>
						<td><?php echo esc_html( trp_import_type_label( $p['member_type'] ) ); ?></td>
						<td><?php echo esc_html( $p['bsa_id'] ? $p['bsa_id'] : '—' ); ?></td>
						<td><select class="trp-msr-missing" name="missing[<?php echo (int) $id; ?>]" aria-label="<?php echo esc_attr( trp_msr_name( $p ) ); ?>">
							<option value="keep"><?php esc_html_e( 'Still active', 'troop_press' ); ?></option>
							<option value="inactive"><?php esc_html_e( 'Mark inactive', 'troop_press' ); ?></option>
							<option value="alumni"><?php esc_html_e( 'Mark alumni', 'troop_press' ); ?></option>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['reactivate'] || $plan['type'] ) : ?>
			<h2><?php esc_html_e( 'Status and member type', 'troop_press' ); ?></h2>
			<?php if ( $plan['reactivate'] ) : ?>
				<p class="description"><?php esc_html_e( 'Status differences: these people are in the report but not active in TroopPress. TroopPress\'s status is kept unless you tick them to mark them active.', 'troop_press' ); ?></p>
			<?php endif; ?>
			<table class="widefat striped">
				<thead><tr><th class="check-column"></th><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'Change', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['reactivate'] as $id => $p ) : ?>
					<tr>
						<?php /* <th scope="row" class="check-column"><input type="checkbox" name="reactivate[]" value="<?php echo (int) $id; ?>" checked aria-label="<?php echo esc_attr( trp_msr_name( $p ) ); ?>"></th> */ ?>
						<th scope="row" class="check-column"><input type="checkbox" name="reactivate[]" value="<?php echo (int) $id; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Mark %s active', 'troop_press' ), trp_msr_name( $p ) ) ); ?>"></th>
						<td><?php echo esc_html( trp_msr_name( $p ) ); ?></td>
						<td>
							<?php
							$statuses = trp_admin_entities()['roster']['fields']['status']['options'];
							$report   = array_filter(
								array(
									! empty( $p['report_reg_status'] ) ? $p['report_reg_status'] : '',
									! empty( $p['report_reg_expires'] ) ? sprintf( /* translators: %s: date */ __( 'expires %s', 'troop_press' ), trp_msr_value( 'reg_expires', $p['report_reg_expires'] ) ) : '',
								)
							);
							echo esc_html(
								sprintf(
									/* translators: 1: TroopPress status, 2: registration details from the report */
									__( 'TroopPress: %1$s · Report: registered%2$s. Tick to mark active.', 'troop_press' ),
									isset( $statuses[ $p['status'] ] ) ? $statuses[ $p['status'] ] : $p['status'],
									$report ? ' (' . implode( ', ', $report ) . ')' : ''
								)
							);
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $plan['type'] as $id => $t ) : ?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" name="type[]" value="<?php echo (int) $id; ?>" checked aria-label="<?php echo esc_attr( trp_msr_name( $t['person'] ) ); ?>"></th>
						<td><?php echo esc_html( trp_msr_name( $t['person'] ) ); ?></td>
						<td>
							<?php
							/* translators: 1: old type, 2: new type */
							echo esc_html( sprintf( __( 'Change from %1$s to %2$s (registered as %2$s)', 'troop_press' ), trp_import_type_label( $t['person']['member_type'] ), trp_import_type_label( $t['to'] ) ) );
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['unassign'] || $plan['assign'] ) : ?>
			<h2>
				<?php
				/* translators: %s: term */
				echo esc_html( sprintf( __( 'Adult positions, %s', 'troop_press' ), trp_term_label( $plan['term'] ) ) );
				?>
			</h2>
			<?php if ( $plan['unassign'] ) : ?>
				<p><?php esc_html_e( 'No longer registered in these positions: ticked ones are removed from this term.', 'troop_press' ); ?></p>
				<table class="widefat striped">
					<tbody>
					<?php foreach ( $plan['unassign'] as $aid => $u ) : ?>
						<tr>
							<th scope="row" class="check-column"><input type="checkbox" name="unassign[]" value="<?php echo (int) $aid; ?>" checked></th>
							<td><?php echo esc_html( $who( $u[0] ) ); ?></td>
							<td><?php echo esc_html( isset( $posl[ $u[1] ] ) ? $posl[ $u[1] ] : '#' . $u[1] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php if ( $plan['assign'] ) : ?>
				<details style="margin-top:1em"><summary style="cursor:pointer">
					<?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'Positions to add (%d)', 'troop_press' ), count( $plan['assign'] ) ) );
					?>
				</summary>
					<table class="widefat striped" style="margin-top:.5em"><tbody>
					<?php foreach ( $plan['assign'] as $a ) : ?>
						<tr><td><?php echo esc_html( $who( $a[0] ) ); ?></td><td><?php echo esc_html( isset( $posl[ $a[1] ] ) ? $posl[ $a[1] ] : '#' . $a[1] ); ?></td><td class="trp-msr-muted"><?php echo esc_html( $a[2] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				</details>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $plan['reg'] ) : ?>
			<h2><?php esc_html_e( 'Registration and YPT details', 'troop_press' ); ?></h2>
			<details><summary style="cursor:pointer">
				<?php
				/* translators: %d: count */
				echo esc_html( sprintf( _n( '%d person', '%d people', count( $plan['reg'] ), 'troop_press' ), count( $plan['reg'] ) ) );
				?>
			</summary>
				<table class="widefat striped" style="margin-top:.5em"><tbody>
				<?php foreach ( $plan['reg'] as $id => $u ) : ?>
					<tr><td><?php echo esc_html( trp_msr_name( $u['person'] ) ); ?></td><td>
						<?php
						$parts = array();
						foreach ( $u['changes'] as $f => $v ) {
							$parts[] = $labels[ $f ] . ': ' . trp_msr_value( $f, $u['person'][ $f ] ) . ' → ' . trp_msr_value( $f, $v );
						}
						echo esc_html( implode( '; ', $parts ) );
						?>
					</td></tr>
				<?php endforeach; ?>
				</tbody></table>
			</details>
		<?php endif; ?>

		<?php if ( $plan['fill'] || $plan['contact']['add'] || $plan['contact']['remove'] ) : ?>
			<h2><?php esc_html_e( 'Names and contact details', 'troop_press' ); ?></h2>
			<details><summary style="cursor:pointer"><?php esc_html_e( 'Show', 'troop_press' ); ?></summary>
				<table class="widefat striped" style="margin-top:.5em"><tbody>
				<?php foreach ( $plan['fill'] as $id => $u ) : ?>
					<tr><td><?php echo esc_html( trp_msr_name( $u['person'] ) ); ?></td><td>
						<?php
						$parts = array();
						foreach ( $u['changes'] as $f => $v ) {
							$parts[] = $f . ': ' . $v;
						}
						/* translators: %s: fields */
						echo esc_html( sprintf( __( 'Fill in %s', 'troop_press' ), implode( '; ', $parts ) ) );
						?>
					</td></tr>
				<?php endforeach; ?>
				<?php foreach ( $plan['contact']['add'] as $c ) : ?>
					<tr><td><?php echo esc_html( $who( $c[0] ) ); ?></td><td><?php echo esc_html( sprintf( /* translators: 1: email or phone, 2: value */ __( 'Add %1$s %2$s', 'troop_press' ), $c[1], $c[2] ) ); ?></td></tr>
				<?php endforeach; ?>
				<?php foreach ( $plan['contact']['remove'] as $c ) : ?>
					<tr><td><?php echo esc_html( $who( (int) $c['roster_id'] ) ); ?></td><td><?php echo esc_html( sprintf( /* translators: 1: email or phone, 2: value */ __( 'Remove %1$s %2$s (no longer in the report)', 'troop_press' ), $c['type'], $c['value'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			</details>
		<?php endif; ?>

		<p class="submit">
			<?php submit_button( __( 'Import', 'troop_press' ), 'primary', 'submit', false ); ?>
			<a href="<?php echo esc_url( trp_msr_page_url() ); ?>" class="button"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a>
		</p>
	</form>
	<?php
}

function trp_msr_render_done() {
	$key    = 'trp_msr_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		trp_msr_render_upload();
		return;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d person added.', '%d people added.', $result['added'], 'troop_press' ), $result['added'] ),
		/* translators: %d: count */
		// sprintf( _n( '%d person had registration or YPT details updated.', '%d people had registration or YPT details updated.', $result['reg'], 'troop_press' ), $result['reg'] ),
		sprintf( _n( '%d person had registration details updated.', '%d people had registration details updated.', $result['reg'], 'troop_press' ), $result['reg'] ),
		/* translators: %d: count */
		sprintf( _n( '%d Safeguarding Youth date saved as training.', '%d Safeguarding Youth dates saved as training.', isset( $result['ypt'] ) ? $result['ypt'] : 0, 'troop_press' ), isset( $result['ypt'] ) ? $result['ypt'] : 0 ),
		/* translators: %d: count */
		sprintf( _n( '%d person had blank names filled in.', '%d people had blank names filled in.', $result['filled'], 'troop_press' ), $result['filled'] ),
		/* translators: %d: count */
		sprintf( _n( '%d email or phone added or removed.', '%d emails or phones added or removed.', $result['contacts'], 'troop_press' ), $result['contacts'] ),
		/* translators: 1: added, 2: removed */
		sprintf( __( 'Adult positions this term: %1$d added, %2$d removed.', 'troop_press' ), $result['assigned'], $result['unassigned'] ),
		/* translators: 1: reactivated, 2: deactivated, 3: type changes */
		sprintf( __( 'Status: %1$d marked active, %2$d marked inactive or alumni, %3$d member types changed.', 'troop_press' ), $result['reactivated'], $result['deactivated'], $result['type'] ),
	);
	?>
	<div class="notice <?php echo $result['errors'] ? 'notice-warning' : 'notice-success'; ?>">
		<p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'Imported %s.', 'troop_press' ), '<strong>' . esc_html( $result['file'] ) . '</strong>' );
			?>
		</p>
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( array_merge( $lines, $result['errors'] ) as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<p>
		<a href="<?php echo esc_url( trp_admin_url( 'roster' ) ); ?>" class="button button-primary"><?php esc_html_e( 'View Roster', 'troop_press' ); ?></a>
		<a href="<?php echo esc_url( trp_imports_url() ); ?>" class="button"><?php esc_html_e( 'Back to Import', 'troop_press' ); ?></a>
	</p>
	<?php
}
