<?php
/**
 * TroopPress admin menu: list, add, edit and delete screens for the
 * custom tables defined in entities.php.
 *
 * URLs:
 *   admin.php?page=trp-{key}                     List
 *   admin.php?page=trp-{key}&action=new          Add form
 *   admin.php?page=trp-{key}&action=edit&id=N    Edit form
 * Saves and single deletes go through admin-post.php (trp_save / trp_delete).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/entities.php';
require_once __DIR__ . '/class-trp-records-table.php';
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/patrol-members.php';
require_once __DIR__ . '/patrol-picks.php'; // Online patrol selection (0.4.26).
require_once __DIR__ . '/patrol-board.php'; // Its placement board (0.4.57).
require_once __DIR__ . '/schools.php'; // TroopPress > Schools (0.4.58).
require_once __DIR__ . '/applications.php';
require_once __DIR__ . '/assignment-board.php';
require_once __DIR__ . '/elections.php';
require_once __DIR__ . '/ballots-pdf.php';
require_once __DIR__ . '/pick-list.php';
require_once __DIR__ . '/por-reports.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/profile-training.php'; // Training card (0.4.43).
require_once __DIR__ . '/awards.php'; // Awards page and profile card (0.4.44).
require_once __DIR__ . '/merit-badges.php'; // Merit Badges page, counselor import, profile card (0.4.47).
require_once __DIR__ . '/mbc-survey.php'; // Merit Badges > Survey tab, coverage PDF (0.4.53).
require_once __DIR__ . '/grad-year.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/event-doubleknot.php';
require_once __DIR__ . '/event-roles.php';
require_once __DIR__ . '/event-patrols.php'; // Weekend patrols tab (0.4.42).
require_once __DIR__ . '/event-tabs.php'; // One event's pages as tabs (0.5.0).
require_once __DIR__ . '/registration.php'; // Event registration settings (0.4.32).
require_once __DIR__ . '/history-import.php';
require_once __DIR__ . '/imports.php';
require_once __DIR__ . '/import-my-scouting.php';
require_once __DIR__ . '/roster-merge.php';
require_once __DIR__ . '/import-por-history.php';
require_once __DIR__ . '/import-aol.php';
require_once __DIR__ . '/import-rank-dates.php';
require_once __DIR__ . '/import-training.php'; // Training report (0.4.43).
require_once __DIR__ . '/settings-training.php'; // Settings > Training (0.4.43).
require_once __DIR__ . '/eagles.php';
require_once __DIR__ . '/new-scouts.php';
require_once __DIR__ . '/roster-expiring.php';
require_once __DIR__ . '/dues.php'; // Roster > Dues, profile card, dues columns (0.4.54).
require_once __DIR__ . '/families.php'; // Roster > Families (0.4.36).
require_once __DIR__ . '/expenses.php';

/* ----- URLs and request helpers ----- */

function trp_admin_url( $key, $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-' . $key ) );
}

function trp_admin_delete_url( $key, $id ) {
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=trp_delete&entity=' . $key . '&id=' . (int) $id ),
		'trp_delete_' . $key . '_' . (int) $id
	);
}

/**
 * Entity key of the TroopPress page being viewed, or '' if none.
 *
 * @return string
 */
function trp_admin_current_key() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 0 !== strpos( $page, 'trp-' ) ) {
		return '';
	}
	$key = substr( $page, 4 );
	return isset( trp_admin_entities()[ $key ] ) ? $key : '';
}

/**
 * Current value of a list filter dropdown.
 *
 * When the filter is not in the URL, the entity's 'filter_defaults' value is
 * used (e.g. the Roster opens on active youth); choosing "All" sends an empty
 * value, which overrides the default.
 *
 * @param string     $name   Field name.
 * @param array|null $entity Entity definition, for its defaults.
 * @return string
 */
