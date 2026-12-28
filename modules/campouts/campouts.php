<?php
/**
 * Campouts module: the public campouts page and a page for each event.
 *
 *   [trp_campouts event_page="/restricted/campout/"]
 *       Public: events ticked "Show on the campouts page", grouped by school
 *       year (September to August), the current year open. Each year lists
 *       Campouts (campouts, day outings and everything else) then Summer Camp.
 *       Register shows while the event has a registration link and has not
 *       started. With event_page=, logged-in visitors also get a Details link;
 *       logged-out visitors get the same button, through the log-in page.
 *       [troop_campouts] is the same, once the old snippet is turned off.
 *   [trp_event campouts="/camping/"]
 *       Logged-in visitors only (?event=<id>): the event's details, photo,
 *       directions, event roles, and who is registered or attended (scouts
 *       with patrol and POR on the event date; adults with their event role).
 *       Event administration box: leader notes (admins and TroopPress
 *       Viewers); links to the attendance sheet, check-in sheet and edit
 *       form (admins).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_CAMPOUTS_URL', plugin_dir_url( __FILE__ ) );

function trp_campouts_register_assets() {
	wp_register_style(
		'trp-campouts',
		TRP_CAMPOUTS_URL . 'assets/campouts.css',
		array(),
		TRP_VERSION . '.' . (int) @filemtime( __DIR__ . '/assets/campouts.css' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	);
}
add_action( 'init', 'trp_campouts_register_assets' );

/* ----- Data ----- */

/**
 * School year an event belongs to: September to August, e.g. "2026-27".
 *
 * @param string $date Y-m-d.
 * @return string
 */
function trp_campouts_season( $date ) {
	$y = (int) substr( $date, 0, 4 );
	if ( (int) substr( $date, 5, 2 ) < 9 ) {
		--$y;
	}
	return $y . '-' . substr( (string) ( $y + 1 ), 2 );
}

/**
 * Colour group: summer camp, day event (no nights) or campout.
 *
 * @param array $e Event row.
 * @return string summer|day|campout
 */
function trp_campouts_kind( $e ) {
	if ( 'summer_camp' === $e['type'] ) {
		return 'summer';
	}
	return trp_event_nights( $e ) ? 'campout' : 'day';
}

/**
 * Where Register goes, before the event starts: the event's Registration
 * link, or online registration while it is open (0.4.34).
 *
 * @param array $e Event row.
 * @return string '' for no button.
 */
function trp_campouts_reg_url( $e ) {
	if ( $e['start_date'] <= current_time( 'Y-m-d' ) ) {
		return '';
	}
	return function_exists( 'trp_reg_public_url' ) ? trp_reg_public_url( $e ) : trim( (string) $e['reg_link'] );
}

/**
 * Registration is open: there is somewhere to register and the event has not started.
 *
 * @param array $e Event row.
 * @return bool
 */
function trp_campouts_reg_open( $e ) {
	// return '' !== trim( (string) $e['reg_link'] ) && $e['start_date'] > current_time( 'Y-m-d' ); (0.4.34: online registration too)
	return '' !== trp_campouts_reg_url( $e );
}

/**
 * Events for the page, by season (newest first), then Campouts / Summer Camp.
 *
 * @return array season => array( 'campouts' => rows, 'summer' => rows )
 */
function trp_campouts_data() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT * FROM ' . trp_ev_table( 'events' ) . ' WHERE show_on_campouts = 1 ORDER BY start_date, end_date, title', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$out  = array();
	foreach ( $rows as $e ) {
		$e = trp_event_with_location( $e );
		$s = trp_campouts_season( $e['start_date'] );
		if ( ! isset( $out[ $s ] ) ) {
			$out[ $s ] = array(
				'campouts' => array(),
				'summer'   => array(),
			);
		}
		$out[ $s ][ 'summer_camp' === $e['type'] ? 'summer' : 'campouts' ][] = $e;
	}
	krsort( $out );
	return $out;
}

/**
 * Link to an event's page.
 *
 * @param string $page Page path or URL (event_page=).
 * @param int    $id   Event ID.
 * @return string
 */
