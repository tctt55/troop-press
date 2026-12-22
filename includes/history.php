<?php
/**
 * Troop history (0.4.24, DB 1.31.0): articles, photos, obituaries, Court of
 * Honor announcements and the like, each tagged with the roster people in it.
 *
 *   trp_history          Post type: one item. Title, description or
 *                        transcription (the post content), and meta:
 *                          _trp_h_date       Y-m-d (month / year filled with 01)
 *                          _trp_h_precision  day | month | year | '' (unknown)
 *                          _trp_h_source     e.g. "Houston Chronicle, p. 12"
 *                          _trp_h_files      attachment IDs, in order
 *                          _trp_h_restricted 1 = leaders only
 *   trp_history_type     Taxonomy: Obituary, Court of Honor, Photo, ...
 *   trp_history_tag      Taxonomy: free tags (places, events).
 *   trp_history_people   Table: item_id, roster_id. People are linked, not
 *                        copied, so their items show on their profile, the
 *                        Eagle Tracker and the Eagles' Nest.
 *
 * Who sees what: the history page is for people signed in, or everyone when
 * Settings > Troop history says so. "Leaders only" items need View for the
 * Troop history area. Adding and tagging needs Edit.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** @return string */
function trp_history_people_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_history_people';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_history_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_history_people_table() . " (
  item_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (item_id,roster_id),
  KEY roster_id (roster_id)
) {$charset};"
	);
}

/* ----- Post type, taxonomies, access ----- */

function trp_history_register_area() {
	trp_register_access_area( 'history', __( 'Troop history', 'troop_press' ), __( 'Add and tag history items (articles, photos, obituaries). View: also see items marked Leaders only. The history page itself is for anyone signed in, or everyone (Settings).', 'troop_press' ), 90 );
}
add_action( 'init', 'trp_history_register_area', 1 );

