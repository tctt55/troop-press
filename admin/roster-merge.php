<?php
/**
 * Roster > Merge: combine two records for the same person into one.
 *
 * Reached from the Roster list (tick two people, bulk action "Merge"), from
 * a profile ("Merge…"), or from the list of likely duplicates on this page.
 *
 * The first record (A) is kept, so its profile links stay the same; "Swap"
 * keeps the other one instead. For each field that differs you choose which
 * value to keep. Then everything that points at B moves to A:
 *   attendance        one per event: where both have one, the better status
 *                     is kept (present > day only > registered > no show)
 *   patrol members    one per term: A's is kept
 *   assignments       moved; an exact duplicate (term, position, patrol) is dropped
 *   applications, election candidates   moved
 *   election voters   one per election: A's is kept, B's ballots move to it
 *   contacts          moved; exact duplicates dropped
 *   ranks             by BSA ID: ranks under the BSA ID not kept move to the
 *                     kept one (same rank on both: the earlier date)
 *   Doubleknot        remembered rows that pointed at B point at A
 *   Eagle record      one per person: B's moves, or with both A's values win,
 *                     blanks filled from B, done flags / privacy if either, notes joined
 *   history items, event roles   moved; duplicates dropped
 *   email log, new scouts, planner links, invites   moved
 * B is then deleted. It all runs in one database transaction.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_merge_url( $a, $b, $args = array() ) {
	return add_query_arg( array_filter( array( 'a' => (int) $a, 'b' => (int) $b ) ) + $args, admin_url( 'admin.php?page=trp-merge' ) );
}

/* ----- Menu ----- */

function trp_merge_menu() {
	$hook = add_submenu_page( '', __( 'Merge People', 'troop_press' ), __( 'Merge People', 'troop_press' ), trp_admin_capability(), 'trp-merge', 'trp_merge_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Merge People', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_merge_menu', 20 );

function trp_merge_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-merge' === $plugin_page ) {
		$submenu_file = 'trp-roster'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-roster';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_merge_parent_file' );

/* ----- Data ----- */

function trp_merge_person( $id ) {
	global $wpdb;
	return $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_roster WHERE id = %d", $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** Roster columns a merge chooses between (not id or timestamps). */
function trp_merge_fields( $person ) {
	// return array_values( array_diff( array_keys( $person ), array( 'id', 'created_at', 'updated_at', 'bsa_synced_at' ) ) ); (0.4.36: family joined, not chosen)
	// return array_values( array_diff( array_keys( $person ), array( 'id', 'created_at', 'updated_at', 'bsa_synced_at', 'family_id' ) ) ); (0.4.43: YPT is training, moved with the BSA ID)
	return array_values( array_diff( array_keys( $person ), array( 'id', 'created_at', 'updated_at', 'bsa_synced_at', 'family_id', 'ypt_status', 'ypt_expires' ) ) );
}

function trp_merge_label( $field ) {
	$fields = trp_admin_entities()['roster']['fields'];
	$extra  = array(
		'reg_expires'          => __( 'Registration expires', 'troop_press' ),
		'reg_status'           => __( 'Registration status', 'troop_press' ),
		'ypt_status'           => __( 'YPT status', 'troop_press' ),
		'ypt_expires'          => __( 'YPT expires', 'troop_press' ),
		'renew_opt_out'        => __( 'Auto-renewal opted out', 'troop_press' ),
		'renew_opt_out_reason' => __( 'Opt-out reason', 'troop_press' ),
		'wp_user_id'           => __( 'Website user', 'troop_press' ),
		'bsa_id'               => __( 'BSA ID', 'troop_press' ),
	);
	if ( isset( $extra[ $field ] ) ) {
		return $extra[ $field ];
	}
	return isset( $fields[ $field ]['label'] ) ? $fields[ $field ]['label'] : ucwords( str_replace( '_', ' ', $field ) );
}

function trp_merge_show( $field, $value ) {
	if ( null === $value || '' === $value ) {
		return '—';
	}
	$fields = trp_admin_entities()['roster']['fields'];
	if ( isset( $fields[ $field ]['options'][ $value ] ) && is_array( $fields[ $field ]['options'] ) ) {
		return $fields[ $field ]['options'][ $value ];
	}
	if ( 'wp_user_id' === $field ) {
		$u = get_userdata( (int) $value );
		return $u ? $u->display_name . ' (' . $u->user_login . ')' : '#' . $value;
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ) {
		return trp_profile_date( $value );
	}
	if ( 'renew_opt_out' === $field ) {
		return $value ? __( 'Yes', 'troop_press' ) : __( 'No', 'troop_press' );
	}
	return (string) $value;
}

/**
 * How many related records each person has.
 *
 * @param array $p Roster row.
 * @return array label => count
 */
function trp_merge_counts( $p ) {
	global $wpdb;
	$P  = $wpdb->prefix;
	$id = (int) $p['id'];
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$q = function ( $sql ) use ( $wpdb, $id ) {
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $id ) );
	};
	$out = array(
		__( 'Events', 'troop_press' )       => $q( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . ' WHERE roster_id = %d' ),
		__( 'Positions', 'troop_press' )    => $q( "SELECT COUNT(*) FROM {$P}trp_assignments WHERE roster_id = %d" ),
		__( 'Patrol terms', 'troop_press' ) => $q( "SELECT COUNT(*) FROM {$P}trp_patrol_members WHERE roster_id = %d" ),
		__( 'Applications', 'troop_press' ) => $q( "SELECT COUNT(*) FROM {$P}trp_applications WHERE roster_id = %d" ),
		__( 'Elections', 'troop_press' )    => $q( "SELECT COUNT(*) FROM {$P}trp_election_voters WHERE roster_id = %d" ) + $q( "SELECT COUNT(*) FROM {$P}trp_election_candidates WHERE roster_id = %d" ),
		__( 'Contacts', 'troop_press' )     => $q( "SELECT COUNT(*) FROM {$P}trp_contacts WHERE roster_id = %d" ),
		__( 'Ranks', 'troop_press' )        => $p['bsa_id'] ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$P}trp_scout_ranks WHERE bsa_id = %d", $p['bsa_id'] ) ) : 0,
		__( 'Training', 'troop_press' )     => $p['bsa_id'] && function_exists( 'trp_tr_table' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_tr_table() . ' WHERE bsa_id = %d', $p['bsa_id'] ) ) : 0,
	);
	if ( function_exists( 'trp_eagles_table' ) ) {
		$out[ __( 'Eagle record', 'troop_press' ) ] = $q( 'SELECT COUNT(*) FROM ' . trp_eagles_table() . ' WHERE roster_id = %d' );
	}
	if ( function_exists( 'trp_history_people_table' ) ) {
		$out[ __( 'History items', 'troop_press' ) ] = $q( 'SELECT COUNT(*) FROM ' . trp_history_people_table() . ' WHERE roster_id = %d' );
	}
	if ( function_exists( 'trp_aw_count_for' ) ) {
		$out[ __( 'Awards', 'troop_press' ) ] = trp_aw_count_for( $id ); // Award and requirement records (0.4.44).
	}
	// phpcs:enable
	return $out;
}

