<?php
/**
 * Awards (0.4.44, DB 1.42.0): special awards tracked requirement by
 * requirement, starting with the Texas Award (Sam Houston Area Council).
 * GOAT and the National Outdoor Award are added later as data, not code.
 *
 *   trp_awards        One row per award (name, slug, description, order link).
 *   trp_award_reqs    Its requirements (code like "3d-II", section, text).
 *                     A requirement taken out of use is retired, not deleted,
 *                     so what scouts already did stays on record.
 *   trp_award_scouts  One row per scout working on an award: counselor, and
 *                     the dates it was started, completed, ordered, presented.
 *   trp_award_done    One row per requirement a scout did: date, who signed
 *                     it off, a note, and a campout picked by hand.
 *
 * People are kept by roster ID (a scout may have no BSA ID yet). Leaders only:
 * viewing needs the roster permission, changes need roster edit.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $name awards|reqs|scouts|done.
 * @return string
 */
function trp_aw_table( $name ) {
	global $wpdb;
	$map = array(
		'awards' => 'trp_awards',
		'reqs'   => 'trp_award_reqs',
		'scouts' => 'trp_award_scouts',
		'done'   => 'trp_award_done',
	);
	return $wpdb->prefix . $map[ $name ];
}

/**
 * Create the tables (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_award_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_aw_table( 'awards' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(40) NOT NULL,
  name varchar(150) NOT NULL,
  description text DEFAULT NULL,
  order_url varchar(255) DEFAULT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  sort int(11) NOT NULL DEFAULT 0,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_aw_table( 'reqs' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  award_id bigint(20) unsigned NOT NULL,
  code varchar(20) NOT NULL,
  section varchar(100) DEFAULT NULL,
  text text DEFAULT NULL,
  sort int(11) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY award_id (award_id,sort)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_aw_table( 'scouts' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  award_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  started_on date DEFAULT NULL,
  counselor varchar(100) DEFAULT NULL,
  completed_on date DEFAULT NULL,
  ordered_on date DEFAULT NULL,
  presented_on date DEFAULT NULL,
  note text DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY award_person (award_id,roster_id),
  KEY roster_id (roster_id)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_aw_table( 'done' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  req_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  done_on date DEFAULT NULL,
  signed_by varchar(100) DEFAULT NULL,
  note varchar(255) DEFAULT NULL,
  event_id bigint(20) unsigned DEFAULT NULL,
  updated_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY req_person (req_id,roster_id),
  KEY roster_id (roster_id)
) {$charset};"
	);
}

/* ----- Seed ----- */

/**
 * The Texas Award as published by the Sam Houston Area Council.
 *
 * @return array
 */