function trp_history_register() {
	$edit = trp_cap( 'history', 'edit' );
	register_post_type(
		'trp_history',
		array(
			'labels'          => array(
				'name'               => __( 'Troop history', 'troop_press' ),
				'singular_name'      => __( 'History item', 'troop_press' ),
				'menu_name'          => __( 'History', 'troop_press' ),
				'all_items'          => __( 'History', 'troop_press' ),
				'add_new'            => __( 'Add item', 'troop_press' ),
				'add_new_item'       => __( 'Add history item', 'troop_press' ),
				'edit_item'          => __( 'Edit history item', 'troop_press' ),
				'new_item'           => __( 'New history item', 'troop_press' ),
				'search_items'       => __( 'Search history', 'troop_press' ),
				'not_found'          => __( 'No history items yet.', 'troop_press' ),
				'not_found_in_trash' => __( 'No history items in the trash.', 'troop_press' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => function_exists( 'trp_admin_entities' ) ? 'trp-' . key( trp_admin_entities() ) : true,
			'show_in_rest'    => false, // The classic editor, with our boxes.
			'supports'        => array( 'title', 'editor', 'revisions' ),
			'map_meta_cap'    => false,
			'capabilities'    => array(
				'edit_post'              => $edit,
				'read_post'              => $edit,
				'delete_post'            => $edit,
				'edit_posts'             => $edit,
				'edit_others_posts'      => $edit,
				'delete_posts'           => $edit,
				'publish_posts'          => $edit,
				'read_private_posts'     => $edit,
				'create_posts'           => $edit,
				'delete_others_posts'    => $edit,
				'delete_published_posts' => $edit,
				'edit_published_posts'   => $edit,
				'delete_private_posts'   => $edit,
				'edit_private_posts'     => $edit,
				'read'                   => 'read',
			),
			'rewrite'         => false,
			'query_var'       => false,
		)
	);
	$caps = array(
		'manage_terms' => $edit,
		'edit_terms'   => $edit,
		'delete_terms' => $edit,
		'assign_terms' => $edit,
	);
	register_taxonomy(
		'trp_history_type',
		'trp_history',
		array(
			'labels'            => array(
				'name'          => __( 'Types', 'troop_press' ),
				'singular_name' => __( 'Type', 'troop_press' ),
				'menu_name'     => __( 'History types', 'troop_press' ),
				'add_new_item'  => __( 'Add type', 'troop_press' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => false,
			'hierarchical'      => true, // Ticks, not a tag box.
			'show_admin_column' => true,
			'show_in_rest'      => false,
			'rewrite'           => false,
			'capabilities'      => $caps,
		)
	);
	register_taxonomy(
		'trp_history_tag',
		'trp_history',
		array(
			'labels'            => array(
				'name'          => __( 'Tags', 'troop_press' ),
				'singular_name' => __( 'Tag', 'troop_press' ),
				'add_new_item'  => __( 'Add tag', 'troop_press' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => false,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'show_in_rest'      => false,
			'rewrite'           => false,
			'capabilities'      => $caps,
		)
	);
	// The starting list of types, once. Rename or add more under TroopPress > History > Types.
	if ( ! get_option( 'trp_history_types_seeded' ) ) {
		foreach ( trp_history_default_types() as $t ) {
			if ( ! term_exists( $t, 'trp_history_type' ) ) {
				wp_insert_term( $t, 'trp_history_type' );
			}
		}
		update_option( 'trp_history_types_seeded', 1, false );
	}
}
add_action( 'init', 'trp_history_register', 5 );

/** @return string[] */
function trp_history_default_types() {
	return array(
		__( 'Obituary', 'troop_press' ),
		__( 'Court of Honor', 'troop_press' ),
		__( 'Newspaper article', 'troop_press' ),
		__( 'Photo', 'troop_press' ),
		__( 'Program', 'troop_press' ),
		__( 'Newsletter', 'troop_press' ),
		__( 'Letter', 'troop_press' ),
		__( 'Document', 'troop_press' ),
	);
}

/**
 * People who can edit history items can upload the files for them, even
 * when their WordPress role is a basic one.
 *
 * @param array   $allcaps Capabilities.
 * @param array   $caps    Requested.
 * @param array   $args    Args.
 * @param WP_User $user    User.
 * @return array
 */
function trp_history_upload_cap( $allcaps, $caps, $args, $user ) {
	if ( ! in_array( 'upload_files', (array) $caps, true ) || ! empty( $allcaps['upload_files'] ) || ! $user || ! $user->ID ) {
		return $allcaps;
	}
	static $busy = false;
	if ( $busy ) {
		return $allcaps;
	}
	$busy = true;
	if ( trp_access_level( 'history', $user->ID ) >= TRP_ACCESS_EDIT ) {
		$allcaps['upload_files'] = true;
	}
	$busy = false;
	return $allcaps;
}
add_filter( 'user_has_cap', 'trp_history_upload_cap', 30, 4 );

/* ----- Who can see ----- */

/** @return bool May the current visitor see the history page (items not marked Leaders only)? */
function trp_history_can_view() {
	return is_user_logged_in() || ! empty( trp_get_setting( 'history_public' ) );
}

/** @return bool May the current visitor see items marked Leaders only? */
function trp_history_can_view_restricted() {
	return trp_can( 'history', 'view' );
}

/* ----- Reading items ----- */

/**
 * One item's details.
 *
 * @param WP_Post|int $post Item.
 * @return array|null
 */
function trp_history_item( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'trp_history' !== $post->post_type ) {
		return null;
	}
	$files = get_post_meta( $post->ID, '_trp_h_files', true );
	$types = wp_get_object_terms( $post->ID, 'trp_history_type', array( 'fields' => 'names' ) );
	$tags  = wp_get_object_terms( $post->ID, 'trp_history_tag', array( 'fields' => 'names' ) );
	return array(
		'id'         => (int) $post->ID,
		'title'      => get_the_title( $post ),
		'content'    => (string) $post->post_content,
		'status'     => $post->post_status,
		'date'       => (string) get_post_meta( $post->ID, '_trp_h_date', true ),
		'precision'  => (string) get_post_meta( $post->ID, '_trp_h_precision', true ),
		'source'     => (string) get_post_meta( $post->ID, '_trp_h_source', true ),
		'restricted' => (bool) get_post_meta( $post->ID, '_trp_h_restricted', true ),
		'files'      => array_values( array_filter( array_map( 'intval', is_array( $files ) ? $files : array() ) ) ),
		'types'      => is_wp_error( $types ) ? array() : $types,
		'tags'       => is_wp_error( $tags ) ? array() : $tags,
		'people'     => trp_history_people_of( $post->ID ),
	);
}

/**
 * Date as shown: "May 17, 1946", "May 1946", "1946" or "Date unknown".
 *
 * @param string $date      Y-m-d.
 * @param string $precision day|month|year|''.
 * @return string
 */
function trp_history_date_label( $date, $precision ) {
	if ( ! $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return __( 'Date unknown', 'troop_press' );
	}
	$ts = strtotime( $date . ' 12:00:00' );
	if ( 'year' === $precision ) {
		return substr( $date, 0, 4 );
	}
	if ( 'month' === $precision ) {
		return date_i18n( 'F Y', $ts );
	}
	return date_i18n( 'F j, Y', $ts );
}

/**
 * A date and its precision from what was typed: 1946, 1946-05, 1946-05-17,
 * 5/1946 or 5/17/1946.
 *
 * @param string $v Typed.
 * @return array date (Y-m-d or ''), precision
 */
function trp_history_parse_date( $v ) {
	$v = trim( (string) $v );
	if ( preg_match( '/^(\d{4})$/', $v, $m ) ) {
		return array( $m[1] . '-01-01', 'year' );
	}
	if ( preg_match( '/^(\d{4})-(\d{1,2})$/', $v, $m ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
		return array( sprintf( '%04d-%02d-01', $m[1], $m[2] ), 'month' );
	}
	if ( preg_match( '#^(\d{1,2})/(\d{4})$#', $v, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= 12 ) {
		return array( sprintf( '%04d-%02d-01', $m[2], $m[1] ), 'month' );
	}
	if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return array( sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] ), 'day' );
	}
	if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m ) && checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
		return array( sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] ), 'day' );
	}
	return array( '', '' );
}