/**
 * Likely duplicates: the same first (or goes-by) and last name, ignoring
 * case and accents, or the same last name and date of birth.
 *
 * @param int $only Only pairs including this person (0 = all).
 * @return array[] Pairs of roster rows.
 */
function trp_merge_suggestions( $only = 0 ) {
	global $wpdb;
	$rows   = $wpdb->get_results( "SELECT id, member_type, status, first_name, middle_name, last_name, suffix, goes_by, dob, bsa_id FROM {$wpdb->prefix}trp_roster ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$norm   = function ( $s ) {
		return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
	};
	$groups = array();
	foreach ( $rows as $r ) {
		$last = $norm( $r['last_name'] );
		foreach ( array_unique( array_filter( array( $norm( $r['first_name'] ), $norm( $r['goes_by'] ) ) ) ) as $first ) {
			$groups[ 'n|' . $first . '|' . $last ][] = $r;
		}
		if ( $r['dob'] ) {
			$groups[ 'd|' . $last . '|' . $r['dob'] ][] = $r;
		}
	}
	$pairs = array();
	foreach ( $groups as $list ) {
		$n = count( $list );
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$a = $list[ $i ];
				$b = $list[ $j ];
				if ( ( $a['suffix'] && $b['suffix'] && strtolower( $a['suffix'] ) !== strtolower( $b['suffix'] ) ) || ( $a['dob'] && $b['dob'] && $a['dob'] !== $b['dob'] ) ) {
					continue; // Different suffix (IV / V) or birthday: different people, e.g. father and son.
				}
				// Same birthday and last name but unrelated first names: twins, not a duplicate.
				$names_a = array_filter( array( $norm( $a['first_name'] ), $norm( $a['goes_by'] ), $norm( $a['middle_name'] ) ) );
				$names_b = array_filter( array( $norm( $b['first_name'] ), $norm( $b['goes_by'] ), $norm( $b['middle_name'] ) ) );
				$alike   = false;
				foreach ( $names_a as $x ) {
					foreach ( $names_b as $y ) {
						$alike = $alike || 0 === strpos( $x, $y ) || 0 === strpos( $y, $x );
					}
				}
				if ( ! $alike ) {
					continue;
				}
				if ( $only && (int) $a['id'] !== $only && (int) $b['id'] !== $only ) {
					continue;
				}
				$pairs[ $a['id'] . '-' . $b['id'] ] = array( $a, $b );
			}
		}
	}
	return array_values( $pairs );
}

