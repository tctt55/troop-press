<?php
/**
 * Private REST API for TroopPress admins' own tools (e.g. a Google Sheet's
 * Apps Script). Nothing here is public: every route needs a logged-in
 * TroopPress admin. Scripts sign in with a WordPress Application Password
 * (Users > Profile > Application Passwords), sent as HTTP Basic auth over HTTPS.
 *
 *   GET /wp-json/troop-press/v1/roster
 *       ?type=youth|adult|parent|all   (default youth)
 *       &status=active|all             (default active)
 *     People with their current patrol, unit email and Contacts (emails and
 *     phones with their labels: Scout, Parent 1, Parent 2…). Dates of birth
 *     are not included. Each person also has positions: their current
 *     positions' titles (0.4.37).
 *       &term=Y-m-d  (0.4.56) A term's start date: patrol and positions
 *                    for that term instead (e.g. the coming one). The answer
 *                    lists the previous, current and next terms in "terms".
 *
 *   POST /wp-json/troop-press/v1/roster/push   (0.4.37)
 *     A sheet sends what it has, TroopPress adds what's missing:
 *       { "apply": false, "people": [ { "key": "12", "bsa_id": 123, "first": "",
 *         "goes_by": "", "last": "", "who": "youth|adult", "active": true,
 *         "emails": [ { "value": "", "label": "Scout|Parent 1|Parent 2|" } ],
 *         "unit_email": "" } ] }
 *     Matched by BSA ID, else first name or nickname + last name. Emails the
 *     person doesn't have are added (none are removed); a unit email is saved
 *     for a scout; active / inactive follows the sheet. With apply false
 *     (the default) nothing is saved: the answer lists what would change.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_rest_routes() {
	register_rest_route(
		'troop-press/v1',
		'/roster',
		array(
			'methods'             => 'GET',
			'callback'            => 'trp_rest_roster',
			'permission_callback' => function () {
				// return current_user_can( trp_admin_capability() ); (permissions by position, 1.24.0)
				return trp_can( 'roster', 'view' ) && trp_can_personal();
			},
			'args'                => array(
				'type'   => array(
					'type'    => 'string',
					'default' => 'youth',
					'enum'    => array( 'youth', 'adult', 'parent', 'all' ),
				),
				'status' => array(
					'type'    => 'string',
					'default' => 'active',
					'enum'    => array( 'active', 'all' ),
				),
				// A term's start date (0.4.56): patrols and positions for that term.
				'term'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);
	register_rest_route(
		'troop-press/v1',
		'/roster/push',
		array(
			'methods'             => 'POST',
			'callback'            => 'trp_rest_roster_push',
			'permission_callback' => function () {
				return trp_can( 'roster', 'edit' ) && trp_can_personal();
			},
			'args'                => array(
				'apply'  => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'people' => array(
					'type'     => 'array',
					'required' => true,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'trp_rest_routes' );

/**
 * Current positions' titles by person.
 *
 * @param int[]  $ids  Roster IDs.
 * @param string $term A term's start date: positions held in that term (0.4.56). '' = held today.
 * @return array roster ID => string[]
 */
function trp_rest_positions( $ids, $term = '' ) {
	global $wpdb;
	$P   = $wpdb->prefix;
	$out = array();
	if ( ! $ids || ! function_exists( 'trp_access_current_sql' ) ) {
		return $out;
	}
	$in   = implode( ',', array_map( 'intval', $ids ) );
	$when = '' !== $term && function_exists( 'trp_assignment_in_term_sql' ) ? trp_assignment_in_term_sql( $term, 'a' ) : trp_access_current_sql( 'a' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $wpdb->get_results( "SELECT a.roster_id, pos.title FROM {$P}trp_assignments a JOIN {$P}trp_positions pos ON pos.id = a.position_id WHERE a.roster_id IN ({$in}) AND " . $when . ' ORDER BY pos.sort_order, pos.title', ARRAY_A ) as $r ) {
		if ( ! in_array( $r['title'], $out[ (int) $r['roster_id'] ] ?? array(), true ) ) {
			$out[ (int) $r['roster_id'] ][] = $r['title'];
		}
	}
	return $out;
}

/** Lower-case letters only, for matching names. */
function trp_rest_norm( $s ) {
	return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
}