function trp_campouts_event_url( $page, $id ) {
	$url = preg_match( '#^https?://#i', $page ) ? $page : home_url( '/' . ltrim( $page, '/' ) );
	return add_query_arg( 'event', (int) $id, $url );
}

/**
 * Link to an event on the site's event page: the published page that holds
 * [trp_event] (found once, then remembered until a page is saved).
 *
 * @param int $id Event ID.
 * @return string '' if there is no such page.
 */
function trp_campouts_event_page_url( $id ) {
	$page = get_transient( 'trp_event_page_id' );
	if ( false === $page ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$page = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE '%[trp\\_event%' ORDER BY post_type = 'page' DESC, ID LIMIT 1" );
		set_transient( 'trp_event_page_id', $page, DAY_IN_SECONDS );
	}
	return $page ? add_query_arg( 'event', (int) $id, get_permalink( (int) $page ) ) : '';
}

/** Look for the event page again after any page is saved. */
function trp_campouts_forget_event_page() {
	delete_transient( 'trp_event_page_id' );
}
add_action( 'save_post', 'trp_campouts_forget_event_page' );

/**
 * Activities as a list: "Archery | Rifle, Shotgun".
 *
 * @param string $text Stored activities.
 * @return string[]
 */
function trp_campouts_activities( $text ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\s*[|,;]\s*/', (string) $text ) ) ) );
}

/**
 * Nights label: "2 nights", "Day event".
 *
 * @param array $e Event row.
 * @return string
 */
function trp_campouts_nights_label( $e ) {
	$n = count( trp_event_nights( $e ) );
	/* translators: %d: nights */
	return $n ? sprintf( _n( '%d night', '%d nights', $n, 'troop_press' ), $n ) : __( 'Day event', 'troop_press' );
}

/* ----- [trp_campouts] ----- */

function trp_campouts_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'event_page' => '' ), $atts, 'trp_campouts' );
	wp_enqueue_style( 'trp-campouts' );

	$data = trp_campouts_data();
	if ( ! $data ) {
		return '<p>' . esc_html__( 'No campouts yet.', 'troop_press' ) . '</p>';
	}
	$current = trp_campouts_season( current_time( 'Y-m-d' ) );
	$has_page = '' !== trim( $atts['event_page'] );
	$details  = $has_page && is_user_logged_in();
	$login    = $has_page && ! is_user_logged_in();
	$labels  = array(
		'campouts' => __( 'Campouts', 'troop_press' ),
		'summer'   => __( 'Summer Camp', 'troop_press' ),
	);

	$out = '<div class="trp-campouts">';
	foreach ( $data as $season => $groups ) {
		$photos = (bool) array_filter( wp_list_pluck( array_merge( $groups['campouts'], $groups['summer'] ), 'photo_id' ) );
		$out   .= '<details class="trp-season' . ( $photos ? ' has-photos' : '' ) . '" name="trp-seasons"' . ( $season === $current ? ' open' : '' ) . '>';
		/* translators: %s: school year, e.g. 2026-27 */
		$out .= '<summary>' . esc_html( sprintf( __( '%s Campouts & Summer Camps', 'troop_press' ), $season ) ) . '</summary>';
		foreach ( $groups as $group => $events ) {
			if ( ! $events ) {
				continue;
			}
			$out .= '<h4 class="trp-camp-group">' . esc_html( $labels[ $group ] ) . '</h4>';
			foreach ( $events as $e ) {
				$url  = ( $details || $login ) ? trp_campouts_event_url( $atts['event_page'], $e['id'] ) : '';
				$out .= trp_campouts_row( $e, $details ? $url : '', $login ? wp_login_url( $url ) : '' );
			}
		}
		$out .= '</details>';
	}
	return $out . '</div>';
}
add_shortcode( 'trp_campouts', 'trp_campouts_shortcode' );