function trp_aw_texas_definition() {
	$sym  = __( 'State Symbols', 'troop_press' );
	$hist = __( 'State History', 'troop_press' );
	$cult = __( 'State Culture', 'troop_press' );
	return array(
		'slug'        => 'texas',
		'name'        => __( 'Texas Award', 'troop_press' ),
		'description' => __( 'Sam Houston Area Council. Work with a Texas Award counselor. Requirements already used for another Scouting recognition or advancement cannot be used again.', 'troop_press' ),
		'order_url'   => 'https://www.shac.org/advancement',
		'reqs'        => array(
			array( '1', __( 'Qualifications', 'troop_press' ), 'Be a registered and active youth member of a troop, crew, ship or post in Texas.' ),
			array( '2a', $sym, 'Describe the flag of Texas and explain the significance of its parts.' ),
			array( '2b', $sym, 'Give the name of the state bird and show that you can identify it in the field by sight or call.' ),
			array( '2c', $sym, 'Give the name of the state flower and show that you can identify it in the field.' ),
			array( '2d', $sym, 'Sing or recite the words of "Texas, Our Texas".' ),
			array( '3a', $hist, 'Describe the six flags of Texas. Relate some of the major events that occurred in Texas while under each flag.' ),
			array( '3b', $hist, 'Pick any year before 1980. Describe the important events that happened in Texas that year and discuss how they influenced the future of Texas.' ),
			array( '3c', $hist, 'Choose a famous Texan. Tell why you chose that person. Read one or more biographies of this person and explain the person\'s importance to Texas.' ),
			array( '3d-I', $hist, 'Identify a site or trail in Texas of historical significance. Relate its importance to Texas history.' ),
			array( '3d-II', $hist, 'With one or more companions, hike for at least two miles near your chosen site OR camp overnight at or near your chosen site.' ),
			array( '3e', $hist, 'Assist a volunteer organization that preserves or perpetuates Texas history or culture by performing a service project (approved by your counselor) for at least 3 hours.' ),
			array( '4a', $cult, 'Identify an Indian tribe that, at any time, lived, camped or hunted near your community. Report on its culture.' ),
			array( '4b-I', $cult, 'Choose any ethnic group (other than the Indians in Requirement 4a) of which you are not a member. Give a brief history of the group and tell of any special customs and observances it has.' ),
			array( '4b-II', $cult, 'Participate in and describe at least one special observance, feast, or holiday your chosen group celebrates, and explain its origin.' ),
			array( '4b-III', $cult, 'Prepare one traditional food of your chosen group to serve four people.' ),
			array( '4c', $cult, 'Read at least one book (fiction or non-fiction) by a Texas author on a Texas subject (in addition to the biography for Requirement 3c) OR read at least three short stories by one or more Texas authors on Texas subjects OR read at least three poems by one or more Texas poets on Texas subjects.' ),
			array( '4d', $cult, 'Describe the work of five volunteer groups that in some way support the cultural activities in Texas.' ),
		),
	);
}

/**
 * Add the Texas Award if it is not there yet (install and upgrade to 1.42.0).
 * Never changes an award that exists, so edits made on the site are kept.
 *
 * @return int Award ID (0 when the table is missing).
 */
function trp_aw_seed() {
	global $wpdb;
	$t = trp_aw_table( 'awards' );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
		return 0;
	}
	$def  = trp_aw_texas_definition();
	$have = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE slug = %s", $def['slug'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $have ) {
		return $have;
	}
	$id = trp_aw_save_award(
		array(
			'slug'        => $def['slug'],
			'name'        => $def['name'],
			'description' => $def['description'],
			'order_url'   => $def['order_url'],
			'sort'        => 10,
		)
	);
	$n = 0;
	foreach ( $def['reqs'] as $r ) {
		$n += 10;
		trp_aw_save_req(
			array(
				'award_id' => $id,
				'code'     => $r[0],
				'section'  => $r[1],
				'text'     => $r[2],
				'sort'     => $n,
			)
		);
	}
	return $id;
}

/* ----- Awards and requirements ----- */

/**
 * Awards, id => row, by sort then name.
 *
 * @param bool $active_only Leave out retired awards.
 * @return array[]
 */
function trp_aw_awards( $active_only = true ) {
	global $wpdb;
	$out = array();
	$sql = 'SELECT * FROM ' . trp_aw_table( 'awards' ) . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY sort, name';
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out[ (int) $r['id'] ] = $r;
	}
	return $out;
}

/**
 * @param int|string $id_or_slug ID or slug.
 * @return array|null
 */
