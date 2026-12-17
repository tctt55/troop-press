<?php
/**
 * Eagles (1.18.0): one table for the Eagle Tracker (Life scouts working on
 * Eagle) and the Eagles' Nest (every Eagle the troop has had).
 *
 *   trp_eagles  One row per person. roster_id links a current or past roster
 *               scout: their names, date of birth, school, class, BSA ID and
 *               Life / Eagle board dates are copied from the roster and rank
 *               history (trp_eagle_sync()). Rows with no roster link (Eagles
 *               from before TroopPress) keep their own.
 *               Milestones (project approvals, SMC, application, board, COH)
 *               are entered on the tracker. Status is worked out from them.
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
  eagle_bor date DEFAULT NULL,
  eagle_year smallint(5) unsigned DEFAULT NULL,
  coh_date date DEFAULT NULL,
  skip_coh tinyint(1) NOT NULL DEFAULT 0,
  have_portrait tinyint(1) NOT NULL DEFAULT 0,
  life_for_life tinyint(1) NOT NULL DEFAULT 0,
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
	return current_user_can( TRP_EAGLE_CAP );
}

/* ----- Status ----- */

/**
 * The steps, as numbered on the old spreadsheet.
 *
 * @return array number => label
 */
function trp_eagle_statuses() {
	return array(
		6  => __( 'Awarded Eagle', 'troop_press' ),
		5  => __( 'Eagle BOR completed', 'troop_press' ),
		4  => __( 'Application submitted', 'troop_press' ),
		3  => __( 'Application received by T55', 'troop_press' ),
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
 * Status number, from the furthest milestone reached. An Eagle counts as
 * awarded once the Court of Honor has happened, when the COH is skipped, or
 * when they are not a current roster scout (Eagles from before TroopPress).
 *
 * @param array $e Eagle row (with roster_status from trp_eagle_rows()).
 * @return int
 */
function trp_eagle_status( $e ) {
	if ( ! empty( $e['life_for_life'] ) ) {
		return -1;
	}
	if ( trp_eagle_is_eagle( $e ) ) {
		$current = ! empty( $e['roster_id'] ) && isset( $e['roster_status'] ) && 'active' === $e['roster_status'];
		if ( ( $e['coh_date'] && $e['coh_date'] <= trp_eagle_today() ) || ! empty( $e['skip_coh'] ) || ! $current ) {
			return 6;
		}
		return 5;
	}
	foreach ( array( 'app_submitted' => 4, 'app_received' => 3, 'project_district' => 2, 'project_t55' => 1 ) as $field => $n ) {
		if ( ! empty( $e[ $field ] ) ) {
			return $n;
		}
	}
	return 0;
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
 * @return array roster id => row (with life, eagle)
 */
function trp_eagle_roster( $life_only = true ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$sql  = "SELECT r.id, r.status, r.bsa_id, r.first_name, r.middle_name, r.last_name, r.suffix, r.goes_by, r.dob, r.school, r.grad_year, r.date_joined, r.wp_user_id,
		MAX(s.rank_level) AS top_rank,
		MAX(CASE WHEN s.rank_level = %d THEN s.rank_date END) AS life,
		MAX(CASE WHEN s.rank_level = %d THEN s.rank_date END) AS eagle
		FROM {$P}trp_roster r LEFT JOIN {$P}trp_scout_ranks s ON s.bsa_id = r.bsa_id AND r.bsa_id IS NOT NULL
		WHERE r.member_type = 'youth' GROUP BY r.id" . ( $life_only ? ' HAVING top_rank >= %d' : '' );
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
 *  - linked rows take the roster's names, date of birth, school, class,
 *    BSA ID and Life / Eagle board dates (roster blanks do not erase).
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
						'first_name' => $r['first_name'],
						'last_name'  => $r['last_name'],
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
		if ( count( $set ) > 1 || (int) $e['roster_id'] !== $rid ) {
			$set['updated_at'] = $now;
			$wpdb->update( $table, $set, array( 'id' => (int) $e['id'] ) );
			++$changed;
		}
	}
	return $changed;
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
	$table = trp_eagles_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( "SELECT e.*, r.status AS roster_status, r.wp_user_id FROM {$table} e LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = e.roster_id", ARRAY_A );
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
	$table = trp_eagles_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$e = $wpdb->get_row( $wpdb->prepare( "SELECT e.*, r.status AS roster_status, r.wp_user_id FROM {$table} e LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = e.roster_id WHERE e.id = %d", $id ), ARRAY_A );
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
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.term_start, a.start_date, a.end_date FROM {$P}trp_assignments a LEFT JOIN {$P}trp_positions pos ON pos.id = a.position_id LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id WHERE a.roster_id = %d AND ( COALESCE(pp.category, pos.category) IS NULL OR COALESCE(pp.category, pos.category) <> 'adult' )", $roster_id ), ARRAY_A ) as $row ) {
		$start = $row['start_date'] ? $row['start_date'] : $row['term_start'];
		$end   = $row['end_date'] ? $row['end_date'] : trp_term_for_date( $row['term_start'] )['end'];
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