function trp_admin_filter_value( $name, $entity = null ) {
	$param = 'filter_' . $name;
	if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return sanitize_text_field( wp_unslash( $_GET[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( isset( $_GET['s'] ) || isset( $_GET['filter_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ''; // A submitted search/filter form without this dropdown.
	}
	$defaults = $entity && isset( $entity['list']['filter_defaults'] ) ? $entity['list']['filter_defaults'] : array();
	return isset( $defaults[ $name ] ) ? (string) $defaults[ $name ] : '';
}

/* ----- Permission areas (includes/permissions.php) ----- */

/**
 * The permission area a list/edit screen belongs to. An entity can say so
 * itself ('area' => 'por'); '' means WordPress admins only.
 *
 * @param string $key Entity key.
 * @return string
 */
function trp_admin_entity_area( $key ) {
	$entities = trp_admin_entities();
	if ( isset( $entities[ $key ]['area'] ) ) {
		return (string) $entities[ $key ]['area'];
	}
	$map = apply_filters(
		'trp_admin_entity_areas',
		array(
			'roster'       => 'roster',
			'patrols'      => 'patrols',
			'positions'    => 'por',
			'assignments'  => 'por',
			'applications' => 'por',
			'elections'    => 'por',
			'events'       => 'events',
			'locations'    => 'events',
			'event_roles'  => 'events',
			// Pages that are tabs but not entities.
			'assignment-board' => 'por',
			'por-reports'      => 'por',
		)
	);
	return isset( $map[ $key ] ) ? $map[ $key ] : '';
}

/**
 * Permission area of the admin page being shown (entity screens and the
 * other TroopPress pages), or '' (WordPress admins only, or not ours).
 *
 * @return string
 */
function trp_admin_page_area() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 0 !== strpos( $page, 'trp-' ) ) {
		return '';
	}
	$pages = apply_filters(
		'trp_admin_page_areas',
		array(
			'trp-eagle-tracker'    => 'eagles',
			'trp-new-scouts'       => 'new_scouts',
			'trp-patrol-members'   => 'patrols',
			'trp-assignment-board' => 'por',
			'trp-por-reports'      => 'por',
			'trp-pick-list'        => 'por',
			'trp-expenses'         => 'expenses',
			'trp-expiring'         => 'roster',
		)
	);
	if ( isset( $pages[ $page ] ) ) {
		return $pages[ $page ];
	}
	return trp_admin_entity_area( substr( $page, 4 ) );
}

/**
 * View-only pages: people who can view an area but not edit it get the
 * page with its controls switched off (the server refuses their saves too).
 *
 * @param string $classes Body classes.
 * @return string
 */
function trp_admin_readonly_body_class( $classes ) {
	$area = trp_admin_page_area();
	if ( '' !== $area && trp_can( $area, 'view' ) && ! trp_can( $area, 'edit' ) ) {
		$classes .= ' trp-readonly';
	}
	return $classes;
}
add_filter( 'admin_body_class', 'trp_admin_readonly_body_class' );

/** Switch the controls off on a view-only page. */
function trp_admin_readonly_footer() {
	$area = trp_admin_page_area();
	if ( '' === $area || ! trp_can( $area, 'view' ) || trp_can( $area, 'edit' ) ) {
		return;
	}
	?>
	<style>
		.trp-readonly .page-title-action, .trp-readonly .row-actions .edit, .trp-readonly .row-actions .trash, .trp-readonly .row-actions .delete,
		.trp-readonly .tablenav .bulkactions, .trp-readonly .check-column input, .trp-readonly .trp-ro-hide { display: none !important; }
		.trp-ro-note { margin: 6px 0 10px; }
	</style>
	<script>
	( function () {
		var root = document.getElementById( "wpbody-content" );
		if ( ! root ) { return; }
		var note = document.createElement( "div" );
		note.className = "notice notice-info trp-ro-note";
		note.innerHTML = "<p>" + <?php echo wp_json_encode( esc_html__( 'You can view this page. Changes are made by people whose position can edit it.', 'troop_press' ) ); ?> + "</p>";
		var h = root.querySelector( ".wrap h1, .wrap h2" );
		if ( h && h.parentNode ) { h.parentNode.insertBefore( note, h.nextSibling ); }
		// Fields and buttons that change things: everything but searches and filters (GET forms) and plain toggles.
		root.querySelectorAll( "input, select, textarea, button" ).forEach( function ( el ) {
			var form = el.form || el.closest( "form" );
			if ( form && ( form.getAttribute( "method" ) || "get" ).toLowerCase() === "get" ) { return; }
			if ( el.tagName === "BUTTON" && el.type === "button" && ! el.matches( ".trp-eg-dot, .trp-eg-drop, [data-trp-edit]" ) ) { return; }
			if ( el.type === "hidden" ) { return; }
			el.disabled = true;
		} );
		// Links that lead to an edit or delete.
		root.querySelectorAll( 'a[href*="action=new"], a[href*="action=trp_delete"], a[href*="admin-post.php"]' ).forEach( function ( a ) { a.style.display = "none"; } );
	} )();
	</script>
	<?php
}
add_action( 'admin_footer', 'trp_admin_readonly_footer' );

/**
 * Can the current user see (or edit) this entity's screens?
 *
 * @param string $key   Entity key.
 * @param string $level view|edit.
 * @return bool
 */
function trp_admin_entity_can( $key, $level = 'view' ) {
	$area = trp_admin_entity_area( $key );
	return '' === $area ? current_user_can( trp_admin_capability() ) : trp_can( $area, $level );
}

/**
 * Capability for an entity's menu item.
 *
 * @param string $key Entity key.
 * @return string
 */
function trp_admin_entity_cap( $key ) {
	$area = trp_admin_entity_area( $key );
	return '' === $area ? trp_admin_capability() : trp_cap( $area, 'view' );
}

/* ----- Menu ----- */

function trp_admin_menu() {
	// $cap      = trp_admin_capability();
	$entities = trp_admin_entities();
	$parent   = 'trp-' . key( $entities );

	add_menu_page(
		__( 'TroopPress', 'troop_press' ),
		__( 'TroopPress', 'troop_press' ),
		// $cap,
		trp_admin_entity_cap( key( $entities ) ), // People without it still get the menu, opening on a page they can see (WordPress does that).
		$parent,
		'trp_admin_render_page',
		'dashicons-flag',
		26
	);

	foreach ( $entities as $key => $entity ) {
		// $hook = add_submenu_page( $parent, $entity['plural'], $entity['menu'], $cap, 'trp-' . $key, 'trp_admin_render_page' );
		$hook = add_submenu_page( $parent, $entity['plural'], $entity['menu'], trp_admin_entity_cap( $key ), 'trp-' . $key, 'trp_admin_render_page' );
		add_action( 'load-' . $hook, 'trp_admin_load_page' );
	}
}
add_action( 'admin_menu', 'trp_admin_menu' );

/* ----- Menu groups ----- */

/*
 * WordPress menus are only two levels deep, so a group (e.g. POR) is one
 * menu item, and the group's pages are tabs across the top of each page.
 * The pages keep their own URLs (admin.php?page=trp-positions etc.).
 */

/**
 * @return array[] Group key => label and entity keys (the first is where the menu item goes).
 */
function trp_admin_groups() {
	return apply_filters(
		'trp_admin_groups',
		array(
			'por' => array(
				'label' => __( 'POR', 'troop_press' ),
				// 'keys'  => array( 'positions', 'assignments', 'assignment-board', 'applications', 'pick-list', 'elections' ),
				// Pick List is under Reports (admin/por-reports.php).
				'keys'  => array( 'positions', 'assignments', 'assignment-board', 'applications', 'elections', 'por-reports' ), // Elections only when turned on in Settings.
			),
			'events' => array(
				'label' => __( 'Events', 'troop_press' ),
				'keys'  => array( 'events', 'locations', 'event_roles' ),
				'no_tab' => array( 'event_roles' ), // In the group (menu), but not a tab: it is under Settings > Events (0.5.0).
			),
		)
	);
}

/**
 * Group an entity belongs to.
 *
 * @param string $key Entity key.
 * @return array|null Group (label, keys) or null.
 */
function trp_admin_group_of( $key ) {
	foreach ( trp_admin_groups() as $group ) {
		if ( in_array( $key, $group['keys'], true ) ) {
			return $group;
		}
	}
	return null;
}

/**
 * Replace each group's menu items with a single item, just before the menu
 * is printed. It must not happen on admin_menu: WordPress looks pages up in
 * the menu to check access and find the page, so hidden ones would be refused.
 */
function trp_admin_group_menu() {
	global $submenu;

	$parent = 'trp-' . key( trp_admin_entities() );
	if ( empty( $submenu[ $parent ] ) ) {
		return;
	}
	foreach ( trp_admin_groups() as $group ) {
		$first = null;
		$badge = '';
		foreach ( $submenu[ $parent ] as $i => $item ) {
			if ( ! in_array( substr( $item[2], 4 ), $group['keys'], true ) ) {
				continue;
			}
			$pos = strpos( $item[0], '<span class="awaiting-mod' );
			if ( false !== $pos ) {
				$badge .= ' ' . substr( $item[0], $pos );
			}
			if ( null === $first && 'trp-' . $group['keys'][0] === $item[2] ) {
				$first = $i;
			} else {
				unset( $submenu[ $parent ][ $i ] ); // Still reachable, just not listed.
			}
		}
		if ( null !== $first ) {
			$submenu[ $parent ][ $first ][0] = esc_html( $group['label'] ) . $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
}
add_action( 'admin_head', 'trp_admin_group_menu' );

/**
 * Keep the group's menu item highlighted on all of its pages.
 *
 * @param string $parent_file Parent menu slug.
 * @return string
 */
function trp_admin_group_parent_file( $parent_file ) {
	global $submenu_file;
	$key   = trp_admin_current_key();
	$group = $key ? trp_admin_group_of( $key ) : null;
	if ( $group ) {
		$submenu_file = 'trp-' . $group['keys'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_admin_group_parent_file' );

/**
 * Tabs for the pages in a group.
 *
 * @param string $key Current entity key.
 */
function trp_admin_render_group_tabs( $key ) {
	global $wpdb;

	$group = trp_admin_group_of( $key );
	if ( ! $group ) {
		return;
	}
	$entities = trp_admin_entities();
	$extra    = function_exists( 'trp_admin_extra_tabs' ) ? trp_admin_extra_tabs() : array(); // Pages that are not entities, e.g. Bulk Assign.
	echo '<nav class="nav-tab-wrapper" style="margin-bottom:12px;" aria-label="' . esc_attr( $group['label'] ) . '">';
	foreach ( $group['keys'] as $tab ) {
		if ( ! isset( $entities[ $tab ] ) && ! isset( $extra[ $tab ] ) ) {
			continue;
		}
		if ( ! trp_admin_entity_can( $tab ) ) {
			continue; // Not in this person's permissions.
		}
		if ( ! empty( $group['no_tab'] ) && in_array( $tab, $group['no_tab'], true ) && $tab !== $key ) {
			continue; // Listed elsewhere, e.g. Event Roles under Settings > Events.
		}
		$label = esc_html( isset( $entities[ $tab ] ) ? $entities[ $tab ]['menu'] : $extra[ $tab ] );
		if ( 'applications' === $tab ) {
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}trp_applications WHERE status = 'submitted'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $count ) {
				$label .= ' <span class="count">(' . (int) $count . ')</span>';
			}
		}
		printf(
			'<a href="%s" class="nav-tab%s"%s>%s</a>',
			esc_url( trp_admin_url( $tab ) ),
			$tab === $key ? ' nav-tab-active' : '',
			$tab === $key ? ' aria-current="page"' : '',
			$label // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}
	echo '</nav>';
}

/**
 * Runs before any output on a TroopPress page: handles bulk actions and
 * registers the "Number of items per page" screen option.
 */
function trp_admin_load_page() {
	$key = trp_admin_current_key();
	if ( ! $key ) {
		return;
	}

	// Pages not listed in the menu (grouped ones) have no browser-tab title otherwise.
	global $title;
	$title = trp_admin_entities()[ $key ]['plural']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce is checked before acting.
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	if ( ( '' === $action || '-1' === $action ) && isset( $_GET['action2'] ) ) {
		$action = sanitize_key( wp_unslash( $_GET['action2'] ) );
	}

	if ( 'delete' === $action && isset( $_GET['ids'] ) ) {
		check_admin_referer( 'bulk-trp_' . $key );
		$ids    = array_map( 'absint', (array) wp_unslash( $_GET['ids'] ) );
		$result = trp_admin_delete_records( $key, $ids );
		wp_safe_redirect( trp_admin_url( $key, $result ) );
		exit;
	}

	// Roster: merge two people (admin/roster-merge.php).
	if ( 'merge' === $action && 'roster' === $key ) {
		check_admin_referer( 'bulk-trp_' . $key );
		if ( ! current_user_can( trp_admin_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
		}
		$ids = isset( $_GET['ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_GET['ids'] ) ) ) ) ) : array();
		wp_safe_redirect( 2 === count( $ids ) ? trp_merge_url( $ids[0], $ids[1] ) : trp_merge_url( 0, 0, array( 'pick2' => 1 ) ) );
		exit;
	}

	// Events: show on / hide on the campouts page (admin/events.php).
	if ( in_array( $action, array( 'campouts_show', 'campouts_hide', 'link_location' ), true ) && 'events' === $key ) {
		check_admin_referer( 'bulk-trp_' . $key );
		if ( ! trp_can( 'events', 'edit' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
		}
		$ids = isset( $_GET['ids'] ) ? wp_unslash( $_GET['ids'] ) : array();
		if ( 'link_location' === $action ) {
			trp_ev_bulk_link_locations( $ids );
		} else {
			trp_ev_bulk_campouts( $ids, 'campouts_show' === $action );
		}
		$back = isset( $_SERVER['REQUEST_URI'] ) ? remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2', 'filter_action', 'ids' ), wp_unslash( $_SERVER['REQUEST_URI'] ) ) : trp_admin_url( $key );
		wp_safe_redirect( $back );
		exit;
	}

	// After a search/filter submit, drop the list form's nonce fields from the URL.
	if ( ! empty( $_GET['_wp_http_referer'] ) && isset( $_SERVER['REQUEST_URI'] ) ) {
		wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2', 'filter_action', 'ids' ), wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		exit;
	}
	// phpcs:enable

	add_screen_option(
		'per_page',
		array(
			'default' => 50,
			'option'  => 'trp_' . $key . '_per_page',
		)
	);
}

/**
 * Allow the per-page screen options to be saved.
 */
function trp_admin_register_screen_options() {
	foreach ( array_keys( trp_admin_entities() ) as $key ) {
		add_filter(
			'set_screen_option_trp_' . $key . '_per_page',
			function ( $status, $option, $value ) {
				return max( 1, min( 999, (int) $value ) );
			},
			10,
			3
		);
	}
}
add_action( 'admin_init', 'trp_admin_register_screen_options' );

/**
 * Hide our one-time notice parameters from the address bar.
 */
function trp_admin_removable_query_args( $args ) {
	return array_merge( $args, array( 'trp_saved', 'trp_deleted', 'trp_blocked', 'trp_locked' ) );
}
add_filter( 'removable_query_args', 'trp_admin_removable_query_args' );

/* ----- Other plugins' notices: above our page, not under the title ----- */

/**
 * Is this one of TroopPress's admin pages (page=trp-…)?
 *
 * @return bool
 */
function trp_admin_is_own_page() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return 0 === strpos( $page, 'trp-' );
}

/**
 * Mark where the admin_notices output starts.
 */
function trp_admin_notices_start() {
	if ( trp_admin_is_own_page() ) {
		echo '<div id="trp-notices-start" hidden></div>';
	}
}
add_action( 'admin_notices', 'trp_admin_notices_start', -9999 );

/**
 * After all notices: WordPress's common.js moves every notice to just under
 * the page title (.wp-header-end). On our pages, notices printed by other
 * plugins and core in admin_notices are marked "inline" (which common.js
 * skips) and put at the top of the page, above the tabs and title. Our own
 * notices are printed inside the page and are not touched.
 */
function trp_admin_notices_end() {
	if ( ! trp_admin_is_own_page() ) {
		return;
	}
	?>
	<div id="trp-notices-end" hidden></div>
	<script>
	( function () {
		var start = document.getElementById( "trp-notices-start" ),
			end = document.getElementById( "trp-notices-end" ),
			found = [];
		if ( ! start || ! end ) { return; }
		for ( var n = start.nextElementSibling; n && n !== end; n = n.nextElementSibling ) {
			if ( n.matches( "div.updated, div.error, div.notice" ) ) {
				n.classList.add( "inline", "trp-other-notice" );
				found.push( n );
			}
		}
		if ( ! found.length ) { return; }
		document.addEventListener( "DOMContentLoaded", function () {
			var wrap = document.querySelector( "#wpbody-content .wrap" );
			if ( ! wrap ) { return; }
			for ( var i = found.length - 1; i >= 0; i-- ) {
				wrap.insertBefore( found[ i ], wrap.firstChild );
			}
		} );
	} )();
	</script>
	<?php
}
add_action( 'all_admin_notices', 'trp_admin_notices_end', PHP_INT_MAX );

/* ----- Pages ----- */

function trp_admin_render_page() {
	$key = trp_admin_current_key();
	// if ( ! $key || ! current_user_can( trp_admin_capability() ) ) {
	if ( ! $key || ! trp_admin_entity_can( $key ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$entity = trp_admin_entities()[ $key ];

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	echo '<div class="wrap">';
	// trp_admin_render_group_tabs( $key ); (before 0.5.0)
	// 'item_header': one record's pages (view, edit) have their own header and tabs instead of the group tabs, e.g. an event.
	$own_header = $id && in_array( $action, array( 'view', 'edit' ), true ) && ! empty( $entity['item_header'] ) && is_callable( $entity['item_header'] );
	if ( ! $own_header ) {
		trp_admin_render_group_tabs( $key );
	}
	if ( 'new' === $action && trp_admin_can_add( $entity ) ) {
		trp_admin_render_form( $key, $entity, 0 );
	} elseif ( 'view' === $action && $id && ! empty( $entity['view_cb'] ) && is_callable( $entity['view_cb'] ) ) {
		call_user_func( $entity['view_cb'], $key, $entity, $id ); // Read-only summary, e.g. a person's profile.
	} elseif ( 'edit' === $action && $id && ! empty( $entity['edit_cb'] ) && is_callable( $entity['edit_cb'] ) ) {
		call_user_func( $entity['edit_cb'], $key, $entity, $id );
	} elseif ( 'edit' === $action ) {
		trp_admin_render_form( $key, $entity, $id );
	} else {
		trp_admin_render_list( $key, $entity );
	}
	echo '</div>';
}

/**
 * Entities like Applications are created elsewhere (the public form), so
 * they set 'can_add' => false to hide "Add New".
 *
 * @param array $entity Entity definition.
 * @return bool
 */
function trp_admin_can_add( $entity ) {
	return ! isset( $entity['can_add'] ) || false !== $entity['can_add'];
}

/**
 * Notices to show on the next screen (after a redirect).
 *
 * @param array[] $notices Each: type (success|info|warning|error), html (already escaped).
 */
function trp_admin_flash( $notices ) {
	$notices = array_filter( $notices );
	if ( $notices ) {
		$key = 'trp_flash_' . get_current_user_id();
		$old = get_transient( $key );
		set_transient( $key, array_merge( is_array( $old ) ? $old : array(), $notices ), 5 * MINUTE_IN_SECONDS );
	}
}

function trp_admin_render_notices() {
	$flash_key = 'trp_flash_' . get_current_user_id();
	$flash     = get_transient( $flash_key );
	if ( is_array( $flash ) ) {
		delete_transient( $flash_key );
		foreach ( $flash as $notice ) {
			$type = in_array( $notice['type'], array( 'success', 'info', 'warning', 'error' ), true ) ? $notice['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . wp_kses_post( $notice['html'] ) . '</p></div>';
		}
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	if ( ! empty( $_GET['trp_saved'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'troop_press' ) . '</p></div>';
	}

	$deleted = isset( $_GET['trp_deleted'] ) ? absint( $_GET['trp_deleted'] ) : 0;
	if ( $deleted ) {
		/* translators: %d: number of records */
		$message = sprintf( _n( '%d record deleted.', '%d records deleted.', $deleted, 'troop_press' ), $deleted );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	$blocked = isset( $_GET['trp_blocked'] ) ? absint( $_GET['trp_blocked'] ) : 0;
	if ( $blocked ) {
		/* translators: %d: number of records */
		$message = sprintf( _n( '%d record was not deleted because it is still in use (by assignments, patrol assignments, applications or sub-positions). Remove those first, or mark it inactive.', '%d records were not deleted because they are still in use (by assignments, patrol assignments, applications or sub-positions). Remove those first, or mark them inactive.', $blocked, 'troop_press' ), $blocked );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	$locked = isset( $_GET['trp_locked'] ) ? absint( $_GET['trp_locked'] ) : 0;
	if ( $locked ) {
		/* translators: %d: number of records */
		$message = sprintf( _n( '%d record was not deleted because its term is locked.', '%d records were not deleted because their term is locked.', $locked, 'troop_press' ), $locked );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
	// phpcs:enable
}

function trp_admin_render_list( $key, $entity ) {
	$table = new TRP_Records_Table( $key, $entity );
	$table->prepare_items();

	// "Add New" pre-fills the form with the filters currently applied.
	$new_args = array( 'action' => 'new' );
	foreach ( array_keys( isset( $entity['list']['filters'] ) ? $entity['list']['filters'] : array() ) as $name ) {
		$value = trp_admin_filter_value( $name, $entity );
		if ( '' !== $value ) {
			$new_args[ $name ] = $value;
		}
	}
	$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<h1 class="wp-heading-inline"><?php echo esc_html( $entity['plural'] ); ?></h1>
	<?php if ( trp_admin_can_add( $entity ) ) : ?>
		<a href="<?php echo esc_url( trp_admin_url( $key, $new_args ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'troop_press' ); ?></a>
	<?php endif; ?>
	<?php if ( 'roster' === $key ) : ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-import' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Import CSV', 'troop_press' ); ?></a>
		<?php trp_rx_roster_button(); // Expiring members (admin/roster-expiring.php). ?>
		<?php trp_dues_roster_button(); // Troop dues (admin/dues.php, 0.4.54). ?>
		<?php trp_families_roster_button(); // Families (admin/families.php). ?>
	<?php endif; ?>
	<?php if ( 'events' === $key ) : ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-history-import' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Import History', 'troop_press' ); ?></a>
	<?php endif; ?>
	<?php if ( '' !== $search ) : ?>
		<span class="subtitle">
			<?php
			/* translators: %s: search terms */
			printf( esc_html__( 'Search results for: %s', 'troop_press' ), '<strong>' . esc_html( $search ) . '</strong>' );
			?>
		</span>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php trp_admin_render_notices(); ?>

	<?php $table->views(); // Status tabs, if the entity has them. ?>
	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( 'trp-' . $key ); ?>">
		<?php if ( '' !== $table->current_view() ) : ?>
			<input type="hidden" name="view" value="<?php echo esc_attr( $table->current_view() ); ?>">
			<?php // The search being shown: a different one typed in the box searches every tab (TRP_Records_Table::is_new_search()). ?>
			<input type="hidden" name="searched" value="<?php echo esc_attr( $search ); ?>">
		<?php endif; ?>
		<?php
		if ( ! empty( $entity['list']['search'] ) ) {
			$table->search_box( __( 'Search', 'troop_press' ), 'trp-search' );
		}
		$table->display();
		?>
	</form>
	<?php
	trp_admin_drag_order_script( $key, $entity );
}

/**
 * Drag rows up and down to set the order (list 'drag_order' => the order
 * column). Only in the list's own order: not while searching or sorted by a
 * column header. Each drop saves straight away.
 *
 * @param string $key    Entity key.
 * @param array  $entity Entity.
 */
function trp_admin_drag_order_script( $key, $entity ) {
	if ( empty( $entity['list']['drag_order'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_GET['orderby'] ) || ! empty( $_REQUEST['s'] ) ) {
		echo '<p class="description">' . esc_html__( 'To drag rows into order, clear the search and sort.', 'troop_press' ) . ' <a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( 'Show the list in its set order', 'troop_press' ) . '</a></p>';
		return;
	}
	wp_enqueue_script( 'jquery-ui-sortable' );
	$data = array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'key'   => $key,
		'nonce' => wp_create_nonce( 'trp_reorder_' . $key ),
		'saved' => __( 'Order saved.', 'troop_press' ),
		'error' => __( 'Could not save the order. Reload the page and try again.', 'troop_press' ),
		'drag'  => __( 'Drag to reorder', 'troop_press' ),
	);
	?>
	<p class="description"><?php esc_html_e( 'Drag rows by ☰ to change the order. It is saved straight away and used everywhere this list appears.', 'troop_press' ); ?> <span class="trp-reorder-msg" role="status"></span></p>
	<style>
	.trp-drag-handle{width:1.5em;cursor:move;color:#8c8f94;font-size:16px;vertical-align:middle!important}
	.wp-list-table tr.ui-sortable-helper{background:#fff;box-shadow:0 2px 8px rgba(0,0,0,.2)}
	.wp-list-table tr.ui-sortable-placeholder{visibility:visible!important;background:#f0f6fc}
	</style>
	<script>
	jQuery( function ( $ ) {
		var C = <?php echo wp_json_encode( $data ); ?>, $table = $( ".wp-list-table" ), $body = $table.find( "tbody#the-list" ), $msg = $( ".trp-reorder-msg" );
		if ( ! $body.length || $body.find( "tr[data-id]" ).length < 2 ) { return; }
		$table.find( "thead tr, tfoot tr" ).prepend( '<th class="trp-drag-handle" aria-hidden="true"></th>' );
		$body.find( "tr" ).prepend( function () { return $( '<td class="trp-drag-handle" title="' + C.drag + '">☰</td>' ); } );
		$body.sortable( {
			items: "> tr[data-id]",
			handle: ".trp-drag-handle",
			axis: "y",
			helper: function ( e, tr ) {
				// Keep the cells' widths while dragging.
				var $cells = tr.children(), $h = tr.clone();
				$h.children().each( function ( i ) { $( this ).width( $cells.eq( i ).width() ); } );
				return $h;
			},
			update: function () {
				var ids = $body.find( "tr[data-id]" ).map( function () { return $( this ).data( "id" ); } ).get();
				$msg.text( "…" );
				$.post( C.ajax, { action: "trp_admin_reorder", key: C.key, nonce: C.nonce, ids: ids } )
					.done( function ( r ) { $msg.text( r && r.success ? C.saved : C.error ); } )
					.fail( function () { $msg.text( C.error ); } );
			}
		} );
	} );
	</script>
	<?php
}

/**
 * AJAX: save a dragged order. The order column becomes 10, 20, 30… in the
 * order given.
 */
function trp_admin_ajax_reorder() {
	global $wpdb;
	$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
	check_ajax_referer( 'trp_reorder_' . $key, 'nonce' );
	$entities = trp_admin_entities();
	// if ( ! current_user_can( trp_admin_capability() ) || empty( $entities[ $key ]['list']['drag_order'] ) ) {
	if ( ! trp_admin_entity_can( $key, 'edit' ) || empty( $entities[ $key ]['list']['drag_order'] ) ) {
		wp_send_json_error( null, 403 );
	}
	$table  = $entities[ $key ]['table'];
	$column = sanitize_key( $entities[ $key ]['list']['drag_order'] );
	$ids    = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ) : array();
	foreach ( $ids as $i => $id ) {
		$wpdb->update( $table, array( $column => ( $i + 1 ) * 10 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
	}
	do_action( 'trp_admin_reordered', $key, $ids );
	wp_send_json_success();
}
add_action( 'wp_ajax_trp_admin_reorder', 'trp_admin_ajax_reorder' );

/**
 * An entity's fields without those marked 'personal' => true when the
 * current user's positions hide personal details (includes/permissions.php).
 *
 * @param array $entity Entity definition.
 * @return array Fields.
 */
function trp_admin_visible_fields( $entity ) {
	if ( trp_can_personal() ) {
		return $entity['fields'];
	}
	return array_filter(
		$entity['fields'],
		function ( $field ) {
			return empty( $field['personal'] );
		}
	);
}

function trp_admin_render_form( $key, $entity, $id ) {
	global $wpdb;

	$entity['fields'] = trp_admin_visible_fields( $entity );

	$values = array();
	$errors = array();

	if ( $id ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$values = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$entity['table']} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $values ) {
			echo '<h1>' . esc_html( $entity['plural'] ) . '</h1>';
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Record not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
			echo '<p><a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( '← Back to list', 'troop_press' ) . '</a></p>';
			return;
		}
	} elseif ( $copy_from = trp_admin_copy_source( $entity ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found
		// Copy: the other record's values, except the fields the entity leaves blank ('copy_blank').
		foreach ( $entity['fields'] as $name => $field ) {
			if ( in_array( $name, $entity['copy_blank'], true ) ) {
				$values[ $name ] = array_key_exists( 'default', $field ) ? $field['default'] : null;
			} elseif ( array_key_exists( $name, $copy_from ) ) {
				$values[ $name ] = $copy_from[ $name ];
			}
		}
	} else {
		foreach ( $entity['fields'] as $name => $field ) {
			if ( isset( $_GET[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- pre-fill only.
				$values[ $name ] = sanitize_text_field( wp_unslash( $_GET[ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( array_key_exists( 'default', $field ) ) {
				$values[ $name ] = $field['default'];
			}
		}
	}

	// After a failed save, show what was typed along with the errors.
	$transient = 'trp_form_' . get_current_user_id();
	$saved     = get_transient( $transient );
	if ( is_array( $saved ) && $saved['key'] === $key && (int) $saved['id'] === $id ) {
		$values = array_merge( $values, $saved['input'] );
		$errors = $saved['errors'];
		delete_transient( $transient );
	}

	/* translators: %s: record type, e.g. "Person" */
	$heading = sprintf( $id ? __( 'Edit %s', 'troop_press' ) : __( 'Add %s', 'troop_press' ), $entity['singular'] );
	if ( $id && ! empty( $entity['item_header'] ) && is_callable( $entity['item_header'] ) ) {
		call_user_func( $entity['item_header'], $id, 'details' ); // The record's header and tabs, in place of "Edit ...".
	} else {
	?>
	<h1 class="wp-heading-inline"><?php echo esc_html( $heading ); ?></h1>
	<?php if ( ! $id && ! empty( $copy_from ) ) : ?>
		<span class="subtitle">
			<?php
			$copy_label = isset( $copy_from['title'] ) ? $copy_from['title'] : ( isset( $copy_from['name'] ) ? $copy_from['name'] : '#' . (int) $copy_from['id'] );
			/* translators: %s: record being copied */
			echo esc_html( sprintf( __( 'Copy of %s', 'troop_press' ), $copy_label ) );
			?>
		</span>
	<?php endif; ?>
	<?php if ( $id && trp_admin_can_add( $entity ) ) : ?>
		<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'troop_press' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php } ?>

	<?php if ( $errors ) : ?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Not saved. Please fix the following:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $errors as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_save">
		<input type="hidden" name="entity" value="<?php echo esc_attr( $key ); ?>">
		<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
		<?php if ( ! $id && ! empty( $copy_from ) ) : ?>
			<input type="hidden" name="trp_copy_of" value="<?php echo (int) $copy_from['id']; ?>">
		<?php endif; ?>
		<?php wp_nonce_field( 'trp_save_' . $key . '_' . $id ); ?>

		<table class="form-table" role="presentation">
			<tbody>
				<?php foreach ( $entity['fields'] as $name => $field ) : ?>
					<?php if ( ! empty( $field['section'] ) ) : ?>
						<tr><td colspan="2" style="padding-left:0;"><h2 style="margin:1em 0 0;"><?php echo esc_html( $field['section'] ); ?></h2></td></tr>
					<?php endif; ?>
					<tr>
						<th scope="row">
							<label for="trp-<?php echo esc_attr( $name ); ?>">
								<?php echo esc_html( $field['label'] ); ?>
								<?php if ( ! empty( $field['required'] ) ) : ?>
									<span class="required" aria-hidden="true" style="color:#d63638;">*</span>
								<?php endif; ?>
							</label>
						</th>
						<td>
							<?php
							trp_admin_render_input( $name, $field, isset( $values[ $name ] ) ? $values[ $name ] : null );
							if ( ! empty( $field['description'] ) ) {
								echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php
				// 'form_rows': extra rows saved somewhere other than the entity's table (by 'after_save').
				if ( ! empty( $entity['form_rows'] ) && is_callable( $entity['form_rows'] ) ) {
					call_user_func( $entity['form_rows'], $id, $values );
				}
				?>
			</tbody>
		</table>

		<p class="submit">
			<?php submit_button( $id ? __( 'Update', 'troop_press' ) : $heading, 'primary', 'submit', false ); ?>
			<?php
			// Cancel goes back to the profile when the entity has one.
			$cancel = $id && ! empty( $entity['view_cb'] ) ? trp_admin_url( $key, array( 'action' => 'view', 'id' => $id ) ) : trp_admin_url( $key );
			?>
			<a href="<?php echo esc_url( $cancel ); ?>" class="button button-secondary"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></a>
			<?php if ( $id ) : ?>
				<a href="<?php echo esc_url( trp_admin_delete_url( $key, $id ) ); ?>" class="submitdelete" style="margin-left:1em;color:#b32d2e;" onclick="return confirm('<?php echo esc_js( __( 'Delete this record permanently?', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Delete', 'troop_press' ); ?></a>
			<?php endif; ?>
		</p>
	</form>
	<?php
}

/**
 * The record an Add form copies (?copy=ID), for entities with 'copy_blank'.
 *
 * @param array $entity Entity definition.
 * @return array|null Row.
 */
function trp_admin_copy_source( $entity ) {
	global $wpdb;
	$from = isset( $_GET['copy'] ) ? absint( $_GET['copy'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- pre-fill only.
	if ( ! $from || ! isset( $entity['copy_blank'] ) ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$entity['table']} WHERE id = %d", $from ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Output one form control.
 *
 * @param string     $name  Field name.
 * @param array      $field Field definition.
 * @param mixed|null $value Current value.
 */
function trp_admin_render_input( $name, $field, $value ) {
	$id       = 'trp-' . $name;
	$input    = 'trp[' . $name . ']';
	$required = ! empty( $field['required'] ) ? ' required' : '';

	// Types whose value can be a list.
	if ( 'multi' === $field['type'] ) {
		$chosen = is_array( $value ) ? array_map( 'strval', $value ) : trp_csv_list( $value );
		echo '<fieldset id="' . esc_attr( $id ) . '"><legend class="screen-reader-text">' . esc_html( $field['label'] ) . '</legend>';
		foreach ( trp_admin_field_options( $field ) as $option_value => $label ) {
			printf(
				'<label style="display:inline-block;min-width:14em;margin:0 1em .35em 0;"><input type="checkbox" name="%s[]" value="%s"%s> %s</label>',
				esc_attr( $input ),
				esc_attr( $option_value ),
				checked( in_array( (string) $option_value, $chosen, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		return;
	}
	if ( 'questions' === $field['type'] ) {
		trp_admin_render_questions_editor( $id, $input, $value );
		return;
	}

	$value = null === $value || is_array( $value ) ? '' : (string) $value;

	// Graduation year: year dropdown + grade calculator (admin/grad-year.php). Saved as 'int'.
	if ( isset( $field['widget'] ) && 'grad_year' === $field['widget'] ) {
		trp_admin_render_grad_year( $id, $input, $value, '' !== $required );
		return;
	}

	switch ( $field['type'] ) {
		case 'textarea':
			printf(
				'<textarea class="large-text" rows="%d" id="%s" name="%s"%s>%s</textarea>',
				isset( $field['rows'] ) ? (int) $field['rows'] : 5,
				esc_attr( $id ),
				esc_attr( $input ),
				$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
				esc_textarea( $value )
			);
			break;

		case 'checkbox':
			printf(
				'<input type="checkbox" id="%s" name="%s" value="1"%s>',
				esc_attr( $id ),
				esc_attr( $input ),
				checked( (bool) $value, true, false )
			);
			break;

		case 'date':
			printf(
				'<input type="date" id="%s" name="%s" value="%s"%s>',
				esc_attr( $id ),
				esc_attr( $input ),
				esc_attr( $value ),
				$required // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
			);
			break;

		case 'int':
			printf(
				'<input type="number" class="%s" step="1" id="%s" name="%s" value="%s"%s%s%s>',
				esc_attr( isset( $field['class'] ) ? $field['class'] : 'small-text' ),
				esc_attr( $id ),
				esc_attr( $input ),
				esc_attr( $value ),
				isset( $field['min'] ) ? ' min="' . (int) $field['min'] . '"' : '',
				isset( $field['max'] ) ? ' max="' . (int) $field['max'] . '"' : '',
				$required // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
			);
			break;

		case 'select':
		case 'rel':
			$options = trp_admin_field_options( $field );
			printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $input ), $required ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
			if ( empty( $field['required'] ) ) {
				echo '<option value="">' . esc_html__( '— None —', 'troop_press' ) . '</option>';
			} elseif ( '' === $value || ! isset( $options[ $value ] ) ) {
				echo '<option value="">' . esc_html__( '— Select —', 'troop_press' ) . '</option>';
			}
			foreach ( $options as $option_value => $label ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $option_value ),
					selected( (string) $option_value, $value, false ),
					esc_html( $label )
				);
			}
			echo '</select>';
			break;

		case 'image':
			// Media Library picker; the script is added by trp_admin_form_assets().
			$preview = $value ? wp_get_attachment_image( (int) $value, 'thumbnail', false, array( 'style' => 'max-width:150px;height:auto;' ) ) : '';
			?>
			<div class="trp-image-field">
				<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $input ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<div class="trp-image-preview" style="margin-bottom:8px;"><?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup. ?></div>
				<button type="button" class="button trp-image-choose" data-title="<?php echo esc_attr( $field['label'] ); ?>" data-button="<?php esc_attr_e( 'Use this image', 'troop_press' ); ?>"><?php esc_html_e( 'Choose image', 'troop_press' ); ?></button>
				<button type="button" class="button-link button-link-delete trp-image-remove" style="margin-left:8px;<?php echo $preview ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
			</div>
			<?php
			break;

		default:
			$list = '';
			if ( ! empty( $field['suggest_cb'] ) && is_callable( $field['suggest_cb'] ) ) {
				$list = $id . '-suggestions';
				echo '<datalist id="' . esc_attr( $list ) . '">';
				foreach ( (array) call_user_func( $field['suggest_cb'] ) as $suggestion ) {
					echo '<option value="' . esc_attr( $suggestion ) . '">';
				}
				echo '</datalist>';
			}
			printf(
				'<input type="text" class="regular-text" id="%s" name="%s" value="%s"%s%s%s>',
				esc_attr( $id ),
				esc_attr( $input ),
				esc_attr( $value ),
				isset( $field['max'] ) ? ' maxlength="' . (int) $field['max'] . '"' : '',
				$list ? ' list="' . esc_attr( $list ) . '" autocomplete="off"' : '',
				$required // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
			);
	}
}

/**
 * Editor for a position's extra questions: one row per question. Rows are
 * posted as trp[questions][n][label|help|type|options|required|id] in page
 * order, and cleaned up by trp_app_sanitize_questions().
 *
 * @param string       $id    Element ID.
 * @param string       $input Input name prefix.
 * @param string|array $value JSON from the database, or a list after a failed save.
 */
function trp_admin_render_questions_editor( $id, $input, $value ) {
	$questions = is_array( $value ) ? $value : json_decode( (string) $value, true );
	$questions = trp_app_sanitize_questions( is_array( $questions ) ? $questions : array() );
	$types     = trp_app_question_types();

	$row = function ( $index, $q ) use ( $input, $types ) {
		$name = $input . '[' . $index . ']';
		ob_start();
		?>
		<tr class="trp-q-row">
			<td class="trp-q-handle" title="<?php esc_attr_e( 'Drag to reorder', 'troop_press' ); ?>" style="cursor:move;width:1.5em;color:#8c8f94;">☰</td>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $q['id'] ); ?>">
				<input type="text" class="large-text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $q['label'] ); ?>" placeholder="<?php esc_attr_e( 'Question', 'troop_press' ); ?>" maxlength="200">
				<input type="text" class="large-text" name="<?php echo esc_attr( $name ); ?>[help]" value="<?php echo esc_attr( $q['help'] ); ?>" placeholder="<?php esc_attr_e( 'Help text (optional)', 'troop_press' ); ?>" maxlength="200" style="margin-top:4px;">
			</td>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[type]" class="trp-q-type">
					<?php foreach ( $types as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $q['type'], $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label style="display:block;margin-top:6px;"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[required]" value="1" <?php checked( $q['required'] ); ?>> <?php esc_html_e( 'Required', 'troop_press' ); ?></label>
			</td>
			<td>
				<textarea class="trp-q-options large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[options]" placeholder="<?php esc_attr_e( 'One choice per line', 'troop_press' ); ?>"<?php echo in_array( $q['type'], array( 'radio', 'checkboxes' ), true ) ? '' : ' style="display:none"'; ?>><?php echo esc_textarea( implode( "\n", $q['options'] ) ); ?></textarea>
			</td>
			<td style="width:5em;"><button type="button" class="button-link button-link-delete trp-q-remove"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button></td>
		</tr>
		<?php
		return ob_get_clean();
	};

	$blank = array(
		'id'       => '',
		'label'    => '',
		'help'     => '',
		'type'     => 'text',
		'options'  => array(),
		'required' => false,
	);
	?>
	<div class="trp-questions" id="<?php echo esc_attr( $id ); ?>">
		<table class="widefat striped" style="max-width:900px;">
			<thead>
				<tr>
					<th></th>
					<th><?php esc_html_e( 'Question', 'troop_press' ); ?></th>
					<th style="width:11em;"><?php esc_html_e( 'Answer type', 'troop_press' ); ?></th>
					<th style="width:14em;"><?php esc_html_e( 'Choices', 'troop_press' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody class="trp-q-rows">
				<?php
				foreach ( $questions as $i => $q ) {
					echo $row( $i, $q ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
				}
				?>
			</tbody>
		</table>
		<p><button type="button" class="button trp-q-add"><?php esc_html_e( 'Add question', 'troop_press' ); ?></button></p>
		<script type="text/html" class="trp-q-template"><?php echo $row( '__i__', $blank ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?></script>
	</div>
	<?php
}

/**
 * Media Library picker for image fields, and the question editor, on add/edit forms.
 */
function trp_admin_form_assets() {
	$key    = trp_admin_current_key();
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $key || ! in_array( $action, array( 'new', 'edit' ), true ) ) {
		return;
	}
	$types = wp_list_pluck( trp_admin_entities()[ $key ]['fields'], 'type' );

	if ( in_array( 'questions', $types, true ) ) {
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_add_inline_script(
			'jquery-ui-sortable',
			'jQuery( function ( $ ) {
	$( ".trp-questions" ).each( function () {
		var wrap = $( this ), rows = wrap.find( ".trp-q-rows" ), next = Date.now();
		rows.sortable( { handle: ".trp-q-handle", axis: "y" } );
		wrap.on( "click", ".trp-q-add", function () {
			var html = wrap.find( ".trp-q-template" ).html().replace( /__i__/g, "n" + ( next++ ) );
			rows.append( html );
			rows.find( ".trp-q-row:last input[type=text]:first" ).trigger( "focus" );
		} );
		wrap.on( "click", ".trp-q-remove", function () {
			$( this ).closest( ".trp-q-row" ).remove();
		} );
		wrap.on( "change", ".trp-q-type", function () {
			var choice = "radio" === this.value || "checkboxes" === this.value;
			$( this ).closest( ".trp-q-row" ).find( ".trp-q-options" ).toggle( choice );
		} );
	} );
} );'
		);
	}

	if ( ! in_array( 'image', $types, true ) ) {
		return;
	}

	wp_enqueue_media();
	wp_register_script( 'trp-image-field', false, array( 'media-views' ), TRP_VERSION, true );
	wp_enqueue_script( 'trp-image-field' );
	wp_add_inline_script(
		'trp-image-field',
		'document.addEventListener( "click", function ( e ) {
	var btn = e.target.closest( ".trp-image-choose, .trp-image-remove" );
	if ( ! btn ) { return; }
	e.preventDefault();
	var wrap = btn.closest( ".trp-image-field" ),
		input = wrap.querySelector( "input[type=hidden]" ),
		preview = wrap.querySelector( ".trp-image-preview" ),
		remove = wrap.querySelector( ".trp-image-remove" );
	if ( btn.classList.contains( "trp-image-remove" ) ) {
		input.value = "";
		preview.innerHTML = "";
		remove.style.display = "none";
		return;
	}
	var frame = wp.media( { title: btn.dataset.title, library: { type: "image" }, button: { text: btn.dataset.button }, multiple: false } );
	frame.on( "select", function () {
		var a = frame.state().get( "selection" ).first().toJSON();
		var img = document.createElement( "img" );
		img.src = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url;
		img.style.maxWidth = "150px";
		img.style.height = "auto";
		input.value = a.id;
		preview.innerHTML = "";
		preview.appendChild( img );
		remove.style.display = "";
	} );
	frame.open();
} );'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_admin_form_assets' );

/**
 * Narrow image columns on list screens.
 */
function trp_admin_list_styles() {
	if ( trp_admin_current_key() ) {
		wp_add_inline_style( 'list-tables', '.wp-list-table .column-logo_id{width:56px}' );
	}
}
add_action( 'admin_enqueue_scripts', 'trp_admin_list_styles' );

/**
 * Text shown in a list cell (escaped HTML).
 *
 * @param array  $entity Entity definition.
 * @param array  $item   Row.
 * @param string $column Column key.
 * @return string
 */
function trp_admin_render_cell( $entity, $item, $column ) {
	if ( isset( $entity['list']['render'][ $column ] ) ) {
		return call_user_func( $entity['list']['render'][ $column ], $item );
	}

	$value = isset( $item[ $column ] ) ? (string) $item[ $column ] : '';
	$field = isset( $entity['fields'][ $column ] ) ? $entity['fields'][ $column ] : null;

	if ( $field ) {
		if ( 'checkbox' === $field['type'] ) {
			return $value ? esc_html__( 'Yes', 'troop_press' ) : esc_html__( 'No', 'troop_press' );
		}
		if ( 'image' === $field['type'] ) {
			$image = $value ? wp_get_attachment_image( (int) $value, array( 40, 40 ), false, array( 'style' => 'width:40px;height:40px;object-fit:contain;' ) ) : '';
			return $image ? $image : '—';
		}
		if ( 'multi' === $field['type'] ) {
			$value = implode( ', ', array_intersect_key( trp_admin_field_options( $field ), array_flip( trp_csv_list( $value ) ) ) );
		}
		if ( 'textarea' === $field['type'] || 'questions' === $field['type'] ) {
			$value = wp_trim_words( wp_strip_all_tags( $value ), 12 );
		}
		if ( 'select' === $field['type'] || 'rel' === $field['type'] ) {
			$options = trp_admin_field_options( $field );
			$value   = isset( $options[ $value ] ) ? $options[ $value ] : $value;
		}
		if ( 'date' === $field['type'] && '' !== $value ) {
			$value = mysql2date( get_option( 'date_format' ), $value );
		}
	}

	return '' === $value ? '—' : esc_html( $value );
}

/* ----- Roster "Active" checkbox ----- */

/**
 * Script and styles for the Active checkbox on the Roster list.
 */
function trp_admin_roster_assets() {
	if ( 'roster' !== trp_admin_current_key() || isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	wp_add_inline_style(
		'list-tables',
		'.wp-list-table .column-active{width:4.5em;text-align:center}
.trp-switch{position:relative;display:inline-block;width:36px;height:20px;vertical-align:middle;cursor:pointer}
.trp-switch input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer;z-index:1}
.trp-switch-track{position:absolute;inset:0;border-radius:20px;background:#c3c4c7;transition:background .15s}
.trp-switch-track::before{content:"";position:absolute;top:3px;left:3px;width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:transform .15s}
.trp-switch input:checked+.trp-switch-track{background:var(--wp-admin-theme-color,#2271b1)}
.trp-switch input:checked+.trp-switch-track::before{transform:translateX(16px)}
.trp-switch input:focus-visible+.trp-switch-track{outline:2px solid var(--wp-admin-theme-color,#2271b1);outline-offset:2px}
.trp-switch input:disabled+.trp-switch-track{opacity:.6}
.wp-list-table tr.trp-row-inactive td:not(.column-active),.wp-list-table tr.trp-row-inactive td:not(.column-active) a{color:#a7aaad}
.wp-list-table tr.trp-row-inactive td.column-primary .row-actions a{color:#a7aaad}
.trp-mobile-only{display:none}
.trp-eagle-ask{border:1px solid #c3c4c7;border-radius:6px;padding:16px 20px;max-width:420px;box-shadow:0 4px 20px rgba(0,0,0,.25)}
.trp-eagle-ask::backdrop{background:rgba(0,0,0,.35)}
.trp-eagle-ask p{margin:0 0 12px;font-size:14px}
.trp-eagle-ask-buttons{display:flex;gap:8px;align-items:center;margin:0!important}
@media screen and (max-width:782px){
.trp-mobile-only{display:inline}
.wp-list-table tr:not(.inline-edit-row):not(.no-items) td.column-active::before{display:none}
.wp-list-table td.column-active{padding-left:8px!important;padding-right:0!important;width:44px!important}
}'
	);

	wp_register_script( 'trp-roster-list', false, array(), TRP_VERSION, true );
	wp_enqueue_script( 'trp-roster-list' );
	wp_add_inline_script(
		'trp-roster-list',
		'var trpRoster = ' . wp_json_encode(
			array(
				'nonce'   => wp_create_nonce( 'trp_toggle_active' ),
				'error'   => __( 'The change could not be saved. Please try again.', 'troop_press' ),
				/* translators: %s: name */
				'eagle'   => __( '%s has earned Eagle. Mark them as Alumni instead of Inactive?', 'troop_press' ),
				'alumni'  => __( 'Alumni', 'troop_press' ),
				'inactive' => __( 'Inactive', 'troop_press' ),
				'cancel'  => __( 'Cancel', 'troop_press' ),
				// Leaving: date, reason, note (1.27.0).
				'today'   => current_time( 'Y-m-d' ),
				'reasons' => trp_left_reasons(),
				/* translators: %s: name */
				'leftQ'   => __( '%s is leaving. When, and why?', 'troop_press' ),
				'leftDate' => __( 'Last day', 'troop_press' ),
				'leftWhy' => __( 'Reason', 'troop_press' ),
				'leftNote' => __( 'Note (e.g. which troop)', 'troop_press' ),
				'none'    => __( '— None —', 'troop_press' ),
				'save'    => __( 'Save', 'troop_press' ),
				'skip'    => __( 'Skip', 'troop_press' ),
			)
		) . ';
/* Someone being switched off: their last day, reason and note. Calls done( { date_left, left_reason, left_note } | {} for Skip | null for Cancel ). */
function trpAskLeft( name, done ) {
	var d = document.createElement( "dialog" );
	d.className = "trp-eagle-ask trp-left-ask";
	var p = document.createElement( "p" );
	p.textContent = trpRoster.leftQ.replace( "%s", name );
	d.appendChild( p );
	function field( label, input ) {
		var w = document.createElement( "p" ), l = document.createElement( "label" );
		l.textContent = label;
		l.style.display = "block";
		l.style.fontWeight = "600";
		l.appendChild( input );
		input.style.display = "block";
		input.style.marginTop = "4px";
		input.style.width = "100%";
		w.appendChild( l );
		d.appendChild( w );
		return input;
	}
	var date = document.createElement( "input" );
	date.type = "date";
	date.value = trpRoster.today;
	date.max = trpRoster.today;
	field( trpRoster.leftDate, date );
	var why = document.createElement( "select" );
	why.appendChild( new Option( trpRoster.none, "" ) );
	Object.keys( trpRoster.reasons ).forEach( function ( k ) { why.appendChild( new Option( trpRoster.reasons[ k ], k ) ); } );
	field( trpRoster.leftWhy, why );
	var note = document.createElement( "input" );
	note.type = "text";
	note.maxLength = 150;
	field( trpRoster.leftNote, note );
	var bar = document.createElement( "p" );
	bar.className = "trp-eagle-ask-buttons";
	[ [ "save", "button button-primary" ], [ "skip", "button" ], [ "cancel", "button-link" ] ].forEach( function ( b ) {
		var btn = document.createElement( "button" );
		btn.type = "button";
		btn.className = b[1];
		btn.textContent = trpRoster[ b[0] ];
		btn.addEventListener( "click", function () { d.close( b[0] ); } );
		bar.appendChild( btn );
	} );
	d.appendChild( bar );
	d.addEventListener( "close", function () {
		var v = d.returnValue;
		d.remove();
		if ( "save" === v ) {
			done( { date_left: date.value, left_reason: why.value, left_note: note.value } );
		} else {
			done( "skip" === v ? {} : null ); // Escape key: Cancel.
		}
	} );
	document.body.appendChild( d );
	d.showModal();
	date.focus();
}
/* Ask when and why, then save; Cancel turns the switch back on. */
function trpLeave( box, offStatus ) {
	box.disabled = true;
	trpAskLeft( box.dataset.name || "", function ( left ) {
		box.disabled = false;
		if ( ! left ) { box.checked = true; return; }
		trpSaveActive( box, offStatus, left );
	} );
}
/* An Eagle being switched off: Alumni, Inactive or Cancel. Calls done( "alumni" | "inactive" | null ). */
function trpAskEagle( name, done ) {
	var d = document.createElement( "dialog" );
	d.className = "trp-eagle-ask";
	var p = document.createElement( "p" );
	p.textContent = trpRoster.eagle.replace( "%s", name );
	d.appendChild( p );
	var bar = document.createElement( "p" );
	bar.className = "trp-eagle-ask-buttons";
	[ [ "alumni", "button button-primary" ], [ "inactive", "button" ], [ "", "button-link" ] ].forEach( function ( b ) {
		var btn = document.createElement( "button" );
		btn.type = "button";
		btn.className = b[1];
		btn.textContent = b[0] ? trpRoster[ b[0] ] : trpRoster.cancel;
		btn.addEventListener( "click", function () { d.close( b[0] ); } );
		bar.appendChild( btn );
	} );
	d.appendChild( bar );
	d.addEventListener( "close", function () { var v = d.returnValue; d.remove(); done( v ? v : null ); } );
	document.body.appendChild( d );
	d.showModal();
	d.querySelector( ".button-primary" ).focus();
}
document.addEventListener( "change", function ( e ) {
	var box = e.target;
	if ( ! box.classList || ! box.classList.contains( "trp-active-toggle" ) ) {
		return;
	}
	if ( ! box.checked && box.dataset.eagle === "1" && typeof HTMLDialogElement !== "undefined" ) {
		box.disabled = true;
		trpAskEagle( box.dataset.name || "", function ( choice ) {
			box.disabled = false;
			if ( ! choice ) { box.checked = true; return; } // Cancel: still active.
			// trpSaveActive( box, choice );
			trpLeave( box, choice );
		} );
		return;
	}
	if ( ! box.checked && typeof HTMLDialogElement !== "undefined" ) {
		trpLeave( box, "inactive" );
		return;
	}
	trpSaveActive( box, box.checked ? "" : "inactive" );
} );
function trpSaveActive( box, offStatus, left ) {
	box.disabled = true;
	var row = box.closest( "tr" );
	if ( row ) { row.classList.toggle( "trp-row-inactive", ! box.checked ); }
	// var body = new URLSearchParams( { action: "trp_toggle_active", nonce: trpRoster.nonce, id: box.dataset.id, active: box.checked ? "1" : "0" } );
	var body = new URLSearchParams( { action: "trp_toggle_active", nonce: trpRoster.nonce, id: box.dataset.id, active: box.checked ? "1" : "0", off_status: offStatus } );
	Object.keys( left || {} ).forEach( function ( k ) { body.append( k, left[ k ] ); } );
	fetch( ajaxurl, { method: "POST", credentials: "same-origin", body: body } )
		.then( function ( r ) { return r.json(); } )
		.then( function ( res ) {
			if ( ! res.success ) { throw new Error(); }
			var cell = box.closest( "tr" ).querySelector( "td.column-status" );
			if ( cell ) { cell.textContent = res.data.label; }
		} )
		.catch( function () {
			box.checked = ! box.checked;
			if ( row ) { row.classList.toggle( "trp-row-inactive", ! box.checked ); }
			alert( trpRoster.error );
		} )
		.finally( function () { box.disabled = false; } );
}'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_admin_roster_assets' );

/**
 * AJAX: tick = active, untick = inactive.
 */
function trp_admin_ajax_toggle_active() {
	global $wpdb;

	check_ajax_referer( 'trp_toggle_active', 'nonce' );
	// if ( ! current_user_can( trp_admin_capability() ) ) {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_send_json_error( null, 403 );
	}

	$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	// $status = isset( $_POST['active'] ) && '1' === $_POST['active'] ? 'active' : 'inactive';
	// Switched off: inactive, or alumni when chosen (an Eagle; the page asks).
	$off    = isset( $_POST['off_status'] ) && 'alumni' === $_POST['off_status'] ? 'alumni' : 'inactive';
	$status = isset( $_POST['active'] ) && '1' === $_POST['active'] ? 'active' : $off;

	$data = array(
		'status'     => $status,
		'updated_at' => current_time( 'mysql', true ),
	);
	// Leaving: last day, reason and note, when given (blank: Skip).
	$left = isset( $_POST['date_left'] ) ? sanitize_text_field( wp_unslash( $_POST['date_left'] ) ) : '';
	$day  = '' !== $left ? DateTime::createFromFormat( '!Y-m-d', $left ) : false;
	if ( 'active' !== $status && $day && $day->format( 'Y-m-d' ) === $left ) {
		$reason              = isset( $_POST['left_reason'] ) ? sanitize_key( wp_unslash( $_POST['left_reason'] ) ) : '';
		$data['date_left']   = $left;
		$data['left_reason'] = isset( trp_left_reasons()[ $reason ] ) ? $reason : null;
		$data['left_note']   = isset( $_POST['left_note'] ) && '' !== trim( wp_unslash( $_POST['left_note'] ) ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['left_note'] ) ), 0, 150 ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized.
	}
	// $updated = $wpdb->update( $wpdb->prefix . 'trp_roster', array( 'status' => $status, 'updated_at' => ... ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) );
	$updated = $wpdb->update( $wpdb->prefix . 'trp_roster', $data, array( 'id' => $id ), null, array( '%d' ) );
	if ( ! $id || ! $updated ) {
		wp_send_json_error();
	}

	$options = trp_admin_entities()['roster']['fields']['status']['options'];
	wp_send_json_success(
		array(
			'status' => $status,
			'label'  => $options[ $status ],
		)
	);
}
add_action( 'wp_ajax_trp_toggle_active', 'trp_admin_ajax_toggle_active' );

/* ----- Saving and deleting ----- */

/**
 * Sanitize and validate submitted values against the field definitions.
 *
 * @param array $entity Entity definition.
 * @param array $input  Raw (unslashed) input keyed by field name.
 * @param int   $id     Record being edited, 0 for new.
 * @return array { 0: array $data, 1: string[] $errors }
 */
function trp_admin_sanitize_record( $entity, $input, $id ) {
	global $wpdb;

	$data   = array();
	$errors = array();

	foreach ( $entity['fields'] as $name => $field ) {
		$raw    = isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? trim( (string) $input[ $name ] ) : '';
		$list   = isset( $input[ $name ] ) && is_array( $input[ $name ] ) ? $input[ $name ] : array();
		$value  = null;
		$before = count( $errors );
		$label  = $field['label'];

		switch ( $field['type'] ) {
			case 'multi':
				// Comma list of the ticked options, in option order.
				$given  = array_map( 'strval', array_filter( $list, 'is_scalar' ) );
				$chosen = array_values( array_intersect( array_map( 'strval', array_keys( trp_admin_field_options( $field ) ) ), $given ) );
				$value  = $chosen ? implode( ',', $chosen ) : null;
				break;

			case 'questions':
				$questions = trp_app_sanitize_questions( $list );
				$value     = $questions ? wp_json_encode( $questions ) : null;
				break;

			case 'textarea':
				$value = ! empty( $field['html'] ) ? wp_kses_post( $raw ) : sanitize_textarea_field( $raw );
				$value = '' === trim( $value ) ? null : mb_substr( $value, 0, isset( $field['max'] ) ? $field['max'] : 10000 );
				break;

			case 'checkbox':
				$value = '' !== $raw ? 1 : 0;
				break;

			case 'image':
				if ( '' !== $raw ) {
					if ( ctype_digit( $raw ) && wp_attachment_is_image( (int) $raw ) ) {
						$value = (int) $raw;
					} else {
						/* translators: %s: field label */
						$errors[] = sprintf( __( '%s must be an image from the Media Library.', 'troop_press' ), $label );
					}
				}
				break;

			case 'date':
				if ( '' !== $raw ) {
					$date = DateTime::createFromFormat( '!Y-m-d', $raw );
					if ( $date && $date->format( 'Y-m-d' ) === $raw ) {
						$value = $raw;
					} else {
						/* translators: %s: field label */
						$errors[] = sprintf( __( '%s must be a valid date.', 'troop_press' ), $label );
					}
				}
				break;

			case 'int':
				if ( '' !== $raw ) {
					if ( ! preg_match( '/^-?\d+$/', $raw ) ) {
						/* translators: %s: field label */
						$errors[] = sprintf( __( '%s must be a whole number.', 'troop_press' ), $label );
					} elseif ( ( isset( $field['min'] ) && (int) $raw < $field['min'] ) || ( isset( $field['max'] ) && (int) $raw > $field['max'] ) ) {
						/* translators: 1: field label, 2: minimum, 3: maximum */
						$errors[] = sprintf( __( '%1$s must be between %2$s and %3$s.', 'troop_press' ), $label, isset( $field['min'] ) ? $field['min'] : '…', isset( $field['max'] ) ? $field['max'] : '…' );
					} else {
						$value = (int) $raw;
					}
				}
				break;

			case 'select':
			case 'rel':
				if ( '' !== $raw ) {
					$options = trp_admin_field_options( $field );
					if ( isset( $options[ $raw ] ) ) {
						$value = 'rel' === $field['type'] ? (int) $raw : $raw;
					} else {
						/* translators: %s: field label */
						$errors[] = sprintf( __( 'Choose a valid %s.', 'troop_press' ), $label );
					}
				}
				break;

			default:
				$value = sanitize_text_field( $raw );
				if ( '' === $value ) {
					$value = null;
				} elseif ( isset( $field['max'] ) ) {
					$value = mb_substr( $value, 0, $field['max'] );
				}
		}

		if ( null === $value && array_key_exists( 'default', $field ) ) {
			$value = $field['default'];
		}

		if ( count( $errors ) === $before ) {
			if ( null === $value && ! empty( $field['required'] ) ) {
				/* translators: %s: field label */
				$errors[] = sprintf( __( '%s is required.', 'troop_press' ), $label );
			} elseif ( null !== $value && ! empty( $field['unique'] ) ) {
				$taken = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$entity['table']} WHERE {$name} = %s AND id <> %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$value,
						$id
					)
				);
				if ( $taken ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( 'Another record already uses this %s.', 'troop_press' ), $label );
				}
			}
		}

		$data[ $name ] = $value;
	}

	if ( ! $errors && ! empty( $entity['validate'] ) && is_callable( $entity['validate'] ) ) {
		$errors = (array) call_user_func( $entity['validate'], $data, $id );
	}

	return array( $data, $errors );
}

function trp_admin_handle_save() {
	global $wpdb;

	$entities = trp_admin_entities();
	$key      = isset( $_POST['entity'] ) ? sanitize_key( wp_unslash( $_POST['entity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	// if ( ! isset( $entities[ $key ] ) || ! current_user_can( trp_admin_capability() ) ) {
	if ( ! isset( $entities[ $key ] ) || ! trp_admin_entity_can( $key, 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_save_' . $key . '_' . $id );

	$entity = $entities[ $key ];
	if ( ! $id && ! trp_admin_can_add( $entity ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	// Personal fields hidden from this user are not on the form, so they are left as saved.
	$entity['fields'] = trp_admin_visible_fields( $entity );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
	$input = isset( $_POST['trp'] ) && is_array( $_POST['trp'] ) ? wp_unslash( $_POST['trp'] ) : array();

	list( $data, $errors ) = trp_admin_sanitize_record( $entity, $input, $id );

	if ( ! $errors ) {
		if ( ! empty( $entity['timestamps'] ) ) {
			$now                = current_time( 'mysql', true );
			$data['updated_at'] = $now;
			if ( ! $id ) {
				$data['created_at'] = $now;
			}
		}

		$formats = array();
		foreach ( array_keys( $data ) as $name ) {
			$type      = isset( $entity['fields'][ $name ] ) ? $entity['fields'][ $name ]['type'] : 'text';
			$formats[] = in_array( $type, array( 'int', 'rel', 'checkbox', 'image' ), true ) ? '%d' : '%s';
		}

		// 'after_save' gets the record as it was, to act on changes (e.g. an accepted application).
		$old = $id && ! empty( $entity['after_save'] ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$entity['table']} WHERE id = %d", $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $id ) {
			$ok = false !== $wpdb->update( $entity['table'], $data, array( 'id' => $id ), $formats, array( '%d' ) );
		} else {
			$ok = (bool) $wpdb->insert( $entity['table'], $data, $formats );
		}

		if ( $ok ) {
			// 'redirect_cb' can send the user somewhere else after saving (e.g. a new election's setup screen).
			$saved_id = $id ? $id : (int) $wpdb->insert_id;
			// A copy (Add form opened with ?copy=ID): 'on_copy' brings over what the form doesn't hold.
			$copy_of = isset( $_POST['trp_copy_of'] ) ? absint( $_POST['trp_copy_of'] ) : 0;
			if ( ! $id && $copy_of && ! empty( $entity['on_copy'] ) && is_callable( $entity['on_copy'] ) ) {
				call_user_func( $entity['on_copy'], $saved_id, $copy_of );
			}
			if ( ! empty( $entity['after_save'] ) && is_callable( $entity['after_save'] ) ) {
				trp_admin_flash( (array) call_user_func( $entity['after_save'], $saved_id, $data, $old ) );
			}
			$url      =! empty( $entity['redirect_cb'] ) && is_callable( $entity['redirect_cb'] ) ? call_user_func( $entity['redirect_cb'], $saved_id, ! $id ) : '';
			// Opened from the record's profile (Edit link adds from=view): go back there.
			$referer = (string) wp_get_referer();
			if ( ! $url && $id && ! empty( $entity['view_cb'] ) && false !== strpos( $referer, 'from=view' ) ) {
				$url = trp_admin_url( $key, array( 'action' => 'view', 'id' => $id, 'trp_saved' => 1 ) );
			}
			wp_safe_redirect( $url ? $url : trp_admin_url( $key, array( 'trp_saved' => 1 ) ) );
			exit;
		}

		/* translators: %s: database error message */
		$errors[] = sprintf( __( 'Database error: %s', 'troop_press' ), $wpdb->last_error ? $wpdb->last_error : __( 'unknown', 'troop_press' ) );
	}

	// Keep what was typed so the form can show it again.
	$typed = array();
	foreach ( $entity['fields'] as $name => $field ) {
		if ( in_array( $field['type'], array( 'multi', 'questions', 'textarea' ), true ) ) {
			$typed[ $name ] = isset( $data[ $name ] ) ? $data[ $name ] : ''; // Already cleaned, keeps lists and line breaks.
		} else {
			$typed[ $name ] = isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? sanitize_text_field( (string) $input[ $name ] ) : '';
		}
	}
	set_transient(
		'trp_form_' . get_current_user_id(),
		array(
			'key'    => $key,
			'id'     => $id,
			'input'  => $typed,
			'errors' => $errors,
		),
		5 * MINUTE_IN_SECONDS
	);

	$args = $id ? array( 'action' => 'edit', 'id' => $id ) : array( 'action' => 'new' );
	if ( ! $id && ! empty( $_POST['trp_copy_of'] ) ) {
		$args['copy'] = absint( $_POST['trp_copy_of'] ); // Still a copy when the form comes back with errors.
	}
	wp_safe_redirect( trp_admin_url( $key, $args ) );
	exit;
}
add_action( 'admin_post_trp_save', 'trp_admin_handle_save' );

function trp_admin_handle_delete() {
	$key = isset( $_GET['entity'] ) ? sanitize_key( wp_unslash( $_GET['entity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
	$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	// if ( ! isset( trp_admin_entities()[ $key ] ) || ! current_user_can( trp_admin_capability() ) ) {
	if ( ! isset( trp_admin_entities()[ $key ] ) || ! trp_admin_entity_can( $key, 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_delete_' . $key . '_' . $id );

	wp_safe_redirect( trp_admin_url( $key, trp_admin_delete_records( $key, array( $id ) ) ) );
	exit;
}
add_action( 'admin_post_trp_delete', 'trp_admin_handle_delete' );

/**
 * Delete records, skipping any that assignments still point to.
 * Callers must check capability and nonce first.
 *
 * @param string $key Entity key.
 * @param int[]  $ids Record IDs.
 * @return array Query args for the result notice.
 */
function trp_admin_delete_records( $key, $ids ) {
	global $wpdb;

	// if ( ! current_user_can( trp_admin_capability() ) ) {
	if ( ! trp_admin_entity_can( $key, 'edit' ) ) {
		return array();
	}

	$entity  = trp_admin_entities()[ $key ];
	$deleted = 0;
	$blocked = 0;
	$locked  = 0;

	foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
		// 'can_delete' callback, e.g. assignments in a locked term.
		if ( ! empty( $entity['can_delete'] ) && is_callable( $entity['can_delete'] ) && ! call_user_func( $entity['can_delete'], $id ) ) {
			++$locked;
			continue;
		}
		// 'in_use' is one reference check or a list of them.
		$checks = empty( $entity['in_use'] ) ? array() : ( isset( $entity['in_use']['table'] ) ? array( $entity['in_use'] ) : $entity['in_use'] );
		foreach ( $checks as $use ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$use['table']} WHERE {$use['column']} = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $count ) {
				++$blocked;
				continue 2;
			}
		}
		if ( $wpdb->delete( $entity['table'], array( 'id' => $id ), array( '%d' ) ) ) {
			++$deleted;
			// 'on_delete' removes rows that belong to the record (e.g. an election's ballots).
			if ( ! empty( $entity['on_delete'] ) && is_callable( $entity['on_delete'] ) ) {
				call_user_func( $entity['on_delete'], $id );
			}
		}
	}

	$result = array(
		'trp_deleted' => $deleted,
		'trp_blocked' => $blocked,
	);
	if ( $locked ) {
		$result['trp_locked'] = $locked;
	}
	return $result;
}