/**
 * The date as it goes back in a text box: 1946, 1946-05 or 1946-05-17.
 *
 * @param string $date      Y-m-d.
 * @param string $precision day|month|year|''.
 * @return string
 */
function trp_history_date_input( $date, $precision ) {
	if ( ! $date ) {
		return '';
	}
	return 'year' === $precision ? substr( $date, 0, 4 ) : ( 'month' === $precision ? substr( $date, 0, 7 ) : $date );
}

/* ----- People ----- */

/**
 * Roster people linked to an item, with what is needed to name them.
 *
 * @param int $item_id Item.
 * @return array[] id, first_name, last_name, goes_by, member_type, status, private
 */
function trp_history_people_of( $item_id ) {
	global $wpdb;
	$P = $wpdb->prefix;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT r.id, r.first_name, r.last_name, r.goes_by, r.member_type, r.status, COALESCE(e.nest_private, 0) AS private FROM ' . trp_history_people_table() . " h JOIN {$P}trp_roster r ON r.id = h.roster_id LEFT JOIN {$P}trp_eagles e ON e.roster_id = r.id WHERE h.item_id = %d ORDER BY r.last_name, r.first_name", $item_id ), ARRAY_A );
	return (array) $rows;
}

/**
 * Link an item to exactly these people.
 *
 * @param int   $item_id Item.
 * @param int[] $ids     Roster IDs.
 */
function trp_history_set_people( $item_id, $ids ) {
	global $wpdb;
	$table = trp_history_people_table();
	$ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	$wpdb->delete( $table, array( 'item_id' => (int) $item_id ), array( '%d' ) );
	foreach ( $ids as $rid ) {
		$wpdb->insert(
			$table,
			array(
				'item_id'   => (int) $item_id,
				'roster_id' => $rid,
			),
			array( '%d', '%d' )
		);
	}
}

/**
 * Items about a roster person (newest first).
 *
 * @param int  $roster_id  Roster ID.
 * @param bool $restricted Include Leaders only items.
 * @return int[] Item IDs.
 */
