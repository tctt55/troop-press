<?php
/**
 * Eagles (1.18.0): one table for the Eagle Tracker (Life scouts working on
 * Eagle) and the Eagles' Nest (every Eagle the troop has had).
 *
 *   trp_eagles  One row per person, linked to the roster (roster_id).
 *               1.23.0: the person's names, date of birth, BSA ID, school and
 *               class are read from the roster (joined, not copied), and the
 *               Life / Eagle board dates from the rank history when the
 *               person has a BSA ID. Eagles from before TroopPress are added
 *               to the roster as alumni (trp_eagle_link_all()).
 *               This table keeps the Eagle-only facts: project approvals,
 *               SMC, application, COH, photo, notes, unit; and the board
 *               dates only for people with no BSA ID (no rank history).
 *               Its old name / school columns now only hold what an import
 *               or the Add form brought in, until the row is linked.
 *               Status is worked out from the milestones.
 *
 * Who can see it: TroopPress admins, and anyone with the trp_eagles
 * capability (the "Eagle Coordinator" role). It holds youth dates of birth
 * and emails, so TroopPress Viewers do not get it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Capability for the Eagle Tracker (admins get it automatically). */
define( 'TRP_EAGLE_CAP', 'trp_eagles' );

/** Rank numbers for Life and Eagle in trp_ranks. */
define( 'TRP_RANK_LIFE', 6 );
define( 'TRP_RANK_EAGLE', 7 );

function trp_eagles_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_eagles';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_eagle_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_eagles_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned DEFAULT NULL,
  legacy_id int(11) DEFAULT NULL,
  bsa_id int(11) DEFAULT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  middle_name varchar(100) DEFAULT NULL,
  last_name varchar(100) NOT NULL DEFAULT '',
  suffix varchar(15) DEFAULT NULL,
  goes_by varchar(45) DEFAULT NULL,
  dob date DEFAULT NULL,
  high_school varchar(150) DEFAULT NULL,
  hs_class smallint(5) unsigned DEFAULT NULL,
  unit varchar(50) DEFAULT NULL,
  life_bor date DEFAULT NULL,
  project_t55 date DEFAULT NULL,
  project_district date DEFAULT NULL,
  smc_date date DEFAULT NULL,
  app_received date DEFAULT NULL,
  app_submitted date DEFAULT NULL,
  project_t55_done tinyint(1) NOT NULL DEFAULT 0,
  project_district_done tinyint(1) NOT NULL DEFAULT 0,
  smc_done tinyint(1) NOT NULL DEFAULT 0,
  app_received_done tinyint(1) NOT NULL DEFAULT 0,
  app_submitted_done tinyint(1) NOT NULL DEFAULT 0,
  eagle_bor date DEFAULT NULL,
  eagle_year smallint(5) unsigned DEFAULT NULL,
  coh_date date DEFAULT NULL,
  skip_coh tinyint(1) NOT NULL DEFAULT 0,
  have_portrait tinyint(1) NOT NULL DEFAULT 0,
  life_for_life tinyint(1) NOT NULL DEFAULT 0,
  nest_private tinyint(1) NOT NULL DEFAULT 0,
  archived tinyint(1) DEFAULT NULL,
  photo_id bigint(20) unsigned DEFAULT NULL,
  photo_url varchar(255) DEFAULT NULL,
  deceased varchar(10) DEFAULT NULL,
  notes text,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY roster_id (roster_id),
  KEY legacy_id (legacy_id),
  KEY bsa_id (bsa_id),
  KEY eagle_bor (eagle_bor)
) {$charset};"
	);
}

/* ----- Who can see it ----- */

/** The Eagle Coordinator role: a basic user who can use the Eagle Tracker. */
function trp_add_eagle_role() {
	if ( ! get_role( 'trp_eagle_coordinator' ) ) {
		add_role(
			'trp_eagle_coordinator',
			__( 'Eagle Coordinator', 'troop_press' ),
			array(
				'read'        => true,
				TRP_EAGLE_CAP => true,
			)
		);
	}
}
add_action( 'init', 'trp_add_eagle_role' );

/**
 * TroopPress admins can always use the tracker.
 *
 * @param array $allcaps Capabilities the user has.
 * @return array
 */
