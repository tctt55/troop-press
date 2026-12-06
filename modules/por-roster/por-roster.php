<?php
/**
 * POR Roster module: default positions and the [trp_por_roster] shortcode.
 *
 * Terms used to be posts of type trp_por_term, with positions and names in
 * post meta. Terms now come from TroopPress > Settings (includes/terms.php)
 * and who held what is in the Assignments table, so the post type, its edit
 * screen (admin.php, assets/admin.js, assets/admin.css) and the term-delete
 * hook below are retired: commented out, and the files left in place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_POR_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRP_POR_URL', plugin_dir_url( __FILE__ ) );

/**
 * Register the leadership term post type (admin only, no public URLs).
 */
function trp_por_register_post_type() {
	register_post_type(
		'trp_por_term',
		array(
			'labels'          => array(
				'name'               => __( 'POR Roster', 'troop_press' ),
				'singular_name'      => __( 'Leadership Term', 'troop_press' ),
				'menu_name'          => __( 'POR Roster', 'troop_press' ),
				'all_items'          => __( 'All Terms', 'troop_press' ),
				'add_new'            => __( 'Add New Term', 'troop_press' ),
				'add_new_item'       => __( 'Add New Term', 'troop_press' ),
				'edit_item'          => __( 'Edit Term', 'troop_press' ),
				'search_items'       => __( 'Search Terms', 'troop_press' ),
				'not_found'          => __( 'No terms found.', 'troop_press' ),
				'not_found_in_trash' => __( 'No terms found in Trash.', 'troop_press' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_position'   => 25,
			'menu_icon'       => 'dashicons-groups',
			'supports'        => array( 'title' ),
			'has_archive'     => false,
			'rewrite'         => false,
			'capability_type' => 'post',
		)
	);

}
// Retired: terms now come from Settings.
// add_action( 'init', 'trp_por_register_post_type' );

/**
 * Stylesheet for the [trp_por_roster] shortcode.
 */
function trp_por_register_assets() {
	wp_register_style(
		'trp-por-roster',
		TRP_POR_URL . 'assets/public.css',
		array(),
		TRP_VERSION . '.' . (int) @filemtime( __DIR__ . '/assets/public.css' ) // Changes whenever the file does, so browsers fetch the new one.
	);
}
add_action( 'init', 'trp_por_register_assets' );

/**
 * Positions pre-loaded into every new term. Other troops can change
 * this list with the trp_por_default_positions filter.
 *
 * @return string[]
 */
function trp_por_default_positions() {
	$positions = array(
		'Senior Patrol Leader',
		'Assistant Senior Patrol Leader',
		'Troop Guide',
		'Patrol Leader',
		'Instructor',
		'Chaplain Aide',
		'Quartermaster',
		'Den Chief',
		'Scribe',
		'Historian',
		'Bugler',
		'Order of the Arrow Representative',
		'Outdoor Ethics Guide',
		'Librarian',
		'Junior Assistant Scoutmaster',
	);

	return apply_filters( 'trp_por_default_positions', $positions );
}

/**
 * Get the saved positions for a term.
 *
 * @param int $post_id Term post ID.
 * @return array[] Each: array( 'title' => string, 'members' => string[] ).
 */
function trp_por_get_positions( $post_id ) {
	$data = get_post_meta( $post_id, '_trp_por_positions', true );
	return is_array( $data ) ? $data : array();
}

/**
 * When a term is permanently deleted, remove its assignments and patrol
 * memberships too.
 *
 * @param int $post_id Post being deleted.
 */
function trp_por_delete_term_assignments( $post_id ) {
	global $wpdb;
	if ( 'trp_por_term' === get_post_type( $post_id ) ) {
		$wpdb->delete( $wpdb->prefix . 'trp_assignments', array( 'por_term_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'trp_patrol_members', array( 'por_term_id' => $post_id ), array( '%d' ) );
	}
}
// Retired with the term post type (the tables no longer have por_term_id).
// add_action( 'before_delete_post', 'trp_por_delete_term_assignments' );

require_once TRP_POR_PATH . 'shortcode.php';

// Retired: the term edit screen (meta boxes for dates and names).
// if ( is_admin() ) {
// 	require_once TRP_POR_PATH . 'admin.php';
// }