/* ----- Merge ----- */

/**
 * Merge $drop into $keep.
 *
 * @param int   $keep   Roster ID kept.
 * @param int   $drop   Roster ID removed.
 * @param array $choose field => 'a' (keep's value) | 'b' (drop's value).
 * @return true|WP_Error
 */
function trp_merge_people( $keep, $drop, $choose ) {
	global $wpdb;
	$P = $wpdb->prefix;
	$a = trp_merge_person( $keep );
	$b = trp_merge_person( $drop );
	if ( ! $a || ! $b || $keep === $drop ) {
		return new WP_Error( 'trp_merge', __( 'Choose two different people.', 'troop_press' ) );
	}
	$data = array();
	foreach ( trp_merge_fields( $a ) as $f ) {
		$data[ $f ] = isset( $choose[ $f ] ) && 'b' === $choose[ $f ] ? $b[ $f ] : $a[ $f ];
	}
	$data['created_at']    = min( array_filter( array( $a['created_at'], $b['created_at'] ) ) ? array_filter( array( $a['created_at'], $b['created_at'] ) ) : array( current_time( 'mysql', true ) ) );
	$data['updated_at']    = current_time( 'mysql', true );
	$data['bsa_synced_at'] = max( $a['bsa_synced_at'], $b['bsa_synced_at'] );
	$att                   = trp_ev_table( 'attendance' );
	$errors                = array();
	$run                   = function ( $result ) use ( $wpdb, &$errors ) {
		if ( false === $result && $wpdb->last_error ) {
			$errors[] = $wpdb->last_error;
		}
		return $result;
	};

	// Off only when the caller already holds a transaction (MySQL cannot nest them).
	$tx = apply_filters( 'trp_merge_transaction', true );
	if ( $tx ) {
		$wpdb->query( 'START TRANSACTION' );
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Attendance: one per event.
	$rank  = array(
		'present'    => 4,
		'day_only'   => 3,
		'registered' => 2,
		'no_show'    => 1,
	);
	$mine  = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, event_id, status FROM {$att} WHERE roster_id = %d", $keep ), ARRAY_A ) as $r ) {
		$mine[ (int) $r['event_id'] ] = $r;
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, event_id, status FROM {$att} WHERE roster_id = %d", $drop ), ARRAY_A ) as $r ) {
		$e = (int) $r['event_id'];
		if ( isset( $mine[ $e ] ) ) {
			$theirs = isset( $rank[ $r['status'] ] ) ? $rank[ $r['status'] ] : 0;
			$ours   = isset( $rank[ $mine[ $e ]['status'] ] ) ? $rank[ $mine[ $e ]['status'] ] : 0;
			if ( $theirs > $ours ) {
				$run( $wpdb->delete( $att, array( 'id' => (int) $mine[ $e ]['id'] ) ) );
			} else {
				$run( $wpdb->delete( $att, array( 'id' => (int) $r['id'] ) ) );
				continue;
			}
		}
		$run( $wpdb->update( $att, array( 'roster_id' => $keep ), array( 'id' => (int) $r['id'] ) ) );
	}

	// Patrol members: one per term, A's kept.
	$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$P}trp_patrol_members d JOIN {$P}trp_patrol_members k ON k.term_start = d.term_start AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ) ) );
	$run( $wpdb->update( $P . 'trp_patrol_members', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );

	// Assignments: move, then drop exact duplicates.
	$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$P}trp_assignments d JOIN {$P}trp_assignments k ON k.roster_id = %d AND k.term_start = d.term_start AND k.position_id = d.position_id AND COALESCE(k.patrol_id, 0) = COALESCE(d.patrol_id, 0) WHERE d.roster_id = %d", $keep, $drop ) ) );
	$run( $wpdb->update( $P . 'trp_assignments', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );

	// Applications and candidates.
	$run( $wpdb->update( $P . 'trp_applications', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	$run( $wpdb->update( $P . 'trp_election_candidates', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );

	// Voters: one per election.
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT d.id AS drop_id, k.id AS keep_id FROM {$P}trp_election_voters d JOIN {$P}trp_election_voters k ON k.election_id = d.election_id AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ), ARRAY_A ) as $v ) {
		$run( $wpdb->update( $P . 'trp_election_ballots', array( 'voter_id' => (int) $v['keep_id'] ), array( 'voter_id' => (int) $v['drop_id'] ) ) );
		$run( $wpdb->delete( $P . 'trp_election_voters', array( 'id' => (int) $v['drop_id'] ) ) );
	}
	$run( $wpdb->update( $P . 'trp_election_voters', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );

	// Contacts: move, drop exact duplicates.
	$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$P}trp_contacts d JOIN {$P}trp_contacts k ON k.roster_id = %d AND k.type = d.type AND LOWER(k.value) = LOWER(d.value) WHERE d.roster_id = %d", $keep, $drop ) ) );
	$run( $wpdb->update( $P . 'trp_contacts', array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );

	// Eagle record (0.4.25): one per person. Moved, or combined with the kept one's.
	trp_merge_eagles( $keep, $drop, $run );

	// Newer links to a person (0.4.25): history items, event roles, emails sent,
	// new-scout records, planner links and invites.
	if ( function_exists( 'trp_history_people_table' ) ) {
		$hp = trp_history_people_table();
		$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$hp} d JOIN {$hp} k ON k.item_id = d.item_id AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ) ) );
		$run( $wpdb->update( $hp, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	}
	$erp = $P . 'trp_event_role_people';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $erp ) ) ) {
		$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$erp} d JOIN {$erp} k ON k.event_id = d.event_id AND k.role_id = d.role_id AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ) ) );
		$run( $wpdb->update( $erp, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	}
	if ( function_exists( 'trp_pick_table' ) ) {
		$ps = trp_pick_table( 'scouts' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ps ) ) ) {
			$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$ps} d JOIN {$ps} k ON k.round_id = d.round_id AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ) ) );
			$run( $wpdb->update( $ps, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
		}
	}
	if ( function_exists( 'trp_aw_merge' ) ) {
		trp_aw_merge( $keep, $drop, $run ); // Awards (0.4.44): includes/awards.php.
	}
	if ( function_exists( 'trp_mbc_merge' ) ) {
		trp_mbc_merge( $keep, $drop, $run ); // Merit badge counselors (0.4.47): includes/merit-badges.php.
	}
	$moves = array();
	if ( function_exists( 'trp_email_log_table' ) ) {
		$moves[] = trp_email_log_table();
	}
	if ( function_exists( 'trp_ns_table' ) ) {
		$moves[] = trp_ns_table();
	}
	if ( function_exists( 'trp_invites_table' ) ) {
		$moves[] = trp_invites_table();
	}
	if ( function_exists( 'trp_planner_table' ) ) {
		$moves[] = trp_planner_table( 'links' );
	}
	foreach ( $moves as $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			$run( $wpdb->update( $table, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
		}
	}

	// Families (0.4.36): the kept person's family, the other's if they had none;
	// both families become one.
	$fa                = isset( $a['family_id'] ) ? (int) $a['family_id'] : 0;
	$fb                = isset( $b['family_id'] ) ? (int) $b['family_id'] : 0;
	$data['family_id'] = $fa ? $fa : ( $fb ? $fb : null );
	if ( $fa && $fb && $fa !== $fb ) {
		$run( $wpdb->update( $P . 'trp_roster', array( 'family_id' => $fa ), array( 'family_id' => $fb ) ) );
	}
	// Registrations (0.4.36).
	if ( function_exists( 'trp_reg_people_table' ) && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', trp_reg_people_table() ) ) ) {
		$run( $wpdb->update( trp_reg_people_table(), array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	}

	// The other record goes before the kept one takes its BSA ID (unique).
	$run( $wpdb->delete( $P . 'trp_roster', array( 'id' => $drop ) ) );

	// Ranks: everything under the BSA ID that is kept.
	$final = $data['bsa_id'] ? (int) $data['bsa_id'] : 0;
	foreach ( array_unique( array_filter( array( (int) $a['bsa_id'], (int) $b['bsa_id'] ) ) ) as $old ) {
		if ( ! $final || $old === $final ) {
			continue;
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT rank_level, rank_date FROM {$P}trp_scout_ranks WHERE bsa_id = %d", $old ), ARRAY_A ) as $r ) {
			$have = $wpdb->get_var( $wpdb->prepare( "SELECT rank_date FROM {$P}trp_scout_ranks WHERE bsa_id = %d AND rank_level = %d", $final, $r['rank_level'] ) );
			if ( null === $have ) {
				$run( $wpdb->insert( $P . 'trp_scout_ranks', array( 'bsa_id' => $final, 'rank_level' => (int) $r['rank_level'], 'rank_date' => $r['rank_date'] ) ) );
			} elseif ( $r['rank_date'] < $have ) {
				$run( $wpdb->update( $P . 'trp_scout_ranks', array( 'rank_date' => $r['rank_date'] ), array( 'bsa_id' => $final, 'rank_level' => (int) $r['rank_level'] ) ) );
			}
		}
		$run( $wpdb->delete( $P . 'trp_scout_ranks', array( 'bsa_id' => $old ) ) );

		// Training (0.4.43): moves too; a course already there with the same
		// expiry is kept once, with a completion date or certificate from either.
		$tt = trp_tr_table();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tt} WHERE bsa_id = %d", $old ), ARRAY_A ) as $t ) {
			$dup = $t['expires_on']
				? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tt} WHERE bsa_id = %d AND code = %s AND expires_on = %s LIMIT 1", $final, $t['code'], $t['expires_on'] ), ARRAY_A )
				: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tt} WHERE bsa_id = %d AND code = %s AND expires_on IS NULL LIMIT 1", $final, $t['code'] ), ARRAY_A );
			if ( ! $dup ) {
				$run( $wpdb->update( $tt, array( 'bsa_id' => $final ), array( 'id' => (int) $t['id'] ) ) );
				continue;
			}
			$fill = array();
			foreach ( array( 'completed_on', 'certificate_url' ) as $c ) {
				if ( ! $dup[ $c ] && $t[ $c ] ) {
					$fill[ $c ] = $t[ $c ];
				}
			}
			if ( $fill ) {
				$run( $wpdb->update( $tt, $fill, array( 'id' => (int) $dup['id'] ) ) );
			}
			$run( $wpdb->delete( $tt, array( 'id' => (int) $t['id'] ) ) );
		}
	}

	$run( $wpdb->update( $P . 'trp_roster', $data, array( 'id' => $keep ) ) );

	// Doubleknot rows remembered per event.
	foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'trp\\_dk\\_seen\\_%'" ) as $name ) {
		$seen    = get_option( $name );
		$changed = false;
		if ( is_array( $seen ) && ! empty( $seen['rows'] ) ) {
			foreach ( $seen['rows'] as &$row ) {
				if ( isset( $row['rid'] ) && (int) $row['rid'] === $drop ) {
					$row['rid'] = $keep;
					$changed    = true;
				}
			}
			unset( $row );
		}
		if ( $changed ) {
			update_option( $name, $seen, false );
		}
	}
	// phpcs:enable

	if ( $errors ) {
		if ( $tx ) {
			$wpdb->query( 'ROLLBACK' );
		}
		return new WP_Error( 'trp_merge', __( 'The merge could not be saved, so nothing was changed:', 'troop_press' ) . ' ' . implode( '; ', array_unique( $errors ) ) );
	}
	if ( $tx ) {
		$wpdb->query( 'COMMIT' );
	}
	delete_transient( 'trp_rank_medians' );
	return true;
}

