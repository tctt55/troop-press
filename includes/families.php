<?php
/**
 * Families (0.4.36): who on the roster belongs together, for family
 * registration links.
 *
 * trp_roster.family_id: everyone in a family has the same number (the roster
 * id of whoever started it; after that it is only a label, so that person
 * leaving or being deleted changes nothing). Blank = not in a family. A
 * person is in one family at most.
 *
 * Suggestions come from people sharing an email address (parents' addresses
 * on scouts' records, from my.Scouting); a leader accepts or dismisses them.
 * Unit addresses are left out (they forward to one scout's family only, but
 * are per scout), and so is any address shared by too many people (a
 * troop-wide list).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An address shared by more people than this is not a family's. */
const TRP_FAMILY_MAX_SHARED = 8;

/**
 * A person's family number, 0 if none.
 *
 * @param int $roster_id Person.
 * @return int
 */
function trp_family_of( $roster_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT family_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * The people in a family.
 *
 * @param int  $family_id   Family number.
 * @param bool $active_only Only active people.
 * @return array[] id, first_name, last_name, goes_by, member_type, status, remote.
 */
function trp_family_members( $family_id, $active_only = false ) {
	global $wpdb;
	if ( ! $family_id ) {
		return array();
	}
	// return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, first_name, last_name, goes_by, member_type, status FROM … (before 0.4.43: remote)
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, first_name, last_name, goes_by, member_type, status, remote FROM {$wpdb->prefix}trp_roster WHERE family_id = %d" . ( $active_only ? " AND status = 'active'" : '' ) . " ORDER BY member_type = 'youth' DESC, first_name, id", $family_id ), ARRAY_A );
}

/**
 * Put $b (and anyone in $b's family) in $a's family.
 *
 * @param int $a Person whose family it is.
 * @param int $b Person joining.
 * @return int|WP_Error Family number.
 */
function trp_family_join( $a, $b ) {
	global $wpdb;
	$t = $wpdb->prefix . 'trp_roster';
	$a = (int) $a;
	$b = (int) $b;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $a || ! $b || 2 !== (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE id IN (%d, %d)", $a, $b ) ) ) {
		return new WP_Error( 'family', __( 'Choose two different people on the roster.', 'troop_press' ) );
	}
	$fa = trp_family_of( $a );
	$fb = trp_family_of( $b );
	$fa = $fa ? $fa : $a;
	$wpdb->update( $t, array( 'family_id' => $fa ), array( 'id' => $a ) );
	if ( $fb && $fb !== $fa ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET family_id = %d WHERE family_id = %d", $fa, $fb ) );
	} else {
		$wpdb->update( $t, array( 'family_id' => $fa ), array( 'id' => $b ) );
	}
	// phpcs:enable
	return $fa;
}

/**
 * Take a person out of their family (a family of one is no family).
 *
 * @param int $roster_id Person.
 */
function trp_family_leave( $roster_id ) {
	global $wpdb;
	$t   = $wpdb->prefix . 'trp_roster';
	$fid = trp_family_of( $roster_id );
	if ( ! $fid ) {
		return;
	}
	$wpdb->update( $t, array( 'family_id' => null ), array( 'id' => (int) $roster_id ) );
	$left = trp_family_members( $fid );
	if ( 1 === count( $left ) ) {
		$wpdb->update( $t, array( 'family_id' => null ), array( 'id' => (int) $left[0]['id'] ) );
	}
}

/**
 * Put a group in one family: an existing family among them is kept (the
 * largest), the rest join it.
 *
 * @param int[] $ids People.
 * @return int|WP_Error Family number.
 */
function trp_family_make( $ids ) {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	if ( count( $ids ) < 2 ) {
		return new WP_Error( 'family', __( 'A family needs at least two people.', 'troop_press' ) );
	}
	$sizes = array();
	foreach ( $ids as $id ) {
		$f = trp_family_of( $id );
		if ( $f ) {
			$sizes[ $id ] = count( trp_family_members( $f ) );
		}
	}
	arsort( $sizes );
	$lead = $sizes ? (int) array_key_first( $sizes ) : $ids[0];
	$fid  = 0;
	foreach ( $ids as $id ) {
		if ( $id !== $lead ) {
			$fid = trp_family_join( $lead, $id );
			if ( is_wp_error( $fid ) ) {
				return $fid;
			}
		}
	}
	return $fid;
}

/**
 * A person's name as shown in family lists.
 *
 * @param array $p Row with first_name, last_name, goes_by.
 * @return string
 */
function trp_family_name( $p ) {
	return trim( ( ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] );
}

/* ----- Suggestions ----- */

/**
 * Groups of people who share an email address and are not yet one family.
 *
 * @return array[] key, ids[], emails[].
 */
function trp_family_suggestions() {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.roster_id, LOWER(TRIM(c.value)) AS email
			FROM {$wpdb->prefix}trp_contacts c JOIN {$wpdb->prefix}trp_roster r ON r.id = c.roster_id
			WHERE c.type = 'email' AND COALESCE(c.label, '') <> %s AND c.source <> 'unit' AND TRIM(c.value) <> ''",
			TRP_UNIT_EMAIL_LABEL
		),
		ARRAY_A
	);
	$info = array();
	foreach ( $wpdb->get_results( "SELECT id, family_id, status FROM {$wpdb->prefix}trp_roster", ARRAY_A ) as $p ) {
		$info[ (int) $p['id'] ] = $p;
	}
	// phpcs:enable
	$by_email = array();
	foreach ( $rows as $r ) {
		$by_email[ $r['email'] ][ (int) $r['roster_id'] ] = true;
	}
	// Join people who share an address (union-find).
	$parent = array();
	$find   = function ( $x ) use ( &$parent, &$find ) {
		if ( ! isset( $parent[ $x ] ) ) {
			$parent[ $x ] = $x;
		}
		return $parent[ $x ] === $x ? $x : ( $parent[ $x ] = $find( $parent[ $x ] ) );
	};
	$emails_of = array();
	foreach ( $by_email as $email => $set ) {
		$ids = array_keys( $set );
		if ( count( $ids ) < 2 || count( $ids ) > TRP_FAMILY_MAX_SHARED ) {
			continue;
		}
		foreach ( $ids as $id ) {
			$parent[ $find( $id ) ] = $find( $ids[0] );
			$emails_of[ $id ][]     = $email;
		}
	}
	$groups = array();
	foreach ( array_keys( $parent ) as $id ) {
		$groups[ $find( $id ) ][] = $id;
	}
	$dismissed = (array) get_option( 'trp_family_dismissed', array() );
	$out       = array();
	foreach ( $groups as $ids ) {
		sort( $ids );
		$fams   = array();
		$active = false;
		$emails = array();
		foreach ( $ids as $id ) {
			$fams[]  = isset( $info[ $id ] ) ? (int) $info[ $id ]['family_id'] : 0;
			$active  = $active || ( isset( $info[ $id ] ) && 'active' === $info[ $id ]['status'] );
			$emails  = array_merge( $emails, $emails_of[ $id ] ?? array() );
		}
		$same = 1 === count( array_unique( $fams ) ) && $fams[0];
		$key  = md5( implode( ',', $ids ) );
		if ( count( $ids ) < 2 || $same || ! $active || in_array( $key, $dismissed, true ) ) {
			continue;
		}
		$out[] = array(
			'key'    => $key,
			'ids'    => $ids,
			'emails' => array_values( array_unique( $emails ) ),
		);
	}
	return $out;
}

/**
 * Don't suggest this group again (until its people change).
 *
 * @param string $key Suggestion key.
 */
function trp_family_dismiss( $key ) {
	$list   = (array) get_option( 'trp_family_dismissed', array() );
	$list[] = (string) $key;
	update_option( 'trp_family_dismissed', array_values( array_unique( $list ) ), false );
}
