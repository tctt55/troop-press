<?php
/**
 * Patrols active by term (0.4.27). A patrol can be on for some terms and off
 * for others: trp_patrol_terms holds a setting per patrol per term, made on
 * Patrol Assignments. A term with no setting of its own follows the patrol's
 * Active box (Patrols > Edit), so terms nobody touched look as before.
 *
 * Use trp_patrol_active_sql( $term, 'p' ) in a query, or
 * trp_patrol_active_ids( $term ) for the IDs.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** @return string */
function trp_patrol_terms_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_patrol_terms';
}

/**
 * Table (DB 1.33.0).
 *
 * @param string $charset Charset clause.
 */
function trp_create_patrol_term_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_patrol_terms_table() . " (
  patrol_id bigint(20) unsigned NOT NULL,
  term_start date NOT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (patrol_id,term_start),
  KEY term_start (term_start)
) {$charset};"
	);
}

/**
 * SQL that is true when the patrol (table alias $alias) is active in a term.
 *
 * @param string $term  Term start.
 * @param string $alias Alias of the patrols table in the query.
 * @return string
 */
function trp_patrol_active_sql( $term, $alias = 'p' ) {
	global $wpdb;
	$alias = preg_replace( '/[^a-z0-9_]/i', '', $alias );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and alias are code.
	return $wpdb->prepare( "COALESCE( ( SELECT ptx.active FROM " . trp_patrol_terms_table() . " ptx WHERE ptx.patrol_id = {$alias}.id AND ptx.term_start = %s ), {$alias}.is_active ) = 1", $term );
}

/**
 * Patrols active in a term.
 *
 * @param string $term Term start.
 * @return int[]
 */
function trp_patrol_active_ids( $term ) {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( "SELECT p.id FROM {$wpdb->prefix}trp_patrols p WHERE " . trp_patrol_active_sql( $term, 'p' ) . ' ORDER BY p.name' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Turn a patrol on or off for one term.
 *
 * @param int    $patrol_id Patrol.
 * @param string $term      Term start.
 * @param bool   $on        Active that term.
 * @return bool
 */
function trp_patrol_set_term_active( $patrol_id, $term, $on ) {
	global $wpdb;
	if ( ! trp_term_is_start( $term ) || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $patrol_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false;
	}
	return false !== $wpdb->query(
		$wpdb->prepare(
			'INSERT INTO ' . trp_patrol_terms_table() . ' (patrol_id, term_start, active, updated_by, updated_at) VALUES (%d, %s, %d, %d, %s)
			ON DUPLICATE KEY UPDATE active = VALUES(active), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$patrol_id,
			$term,
			$on ? 1 : 0,
			get_current_user_id(),
			current_time( 'mysql', true )
		)
	);
}
