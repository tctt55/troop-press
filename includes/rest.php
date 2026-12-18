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
 *     are not included.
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
			),
		)
	);
}
add_action( 'rest_api_init', 'trp_rest_routes' );

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function trp_rest_roster( $request ) {
	global $wpdb;
	$P     = $wpdb->prefix;
	$term  = trp_term_current();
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
	$sql  = "SELECT r.id, r.bsa_id, r.first_name, r.middle_name, r.last_name, r.suffix, r.goes_by, r.member_type, r.status, r.school, r.grad_year, r.date_joined, p.name AS patrol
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

	$out = array();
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
			'school'      => (string) $p['school'],
			'grad_year'   => $p['grad_year'] ? (int) $p['grad_year'] : null,
			'date_joined' => $p['date_joined'],
			'unit_email'  => 'youth' === $p['member_type'] && function_exists( 'trp_scout_unit_email' ) ? trp_scout_unit_email( $p ) : '',
			'emails'      => isset( $contacts[ $id ]['emails'] ) ? $contacts[ $id ]['emails'] : array(),
			'phones'      => isset( $contacts[ $id ]['phones'] ) ? $contacts[ $id ]['phones'] : array(),
		);
	}
	return rest_ensure_response(
		array(
			'term'   => $term['label'],
			'count'  => count( $out ),
			'people' => $out,
		)
	);
}