function trp_aw_award( $id_or_slug ) {
	global $wpdb;
	$t = trp_aw_table( 'awards' );
	if ( is_numeric( $id_or_slug ) ) {
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id_or_slug ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE slug = %s", $id_or_slug ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Add or update an award.
 *
 * @param array $data id (to update), slug, name, description, order_url, active, sort.
 * @return int Award ID, 0 on failure.
 */
function trp_aw_save_award( $data ) {
	global $wpdb;
	$t    = trp_aw_table( 'awards' );
	$id   = isset( $data['id'] ) ? (int) $data['id'] : 0;
	$name = mb_substr( trim( (string) ( $data['name'] ?? '' ) ), 0, 150 );
	if ( '' === $name ) {
		return 0;
	}
	$row = array(
		'name'        => $name,
		'description' => isset( $data['description'] ) ? trim( (string) $data['description'] ) : null,
		'order_url'   => ! empty( $data['order_url'] ) ? mb_substr( (string) $data['order_url'], 0, 255 ) : null,
		'active'      => isset( $data['active'] ) ? ( $data['active'] ? 1 : 0 ) : 1,
		'sort'        => isset( $data['sort'] ) ? (int) $data['sort'] : 0,
		'updated_at'  => current_time( 'mysql', true ),
	);
	if ( $id ) {
		return false === $wpdb->update( $t, $row, array( 'id' => $id ) ) ? 0 : $id;
	}
	// A unique slug from the name (or the one given).
	$base = sanitize_title( ! empty( $data['slug'] ) ? $data['slug'] : $name );
	$base = substr( '' !== $base ? $base : 'award', 0, 36 );
	$slug = $base;
	for ( $n = 2; $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE slug = %s", $slug ) ); ++$n ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$slug = $base . '-' . $n;
	}
	$row['slug']       = $slug;
	$row['created_at'] = $row['updated_at'];
	return $wpdb->insert( $t, $row ) ? (int) $wpdb->insert_id : 0;
}

/**
 * Requirements of an award, in order.
 *
 * @param int  $award_id    Award.
 * @param bool $active_only Leave out retired requirements.
 * @return array[] id => row
 */
function trp_aw_reqs( $award_id, $active_only = true ) {
	global $wpdb;
	$out = array();
	$sql = $wpdb->prepare( 'SELECT * FROM ' . trp_aw_table( 'reqs' ) . ' WHERE award_id = %d' . ( $active_only ? ' AND active = 1' : '' ) . ' ORDER BY sort, id', $award_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out[ (int) $r['id'] ] = $r;
	}
	return $out;
}

/**
 * Add or update a requirement.
 *
 * @param array $data id (to update), award_id, code, section, text, sort, active.
 * @return int Requirement ID, 0 on failure.
 */
function trp_aw_save_req( $data ) {
	global $wpdb;
	$t    = trp_aw_table( 'reqs' );
	$id   = isset( $data['id'] ) ? (int) $data['id'] : 0;
	$code = mb_substr( trim( (string) ( $data['code'] ?? '' ) ), 0, 20 );
	if ( '' === $code ) {
		return 0;
	}
	$row = array(
		'code'    => $code,
		'section' => isset( $data['section'] ) && '' !== trim( (string) $data['section'] ) ? mb_substr( trim( (string) $data['section'] ), 0, 100 ) : null,
		'text'    => isset( $data['text'] ) ? trim( (string) $data['text'] ) : null,
		'sort'    => isset( $data['sort'] ) ? (int) $data['sort'] : 0,
		'active'  => isset( $data['active'] ) ? ( $data['active'] ? 1 : 0 ) : 1,
	);
	if ( $id ) {
		return false === $wpdb->update( $t, $row, array( 'id' => $id ) ) ? 0 : $id;
	}
	$row['award_id'] = (int) $data['award_id'];
	return $row['award_id'] && $wpdb->insert( $t, $row ) ? (int) $wpdb->insert_id : 0;
}

/* ----- Scouts ----- */

/**
 * A scout's row for an award, or null.
 *
 * @param int $award_id  Award.
 * @param int $roster_id Scout.
 * @return array|null
 */
function trp_aw_scout( $award_id, $roster_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_aw_table( 'scouts' ) . ' WHERE award_id = %d AND roster_id = %d', $award_id, $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Start a scout on an award (does nothing if already started).
 *
 * @param int         $award_id  Award.
 * @param int         $roster_id Scout.
 * @param string|null $on        Y-m-d (today if null).
 * @return int Row ID.
 */
function trp_aw_start( $award_id, $roster_id, $on = null ) {
	global $wpdb;
	$have = trp_aw_scout( $award_id, $roster_id );
	if ( $have ) {
		return (int) $have['id'];
	}
	$now = current_time( 'mysql', true );
	$wpdb->insert(
		trp_aw_table( 'scouts' ),
		array(
			'award_id'   => (int) $award_id,
			'roster_id'  => (int) $roster_id,
			'started_on' => $on ? $on : current_time( 'Y-m-d' ),
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
	return (int) $wpdb->insert_id;
}

/**
 * Save a scout's award dates and notes (starts the award if needed).
 *
 * @param int   $award_id  Award.
 * @param int   $roster_id Scout.
 * @param array $data      started_on, counselor, completed_on, ordered_on, presented_on, note.
 * @return bool
 */
function trp_aw_save_scout( $award_id, $roster_id, $data ) {
	global $wpdb;
	$id  = trp_aw_start( $award_id, $roster_id, $data['started_on'] ?? null );
	$row = array( 'updated_at' => current_time( 'mysql', true ) );
	foreach ( array( 'started_on', 'completed_on', 'ordered_on', 'presented_on' ) as $k ) {
		if ( array_key_exists( $k, $data ) ) {
			$row[ $k ] = $data[ $k ] ? $data[ $k ] : null;
		}
	}
	if ( array_key_exists( 'counselor', $data ) ) {
		$row['counselor'] = '' !== trim( (string) $data['counselor'] ) ? mb_substr( trim( (string) $data['counselor'] ), 0, 100 ) : null;
	}
	if ( array_key_exists( 'note', $data ) ) {
		$row['note'] = '' !== trim( (string) $data['note'] ) ? trim( (string) $data['note'] ) : null;
	}
	return false !== $wpdb->update( trp_aw_table( 'scouts' ), $row, array( 'id' => $id ) );
}

/**
 * What a scout has recorded for an award's requirements.
 *
 * @param int $award_id  Award.
 * @param int $roster_id Scout.
 * @return array[] req_id => row (with event_title, event_date)
 */
function trp_aw_done_for( $award_id, $roster_id ) {
	global $wpdb;
	$d   = trp_aw_table( 'done' );
	$r   = trp_aw_table( 'reqs' );
	$e   = trp_ev_table( 'events' );
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT d.*, e.title AS event_title, e.start_date AS event_date FROM {$d} d JOIN {$r} r ON r.id = d.req_id LEFT JOIN {$e} e ON e.id = d.event_id WHERE r.award_id = %d AND d.roster_id = %d", $award_id, $roster_id ), ARRAY_A );
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['req_id'] ] = $row;
	}
	return $out;
}

/**
 * Record (or clear) one requirement for a scout. With no date, signer, note
 * or event the record is removed. Starts the award for the scout.
 *
 * @param int   $roster_id Scout.
 * @param int   $req_id    Requirement.
 * @param array $data      done_on (Y-m-d|null), signed_by, note, event_id.
 * @return string saved|cleared|same|error
 */
function trp_aw_save_done( $roster_id, $req_id, $data ) {
	global $wpdb;
	$t   = trp_aw_table( 'done' );
	$req = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_aw_table( 'reqs' ) . ' WHERE id = %d', $req_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $req ) {
		return 'error';
	}
	$new  = array(
		'done_on'   => ! empty( $data['done_on'] ) ? $data['done_on'] : null,
		'signed_by' => isset( $data['signed_by'] ) && '' !== trim( (string) $data['signed_by'] ) ? mb_substr( trim( (string) $data['signed_by'] ), 0, 100 ) : null,
		'note'      => isset( $data['note'] ) && '' !== trim( (string) $data['note'] ) ? mb_substr( trim( (string) $data['note'] ), 0, 255 ) : null,
		'event_id'  => ! empty( $data['event_id'] ) ? (int) $data['event_id'] : null,
	);
	$have = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE req_id = %d AND roster_id = %d", $req_id, $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$empty = ! array_filter( $new );
	if ( $empty ) {
		if ( ! $have ) {
			return 'same';
		}
		return $wpdb->delete( $t, array( 'id' => (int) $have['id'] ) ) ? 'cleared' : 'error';
	}
	if ( $have ) {
		$same = true;
		foreach ( $new as $k => $v ) {
			if ( (string) $v !== (string) $have[ $k ] ) {
				$same = false;
			}
		}
		if ( $same ) {
			return 'same';
		}
	}
	trp_aw_start( (int) $req['award_id'], $roster_id );
	$new['updated_by'] = get_current_user_id() ? get_current_user_id() : null;
	$new['updated_at'] = current_time( 'mysql', true );
	if ( $have ) {
		return false === $wpdb->update( $t, $new, array( 'id' => (int) $have['id'] ) ) ? 'error' : 'saved';
	}
	$new['req_id']     = (int) $req_id;
	$new['roster_id']  = (int) $roster_id;
	$new['created_at'] = $new['updated_at'];
	return $wpdb->insert( $t, $new ) ? 'saved' : 'error';
}

/**
 * Where a scout stands on an award.
 *
 * @param array|null $scout Row from trp_award_scouts.
 * @param int        $done  Requirements with a date.
 * @param int        $total Requirements in use.
 * @return string none|working|ready|completed|ordered|presented
 */
function trp_aw_status( $scout, $done, $total ) {
	if ( $scout && $scout['presented_on'] ) {
		return 'presented';
	}
	if ( $scout && $scout['ordered_on'] ) {
		return 'ordered';
	}
	if ( $scout && $scout['completed_on'] ) {
		return 'completed';
	}
	if ( $total && $done >= $total ) {
		return 'ready';
	}
	return $scout || $done ? 'working' : 'none';
}

/**
 * @return string[] status => label
 */
function trp_aw_status_labels() {
	return array(
		'none'      => __( 'Not started', 'troop_press' ),
		'working'   => __( 'Working on it', 'troop_press' ),
		'ready'     => __( 'All requirements done', 'troop_press' ),
		'completed' => __( 'Completed (to order)', 'troop_press' ),
		'ordered'   => __( 'Ordered (to present)', 'troop_press' ),
		'presented' => __( 'Presented', 'troop_press' ),
	);
}

/**
 * The grid for an award: one row per scout.
 *
 * @param int  $award_id Award.
 * @param bool $all      Every active scout, not only those who started.
 * @return array[] roster_id => array( person fields, scout => row|null, done => req_id => row, count, status )
 */
function trp_aw_grid( $award_id, $all = false ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$reqs = trp_aw_reqs( $award_id );
	$st   = trp_aw_table( 'scouts' );
	$dt   = trp_aw_table( 'done' );
	$rt   = trp_aw_table( 'reqs' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$where = "r.id IN ( SELECT roster_id FROM {$st} WHERE award_id = %d ) OR r.id IN ( SELECT d.roster_id FROM {$dt} d JOIN {$rt} q ON q.id = d.req_id WHERE q.award_id = %d )";
	if ( $all ) {
		$where .= " OR ( r.member_type = 'youth' AND r.status = 'active' )";
	}
	$people = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.first_name, r.goes_by, r.last_name, r.status AS roster_status, r.member_type FROM {$P}trp_roster r WHERE {$where} ORDER BY r.last_name, r.first_name", $award_id, $award_id ), ARRAY_A );
	$scouts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$st} WHERE award_id = %d", $award_id ), ARRAY_A );
	$done   = $wpdb->get_results( $wpdb->prepare( "SELECT d.* FROM {$dt} d JOIN {$rt} q ON q.id = d.req_id WHERE q.award_id = %d", $award_id ), ARRAY_A );
	// phpcs:enable
	$out = array();
	foreach ( (array) $people as $p ) {
		$p['scout']           = null;
		$p['done']            = array();
		$out[ (int) $p['id'] ] = $p;
	}
	foreach ( (array) $scouts as $s ) {
		if ( isset( $out[ (int) $s['roster_id'] ] ) ) {
			$out[ (int) $s['roster_id'] ]['scout'] = $s;
		}
	}
	foreach ( (array) $done as $d ) {
		if ( isset( $out[ (int) $d['roster_id'] ] ) ) {
			$out[ (int) $d['roster_id'] ]['done'][ (int) $d['req_id'] ] = $d;
		}
	}
	foreach ( $out as $id => $p ) {
		$n = 0;
		foreach ( $p['done'] as $rid => $d ) {
			if ( isset( $reqs[ $rid ] ) && $d['done_on'] ) {
				++$n;
			}
		}
		$out[ $id ]['count']  = $n;
		$out[ $id ]['status'] = trp_aw_status( $p['scout'], $n, count( $reqs ) );
	}
	return $out;
}

/**
 * A person's awards, for the profile: every award they started or did any
 * requirement for.
 *
 * @param int $roster_id Person.
 * @return array[] award_id => array( award, scout, count, total, status )
 */
function trp_aw_for_person( $roster_id ) {
	global $wpdb;
	$st  = trp_aw_table( 'scouts' );
	$dt  = trp_aw_table( 'done' );
	$rt  = trp_aw_table( 'reqs' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT award_id FROM {$st} WHERE roster_id = %d UNION SELECT q.award_id FROM {$dt} d JOIN {$rt} q ON q.id = d.req_id WHERE d.roster_id = %d", $roster_id, $roster_id ) );
	$out = array();
	foreach ( trp_aw_awards( false ) as $aid => $award ) {
		if ( ! in_array( (string) $aid, array_map( 'strval', $ids ), true ) ) {
			continue;
		}
		$reqs  = trp_aw_reqs( $aid );
		$done  = trp_aw_done_for( $aid, $roster_id );
		$scout = trp_aw_scout( $aid, $roster_id );
		$n     = 0;
		foreach ( $done as $rid => $d ) {
			if ( isset( $reqs[ $rid ] ) && $d['done_on'] ) {
				++$n;
			}
		}
		$out[ $aid ] = array(
			'award'  => $award,
			'scout'  => $scout,
			'count'  => $n,
			'total'  => count( $reqs ),
			'status' => trp_aw_status( $scout, $n, count( $reqs ) ),
		);
	}
	return $out;
}

/**
 * Events a person attended (present or day only), newest first, for linking
 * a requirement by hand.
 *
 * @param int $roster_id Person.
 * @return array[] id => array( id, title, start_date )
 */
function trp_aw_attended_events( $roster_id ) {
	global $wpdb;
	$in  = "'" . implode( "','", array_map( 'esc_sql', trp_attendance_attended() ) ) . "'";
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT e.id, e.title, e.start_date FROM ' . trp_ev_table( 'attendance' ) . ' a JOIN ' . trp_ev_table( 'events' ) . " e ON e.id = a.event_id WHERE a.roster_id = %d AND a.status IN ({$in}) ORDER BY e.start_date DESC, e.id DESC", $roster_id ), ARRAY_A );
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r['id'] ] = $r;
	}
	return $out;
}

/**
 * Move awards from one roster record to another (Merge people). Where both
 * have the same requirement or award, the kept person's row stays and any
 * blanks in it are filled from the other.
 *
 * @param int      $keep Kept roster ID.
 * @param int      $drop Removed roster ID.
 * @param callable $run  Records a failed query (from the merge).
 */
function trp_aw_merge( $keep, $drop, $run ) {
	global $wpdb;
	foreach ( array( 'scouts' => 'award_id', 'done' => 'req_id' ) as $name => $key ) {
		$t = trp_aw_table( $name );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
			continue;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pairs = $wpdb->get_results( $wpdb->prepare( "SELECT k.*, d.id AS d_id FROM {$t} k JOIN {$t} d ON d.{$key} = k.{$key} AND d.roster_id = %d WHERE k.roster_id = %d", $drop, $keep ), ARRAY_A );
		foreach ( (array) $pairs as $k ) {
			$d    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $k['d_id'] ), ARRAY_A );
			$fill = array();
			foreach ( $d as $col => $v ) {
				if ( ! in_array( $col, array( 'id', 'roster_id', $key, 'created_at', 'updated_at', 'updated_by' ), true ) && ( null === $k[ $col ] || '' === $k[ $col ] ) && null !== $v && '' !== $v ) {
					$fill[ $col ] = $v;
				}
			}
			if ( $fill ) {
				$run( $wpdb->update( $t, $fill, array( 'id' => (int) $k['id'] ) ) );
			}
			$run( $wpdb->delete( $t, array( 'id' => (int) $k['d_id'] ) ) );
		}
		$run( $wpdb->update( $t, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
		// phpcs:enable
	}
}

/**
 * Count for the merge screen.
 *
 * @param int $roster_id Person.
 * @return int
 */
function trp_aw_count_for( $roster_id ) {
	global $wpdb;
	$t = trp_aw_table( 'done' );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE roster_id = %d", $roster_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_aw_table( 'scouts' ) . ' WHERE roster_id = %d', $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