/** [troop_campouts]: same page, unless the old snippet still defines it. */
function trp_campouts_alias() {
	if ( ! shortcode_exists( 'troop_campouts' ) ) {
		add_shortcode( 'troop_campouts', 'trp_campouts_shortcode' );
	}
}
add_action( 'init', 'trp_campouts_alias', 99 );

/**
 * One event row.
 *
 * @param array  $e    Event row.
 * @param string $page  Event page link ('' for none).
 * @param string $login Log-in link that returns to the event page, for logged-out visitors ('' for none).
 * @return string
 */
function trp_campouts_row( $e, $page, $login = '' ) {
	$kind  = trp_campouts_kind( $e );
	$place = trim( (string) $e['location'] );
	if ( 0 === strcasecmp( $place, trim( $e['title'] ) ) ) {
		$place = '';
	}
	$title = esc_html( $e['title'] );
	if ( $page ) {
		$title = '<a href="' . esc_url( $page ) . '">' . $title . '</a>';
	}

	$h  = '<div class="trp-camp is-' . esc_attr( $kind ) . '">';
	$h .= '<div class="trp-camp-photo">';
	if ( (int) $e['photo_id'] ) {
		$full = wp_get_attachment_image_url( (int) $e['photo_id'], 'large' );
		$img  = wp_get_attachment_image( (int) $e['photo_id'], 'thumbnail', false, array( 'alt' => '', 'loading' => 'lazy' ) );
		$h   .= $full ? '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( sprintf( /* translators: %s: event */ __( 'Photo: %s', 'troop_press' ), $e['title'] ) ) . '">' . $img . '</a>' : $img;
	}
	$h .= '</div>';
	$h .= '<div class="trp-camp-when"><span class="trp-camp-date">' . esc_html( trp_event_date_range( $e['start_date'], $e['end_date'] ) ) . '</span>'
		. '<span class="trp-camp-nights">' . esc_html( trp_campouts_nights_label( $e ) ) . '</span></div>';
	$h .= '<div class="trp-camp-where"><strong class="trp-camp-title">' . $title . '</strong>';
	if ( '' !== $place ) {
		$h .= '<span class="trp-camp-place">' . esc_html( $place ) . '</span>';
	}
	if ( '' !== trim( (string) $e['city_state'] ) ) {
		$h .= '<span class="trp-camp-city">' . esc_html( $e['city_state'] ) . '</span>';
	}
	$h .= '</div><div class="trp-camp-acts">';
	foreach ( trp_campouts_activities( $e['activities'] ) as $a ) {
		$h .= '<span class="trp-camp-act">' . esc_html( $a ) . '</span>';
	}
	$h .= '</div><div class="trp-camp-btn">';
	$reg_url = trp_campouts_reg_url( $e );
	/*
	Before 0.4.43, Register replaced Details:
	if ( '' !== $reg_url ) {
		$h .= '<a class="trp-camp-button is-register" href="' . esc_url( $reg_url ) . '">' . esc_html__( 'Register', 'troop_press' ) . '</a>';
	} elseif ( $page ) {
		$h .= '<a class="trp-camp-button" href="' . esc_url( $page ) . '">' . esc_html__( 'Details', 'troop_press' ) . '</a>';
	} elseif ( $login ) {
		$h .= '<a class="trp-camp-button" href="' . esc_url( $login ) . '" title="' . esc_attr__( 'Log in to see details', 'troop_press' ) . '">' . esc_html__( 'Details', 'troop_press' ) . '</a>';
	}
	*/
	// Register and Details both show, stacked (0.4.43).
	if ( '' !== $reg_url ) {
		$h .= '<a class="trp-camp-button is-register" href="' . esc_url( $reg_url ) . '">' . esc_html__( 'Register', 'troop_press' ) . '</a>';
	}
	if ( $page ) {
		$h .= '<a class="trp-camp-button" href="' . esc_url( $page ) . '">' . esc_html__( 'Details', 'troop_press' ) . '</a>';
	} elseif ( $login ) {
		$h .= '<a class="trp-camp-button" href="' . esc_url( $login ) . '" title="' . esc_attr__( 'Log in to see details', 'troop_press' ) . '">' . esc_html__( 'Details', 'troop_press' ) . '</a>';
	}
	return $h . '</div></div>';
}