function trp_eagle_grant_admins( $allcaps ) {
	if ( ! empty( $allcaps[ trp_admin_capability() ] ) ) {
		$allcaps[ TRP_EAGLE_CAP ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'trp_eagle_grant_admins' );

/** @return bool */
function trp_can_eagles() {
	// return current_user_can( TRP_EAGLE_CAP ); (permissions by position, 1.24.0)
	return trp_can( 'eagles', 'view' );
}

/* ----- Status ----- */

/**
 * The steps, as numbered on the old spreadsheet.
 *
 * @return array number => label
 */
function trp_eagle_statuses() {
	// Eagle SMC added as 3 and the later steps renumbered (0.4.25); the old
	// spreadsheet had 6 Awarded, 5 BOR, 4 Submitted, 3 Received.
	return array(
		7  => __( 'Awarded Eagle', 'troop_press' ),
		6  => __( 'Eagle BOR completed', 'troop_press' ),
		5  => __( 'Application submitted', 'troop_press' ),
		4  => __( 'Application received by T55', 'troop_press' ),
		3  => __( 'Eagle SMC completed', 'troop_press' ),
		2  => __( 'Project approved by District', 'troop_press' ),
		1  => __( 'Project approved by T55', 'troop_press' ),
		0  => __( 'Life Scout', 'troop_press' ),
		-1 => __( 'Life for Life', 'troop_press' ),
	);
}

/** @return string Today, Y-m-d, site time. */
function trp_eagle_today() {
	return current_time( 'Y-m-d' );
}

/**
 * Is this row an Eagle (board passed, or a year on record)?
 *
 * @param array $e Eagle row.
 * @return bool
 */
function trp_eagle_is_eagle( $e ) {
	return ! empty( $e['eagle_bor'] ) || ! empty( $e['eagle_year'] );
}

/**
 * Did they make Eagle long enough ago that a missing COH date just means it
 * was never recorded? Board date (else Eagle year) over 2 years back.
 *
 * @param array $e Eagle row.
 * @return bool
 */
function trp_eagle_is_long_ago( $e ) {
	$years  = (int) apply_filters( 'trp_eagle_coh_wait_years', 2 );
	$cutoff = gmdate( 'Y-m-d', strtotime( trp_eagle_today() . ' -' . $years . ' years UTC' ) );
	if ( ! empty( $e['eagle_bor'] ) && '0000-00-00' !== $e['eagle_bor'] ) {
		return $e['eagle_bor'] < $cutoff;
	}
	// Year only: count from the end of that year.
	return ! empty( $e['eagle_year'] ) && (int) $e['eagle_year'] . '-12-31' < $cutoff;
}

/**
 * Status number, from the furthest milestone reached. An Eagle counts as
 * awarded once the Court of Honor has happened or when the COH is skipped.
 * With no COH date, someone not a current roster scout counts as awarded only
 * if they made Eagle over 2 years ago (Eagles from before TroopPress).
 *
 * @param array $e Eagle row (with roster_status from trp_eagle_rows()).
 * @return int
 */
function trp_eagle_status( $e ) {
	if ( ! empty( $e['life_for_life'] ) ) {
		return -1;
	}
	if ( trp_eagle_is_eagle( $e ) ) {
		// $current = ! empty( $e['roster_id'] ) && isset( $e['roster_status'] ) && 'active' === $e['roster_status'];
		// A current scout: active youth (an adult leader who is an Eagle is not waiting for a COH).
		$current = ! empty( $e['roster_id'] ) && isset( $e['roster_status'] ) && 'active' === $e['roster_status'] && ( ! isset( $e['roster_type'] ) || 'youth' === $e['roster_type'] );
		// if ( ( $e['coh_date'] && $e['coh_date'] <= trp_eagle_today() ) || ! empty( $e['skip_coh'] ) || ! $current ) {
		// Scouts who age out (inactive or alumni) still wait for their COH (0.4.24):
		// a COH still to come is never awarded yet, and with no COH date only an
		// Eagle from long enough ago (before TroopPress) counts as awarded.
		if ( ! empty( $e['skip_coh'] ) || ( $e['coh_date'] && $e['coh_date'] <= trp_eagle_today() ) || ( ! $e['coh_date'] && ! $current && trp_eagle_is_long_ago( $e ) ) ) {
			// return 6;
			return 7;
		}
		// return 5;
		return 6;
	}
	// foreach ( array( 'app_submitted' => 4, 'app_received' => 3, 'project_district' => 2, 'project_t55' => 1 ) as $field => $n ) {
	foreach ( array( 'app_submitted' => 5, 'app_received' => 4, 'smc_date' => 3, 'project_district' => 2, 'project_t55' => 1 ) as $field => $n ) {
		// if ( ! empty( $e[ $field ] ) ) {
		if ( trp_eagle_step_done( $e, $field ) ) {
			return $n;
		}
	}
	return 0;
}

/**
 * The steps between Life and the Eagle board that can be marked done
 * without a date ("done, no date"): field => label, short label, flag column.
 *
 * @return array[]
 */
function trp_eagle_steps() {
	return array(
		'project_t55'      => array( __( 'Project approved by T55', 'troop_press' ), __( 'T55', 'troop_press' ), 'project_t55_done' ),
		'project_district' => array( __( 'Project approved by District', 'troop_press' ), __( 'District', 'troop_press' ), 'project_district_done' ),
		'smc_date'         => array( __( 'Eagle SMC', 'troop_press' ), __( 'SMC', 'troop_press' ), 'smc_done' ),
		'app_received'     => array( __( 'Application received by T55 Eagle Coordinator', 'troop_press' ), __( 'App received', 'troop_press' ), 'app_received_done' ),
		'app_submitted'    => array( __( 'Application submitted', 'troop_press' ), __( 'App submitted', 'troop_press' ), 'app_submitted_done' ),
	);
}

/**
 * Is a milestone done: a date, or (for the steps) "done, no date"?
 *
 * @param array  $e     Eagle row.
 * @param string $field Date field.
 * @return bool
 */
function trp_eagle_step_done( $e, $field ) {
	if ( ! empty( $e[ $field ] ) && '0000-00-00' !== $e[ $field ] ) {
		return true;
	}
	$steps = trp_eagle_steps();
	return isset( $steps[ $field ] ) && ! empty( $e[ $steps[ $field ][2] ] );
}

/**
 * Archived: set by hand (archived 1 or 0), or automatically on June 1 of
 * the HS class year (graduation). With no class year on record: active.
 * Eagles not linked to the roster (before TroopPress) are always archived.
 *
 * @param array $e      Eagle row.
 * @param int   $status From trp_eagle_status().
 * @return bool
 */
function trp_eagle_archived( $e, $status ) {
	if ( null !== $e['archived'] && '' !== $e['archived'] ) {
		return (bool) (int) $e['archived'];
	}
	// Eagles from before TroopPress (not linked to the roster).
	if ( empty( $e['roster_id'] ) ) {
		return true;
	}
	// Retired: roster status no longer archives (graduation does).
	// if ( ! isset( $e['roster_status'] ) || 'active' !== $e['roster_status'] ) {
	// 	return true;
	// }
	// Archived on graduating from high school: June 1 of the class year.
	if ( ! empty( $e['hs_class'] ) ) {
		return trp_eagle_today() >= trp_eagle_grad_date( $e['hs_class'] );
	}
	// No class year, and on the roster as an alumnus or an adult (e.g. an
	// Eagle from before TroopPress, 1.23.0): archived, as unlinked rows were.
	if ( ( isset( $e['roster_status'] ) && 'alumni' === $e['roster_status'] ) || ( isset( $e['roster_type'] ) && $e['roster_type'] && 'youth' !== $e['roster_type'] ) ) {
		return true;
	}
	// No class year on record: stays active until one is set.
	// return 6 === $status || -1 === $status;
	return false;
}

/**
 * When a class graduates (archive date): June 1 of the class year.
 *
 * @param int $year HS class year.
 * @return string Y-m-d
 */
function trp_eagle_grad_date( $year ) {
	return sprintf( '%04d-%s', (int) $year, apply_filters( 'trp_eagle_grad_month_day', '06-01' ) );
}

/**
 * The most recent milestone date (for "Last action" sorting).
 *
 * @param array $e Eagle row.
 * @return string Y-m-d or ''.
 */
function trp_eagle_last_action( $e ) {
	$dates = array();
	foreach ( trp_eagle_date_fields() as $field => $label ) {
		if ( ! empty( $e[ $field ] ) && $e[ $field ] <= trp_eagle_today() ) {
			$dates[] = $e[ $field ];
		}
	}
	return $dates ? max( $dates ) : '';
}

/**
 * Milestone dates, in order.
 *
 * @return array field => label
 */
function trp_eagle_date_fields() {
	return array(
		'life_bor'         => __( 'Life BOR', 'troop_press' ),
		'project_t55'      => __( 'Project approved by T55', 'troop_press' ),
		'project_district' => __( 'Project approved by District', 'troop_press' ),
		'smc_date'         => __( 'Eagle SMC', 'troop_press' ),
		'app_received'     => __( 'Application received by T55 Eagle Coordinator', 'troop_press' ),
		'app_submitted'    => __( 'Application submitted', 'troop_press' ),
		'eagle_bor'        => __( 'Eagle BOR', 'troop_press' ),
		'coh_date'         => __( 'Eagle COH', 'troop_press' ),
	);
}

/* ----- Names, photos ----- */

/**
 * "First Middle Last Suffix".
 *
 * @param array $e Eagle row.
 * @return string
 */
function trp_eagle_full_name( $e ) {
	return trim( preg_replace( '/\s+/', ' ', implode( ' ', array( $e['first_name'], $e['middle_name'], $e['last_name'], $e['suffix'] ) ) ) );
}

/**
 * Photo URL, or ''.
 *
 * @param array  $e    Eagle row.
 * @param string $size Image size for uploaded photos.
 * @return string
 */
function trp_eagle_photo( $e, $size = 'thumbnail' ) {
	if ( ! empty( $e['photo_id'] ) ) {
		$url = wp_get_attachment_image_url( (int) $e['photo_id'], $size );
		if ( $url ) {
			return $url;
		}
	}
	return ! empty( $e['photo_url'] ) ? $e['photo_url'] : '';
}

/**
 * Name for an Eagle with Eagle privacy on: first name and last initial,
 * e.g. "Mason L.".
 *
 * @param array $e Eagle row.
 * @return string
 */
function trp_eagles_private_name( $e ) {
	$first = trim( (string) $e['first_name'] );
	$last  = trim( (string) $e['last_name'] );
	return trim( $first . ( '' !== $last ? ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.' : '' ) );
}

/**
 * The picture shown on the Eagles' Nest when an Eagle has no photo, or has
 * Eagle privacy on (Settings > Eagle Tracker). '' when none is set.
 *
 * @param string $size Image size.
 * @return string
 */
function trp_eagle_default_photo( $size = 'medium' ) {
	$id  = (int) trp_get_setting( 'eagle_default_photo' );
	$url = $id ? wp_get_attachment_image_url( $id, $size ) : '';
	return $url ? $url : '';
}

/**
 * Folder under uploads for portraits (Settings), e.g. "eagles".
 *
 * @return string
 */
function trp_eagle_photo_folder() {
	$folder = (string) trp_get_setting( 'eagle_photo_folder' );
	return '' === $folder ? 'eagles' : $folder;
}

/* ----- Matching rows to the roster ----- */

/**
 * Lower-case letters and digits only, for comparing names.
 *
 * @param string|null $s Name.
 * @return string
 */
function trp_eagle_key( $s ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) );
}

/**
 * Could this Eagle row and this roster scout be the same person? The BSA ID
 * decides when both have one. Otherwise the last name and a first name (or
 * "goes by") must match, plus something that ties them in time: the same
 * date of birth or Eagle date, or an Eagle year the scout could have reached.
 *
 * @param array $e Eagle row.
 * @param array $r Roster row, with eagle (date) from the rank history.
 * @return bool
 */
function trp_eagle_same_person( $e, $r ) {
	if ( ! empty( $e['bsa_id'] ) && ! empty( $r['bsa_id'] ) ) {
		return (int) $e['bsa_id'] === (int) $r['bsa_id'];
	}
	if ( trp_eagle_key( $e['last_name'] ) !== trp_eagle_key( $r['last_name'] ) || '' === trp_eagle_key( $e['last_name'] ) ) {
		return false;
	}
	$a = array_filter( array( trp_eagle_key( $e['first_name'] ), trp_eagle_key( $e['goes_by'] ) ) );
	$b = array_filter( array( trp_eagle_key( $r['first_name'] ), trp_eagle_key( $r['goes_by'] ) ) );
	if ( ! array_intersect( $a, $b ) ) {
		return false;
	}
	if ( ! empty( $e['dob'] ) && ! empty( $r['dob'] ) ) {
		return $e['dob'] === $r['dob'];
	}
	if ( ! empty( $e['eagle_bor'] ) && ! empty( $r['eagle'] ) ) {
		return $e['eagle_bor'] === $r['eagle'];
	}
	$year = ! empty( $e['eagle_bor'] ) ? (int) substr( $e['eagle_bor'], 0, 4 ) : (int) $e['eagle_year'];
	if ( ! $year ) {
		return true; // A Life scout row with nothing else to go on.
	}
	if ( ! empty( $r['dob'] ) ) {
		return $year >= (int) substr( $r['dob'], 0, 4 ) + 11 && $year <= (int) substr( $r['dob'], 0, 4 ) + 19;
	}
	if ( ! empty( $r['date_joined'] ) && '0000-00-00' !== $r['date_joined'] ) {
		return $year >= (int) substr( $r['date_joined'], 0, 4 );
	}
	return false;
}

/**
 * Youth on the roster, with their Life and Eagle board dates.
 *
 * @param bool $life_only Only scouts who have reached Life.
 * @param bool $any_type  Adults too (an Eagle may now be a leader).
 * @return array roster id => row (with life, eagle)
 */
function trp_eagle_roster( $life_only = true, $any_type = false ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$sql  = "SELECT r.id, r.member_type, r.status, r.bsa_id, r.first_name, r.middle_name, r.last_name, r.suffix, r.goes_by, r.dob, r.school, r.grad_year, r.date_joined, r.wp_user_id,
		MAX(s.rank_level) AS top_rank,
		MAX(CASE WHEN s.rank_level = %d THEN s.rank_date END) AS life,
		MAX(CASE WHEN s.rank_level = %d THEN s.rank_date END) AS eagle
		FROM {$P}trp_roster r LEFT JOIN {$P}trp_scout_ranks s ON s.bsa_id = r.bsa_id AND r.bsa_id IS NOT NULL
		WHERE " . ( $any_type ? '1 = 1' : "r.member_type = 'youth'" ) . ' GROUP BY r.id' . ( $life_only ? ' HAVING top_rank >= %d' : '' );
	$args = $life_only ? array( TRP_RANK_LIFE, TRP_RANK_EAGLE, TRP_RANK_LIFE ) : array( TRP_RANK_LIFE, TRP_RANK_EAGLE );
	$out  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out[ (int) $row['id'] ] = $row;
	}
	return $out;
}

/**
 * Bring the table up to date with the roster:
 *  - every youth who has reached Life gets a row, linked to an existing
 *    unlinked row when it is clearly the same person (e.g. imported);
 *  - (before 1.23.0: linked rows took copies of the roster's names, date of
 *    birth, school, class, BSA ID and board dates. Now they are joined.)
 *  - board dates kept here for someone who now has a BSA ID move to the
 *    rank history (trp_eagle_move_board_dates()).
 *
 * @return int Rows added or changed.
 */
function trp_eagle_sync() {
	global $wpdb;
	$table   = trp_eagles_table();
	$roster  = trp_eagle_roster( true );
	$rows    = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$linked  = array();
	$loose   = array();
	foreach ( (array) $rows as $row ) {
		if ( $row['roster_id'] ) {
			$linked[ (int) $row['roster_id'] ] = $row;
		} else {
			$loose[ (int) $row['id'] ] = $row;
		}
	}
	// Linked rows whose scout is no longer Life+ in the rank history still sync.
	$missing = array_diff( array_keys( $linked ), array_keys( $roster ) );
	if ( $missing ) {
		$all = trp_eagle_roster( false );
		foreach ( $missing as $rid ) {
			if ( isset( $all[ $rid ] ) ) {
				$roster[ $rid ] = $all[ $rid ];
			}
		}
	}

	$changed = 0;
	$now     = current_time( 'mysql', true );
	foreach ( $roster as $rid => $r ) {
		if ( ! isset( $linked[ $rid ] ) ) {
			$match = array();
			foreach ( $loose as $id => $e ) {
				if ( trp_eagle_same_person( $e, $r ) ) {
					$match[] = $id;
				}
			}
			if ( 1 === count( $match ) ) {
				$e = $loose[ $match[0] ];
				unset( $loose[ $match[0] ] );
			} elseif ( (int) $r['top_rank'] >= TRP_RANK_LIFE ) {
				$wpdb->insert(
					$table,
					array(
						'roster_id'  => $rid,
						// 'first_name' => $r['first_name'], Names are read from the roster (1.23.0).
						// 'last_name'  => $r['last_name'],
						'unit'       => trp_eagle_default_unit(),
						'created_at' => $now,
					)
				);
				$e = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $wpdb->insert_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				++$changed;
			} else {
				continue;
			}
		} else {
			$e = $linked[ $rid ];
		}
		$set = array( 'roster_id' => $rid );
		/*
		Copies retired in 1.23.0 (the roster and rank history are joined instead):
		$map = array(
			'bsa_id'      => 'bsa_id',
			'first_name'  => 'first_name',
			'middle_name' => 'middle_name',
			'last_name'   => 'last_name',
			'suffix'      => 'suffix',
			'goes_by'     => 'goes_by',
			'dob'         => 'dob',
			'high_school' => 'school',
			'hs_class'    => 'grad_year',
			'life_bor'    => 'life',
			'eagle_bor'   => 'eagle',
		);
		foreach ( $map as $col => $from ) {
			$v = isset( $r[ $from ] ) ? $r[ $from ] : null;
			if ( null !== $v && '' !== $v && '0000-00-00' !== $v && (string) $v !== (string) $e[ $col ] ) {
				$set[ $col ] = $v;
			}
		}
		$bor = isset( $set['eagle_bor'] ) ? $set['eagle_bor'] : $e['eagle_bor'];
		if ( $bor && (int) substr( $bor, 0, 4 ) !== (int) $e['eagle_year'] ) {
			$set['eagle_year'] = (int) substr( $bor, 0, 4 );
		}
		*/
		if ( (int) $e['roster_id'] !== $rid ) {
			$set['updated_at'] = $now;
			$wpdb->update( $table, $set, array( 'id' => (int) $e['id'] ) );
			++$changed;
		}
	}
	return $changed + trp_eagle_move_board_dates();
}

/**
 * Life / Eagle board dates kept on Eagle rows whose roster person has a BSA
 * ID belong in the rank history: add them there when it has none (the rank
 * history wins when it has one), then clear the copy here.
 *
 * @return int Rows changed.
 */
function trp_eagle_move_board_dates() {
	global $wpdb;
	$P     = $wpdb->prefix;
	$table = trp_eagles_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows    = $wpdb->get_results( "SELECT e.id, e.life_bor, e.eagle_bor, r.bsa_id FROM {$table} e JOIN {$P}trp_roster r ON r.id = e.roster_id WHERE r.bsa_id IS NOT NULL AND r.bsa_id > 0 AND ( e.life_bor IS NOT NULL OR e.eagle_bor IS NOT NULL )", ARRAY_A );
	$changed = 0;
	foreach ( (array) $rows as $row ) {
		foreach ( array( 'life_bor' => TRP_RANK_LIFE, 'eagle_bor' => TRP_RANK_EAGLE ) as $k => $level ) {
			if ( empty( $row[ $k ] ) || '0000-00-00' === $row[ $k ] ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$have = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$P}trp_scout_ranks WHERE bsa_id = %d AND rank_level = %d", $row['bsa_id'], $level ) );
			if ( ! $have ) {
				$wpdb->insert(
					$P . 'trp_scout_ranks',
					array(
						'bsa_id'     => (int) $row['bsa_id'],
						'rank_level' => $level,
						'rank_date'  => $row[ $k ],
					),
					array( '%d', '%d', '%s' )
				);
			}
		}
		$wpdb->update(
			$table,
			array(
				'life_bor'  => null,
				'eagle_bor' => null,
			),
			array( 'id' => (int) $row['id'] )
		);
		++$changed;
	}
	if ( $changed ) {
		delete_transient( 'trp_rank_medians' );
	}
	return $changed;
}

/**
 * Save a Life or Eagle board date (or clear it, with null): into the rank
 * history when the roster person has a BSA ID, else on the Eagle row.
 *
 * @param array       $e    Eagle row (from trp_eagle_row()).
 * @param string      $k    life_bor or eagle_bor.
 * @param string|null $date Y-m-d or null.
 * @param bool        $year Also set the Eagle year from the date (cleared with it).
 */
function trp_eagle_set_board( $e, $k, $date, $year = true ) {
	global $wpdb;
	$level = 'life_bor' === $k ? TRP_RANK_LIFE : TRP_RANK_EAGLE;
	$bsa   = ! empty( $e['roster_id'] ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT bsa_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $e['roster_id'] ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$set   = array( 'updated_at' => current_time( 'mysql', true ) );
	if ( $bsa ) {
		if ( $date ) {
			$wpdb->replace(
				$wpdb->prefix . 'trp_scout_ranks',
				array(
					'bsa_id'     => $bsa,
					'rank_level' => $level,
					'rank_date'  => $date,
				),
				array( '%d', '%d', '%s' )
			);
		} else {
			$wpdb->delete(
				$wpdb->prefix . 'trp_scout_ranks',
				array(
					'bsa_id'     => $bsa,
					'rank_level' => $level,
				),
				array( '%d', '%d' )
			);
		}
		delete_transient( 'trp_rank_medians' );
		$set[ $k ] = null;
	} else {
		$set[ $k ] = $date;
	}
	if ( 'eagle_bor' === $k && $year ) {
		$set['eagle_year'] = $date ? (int) substr( $date, 0, 4 ) : null; // A cleared board date is no longer an Eagle.
	}
	$wpdb->update( trp_eagles_table(), $set, array( 'id' => (int) $e['id'] ) );
}

/**
 * A roster person's Eagle Tracker row (id and board dates), or null.
 *
 * @param int $roster_id Roster person.
 * @return array|null id, life_bor, eagle_bor, eagle_year.
 */
function trp_eagle_for_roster( $roster_id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, life_bor, eagle_bor, eagle_year FROM ' . trp_eagles_table() . ' WHERE roster_id = %d', $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $row ? $row : null;
}

/**
 * Life / Eagle kept on the Eagle row (people with no BSA ID, or an Eagle year
 * with no board date), for ranks the rank history does not have. Read, not
 * copied: the rank history stays keyed by BSA ID.
 *
 * @param int   $roster_id Roster person.
 * @param int[] $have      Rank levels already in their rank history.
 * @return array[] rank_level, rank_date (Y-m-d or null), year (int or null), eagle_id; highest first.
 */
function trp_eagle_board_ranks( $roster_id, $have = array() ) {
	$e = trp_eagle_for_roster( $roster_id );
	if ( ! $e ) {
		return array();
	}
	$out = array();
	if ( ! in_array( TRP_RANK_EAGLE, $have, true ) && ( $e['eagle_bor'] || $e['eagle_year'] ) ) {
		$out[] = array(
			'rank_level' => TRP_RANK_EAGLE,
			'rank_date'  => $e['eagle_bor'] ? $e['eagle_bor'] : null,
			'year'       => $e['eagle_year'] ? (int) $e['eagle_year'] : null,
			'eagle_id'   => (int) $e['id'],
		);
	}
	if ( ! in_array( TRP_RANK_LIFE, $have, true ) && $e['life_bor'] ) {
		$out[] = array(
			'rank_level' => TRP_RANK_LIFE,
			'rank_date'  => $e['life_bor'],
			'year'       => null,
			'eagle_id'   => (int) $e['id'],
		);
	}
	return $out;
}

/**
 * Fill blanks on a roster person from what an import or the Add form gave
 * for them. Never overwrites what the roster has.
 *
 * @param int   $rid  Roster ID.
 * @param array $vals Eagle-row style keys: bsa_id, middle_name, suffix, goes_by, dob, high_school, hs_class.
 * @return bool Changed.
 */
function trp_eagle_fill_roster( $rid, $vals ) {
	global $wpdb;
	$roster = $wpdb->prefix . 'trp_roster';
	$r      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$roster} WHERE id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $r ) {
		return false;
	}
	$map = array(
		'bsa_id'      => 'bsa_id',
		'middle_name' => 'middle_name',
		'suffix'      => 'suffix',
		'goes_by'     => 'goes_by',
		'dob'         => 'dob',
		'high_school' => 'school',
		'hs_class'    => 'grad_year',
	);
	$set = array();
	foreach ( $map as $from => $col ) {
		$v = isset( $vals[ $from ] ) ? $vals[ $from ] : null;
		$have = $r[ $col ];
		if ( null === $v || '' === $v || '0000-00-00' === $v || ( null !== $have && '' !== $have && '0' !== (string) $have && '0000-00-00' !== $have ) ) {
			continue;
		}
		if ( 'bsa_id' === $col ) {
			$v = (int) $v;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $v || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE bsa_id = %d", $v ) ) ) {
				continue; // Already someone else's (the BSA ID is unique).
			}
		}
		$set[ $col ] = $v;
	}
	if ( ! $set ) {
		return false;
	}
	$set['updated_at'] = current_time( 'mysql', true );
	return (bool) $wpdb->update( $roster, $set, array( 'id' => (int) $rid ) );
}

