<?php
/**
 * Merit badges scouts have earned (0.4.62, DB 1.52.0), from a Scoutbook
 * Report Builder CSV, and the Eagle progress chips on Patrol Assignments.
 *
 * trp_scout_badges: one row per scout per badge (badge = trp_merit_badges).
 * The import reads every column named exactly like a merit badge (or one of
 * its other spellings), so Camping and Cooking today, more later; rank and
 * requirement columns are left alone. Scouts are matched by name.
 *
 * Eagle progress (Life scouts): Active, POR and Campouts as Life come from
 * TroopPress (the timeline's rules: trp_timeline_requirements()); Camping
 * and Cooking from this table.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_sb_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_scout_badges';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_scout_badges_table( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_sb_table() . " (
  roster_id bigint(20) unsigned NOT NULL,
  badge_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT '',
  status_date date DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (roster_id,badge_id),
  KEY badge_id (badge_id)
) {$charset};"
	);
}

/**
 * A report cell: "Awarded 11/7/26", "Approved 2/3/26", "In Progress", "Not Started".
 *
 * @param string $cell Cell.
 * @return array|null status (awarded|approved|completed|in_progress|not_started), date (Y-m-d or null); null when empty or unknown.
 */
function trp_sb_parse_cell( $cell ) {
	$cell = trim( (string) $cell );
	if ( ! preg_match( '/^(awarded|approved|completed|in progress|not started|started)\b\s*(\d{1,2})?\/?(\d{1,2})?\/?(\d{2,4})?/i', $cell, $m ) ) {
		return null;
	}
	$status = str_replace( ' ', '_', strtolower( $m[1] ) );
	$status = 'started' === $status ? 'in_progress' : $status;
	$date   = null;
	if ( ! empty( $m[4] ) ) {
		$year = (int) $m[4];
		$year = $year < 100 ? 2000 + $year : $year;
		if ( checkdate( (int) $m[2], (int) $m[3], $year ) ) {
			$date = sprintf( '%04d-%02d-%02d', $year, (int) $m[2], (int) $m[3] );
		}
	}
	return array(
		'status' => $status,
		'date'   => $date,
	);
}

/** Earned: awarded, or approved by the counselor and waiting to be awarded. */
function trp_sb_is_done( $status ) {
	return in_array( $status, array( 'awarded', 'approved' ), true );
}

/**
 * A column heading's badge: exactly its name or another spelling (no guessing,
 * so "Eagle Scout" or "Req #1" never match).
 *
 * @param string $heading Heading.
 * @return int Badge ID or 0.
 */
function trp_sb_badge_for_heading( $heading ) {
	$key = trp_mbc_key( $heading );
	if ( '' === $key ) {
		return 0;
	}
	foreach ( trp_mbc_badges() as $id => $b ) {
		if ( trp_mbc_key( $b['name'] ) === $key ) {
			return (int) $id;
		}
		foreach ( (array) $b['aliases'] as $a ) {
			if ( trp_mbc_key( $a ) === $key ) {
				return (int) $id;
			}
		}
	}
	return 0;
}

/**
 * Import a Report Builder CSV.
 *
 * @param string $file Path.
 * @return array|WP_Error badges (id => name), scouts (matched), rows (saved), unmatched (names), ambiguous (names)
 */