/* ----- [trp_event] ----- */

/** The event page is never cached (names). */
function trp_campouts_no_cache() {
	if ( is_singular() ) {
		$post = get_post();
		if ( $post && has_shortcode( (string) $post->post_content, 'trp_event' ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}
}
add_action( 'template_redirect', 'trp_campouts_no_cache' );

// Retired in 0.3.28: the event page uses trp_er_people() (includes/event-roles.php).
// /**
//  * People on an event: registered, present or day only (not no-shows).
//  *
//  * @param array $e Event row.
//  * @return array youth => rows, adult => rows (name, patrol, status)
//  */
// function trp_campouts_people( $e ) {
// 	global $wpdb;
// 	$roster  = $wpdb->prefix . 'trp_roster';
// 	$members = $wpdb->prefix . 'trp_patrol_members';
// 	$patrols = $wpdb->prefix . 'trp_patrols';
// 	$youth   = trp_youth_in_term_sql( 'r', $e['start_date'] );
// 	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// 	$rows = $wpdb->get_results(
// 		$wpdb->prepare(
// 			"SELECT r.first_name, r.last_name, r.goes_by, {$youth} AS is_youth, p.name AS patrol, a.status
// 			FROM " . trp_ev_table( 'attendance' ) . " a
// 			JOIN {$roster} r ON r.id = a.roster_id
// 			LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
// 			LEFT JOIN {$patrols} p ON p.id = m.patrol_id
// 			WHERE a.event_id = %d AND a.status IN ('registered','present','day_only')
// 			ORDER BY " . trp_name_order_sql( 'r' ),
// 			trp_term_for_date( $e['start_date'] )['start'],
// 			$e['id']
// 		),
// 		ARRAY_A
// 	);
// 	// phpcs:enable
// 	$out = array(
// 		'youth' => array(),
// 		'adult' => array(),
// 	);
// 	foreach ( $rows as $r ) {
// 		$out[ (int) $r['is_youth'] ? 'youth' : 'adult' ][] = array(
// 			'name'   => trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ),
// 			'patrol' => (string) $r['patrol'],
// 			'status' => $r['status'],
// 		);
// 	}
// 	return $out;
// }


/**
 * Status tag after a name: "day only", or "registered" once the event is over.
 *
 * @param array $p    Person.
 * @param bool  $past Event is over.
 * @return string HTML.
 */
function trp_event_status_tag( $p, $past ) {
	if ( 'day_only' === $p['status'] ) {
		return ' <span class="trp-event-tag">' . esc_html__( 'day only', 'troop_press' ) . '</span>';
	}
	if ( $past && 'registered' === $p['status'] ) {
		return ' <span class="trp-event-tag">' . esc_html__( 'registered', 'troop_press' ) . '</span>';
	}
	return '';
}

function trp_event_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'campouts' => '' ), $atts, 'trp_event' );
	wp_enqueue_style( 'trp-campouts' );

	if ( ! is_user_logged_in() ) {
		return '<p class="trp-event-login">' . sprintf(
			/* translators: %s: log in link */
			esc_html__( 'Please %s to see this event.', 'troop_press' ),
			'<a href="' . esc_url( wp_login_url( add_query_arg( array() ) ) ) . '">' . esc_html__( 'log in', 'troop_press' ) . '</a>'
		) . '</p>';
	}
	$id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$e  = $id ? trp_event_get( $id ) : null;
	if ( ! $e ) {
		return '<p>' . esc_html__( 'Event not found.', 'troop_press' ) . '</p>';
	}
	$e = trp_event_with_location( $e );

	$types  = trp_event_types();
	$kind   = trp_campouts_kind( $e );
	$past   = ( $e['end_date'] ? $e['end_date'] : $e['start_date'] ) < current_time( 'Y-m-d' );
	$people = trp_er_people( $e );
	$board  = trp_er_board( $e );
	// $admin  = current_user_can( trp_admin_capability() ); (permissions by position, 1.24.0)
	$admin  = trp_can( 'events', 'edit' );
	$viewer = trp_can_view();
	$back   = '' !== trim( $atts['campouts'] ) ? ( preg_match( '#^https?://#i', $atts['campouts'] ) ? $atts['campouts'] : home_url( '/' . ltrim( $atts['campouts'], '/' ) ) ) : '';
	$where  = implode( ' · ', array_filter( array( trim( (string) $e['location'] ), trim( (string) $e['city_state'] ) ) ) );
	$map    = trp_event_map_url( $e );
	$dirs   = trim( $e['loc_directions'] );
	$notes  = trim( $e['loc_leader_notes'] );
	$acts   = trp_campouts_activities( $e['activities'] );

	ob_start();
	?>
	<div class="trp-event is-<?php echo esc_attr( $kind ); ?>">
		<?php if ( $back ) : ?>
			<p class="trp-event-back"><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( '← All campouts', 'troop_press' ); ?></a></p>
		<?php endif; ?>
		<header class="trp-event-head">
			<?php if ( (int) $e['photo_id'] ) : ?>
				<div class="trp-event-photo"><?php echo wp_get_attachment_image( (int) $e['photo_id'], 'large', false, array( 'alt' => '' ) ); ?></div>
			<?php endif; ?>
			<div class="trp-event-info">
				<span class="trp-event-type"><?php echo esc_html( isset( $types[ $e['type'] ] ) ? $types[ $e['type'] ] : $e['type'] ); ?></span>
				<h2><?php echo esc_html( $e['title'] ); ?></h2>
				<p class="trp-event-when"><?php echo esc_html( trp_event_date_range( $e['start_date'], $e['end_date'] ) . ' · ' . trp_campouts_nights_label( $e ) ); ?></p>
				<?php if ( $where ) : ?>
					<p class="trp-event-where"><?php echo esc_html( $where ); ?></p>
				<?php endif; ?>
				<?php if ( $e['loc_address'] ) : ?>
					<p class="trp-event-address"><?php echo esc_html( $e['loc_address'] ); ?></p>
				<?php endif; ?>
				<?php if ( $map || $e['loc_website'] ) : ?>
					<p class="trp-event-links">
						<?php if ( $map ) : ?>
							<a href="<?php echo esc_url( $map ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open map', 'troop_press' ); ?></a>
						<?php endif; ?>
						<?php if ( $e['loc_website'] ) : ?>
							<a href="<?php echo esc_url( $e['loc_website'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Website', 'troop_press' ); ?></a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<?php if ( $acts ) : ?>
					<p class="trp-camp-acts">
						<?php foreach ( $acts as $a ) : ?>
							<span class="trp-camp-act"><?php echo esc_html( $a ); ?></span>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
			</div>
			<?php $reg_url = trp_campouts_reg_url( $e ); ?>
			<?php if ( '' !== $reg_url ) : ?>
				<p class="trp-event-register"><a class="trp-camp-button is-register" href="<?php echo esc_url( $reg_url ); ?>"><?php esc_html_e( 'Register', 'troop_press' ); ?></a></p>
			<?php endif; ?>
		</header>

		<?php if ( '' !== trim( (string) $e['description'] ) ) : ?>
			<div class="trp-event-desc"><?php echo wp_kses_post( wpautop( $e['description'] ) ); ?></div>
		<?php endif; ?>

		<?php if ( $dirs ) : ?>
			<div class="trp-event-dirs"><?php echo wp_kses_post( wpautop( esc_html( $dirs ) ) ); ?></div>
		<?php endif; ?>

		<?php echo trp_weather_section( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in includes/weather.php. ?>

		<?php if ( $admin || ( $viewer && '' !== $notes ) ) : ?>
			<section class="trp-event-admin">
				<h3><?php esc_html_e( 'Event administration', 'troop_press' ); ?></h3>
				<div class="trp-event-admin-body">
					<?php if ( $admin ) : ?>
						<p class="trp-event-admin-links">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-events&action=view&id=' . $id ) ); ?>"><?php esc_html_e( 'Attendance & roles', 'troop_press' ); ?></a>
							<a href="<?php echo esc_url( trp_er_checkin_url( '', $id ) ); ?>" target="_blank"><?php esc_html_e( 'Check-in sheet', 'troop_press' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-events&action=edit&id=' . $id ) ); ?>"><?php esc_html_e( 'Edit event', 'troop_press' ); ?></a>
						</p>
						<?php if ( ! trp_weather_coords( $e ) ) : ?>
							<p class="trp-event-admin-hint"><?php esc_html_e( 'No weather: add coordinates (or a Google Maps link or address) to this event\'s saved location, or to the event.', 'troop_press' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( $viewer && '' !== $notes ) : ?>
						<div class="trp-event-notes">
							<h4><?php esc_html_e( 'Leader notes', 'troop_press' ); ?></h4>
							<?php echo wp_kses_post( wpautop( esc_html( $notes ) ) ); ?>
						</div>
					<?php endif; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $board || $e['leader'] ) : ?>
			<section class="trp-event-roles">
				<h3><?php esc_html_e( 'Event roles', 'troop_press' ); ?></h3>
				<dl>
					<?php
					$leader_shown = false;
					foreach ( $board as $slot ) :
						$names = wp_list_pluck( $slot['people'], 'name' );
						// The old free-text Campmaster field, until someone is assigned the role.
						if ( ! $names && $e['leader'] && 0 === strcasecmp( $slot['role']['name'], 'Campmaster' ) ) {
							$names        = array( $e['leader'] );
							$leader_shown = true;
						}
						?>
						<div class="trp-event-role<?php echo $names ? '' : ' is-open'; ?>">
							<dt><?php echo esc_html( $slot['role']['name'] ); ?></dt>
							<dd><?php echo esc_html( $names ? implode( ', ', $names ) : __( 'Open', 'troop_press' ) ); ?></dd>
						</div>
					<?php endforeach; ?>
					<?php if ( $e['leader'] && ! $leader_shown && ! array_filter( $board, function ( $s ) { return 0 === strcasecmp( $s['role']['name'], 'Campmaster' ) && $s['people']; } ) ) : ?>
						<div class="trp-event-role">
							<dt><?php esc_html_e( 'Campmaster', 'troop_press' ); ?></dt>
							<dd><?php echo esc_html( $e['leader'] ); ?></dd>
						</div>
					<?php endif; ?>
				</dl>
			</section>
		<?php endif; ?>

		<?php // Scouts by weekend patrol (0.4.42): one table per patrol, or per combined patrols (includes/event-patrols.php). ?>
		<section class="trp-event-people trp-event-patrols">
			<h3><?php esc_html_e( 'Scouts', 'troop_press' ); ?> <span class="trp-event-count"><?php echo count( $people['youth'] ); ?></span></h3>
			<?php if ( ! $people['youth'] ) : ?>
				<p class="trp-event-none"><?php echo esc_html( $past ? __( 'None recorded.', 'troop_press' ) : __( 'Nobody registered yet.', 'troop_press' ) ); ?></p>
			<?php else : ?>
				<?php foreach ( trp_evp_groups( $people['youth'] ) as $gid => $group ) : ?>
					<h4 class="trp-event-patrol<?php echo $gid ? '' : ' is-none'; ?>"><?php echo esc_html( $group['name'] ); ?> <span class="trp-event-count"><?php echo count( $group['people'] ); ?></span></h4>
					<div class="trp-event-table-wrap">
						<table class="trp-event-table">
							<thead><tr>
								<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
								<th><?php esc_html_e( 'POR', 'troop_press' ); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ( $group['people'] as $p ) : ?>
								<tr>
									<td>
										<?php
										echo esc_html( $p['name'] ) . trp_event_status_tag( $p, $past ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
										if ( $p['moved'] && '' !== $p['term_patrol'] ) {
											/* translators: %s: the scout's patrol this term */
											echo ' <span class="trp-event-tag">' . esc_html( sprintf( __( 'from %s', 'troop_press' ), $p['term_patrol'] ) ) . '</span>';
										}
										?>
									</td>
									<td><?php echo esc_html( implode( ', ', $p['pors'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</section>

		<?php if ( false ) : // Before 0.4.42: one Scouts table with a Patrol column. ?>
		<section class="trp-event-people">
			<h3><?php esc_html_e( 'Scouts', 'troop_press' ); ?> <span class="trp-event-count"><?php echo count( $people['youth'] ); ?></span></h3>
			<?php if ( ! $people['youth'] ) : ?>
				<p class="trp-event-none"><?php echo esc_html( $past ? __( 'None recorded.', 'troop_press' ) : __( 'Nobody registered yet.', 'troop_press' ) ); ?></p>
			<?php else : ?>
				<div class="trp-event-table-wrap">
					<table class="trp-event-table">
						<thead><tr>
							<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'POR', 'troop_press' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $people['youth'] as $p ) : ?>
							<tr>
								<td><?php echo esc_html( $p['name'] ) . trp_event_status_tag( $p, $past ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function. ?></td>
								<td><?php echo esc_html( $p['patrol'] ); ?></td>
								<td><?php echo esc_html( implode( ', ', $p['pors'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<section class="trp-event-people">
			<h3><?php esc_html_e( 'Adults', 'troop_press' ); ?> <span class="trp-event-count"><?php echo count( $people['adult'] ); ?></span></h3>
			<?php
			// Training current through the last day (0.4.43, includes/training.php): icons after names, counts here.
			$tr_icons  = function_exists( 'trp_tr_campout_icons' ) ? trp_tr_campout_icons() : array();
			$tr_badges = $tr_icons ? trp_tr_campout_badges( wp_list_pluck( $people['adult'], 'bsa_id' ), $e['end_date'] ? $e['end_date'] : $e['start_date'] ) : array();
			if ( $tr_icons && $people['adult'] ) :
				$tr_counts = array_fill_keys( array_keys( $tr_icons ), 0 );
				foreach ( $tr_badges as $b ) {
					foreach ( $b as $icon => $yes ) {
						++$tr_counts[ $icon ];
					}
				}
				?>
				<p class="trp-event-training">
					<?php
					$bits = array();
					foreach ( $tr_icons as $icon => $i ) {
						/* translators: 1: number of adults, 2: training */
						$bits[] = '<span class="trp-event-tr" title="' . esc_attr( sprintf( __( '%1$d current on %2$s', 'troop_press' ), $tr_counts[ $icon ], $i[0] ) ) . '">' . trp_tr_icon( $icon, $i[0] ) . ' ' . (int) $tr_counts[ $icon ] . '</span>';
					}
					echo implode( ' <span aria-hidden="true">·</span> ', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! $people['adult'] ) : ?>
				<p class="trp-event-none"><?php echo esc_html( $past ? __( 'None recorded.', 'troop_press' ) : __( 'Nobody registered yet.', 'troop_press' ) ); ?></p>
			<?php else : ?>
				<div class="trp-event-table-wrap">
					<table class="trp-event-table">
						<thead><tr>
							<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Event role', 'troop_press' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $people['adult'] as $p ) : ?>
							<tr>
								<?php /* <td><?php echo esc_html( $p['name'] ) . trp_event_status_tag( $p, $past ); ?></td> */ ?>
								<td>
									<?php
									echo esc_html( $p['name'] ) . trp_event_status_tag( $p, $past ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
									if ( ! empty( $tr_badges[ (int) $p['bsa_id'] ] ) ) {
										echo ' <span class="trp-event-tr-icons">';
										foreach ( $tr_icons as $icon => $i ) {
											if ( isset( $tr_badges[ (int) $p['bsa_id'] ][ $icon ] ) ) {
												echo trp_tr_icon( $icon, $i[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
											}
										}
										echo '</span>';
									}
									?>
								</td>
								<td><?php echo esc_html( implode( ', ', $p['roles'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_event', 'trp_event_shortcode' );