/**
 * Link every Eagle row that has no roster person: to the one roster person
 * (youth or adult) it clearly matches, else to a new roster person added as
 * a youth alumnus. Blanks on the roster are filled from the row.
 *
 * @param int[]|null $only Only these Eagle row IDs (null: all unlinked).
 * @return array matched, created
 */
function trp_eagle_link_all( $only = null ) {
	global $wpdb;
	$table  = trp_eagles_table();
	$roster = $wpdb->prefix . 'trp_roster';
	$out    = array(
		'matched' => 0,
		'created' => 0,
	);
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$loose = $wpdb->get_results( "SELECT * FROM {$table} WHERE roster_id IS NULL OR roster_id = 0 ORDER BY id", ARRAY_A );
	if ( null !== $only ) {
		$only  = array_map( 'intval', (array) $only );
		$loose = array_filter(
			(array) $loose,
			function ( $row ) use ( $only ) {
				return in_array( (int) $row['id'], $only, true );
			}
		);
	}
	if ( ! $loose ) {
		return $out;
	}
	$people = trp_eagle_roster( false, true );
	$taken  = array_flip( array_map( 'intval', $wpdb->get_col( "SELECT roster_id FROM {$table} WHERE roster_id > 0" ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$now    = current_time( 'mysql', true );

	// Candidates by last name and by BSA ID (trp_eagle_same_person() needs one
	// of them to agree), so hundreds of rows are not each compared with everyone.
	$by_last = array();
	$by_bsa  = array();
	foreach ( $people as $rid => $r ) {
		$by_last[ trp_eagle_key( $r['last_name'] ) ][] = $rid;
		if ( ! empty( $r['bsa_id'] ) ) {
			$by_bsa[ (int) $r['bsa_id'] ][] = $rid;
		}
	}
	// One clear match each way, as the import does.
	$pairs = array();
	foreach ( $loose as $row ) {
		$cands = isset( $by_last[ trp_eagle_key( $row['last_name'] ) ] ) ? $by_last[ trp_eagle_key( $row['last_name'] ) ] : array();
		if ( ! empty( $row['bsa_id'] ) && isset( $by_bsa[ (int) $row['bsa_id'] ] ) ) {
			$cands = array_merge( $cands, $by_bsa[ (int) $row['bsa_id'] ] );
		}
		// foreach ( $people as $rid => $r ) {
		foreach ( array_unique( $cands ) as $rid ) {
			$r = $people[ $rid ];
			if ( ! isset( $taken[ $rid ] ) && trp_eagle_same_person( $row, $r ) ) {
				$pairs[ (int) $row['id'] ][] = $rid;
			}
		}
	}
	$claims = array();
	foreach ( $pairs as $id => $rids ) {
		if ( 1 === count( $rids ) ) {
			$claims[ $rids[0] ][] = $id;
		}
	}
	$link = array();
	foreach ( $claims as $rid => $ids ) {
		if ( 1 === count( $ids ) ) {
			$link[ $ids[0] ] = $rid;
		}
	}

	foreach ( $loose as $row ) {
		$id = (int) $row['id'];
		if ( isset( $link[ $id ] ) ) {
			$rid = $link[ $id ];
			++$out['matched'];
		} elseif ( isset( $pairs[ $id ] ) ) {
			continue; // More than one roster person could be them: left for an admin to link by hand.
		} else {
			if ( '' === trim( (string) $row['first_name'] ) || '' === trim( (string) $row['last_name'] ) ) {
				continue;
			}
			$bsa = (int) $row['bsa_id'];
			if ( $bsa && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE bsa_id = %d", $bsa ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				continue; // Their BSA ID belongs to a roster person who is already linked: needs a look.
			}
			$person = array(
				'member_type' => 'youth',
				'status'      => 'alumni',
				'bsa_id'      => $bsa ? $bsa : null,
				'first_name'  => $row['first_name'],
				'middle_name' => $row['middle_name'],
				'last_name'   => $row['last_name'],
				'suffix'      => $row['suffix'],
				'goes_by'     => $row['goes_by'],
				'dob'         => $row['dob'],
				'school'      => $row['high_school'],
				'grad_year'   => $row['hs_class'] ? (int) $row['hs_class'] : null,
				'created_at'  => $now,
				'updated_at'  => $now,
			);
			if ( ! $wpdb->insert( $roster, $person ) ) {
				continue;
			}
			$rid = (int) $wpdb->insert_id;
			++$out['created'];
		}
		$taken[ $rid ] = true;
		$wpdb->update(
			$table,
			array(
				'roster_id'  => $rid,
				'updated_at' => $now,
			),
			array( 'id' => $id )
		);
		trp_eagle_fill_roster( $rid, $row );
	}
	trp_eagle_move_board_dates();
	return $out;
}

/**
 * 1.23.0 upgrade: give linked people's blank roster details from their Eagle
 * row (e.g. an import's school or date of birth), link or add everyone else,
 * and move board dates to the rank history.
 *
 * @return array matched, created
 */
function trp_eagle_upgrade_roster_link() {
	global $wpdb;
	$table = trp_eagles_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE roster_id > 0", ARRAY_A ) as $row ) {
		trp_eagle_fill_roster( (int) $row['roster_id'], $row );
	}
	return trp_eagle_link_all();
}

/**
 * SELECT for Eagle rows with the person's details from the roster and the
 * board dates from the rank history (the row's own values only where there
 * is no roster person, or no rank on record).
 *
 * @param string $where SQL after WHERE (prepared by the caller).
 * @return string
 */
function trp_eagle_select_sql( $where = '1 = 1' ) {
	global $wpdb;
	$P     = $wpdb->prefix;
	$table = trp_eagles_table();
	$own   = array( 'id', 'roster_id', 'legacy_id', 'unit', 'project_t55', 'project_district', 'smc_date', 'app_received', 'app_submitted', 'project_t55_done', 'project_district_done', 'smc_done', 'app_received_done', 'app_submitted_done', 'eagle_year', 'coh_date', 'skip_coh', 'have_portrait', 'life_for_life', 'nest_private', 'archived', 'photo_id', 'photo_url', 'deceased', 'notes', 'created_at', 'updated_at' );
	$cols  = array();
	foreach ( $own as $c ) {
		$cols[] = 'e.' . $c;
	}
	foreach ( array( 'bsa_id' => 'bsa_id', 'first_name' => 'first_name', 'middle_name' => 'middle_name', 'last_name' => 'last_name', 'suffix' => 'suffix', 'goes_by' => 'goes_by', 'dob' => 'dob', 'high_school' => 'school', 'hs_class' => 'grad_year' ) as $as => $col ) {
		$cols[] = "CASE WHEN r.id IS NULL THEN e.{$as} ELSE r.{$col} END AS {$as}";
	}
	$cols[] = 'COALESCE(k.life, e.life_bor) AS life_bor';
	$cols[] = 'COALESCE(k.eagle, e.eagle_bor) AS eagle_bor';
	$cols[] = 'r.status AS roster_status';
	$cols[] = 'r.member_type AS roster_type';
	$cols[] = 'r.wp_user_id';
	return 'SELECT ' . implode( ', ', $cols ) . " FROM {$table} e
		LEFT JOIN {$P}trp_roster r ON r.id = e.roster_id
		LEFT JOIN ( SELECT bsa_id, MAX(CASE WHEN rank_level = " . (int) TRP_RANK_LIFE . ' THEN rank_date END) AS life, MAX(CASE WHEN rank_level = ' . (int) TRP_RANK_EAGLE . " THEN rank_date END) AS eagle
			FROM {$P}trp_scout_ranks WHERE rank_level IN (" . (int) TRP_RANK_LIFE . ', ' . (int) TRP_RANK_EAGLE . ") GROUP BY bsa_id ) k ON k.bsa_id = r.bsa_id AND r.bsa_id > 0
		WHERE {$where}";
}

/** @return string Unit name for new rows, e.g. "Troop 55". */
function trp_eagle_default_unit() {
	return apply_filters( 'trp_eagle_default_unit', trp_unit_name() );
}

/**
 * Every row, with the roster status, status number, archived flag and last
 * action date worked out.
 *
 * @return array[]
 */
function trp_eagle_rows() {
	global $wpdb;
	// $rows = $wpdb->get_results( "SELECT e.*, r.status AS roster_status, r.wp_user_id FROM {$table} e LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = e.roster_id", ARRAY_A );
	$rows = (array) $wpdb->get_results( trp_eagle_select_sql(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input.
	foreach ( $rows as &$e ) {
		$e['status']      = trp_eagle_status( $e );
		$e['is_archived'] = trp_eagle_archived( $e, $e['status'] );
		$e['last_action'] = trp_eagle_last_action( $e );
	}
	unset( $e );
	return (array) $rows;
}

/**
 * One row, worked out like trp_eagle_rows().
 *
 * @param int $id Eagle row ID.
 * @return array|null
 */
function trp_eagle_row( $id ) {
	global $wpdb;
	// $e = $wpdb->get_row( $wpdb->prepare( "SELECT e.*, r.status AS roster_status, r.wp_user_id FROM {$table} e LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = e.roster_id WHERE e.id = %d", $id ), ARRAY_A );
	$e = $wpdb->get_row( $wpdb->prepare( trp_eagle_select_sql( 'e.id = %d' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $e ) {
		return null;
	}
	$e['status']      = trp_eagle_status( $e );
	$e['is_archived'] = trp_eagle_archived( $e, $e['status'] );
	$e['last_action'] = trp_eagle_last_action( $e );
	return $e;
}

/* ----- Progress from the troop's records ----- */

/**
 * Eagle requirement 1-style progress for a roster scout, counted from the
 * Life board to the Eagle board (or today): campouts, months active as Life,
 * and months in a position of responsibility. Needs come from the rank rules
 * (Settings: campouts for Eagle; BSA: 6 months each).
 *
 * @param int    $roster_id Roster ID.
 * @param string $from      Life BOR date.
 * @param string $to        Eagle BOR date or today.
 * @return array camps, camps_need, months, months_need, por, por_need
 */
function trp_eagle_progress( $roster_id, $from, $to ) {
	global $wpdb;
	static $rules = null;
	if ( null === $rules ) {
		$all   = trp_timeline_rank_rules();
		$rules = isset( $all[ TRP_RANK_EAGLE ] ) ? $all[ TRP_RANK_EAGLE ] : array(
			'camps'  => 0,
			'months' => 6,
			'por'    => 6,
		);
	}
	$P = $wpdb->prefix;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$camps = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . ' a JOIN ' . trp_ev_table( 'events' ) . " e ON e.id = a.event_id WHERE a.roster_id = %d AND a.status = 'present' AND e.active_eligible = 1 AND e.start_date >= %s AND e.start_date <= %s", $roster_id, $from, $to ) );

	// Youth positions (a sub-position counts as its parent); time held at once counts once.
	$spans = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.term_start, a.start_date, a.end_date, a.position_id FROM {$P}trp_assignments a LEFT JOIN {$P}trp_positions pos ON pos.id = a.position_id LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id WHERE a.roster_id = %d AND ( COALESCE(pp.category, pos.category) IS NULL OR COALESCE(pp.category, pos.category) <> 'adult' )", $roster_id ), ARRAY_A ) as $row ) {
		// $start = $row['start_date'] ? $row['start_date'] : $row['term_start'];
		// $end   = $row['end_date'] ? $row['end_date'] : trp_term_for_date( $row['term_start'] )['end'];
		// An open run (position not limited to terms) counts through the current term (includes/ongoing.php).
		$range = trp_assignment_range( $row );
		$start = $range['start'];
		$end   = '' !== $range['end'] ? $range['end'] : trp_term_current()['end'];
		$a     = max( $start, $from );
		// $b     = min( $end, $to );
		$b     = min( trp_timeline_next_day( $end ), trp_timeline_next_day( $to ) ); // End dates are the last day held.
		if ( $b > $a ) {
			$spans[] = array( $a, $b );
		}
	}
	// phpcs:enable
	sort( $spans );
	$por = 0;
	$cur = null;
	foreach ( $spans as $sp ) {
		if ( $cur && $sp[0] <= $cur[1] ) {
			$cur[1] = max( $cur[1], $sp[1] );
			continue;
		}
		$por += $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0;
		$cur  = $sp;
	}
	$por += $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0;

	return array(
		'camps'       => $camps,
		'camps_need'  => (int) $rules['camps'],
		'months'      => trp_timeline_months( $from, $to ),
		'months_need' => (int) $rules['months'],
		'por'         => $por,
		'por_need'    => (int) $rules['por'],
	);
}

/**
 * Scout's email: their unit address (Settings pattern), else the first
 * email on their roster contacts.
 *
 * @param array $e Eagle row (roster-linked).
 * @return string
 */
function trp_eagle_email( $e ) {
	if ( empty( $e['roster_id'] ) ) {
		return '';
	}
	$unit = function_exists( 'trp_scout_unit_email' ) ? trp_scout_unit_email( $e ) : '';
	if ( $unit ) {
		return $unit;
	}
	return function_exists( 'trp_er_email' ) ? trp_er_email( (int) $e['roster_id'] ) : '';
}