function trp_history_items_for( $roster_id, $restricted = true ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT p.ID FROM ' . trp_history_people_table() . " h JOIN {$wpdb->posts} p ON p.ID = h.item_id AND p.post_type = 'trp_history' AND p.post_status = 'publish' LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_trp_h_date' LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = '_trp_h_restricted' WHERE h.roster_id = %d" . ( $restricted ? '' : " AND ( x.meta_value IS NULL OR x.meta_value = '' OR x.meta_value = '0' )" ) . ' ORDER BY d.meta_value DESC, p.ID DESC', $roster_id ) );
	return array_map( 'intval', (array) $ids );
}

/**
 * Roster IDs with at least one item the visitor may see: roster ID => count.
 *
 * @param bool $restricted Count Leaders only items.
 * @return array
 */
function trp_history_people_counts( $restricted = false ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( 'SELECT h.roster_id, COUNT(*) AS n FROM ' . trp_history_people_table() . " h JOIN {$wpdb->posts} p ON p.ID = h.item_id AND p.post_type = 'trp_history' AND p.post_status = 'publish' LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = '_trp_h_restricted'" . ( $restricted ? '' : " WHERE ( x.meta_value IS NULL OR x.meta_value = '' OR x.meta_value = '0' )" ) . ' GROUP BY h.roster_id', ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r['roster_id'] ] = (int) $r['n'];
	}
	return $out;
}

/**
 * A person's name for the history page. Visitors who are not signed in see
 * current youth and Eagles with Eagle privacy as first name and last initial.
 *
 * @param array $p From trp_history_people_of().
 * @return string
 */
function trp_history_person_name( $p ) {
	$first = '' !== trim( (string) $p['goes_by'] ) ? trim( $p['goes_by'] ) : trim( (string) $p['first_name'] );
	$guard = ! is_user_logged_in() && ( ! empty( $p['private'] ) || ( 'youth' === $p['member_type'] && 'active' === $p['status'] ) );
	if ( $guard ) {
		$last = trim( (string) $p['last_name'] );
		return trim( trim( (string) $p['first_name'] ) . ( '' !== $last ? ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.' : '' ) );
	}
	return trim( $first . ' ' . $p['last_name'] );
}

/**
 * Everyone on the roster, for the people picker: id => "Last, First (…)".
 *
 * @return array
 */
function trp_history_people_choices() {
	global $wpdb;
	$P    = $wpdb->prefix;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by, r.member_type, r.status, r.grad_year, e.eagle_year FROM {$P}trp_roster r LEFT JOIN {$P}trp_eagles e ON e.roster_id = r.id ORDER BY r.last_name, r.first_name", ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$bits = array_filter(
			array(
				$r['eagle_year'] ? sprintf( /* translators: %s: year */ __( 'Eagle %s', 'troop_press' ), $r['eagle_year'] ) : '',
				! $r['eagle_year'] && $r['grad_year'] ? sprintf( /* translators: %s: year */ __( 'class of %s', 'troop_press' ), $r['grad_year'] ) : '',
				'youth' !== $r['member_type'] ? $r['member_type'] : '',
				'active' !== $r['status'] ? $r['status'] : '',
			)
		);
		$name = $r['last_name'] . ', ' . $r['first_name'] . ( $r['goes_by'] && $r['goes_by'] !== $r['first_name'] ? ' “' . $r['goes_by'] . '”' : '' );
		$out[ (int) $r['id'] ] = $name . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' ) . ' #' . (int) $r['id'];
	}
	return $out;
}

/* ----- Upkeep ----- */

/**
 * An item deleted for good: its people links go too.
 *
 * @param int $post_id Post.
 */
function trp_history_on_delete( $post_id ) {
	global $wpdb;
	if ( 'trp_history' === get_post_type( $post_id ) ) {
		$wpdb->delete( trp_history_people_table(), array( 'item_id' => (int) $post_id ), array( '%d' ) );
	}
}
add_action( 'before_delete_post', 'trp_history_on_delete' );

/** @return string URL of the page with [trp_history], or ''. */
function trp_history_page_url() {
	$id = (int) get_option( 'trp_history_page', 0 );
	return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
}