function trp_sb_import_csv( $file ) {
	global $wpdb;
	$fh = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return new WP_Error( 'trp_sb', __( 'The file could not be read.', 'troop_press' ) );
	}
	$head = fgetcsv( $fh, 0, ',', '"', '\\' );
	if ( ! $head ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return new WP_Error( 'trp_sb', __( 'The file is empty.', 'troop_press' ) );
	}
	$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $head[0] );
	$cols    = array();
	$names   = trp_mbc_badges();
	foreach ( $head as $i => $h ) {
		$id = $i ? trp_sb_badge_for_heading( $h ) : 0;
		if ( $id && ! in_array( $id, $cols, true ) ) {
			$cols[ $i ] = $id;
		}
	}
	if ( ! $cols ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return new WP_Error( 'trp_sb', __( 'No merit badge columns were found. Add merit badges (e.g. Camping, Cooking) to the report in Scoutbook, then export it as a CSV.', 'troop_press' ) );
	}
	$out = array(
		'badges'    => array(),
		'scouts'    => 0,
		'rows'      => 0,
		'unmatched' => array(),
		'ambiguous' => array(),
	);
	foreach ( $cols as $id ) {
		$out['badges'][ $id ] = $names[ $id ]['name'];
	}
	$now = current_time( 'mysql', true );
	while ( false !== ( $row = fgetcsv( $fh, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		$name = trim( (string) ( $row[0] ?? '' ) );
		if ( '' === $name ) {
			continue;
		}
		$found = trp_mbc_find_scouts( $name );
		if ( 1 !== count( $found ) ) {
			$out[ $found ? 'ambiguous' : 'unmatched' ][] = $name;
			continue;
		}
		$rid = (int) key( $found );
		++$out['scouts'];
		foreach ( $cols as $i => $badge ) {
			$cell = trp_sb_parse_cell( $row[ $i ] ?? '' );
			if ( ! $cell ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( 'REPLACE INTO ' . trp_sb_table() . ' (roster_id, badge_id, status, status_date, updated_at) VALUES (%d, %d, %s, ' . ( $cell['date'] ? '%s' : 'NULL' ) . ', %s)', array_merge( array( $rid, $badge, $cell['status'] ), $cell['date'] ? array( $cell['date'] ) : array(), array( $now ) ) ) );
			++$out['rows'];
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return $out;
}

/**
 * Saved badges for some scouts.
 *
 * @param int[] $roster_ids Scouts.
 * @param int[] $badge_ids  Badges.
 * @return array roster id => badge id => { status, status_date }
 */
function trp_sb_get( $roster_ids, $badge_ids ) {
	global $wpdb;
	$r = array_filter( array_map( 'intval', (array) $roster_ids ) );
	$b = array_filter( array_map( 'intval', (array) $badge_ids ) );
	if ( ! $r || ! $b ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( 'SELECT roster_id, badge_id, status, status_date FROM ' . trp_sb_table() . ' WHERE roster_id IN (' . implode( ',', $r ) . ') AND badge_id IN (' . implode( ',', $b ) . ')', ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['roster_id'] ][ (int) $row['badge_id'] ] = $row;
	}
	return $out;
}

/**
 * The Eagle-required badges shown on the chips.
 *
 * @return array key => badge id (0 when the badge isn't in the list)
 */
function trp_sb_osp_badges() {
	return apply_filters(
		'trp_sb_osp_badges',
		array(
			'camping' => trp_sb_badge_for_heading( 'Camping' ),
			'cooking' => trp_sb_badge_for_heading( 'Cooking' ),
		)
	);
}

/**
 * Eagle progress for the Patrol Assignments cards.
 *
 * @param int[] $roster_ids Scouts.
 * @return array roster id => { level (life|eagle), order (for sorting), done (bool), items[] { key, label, done, pending, tip } }
 *               Scouts below Life are left out.
 */
function trp_sb_osp_status( $roster_ids ) {
	$badges = trp_sb_osp_badges();
	$earned = trp_sb_get( $roster_ids, array_values( $badges ) );
	$rules  = function_exists( 'trp_timeline_rank_rules' ) ? trp_timeline_rank_rules() : array();
	$rule   = $rules[ TRP_RANK_EAGLE ] ?? array( 'camps' => 0, 'months' => 0, 'por' => 0 );
	$fmt    = get_option( 'date_format' );
	$out    = array();
	foreach ( array_map( 'intval', (array) $roster_ids ) as $rid ) {
		$rank = trp_rank_on_record( $rid );
		if ( ! $rank || $rank['rank'] < TRP_RANK_LIFE ) {
			continue;
		}
		if ( $rank['rank'] >= TRP_RANK_EAGLE ) {
			$out[ $rid ] = array(
				'level' => 'eagle',
				'order' => 0,
				'done'  => true,
				'items' => array(),
			);
			continue;
		}
		$items = array();
		// From TroopPress: time active, POR and campouts since the Life board.
		$d = function_exists( 'trp_timeline_data' ) ? trp_timeline_data( $rid ) : null;
		if ( $d && $rank['date'] ) {
			$d['earned'][ TRP_RANK_LIFE ] = $d['earned'][ TRP_RANK_LIFE ] ?? $rank['date'];
			$keys                         = array();
			foreach ( array( 'months' => 'active', 'por' => 'por', 'camps' => 'camps' ) as $flag => $k ) {
				if ( ! empty( $rule[ $flag ] ) ) {
					$keys[] = $k;
				}
			}
			$labels = array(
				'active' => __( 'Active', 'troop_press' ),
				'por'    => __( 'POR', 'troop_press' ),
				'camps'  => __( 'Campouts', 'troop_press' ),
			);
			foreach ( array_values( trp_timeline_requirements( $d, TRP_RANK_LIFE, TRP_RANK_EAGLE ) ) as $i => $row ) {
				$k = $keys[ $i ] ?? '';
				if ( '' === $k ) {
					continue;
				}
				$have    = (int) $row[1];
				$need    = (int) $row[2];
				$unit    = 'camps' === $k ? '' : ' ' . __( 'mo', 'troop_press' );
				$items[] = array(
					'key'     => $k,
					'label'   => $labels[ $k ] . ( $have >= $need ? '' : ' ' . min( $have, $need ) . '/' . $need ),
					'done'    => $have >= $need,
					'pending' => false,
					/* translators: 1: requirement, 2: have, 3: need */
					'tip'     => sprintf( __( '%1$s as Life: %2$s of %3$s', 'troop_press' ), $row[0], $have . $unit, $need . $unit ) . ( ! empty( $row[4] ) ? ' · ' . sprintf( /* translators: %d: campouts signed up for */ _n( '%d more signed up', '%d more signed up', (int) $row[4], 'troop_press' ), (int) $row[4] ) : '' ),
				);
			}
		}
		// From the Scoutbook import.
		$short = array(
			'camping' => __( 'Camping MB', 'troop_press' ),
			'cooking' => __( 'Cooking MB', 'troop_press' ),
		);
		foreach ( $badges as $k => $bid ) {
			if ( ! $bid ) {
				continue;
			}
			$e       = $earned[ $rid ][ $bid ] ?? null;
			$done    = $e && trp_sb_is_done( $e['status'] );
			$status  = $e ? ucfirst( str_replace( '_', ' ', $e['status'] ) ) : __( 'Not in the last import', 'troop_press' );
			$items[] = array(
				'key'     => $k,
				'label'   => $short[ $k ] ?? ucfirst( $k ),
				'done'    => $done,
				'pending' => $e && 'completed' === $e['status'],
				'tip'     => ( $short[ $k ] ?? ucfirst( $k ) ) . ': ' . $status . ( $e && $e['status_date'] ? ' ' . mysql2date( $fmt, $e['status_date'] ) : '' ),
			);
		}
		$missing     = count(
			array_filter(
				$items,
				function ( $it ) {
					return ! $it['done'];
				}
			)
		);
		$out[ $rid ] = array(
			'level' => 'life',
			'order' => $missing ? 1 + $missing : 1,
			'done'  => ! $missing,
			'items' => $items,
		);
	}
	return $out;
}

/* ----- Import (Patrol Assignments) ----- */

function trp_sb_handle_import() {
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_sb_import' );
	$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=trp-patrol-members' );
	$back = remove_query_arg( 'trp_sb', $back );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- uploaded file path, checked below.
	$tmp = isset( $_FILES['trp_sb_csv']['tmp_name'] ) ? (string) $_FILES['trp_sb_csv']['tmp_name'] : '';
	if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
		$res = new WP_Error( 'trp_sb', __( 'Choose the CSV file first.', 'troop_press' ) );
	} else {
		$res = trp_sb_import_csv( $tmp );
	}
	set_transient( 'trp_sb_result_' . get_current_user_id(), is_wp_error( $res ) ? array( 'error' => $res->get_error_message() ) : $res, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( 'trp_sb', 1, $back ) );
	exit;
}
add_action( 'admin_post_trp_sb_import', 'trp_sb_handle_import' );