/**
 * The sheet's people pushed in: add missing emails, unit emails and status.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function trp_rest_roster_push( $request ) {
	global $wpdb;
	$R     = $wpdb->prefix . 'trp_roster';
	$C     = $wpdb->prefix . 'trp_contacts';
	$apply = (bool) $request['apply'];
	$rows  = $request['people'];
	if ( ! is_array( $rows ) || count( $rows ) > 3000 ) {
		return new WP_Error( 'trp_push', __( 'Send a list of at most 3000 people.', 'troop_press' ), array( 'status' => 400 ) );
	}

	// Everyone, for matching. phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$all   = $wpdb->get_results( "SELECT id, bsa_id, first_name, last_name, suffix, goes_by, member_type, status FROM {$R}", ARRAY_A );
	$by_id = array();
	$bsa   = array();
	$names = array();
	foreach ( $all as $p ) {
		$by_id[ (int) $p['id'] ] = $p;
		if ( $p['bsa_id'] ) {
			$bsa[ (int) $p['bsa_id'] ][] = (int) $p['id'];
		}
		$last = trp_rest_norm( $p['last_name'] );
		foreach ( array_unique( array_filter( array( trp_rest_norm( $p['first_name'] ), trp_rest_norm( $p['goes_by'] ) ) ) ) as $f ) {
			$names[ $f . '|' . $last ][] = (int) $p['id'];
		}
	}
	$emails = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_results( "SELECT roster_id, value, label FROM {$C} WHERE type = 'email'", ARRAY_A ) as $c ) {
		$emails[ (int) $c['roster_id'] ][] = $c;
	}
	$labels = array( 'Scout', 'Parent 1', 'Parent 2', 'Home', 'Cell', 'Work' );

	$out  = array();
	$seen = array();
	foreach ( $rows as $row ) {
		$row   = is_array( $row ) ? $row : array();
		$key   = isset( $row['key'] ) ? (string) $row['key'] : '';
		$adult = isset( $row['who'] ) && 'adult' === $row['who'];
		$res   = array(
			'key'     => $key,
			'id'      => 0,
			'name'    => '',
			'match'   => '',
			'changes' => array(),
		);
		// Match: BSA ID, else name (scouts with scouts, adults with adults and parents).
		$cands = array();
		$b     = isset( $row['bsa_id'] ) ? (int) preg_replace( '/\D/', '', (string) $row['bsa_id'] ) : 0;
		if ( $b && isset( $bsa[ $b ] ) ) {
			$cands          = $bsa[ $b ];
			$res['match']   = 'bsa_id';
		} else {
			$last = trp_rest_norm( $row['last'] ?? '' );
			foreach ( array( $row['first'] ?? '', $row['goes_by'] ?? '' ) as $f ) {
				$f = trp_rest_norm( $f );
				if ( $f && $last && isset( $names[ $f . '|' . $last ] ) ) {
					$cands = array_merge( $cands, $names[ $f . '|' . $last ] );
				}
			}
			$cands = array_values(
				array_filter(
					array_unique( $cands ),
					function ( $id ) use ( $by_id, $adult ) {
						return $adult === ( 'youth' !== $by_id[ $id ]['member_type'] );
					}
				)
			);
			$res['match'] = 'name';
		}
		if ( 1 !== count( $cands ) ) {
			$res['match'] = $cands ? 'several' : 'none';
			$out[]        = $res;
			continue;
		}
		$id          = $cands[0];
		$p           = $by_id[ $id ];
		$res['id']   = $id;
		$res['name'] = trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] );
		if ( isset( $seen[ $id ] ) ) {
			$res['match'] = 'duplicate'; // A second sheet row for the same person: only the first is used.
			$out[]        = $res;
			continue;
		}
		$seen[ $id ] = true;

		// Emails the person doesn't have yet.
		$have      = $emails[ $id ] ?? array();
		$have_vals = array_map(
			function ( $c ) {
				return strtolower( $c['value'] );
			},
			$have
		);
		$used      = wp_list_pluck( $have, 'label' );
		foreach ( (array) ( $row['emails'] ?? array() ) as $e ) {
			$value = strtolower( trim( (string) ( is_array( $e ) ? ( $e['value'] ?? '' ) : $e ) ) );
			$label = is_array( $e ) && in_array( $e['label'] ?? '', $labels, true ) ? $e['label'] : '';
			if ( '' === $value || ! is_email( $value ) || in_array( $value, $have_vals, true ) ) {
				continue;
			}
			if ( 'youth' !== $p['member_type'] && ( 0 === strpos( $label, 'Parent' ) || 'Scout' === $label ) ) {
				$label = ''; // An adult's own record: no scout or parent labels.
			}
			if ( '' !== $label && in_array( $label, $used, true ) ) {
				$label = ''; // The slot is taken by another address: add it unlabelled.
			}
			$res['changes'][] = array(
				'field' => 'email',
				'label' => $label,
				'to'    => $value,
			);
			$have_vals[] = $value;
			$used[]      = $label;
			if ( $apply ) {
				$wpdb->insert(
					$C,
					array(
						'roster_id'  => $id,
						'type'       => 'email',
						'value'      => $value,
						'label'      => '' === $label ? null : $label,
						'source'     => 'sheet',
						'created_at' => current_time( 'mysql' ),
					)
				);
			}
		}

		// Unit email (scouts).
		$unit = strtolower( trim( (string) ( $row['unit_email'] ?? '' ) ) );
		if ( 'youth' === $p['member_type'] && '' !== $unit && is_email( $unit ) ) {
			$saved = trp_unit_email_saved( $id );
			if ( $saved !== $unit ) {
				$res['changes'][] = array(
					'field' => 'unit_email',
					'from'  => $saved,
					'to'    => $unit,
				);
				if ( $apply ) {
					trp_unit_email_set( $id, $unit );
				}
			}
		}

		// Active / inactive (alumni stays alumni when the sheet says not active).
		if ( isset( $row['active'] ) && '' !== $row['active'] && null !== $row['active'] ) {
			$on = filter_var( $row['active'], FILTER_VALIDATE_BOOLEAN );
			$to = $on ? 'active' : ( 'active' === $p['status'] ? 'inactive' : $p['status'] );
			if ( $to !== $p['status'] ) {
				$res['changes'][] = array(
					'field' => 'status',
					'from'  => $p['status'],
					'to'    => $to,
				);
				if ( $apply ) {
					$wpdb->update(
						$R,
						array(
							'status'     => $to,
							'updated_at' => current_time( 'mysql', true ),
						),
						array( 'id' => $id )
					);
				}
			}
		}
		$out[] = $res;
	}
	return rest_ensure_response(
		array(
			'applied' => $apply,
			'people'  => $out,
		)
	);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function trp_rest_roster( $request ) {
	global $wpdb;
	$P     = $wpdb->prefix;
	$term  = trp_term_current();
	// A chosen term (0.4.56), e.g. the coming one: its patrols and positions.
	$asked = (string) $request['term'];
	$pick  = '' !== $asked && trp_term_is_start( $asked );
	if ( $pick ) {
		$term = trp_term_for_date( $asked );
	}
	$where = array( '1=1' );
	$args  = array( $term['start'] ); // The patrol join's placeholder comes first.
	if ( 'all' !== $request['type'] ) {
		$where[] = 'r.member_type = %s';
		$args[]  = $request['type'];
	}
	if ( 'active' === $request['status'] ) {
		$where[] = "r.status = 'active'";
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$sql  = "SELECT r.id, r.bsa_id, r.first_name, r.middle_name, r.last_name, r.suffix, r.goes_by, r.member_type, r.status, r.school, r.grad_year, r.date_joined, r.elementary_school_id, r.middle_school_id, r.high_school_id, p.name AS patrol
		FROM {$P}trp_roster r
		LEFT JOIN {$P}trp_patrol_members m ON m.roster_id = r.id AND m.term_start = %s
		LEFT JOIN {$P}trp_patrols p ON p.id = m.patrol_id
		WHERE " . implode( ' AND ', $where ) . '
		ORDER BY r.last_name, r.first_name';
	$people = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

	$contacts = array();
	if ( $people ) {
		$ids = implode( ',', array_map( 'intval', wp_list_pluck( $people, 'id' ) ) );
		foreach ( $wpdb->get_results( "SELECT roster_id, type, value, label, source FROM {$P}trp_contacts WHERE roster_id IN ({$ids}) ORDER BY id", ARRAY_A ) as $c ) {
			$contacts[ (int) $c['roster_id'] ][ 'email' === $c['type'] ? 'emails' : 'phones' ][] = array(
				'value'  => $c['value'],
				'label'  => (string) $c['label'],
				'source' => (string) $c['source'],
			);
		}
	}
	// phpcs:enable

	// $positions = trp_rest_positions( wp_list_pluck( $people, 'id' ) );
	$positions = trp_rest_positions( wp_list_pluck( $people, 'id' ), $pick ? $term['start'] : '' );
	$out       = array();
	foreach ( $people as $p ) {
		$id    = (int) $p['id'];
		$out[] = array(
			'id'          => $id,
			'bsa_id'      => $p['bsa_id'] ? (int) $p['bsa_id'] : null,
			'first_name'  => $p['first_name'],
			'middle_name' => (string) $p['middle_name'],
			'last_name'   => $p['last_name'],
			'suffix'      => (string) $p['suffix'],
			'goes_by'     => (string) $p['goes_by'],
			'member_type' => $p['member_type'],
			'status'      => $p['status'],
			'patrol'      => (string) $p['patrol'],
			// 'school'      => (string) $p['school'],
			'school'      => function_exists( 'trp_school_text' ) ? trp_school_text( $p ) : (string) $p['school'], // Current school (0.4.58).
			'grad_year'   => $p['grad_year'] ? (int) $p['grad_year'] : null,
			'date_joined' => $p['date_joined'],
			'unit_email'  => 'youth' === $p['member_type'] && function_exists( 'trp_scout_unit_email' ) ? trp_scout_unit_email( $p ) : '',
			'emails'      => isset( $contacts[ $id ]['emails'] ) ? $contacts[ $id ]['emails'] : array(),
			'phones'      => isset( $contacts[ $id ]['phones'] ) ? $contacts[ $id ]['phones'] : array(),
			'positions'   => isset( $positions[ $id ] ) ? $positions[ $id ] : array(),
		);
	}
	// Terms to choose from (0.4.56): previous, current, next.
	$current = trp_term_current();
	$terms   = array();
	foreach ( array( -1, 0, 1 ) as $step ) {
		$t       = 0 === $step ? $current : trp_term_shift( $current, $step );
		$terms[] = array(
			'start'   => $t['start'],
			'end'     => $t['end'],
			'label'   => $t['label'],
			'current' => 0 === $step,
		);
	}
	return rest_ensure_response(
		array(
			'term'       => $term['label'],
			'term_start' => $term['start'],
			'terms'      => $terms,
			'count'      => count( $out ),
			'people'     => $out,
		)
	);
}