/**
 * Eagle records when merging: the other person's moves over if the kept one
 * has none. With both, they become one: the kept one's values win, blanks are
 * filled from the other, done flags and privacy are kept if either has them,
 * and notes are joined. The other Eagle record is then removed.
 *
 * @param int      $keep Roster ID kept.
 * @param int      $drop Roster ID removed.
 * @param callable $run  Records database errors.
 */
function trp_merge_eagles( $keep, $drop, $run ) {
	global $wpdb;
	if ( ! function_exists( 'trp_eagles_table' ) ) {
		return;
	}
	$t = trp_eagles_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$k = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE roster_id = %d", $keep ), ARRAY_A );
	$d = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE roster_id = %d", $drop ), ARRAY_A );
	// phpcs:enable
	if ( ! $d ) {
		return;
	}
	if ( ! $k ) {
		$run( $wpdb->update( $t, array( 'roster_id' => $keep ), array( 'id' => (int) $d['id'] ) ) );
		return;
	}
	$either = array( 'project_t55_done', 'project_district_done', 'smc_done', 'app_received_done', 'app_submitted_done', 'skip_coh', 'have_portrait', 'life_for_life', 'nest_private' );
	$data   = array();
	foreach ( $k as $col => $val ) {
		if ( in_array( $col, array( 'id', 'roster_id', 'created_at', 'updated_at', 'notes' ), true ) ) {
			continue;
		}
		if ( in_array( $col, $either, true ) ) {
			if ( ! (int) $val && (int) $d[ $col ] ) {
				$data[ $col ] = 1;
			}
		} elseif ( ( null === $val || '' === $val || '0000-00-00' === $val ) && null !== $d[ $col ] && '' !== $d[ $col ] && '0000-00-00' !== $d[ $col ] ) {
			$data[ $col ] = $d[ $col ];
		}
	}
	$notes = array_unique( array_filter( array( trim( (string) $k['notes'] ), trim( (string) $d['notes'] ) ), 'strlen' ) );
	if ( count( $notes ) > 1 ) {
		$data['notes'] = implode( "\n\n", $notes );
	} elseif ( '' === trim( (string) $k['notes'] ) && $notes ) {
		$data['notes'] = reset( $notes );
	}
	if ( ! empty( $k['created_at'] ) && ! empty( $d['created_at'] ) && $d['created_at'] < $k['created_at'] ) {
		$data['created_at'] = $d['created_at'];
	}
	// The other record goes first: roster_id is unique.
	$run( $wpdb->delete( $t, array( 'id' => (int) $d['id'] ) ) );
	$data['updated_at'] = current_time( 'mysql', true );
	$run( $wpdb->update( $t, $data, array( 'id' => (int) $k['id'] ) ) );
}

function trp_merge_handle() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$a = isset( $_POST['a'] ) ? absint( $_POST['a'] ) : 0;
	$b = isset( $_POST['b'] ) ? absint( $_POST['b'] ) : 0;
	check_admin_referer( 'trp_merge_' . $a . '_' . $b );
	$choose = array();
	if ( isset( $_POST['choose'] ) && is_array( $_POST['choose'] ) ) {
		foreach ( wp_unslash( $_POST['choose'] ) as $f => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized here.
			$choose[ sanitize_key( $f ) ] = 'b' === $v ? 'b' : 'a';
		}
	}
	$gone   = trp_merge_person( $b );
	$result = trp_merge_people( $a, $b, $choose );
	if ( is_wp_error( $result ) ) {
		trp_admin_flash( array( array( 'type' => 'error', 'html' => esc_html( $result->get_error_message() ) ) ) );
		wp_safe_redirect( trp_merge_url( $a, $b ) );
		exit;
	}
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				/* translators: %s: name of the record merged in */
				'html' => esc_html( sprintf( __( 'Merged. %s’s record was combined into this one and removed.', 'troop_press' ), trp_import_person_label( $gone ) ) ),
			),
		)
	);
	wp_safe_redirect( trp_profile_url( $a ) );
	exit;
}
add_action( 'admin_post_trp_merge', 'trp_merge_handle' );

/* ----- Screens ----- */

function trp_merge_pick_label( $r ) {
	$type = trp_import_type_label( $r['member_type'] );
	return trp_import_person_label( $r ) . ' · ' . $type . ' · ' . $r['status'] . ( $r['bsa_id'] ? ' · BSA ' . $r['bsa_id'] : '' ) . ' #' . $r['id'];
}

function trp_merge_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$a = isset( $_GET['a'] ) ? absint( $_GET['a'] ) : 0;
	$b = isset( $_GET['b'] ) ? absint( $_GET['b'] ) : 0;
	if ( ! $b && isset( $_GET['other'] ) && preg_match( '/#(\d+)\s*$/', sanitize_text_field( wp_unslash( $_GET['other'] ) ), $m ) ) {
		$b = (int) $m[1];
	}
	if ( ! $a && isset( $_GET['first'] ) && preg_match( '/#(\d+)\s*$/', sanitize_text_field( wp_unslash( $_GET['first'] ) ), $m ) ) {
		$a = (int) $m[1];
	}
	$pick2 = ! empty( $_GET['pick2'] );
	// phpcs:enable
	$pa = trp_merge_person( $a );
	$pb = trp_merge_person( $b );

	echo '<div class="wrap trp-merge">';
	echo '<p><a href="' . esc_url( $pa ? trp_profile_url( $a ) : trp_admin_url( 'roster' ) ) . '">' . esc_html( $pa ? __( '← Profile', 'troop_press' ) : __( '← Roster', 'troop_press' ) ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Merge People', 'troop_press' ) . '</h1>';
	trp_admin_render_notices();
	if ( $pick2 ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Tick exactly two people on the Roster to merge them, or choose them below.', 'troop_press' ) . '</p></div>';
	}

	if ( $pa && $pb && $a !== $b ) {
		trp_merge_render_compare( $pa, $pb );
	} else {
		trp_merge_render_pick( $pa );
	}
	echo '</div>';
	?>
	<style>
		.trp-merge .widefat { max-width: 1100px; }
		.trp-merge td.is-same { color: #646970; }
		.trp-merge label.trp-merge-opt { display: block; }
		.trp-merge .trp-merge-warn { max-width: 1100px; }
		.trp-merge h2 { margin-top: 1.5em; }
	</style>
	<?php
}

/**
 * Choose who to merge (and the list of likely duplicates).
 *
 * @param array|null $pa The first person, if already chosen.
 */
function trp_merge_render_pick( $pa ) {
	global $wpdb;
	$all = $wpdb->get_results( "SELECT id, member_type, status, first_name, middle_name, last_name, suffix, bsa_id FROM {$wpdb->prefix}trp_roster ORDER BY last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="trp-merge">
		<datalist id="trp-merge-people">
			<?php foreach ( $all as $r ) : ?>
				<option value="<?php echo esc_attr( trp_merge_pick_label( $r ) ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<?php if ( $pa ) : ?>
			<input type="hidden" name="a" value="<?php echo (int) $pa['id']; ?>">
			<p>
				<?php
				/* translators: %s: person */
				echo esc_html( sprintf( __( 'Merge %s with:', 'troop_press' ), trp_merge_pick_label( $pa ) ) );
				?>
			</p>
		<?php else : ?>
			<p><label><?php esc_html_e( 'First person (kept):', 'troop_press' ); ?><br>
				<input type="text" list="trp-merge-people" class="regular-text" name="first" required></label></p>
			<p><?php esc_html_e( 'Second person (merged in and removed):', 'troop_press' ); ?></p>
		<?php endif; ?>
		<p><input type="text" list="trp-merge-people" class="regular-text" name="other" required aria-label="<?php esc_attr_e( 'Person to merge in', 'troop_press' ); ?>">
			<?php submit_button( __( 'Compare', 'troop_press' ), 'primary', '', false ); ?></p>
	</form>
	<?php if ( ! $pa ) : ?>
		<script>
		document.querySelector('.trp-merge form').addEventListener('submit', function () {
			var f = this.querySelector('[name=first]'), m = f && f.value.match(/#(\d+)\s*$/);
			if (m) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'a'; h.value = m[1]; this.appendChild(h); f.disabled = true; }
		});
		</script>
	<?php endif; ?>
	<?php
	$pairs = trp_merge_suggestions( $pa ? (int) $pa['id'] : 0 );
	echo '<h2>' . esc_html__( 'Possible duplicates', 'troop_press' ) . '</h2>';
	if ( ! $pairs ) {
		echo '<p>' . esc_html__( 'None found (same name, or same last name and date of birth).', 'troop_press' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><tbody>';
	foreach ( $pairs as $pair ) {
		$two_ids = $pair[0]['bsa_id'] && $pair[1]['bsa_id'] && $pair[0]['bsa_id'] !== $pair[1]['bsa_id'];
		echo '<tr><td>' . esc_html( trp_merge_pick_label( $pair[0] ) ) . '</td><td>' . esc_html( trp_merge_pick_label( $pair[1] ) ) . '</td><td>' . ( $two_ids ? esc_html__( 'Different BSA IDs: check first', 'troop_press' ) : '' ) . '</td><td><a class="button" href="' . esc_url( trp_merge_url( $pair[0]['id'], $pair[1]['id'] ) ) . '">' . esc_html__( 'Compare', 'troop_press' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * Side by side, with a choice for each field that differs.
 *
 * @param array $pa Kept.
 * @param array $pb Merged in.
 */
function trp_merge_render_compare( $pa, $pb ) {
	$ca = trp_merge_counts( $pa );
	$cb = trp_merge_counts( $pb );
	$a  = (int) $pa['id'];
	$b  = (int) $pb['id'];
	?>
	<p>
		<?php esc_html_e( 'A is kept (its profile link stays the same) and B is removed. Everything recorded for B moves to A. Choose which value to keep where they differ.', 'troop_press' ); ?>
		<a href="<?php echo esc_url( trp_merge_url( $b, $a ) ); ?>"><?php esc_html_e( 'Swap A and B', 'troop_press' ); ?></a>
	</p>
	<?php if ( $pa['bsa_id'] && $pb['bsa_id'] && $pa['bsa_id'] !== $pb['bsa_id'] ) : ?>
		<div class="notice notice-warning inline trp-merge-warn"><p><?php esc_html_e( 'These two have different BSA IDs. Make sure they really are the same person (not a parent and child with the same name). Ranks under the BSA ID you do not keep move to the one you keep.', 'troop_press' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $pa['member_type'] !== $pb['member_type'] ) : ?>
		<div class="notice notice-info inline trp-merge-warn"><p><?php esc_html_e( 'One is a youth and one an adult: this is normal for a scout who is now registered as an adult. Choose the member type to keep below.', 'troop_press' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_merge">
		<input type="hidden" name="a" value="<?php echo (int) $a; ?>">
		<input type="hidden" name="b" value="<?php echo (int) $b; ?>">
		<?php wp_nonce_field( 'trp_merge_' . $a . '_' . $b ); ?>
		<table class="widefat striped">
			<thead><tr>
				<th></th>
				<th><a href="<?php echo esc_url( trp_profile_url( $a ) ); ?>"><?php echo esc_html( 'A · #' . $a ); ?></a> <?php esc_html_e( '(kept)', 'troop_press' ); ?></th>
				<th><a href="<?php echo esc_url( trp_profile_url( $b ) ); ?>"><?php echo esc_html( 'B · #' . $b ); ?></a> <?php esc_html_e( '(removed)', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( trp_merge_fields( $pa ) as $f ) : ?>
				<?php
				$va   = $pa[ $f ];
				$vb   = $pb[ $f ];
				$ea   = null === $va || '' === $va;
				$eb   = null === $vb || '' === $vb;
				$same = (string) $va === (string) $vb;
				if ( $same && $ea ) {
					continue; // Both blank.
				}
				$pick = $ea && ! $eb ? 'b' : 'a';
				// Registration details: the later expiry is the newer record.
				if ( in_array( $f, array( 'reg_expires', 'ypt_expires' ), true ) && ! $ea && ! $eb && $vb > $va ) {
					$pick = 'b';
				}
				?>
				<tr>
					<th scope="row"><?php echo esc_html( trp_merge_label( $f ) ); ?></th>
					<?php if ( $same ) : ?>
						<td class="is-same" colspan="2"><?php echo esc_html( trp_merge_show( $f, $va ) ); ?></td>
					<?php else : ?>
						<?php foreach ( array( 'a' => $va, 'b' => $vb ) as $side => $v ) : ?>
							<td><label class="trp-merge-opt"><input type="radio" name="choose[<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( $side ); ?>" <?php checked( $pick, $side ); ?>> <?php echo esc_html( trp_merge_show( $f, $v ) ); ?></label></td>
						<?php endforeach; ?>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			<tr><th scope="row"><?php esc_html_e( 'Records', 'troop_press' ); ?></th>
				<?php foreach ( array( $ca, $cb ) as $c ) : ?>
					<td>
						<?php
						$parts = array();
						foreach ( $c as $label => $n ) {
							if ( $n ) {
								$parts[] = $label . ' ' . $n;
							}
						}
						echo esc_html( $parts ? implode( ' · ', $parts ) : __( 'None', 'troop_press' ) );
						?>
					</td>
				<?php endforeach; ?>
			</tr>
			</tbody>
		</table>
		<p><?php esc_html_e( 'Where both have a record for the same event, the better attendance is kept (present, then day only, then registered). Where both are in a patrol for the same term, or a voter in the same election, A’s is kept.', 'troop_press' ); ?></p>
		<p class="submit">
			<?php submit_button( __( 'Merge B into A', 'troop_press' ), 'primary', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Merge these two records? B will be removed. This cannot be undone.', 'troop_press' ) ) . "');" ) ); ?>
			<a class="button" href="<?php echo esc_url( trp_merge_url( $a, 0 ) ); ?>"><?php esc_html_e( 'Choose someone else', 'troop_press' ); ?></a>
		</p>
	</form>
	<?php
}
