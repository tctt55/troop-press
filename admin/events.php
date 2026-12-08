<?php
/**
 * TroopPress > Events: meetings and outings, and who attended.
 *
 * The list and the Add / Edit form use the generic entity screens. Opening
 * an event shows its page (trp_ev_render_view): the details, and the
 * attendance sheet for scouts and adults, which can be locked when done.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- Entity ----- */

function trp_ev_register_entity( $entities ) {
	$events     = trp_ev_table( 'events' );
	$attendance = trp_ev_table( 'attendance' );
	$attended   = "'" . implode( "','", trp_attendance_attended() ) . "'";

	$entities['events'] = array(
		'table'       => $events,
		'menu'        => __( 'Events', 'troop_press' ),
		'plural'      => __( 'Events', 'troop_press' ),
		'singular'    => __( 'Event', 'troop_press' ),
		'timestamps'  => true,
		'view_cb'     => 'trp_ev_render_view', // The event page with attendance.
		'validate'    => 'trp_ev_validate',
		'redirect_cb' => 'trp_ev_after_save',
		'on_delete'   => 'trp_ev_on_delete',
		'fields'      => array(
			'type'             => array(
				'label'    => __( 'Type', 'troop_press' ),
				'type'     => 'select',
				'required' => true,
				'options'  => trp_event_types(),
				'default'  => 'campout',
			),
			'title'            => array(
				'label'       => __( 'Title', 'troop_press' ),
				'type'        => 'text',
				'max'         => 150,
				'required'    => true,
				'description' => __( 'E.g. "Enchanted Rock" or "New Scout Campout (Webb Ranch)".', 'troop_press' ),
			),
			'start_date'       => array(
				'label'    => __( 'Start date', 'troop_press' ),
				'type'     => 'date',
				'required' => true,
			),
			'end_date'         => array(
				'label'       => __( 'End date', 'troop_press' ),
				'type'        => 'date',
				'description' => __( 'The day you come home. Leave blank for a one-day event. Nights are counted from the start date up to the night before this date.', 'troop_press' ),
			),
			'location'         => array(
				'label' => __( 'Location', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'city_state'       => array(
				'label' => __( 'City, state', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'leader'           => array(
				'label' => __( 'Campmaster / leader', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'activities'       => array(
				'label' => __( 'Activities', 'troop_press' ),
				'type'  => 'text',
				'max'   => 250,
			),
			'reg_link'         => array(
				'label' => __( 'Registration link', 'troop_press' ),
				'type'  => 'text',
				'max'   => 255,
			),
			'active_eligible'  => array(
				'label'       => __( 'Counts toward active participation', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'Counts as a campout for Star, Life and Eagle (campouts in rank).', 'troop_press' ),
			),
			'show_on_campouts' => array(
				'label' => __( 'Show on the campouts page', 'troop_press' ),
				'type'  => 'checkbox',
			),
			'grand_slam'       => array(
				'section' => __( 'High adventure', 'troop_press' ),
				'label'   => __( 'Grand Slam eligible', 'troop_press' ),
				'type'    => 'checkbox',
			),
			'ha_base'          => array(
				'label'   => __( 'High adventure base', 'troop_press' ),
				'type'    => 'select',
				'options' => trp_ha_bases(),
			),
			'expedition_code'  => array(
				'label' => __( 'Expedition code', 'troop_press' ),
				'type'  => 'text',
				'max'   => 45,
			),
			'crew_photo'       => array(
				'label' => __( 'Crew photo file name', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
		),
		'list'        => array(
			'select'       => "e.*, ( SELECT COUNT(*) FROM {$attendance} a WHERE a.event_id = e.id AND a.status IN ({$attended}) ) AS attended",
			'from'         => "{$events} e",
			'primary'      => 'title',
			'columns'      => array(
				'title'             => __( 'Title', 'troop_press' ),
				'type'              => __( 'Type', 'troop_press' ),
				'dates'             => __( 'Dates', 'troop_press' ),
				'location'          => __( 'Location', 'troop_press' ),
				'attended'          => __( 'Attended', 'troop_press' ),
				'attendance_status' => __( 'Attendance', 'troop_press' ),
			),
			'sortable'     => array(
				'title' => array( 'e.title' ),
				'type'  => array( 'e.type', 'e.start_date' ),
				'dates' => array( 'e.start_date', 'e.end_date' ),
			),
			'default'      => array( 'dates', 'desc' ),
			'tiebreak'     => 'e.id DESC',
			'search'       => array( 'e.title', 'e.location', 'e.city_state', 'e.leader' ),
			'filters'      => array(
				'type' => 'e.type',
			),
			// Tabs: past (to take attendance), upcoming, all.
			'views_column' => 'CASE WHEN COALESCE(e.end_date, e.start_date) < CURDATE() THEN \'past\' ELSE \'upcoming\' END',
			'views'        => array(
				'past'     => array( __( 'Past', 'troop_press' ), array( 'past' ) ),
				'upcoming' => array( __( 'Upcoming', 'troop_press' ), array( 'upcoming' ) ),
				'all'      => array( __( 'All', 'troop_press' ), array() ),
			),
			'render'       => array(
				'dates'             => 'trp_ev_render_dates_cell',
				'attended'          => 'trp_ev_render_attended_cell',
				'attendance_status' => 'trp_ev_render_state_cell',
			),
		),
	);

	// People with attendance cannot be deleted from the roster (mark them inactive instead).
	if ( isset( $entities['roster'] ) ) {
		$entities['roster']['in_use'][] = array(
			'table'  => $attendance,
			'column' => 'roster_id',
		);
	}
	return $entities;
}
add_filter( 'trp_admin_entities', 'trp_ev_register_entity' );

function trp_ev_render_dates_cell( $item ) {
	return esc_html( trp_event_date_range( $item['start_date'], $item['end_date'] ) );
}

function trp_ev_render_attended_cell( $item ) {
	return 'none' === $item['attendance_status'] && ! (int) $item['attended'] ? '—' : (int) $item['attended'];
}

function trp_ev_render_state_cell( $item ) {
	$states = trp_event_attendance_states();
	$state  = isset( $states[ $item['attendance_status'] ] ) ? $item['attendance_status'] : 'none';
	return '<span class="trp-ev-state trp-ev-state-' . esc_attr( $state ) . '">' . esc_html( $states[ $state ] ) . '</span>';
}

/** End date, if given, is on or after the start date. */
function trp_ev_validate( $data, $id ) {
	if ( ! empty( $data['end_date'] ) && ! empty( $data['start_date'] ) && $data['end_date'] < $data['start_date'] ) {
		return array( __( 'The end date is before the start date.', 'troop_press' ) );
	}
	return array();
}

/** After saving, show the event's page. */
function trp_ev_after_save( $id, $is_new ) {
	return trp_admin_url(
		'events',
		array(
			'action'    => 'view',
			'id'        => $id,
			'trp_saved' => 1,
		)
	);
}

/** Deleting an event deletes its attendance. */
function trp_ev_on_delete( $id ) {
	global $wpdb;
	$wpdb->delete( trp_ev_table( 'attendance' ), array( 'event_id' => (int) $id ), array( '%d' ) );
}

/* ----- Event page ----- */

/**
 * Everyone who could be on the attendance sheet: active youth (as of the
 * event date) and active adults, plus anyone already recorded, with their
 * attendance row (if any) and their patrol in the event's term.
 *
 * @param array $event Event row.
 * @return array[] Roster rows with: is_youth, patrol, a_* attendance columns (a_id null if none).
 */
function trp_ev_sheet_people( $event ) {
	global $wpdb;
	$roster  = $wpdb->prefix . 'trp_roster';
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	$att     = trp_ev_table( 'attendance' );
	$term    = trp_term_for_date( $event['start_date'] )['start'];
	$youth   = trp_youth_in_term_sql( 'r', $event['start_date'] );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.id, r.first_name, r.last_name, r.goes_by, r.member_type, {$youth} AS is_youth, p.name AS patrol,
				a.id AS a_id, a.status AS a_status, a.first_night AS a_first, a.last_night AS a_last, a.missed_nights AS a_missed, a.note AS a_note,
				a.updated_by AS a_by, a.updated_by_name AS a_by_name, a.updated_at AS a_updated
			FROM {$roster} r
			LEFT JOIN {$att} a ON a.roster_id = r.id AND a.event_id = %d
			LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
			LEFT JOIN {$patrols} p ON p.id = m.patrol_id
			WHERE a.id IS NOT NULL OR r.status = 'active'
			ORDER BY " . trp_name_order_sql( 'r' ),
			$event['id'],
			$term
		),
		ARRAY_A
	);
	// phpcs:enable
}

/**
 * Counts by status, split into scouts and adults.
 *
 * @param array[] $people From trp_ev_sheet_people().
 * @return array status => array( youth => n, adult => n )
 */
function trp_ev_counts( $people ) {
	$counts = array();
	foreach ( array_keys( trp_attendance_statuses() ) as $status ) {
		$counts[ $status ] = array(
			'youth' => 0,
			'adult' => 0,
		);
	}
	foreach ( $people as $p ) {
		if ( $p['a_id'] && isset( $counts[ $p['a_status'] ] ) ) {
			++$counts[ $p['a_status'] ][ (int) $p['is_youth'] ? 'youth' : 'adult' ];
		}
	}
	return $counts;
}

function trp_ev_render_view( $key, $entity, $id ) {
	$event = trp_event_get( $id );
	if ( ! $event ) {
		echo '<h1>' . esc_html( $entity['plural'] ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Event not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
		echo '<p><a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( '← Back to list', 'troop_press' ) . '</a></p>';
		return;
	}

	$types   = trp_event_types();
	$states  = trp_event_attendance_states();
	$nights  = trp_event_nights( $event );
	$camping = trp_event_camping_nights( $event );
	$locked  = 'locked' === $event['attendance_status'];
	$people  = trp_ev_sheet_people( $event );
	$counts  = trp_ev_counts( $people );
	$has_any = (bool) array_filter( wp_list_pluck( $people, 'a_id' ) );
	// Everyone, or only the people recorded so far (once there are some).
	$everyone = ! $has_any || ! empty( $_GET['everyone'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	trp_ev_styles();
	?>
	<p class="trp-ev-back"><a href="<?php echo esc_url( trp_admin_url( $key ) ); ?>"><?php esc_html_e( '← Events', 'troop_press' ); ?></a></p>
	<h1 class="wp-heading-inline"><?php echo esc_html( $event['title'] ); ?></h1>
	<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'edit', 'id' => $id, 'from' => 'view' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a>
	<hr class="wp-header-end">
	<?php trp_admin_render_notices(); ?>

	<p class="trp-ev-sub">
		<?php
		$bits = array(
			$types[ $event['type'] ] ?? $event['type'],
			trp_event_date_range( $event['start_date'], $event['end_date'] ),
		);
		if ( $nights ) {
			/* translators: %d: number of nights */
			$night_text = sprintf( _n( '%d night', '%d nights', count( $nights ), 'troop_press' ), count( $nights ) );
			if ( count( $camping ) !== count( $nights ) ) {
				/* translators: %d: number of camping nights */
				$night_text .= ' ' . sprintf( __( '(%d camping)', 'troop_press' ), count( $camping ) );
			}
			$bits[] = $night_text;
		}
		$bits[] = trim( implode( ', ', array_filter( array( $event['location'], $event['city_state'] ) ) ) );
		if ( $event['leader'] ) {
			/* translators: %s: name */
			$bits[] = sprintf( __( 'Leader: %s', 'troop_press' ), $event['leader'] );
		}
		echo esc_html( implode( ' · ', array_filter( $bits ) ) );
		?>
	</p>
	<p class="trp-ev-flags">
		<?php if ( (int) $event['active_eligible'] ) : ?>
			<span class="trp-ev-flag"><?php esc_html_e( 'Active participation', 'troop_press' ); ?></span>
		<?php endif; ?>
		<?php if ( (int) $event['show_on_campouts'] ) : ?>
			<span class="trp-ev-flag"><?php esc_html_e( 'Campouts page', 'troop_press' ); ?></span>
		<?php endif; ?>
		<?php if ( (int) $event['grand_slam'] ) : ?>
			<span class="trp-ev-flag"><?php echo esc_html( trim( __( 'Grand Slam', 'troop_press' ) . ' ' . $event['ha_base'] ) ); ?></span>
		<?php endif; ?>
	</p>

	<?php if ( count( $nights ) > 1 ) : ?>
		<details class="trp-ev-camping">
			<summary><?php esc_html_e( 'Which nights count as camping?', 'troop_press' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_event_nights">
				<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'trp_event_' . $id ); ?>
				<p class="trp-ev-muted"><?php esc_html_e( 'Untick nights that are not camping for anyone, such as a hotel night on the way home. They are left out of everyone\'s night count.', 'troop_press' ); ?></p>
				<p class="trp-ev-checks">
					<?php foreach ( $nights as $night ) : ?>
						<label><input type="checkbox" name="camping[]" value="<?php echo esc_attr( $night ); ?>" <?php checked( in_array( $night, $camping, true ) ); ?>> <?php echo esc_html( date_i18n( 'D M j', strtotime( $night ) ) ); ?></label>
					<?php endforeach; ?>
				</p>
				<?php submit_button( __( 'Save camping nights', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
		</details>
	<?php endif; ?>

	<div class="trp-ev-head">
		<h2><?php esc_html_e( 'Attendance', 'troop_press' ); ?>
			<span class="trp-ev-state trp-ev-state-<?php echo esc_attr( $event['attendance_status'] ); ?>"><?php echo esc_html( $states[ $event['attendance_status'] ] ?? $event['attendance_status'] ); ?></span>
		</h2>
		<?php if ( $has_any || $locked ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline"
				<?php if ( ! $locked && ( $counts['registered']['youth'] + $counts['registered']['adult'] ) ) : ?>
					onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Some people are still only "Registered" (not checked in). Lock anyway?', 'troop_press' ) ) ); ?>);"
				<?php endif; ?>>
				<input type="hidden" name="action" value="trp_event_lock">
				<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
				<input type="hidden" name="op" value="<?php echo $locked ? 'unlock' : 'lock'; ?>">
				<?php wp_nonce_field( 'trp_event_' . $id ); ?>
				<?php submit_button( $locked ? __( 'Unlock attendance', 'troop_press' ) : __( 'Lock attendance', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
		<?php endif; ?>
	</div>

	<p class="trp-ev-counts">
		<?php
		$parts = array();
		foreach ( trp_attendance_statuses() as $status => $label ) {
			$n = $counts[ $status ]['youth'] + $counts[ $status ]['adult'];
			if ( $n ) {
				/* translators: 1: status, 2: total, 3: scouts, 4: adults */
				$parts[] = sprintf( __( '%1$s: %2$d (%3$d scouts, %4$d adults)', 'troop_press' ), $label, $n, $counts[ $status ]['youth'], $counts[ $status ]['adult'] );
			}
		}
		echo esc_html( $parts ? implode( ' · ', $parts ) : __( 'No attendance recorded yet.', 'troop_press' ) );
		?>
	</p>
	<?php if ( $locked ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Attendance is locked. Unlock it to make changes.', 'troop_press' ); ?></p></div>
	<?php endif; ?>

	<?php
	$youth  = array_filter(
		$people,
		function ( $p ) use ( $everyone ) {
			return (int) $p['is_youth'] && ( $everyone || $p['a_id'] );
		}
	);
	$adults = array_filter(
		$people,
		function ( $p ) use ( $everyone ) {
			return ! (int) $p['is_youth'] && ( $everyone || $p['a_id'] );
		}
	);
	?>
	<div class="trp-ev-tools">
		<label class="screen-reader-text" for="trp-ev-filter"><?php esc_html_e( 'Filter by name', 'troop_press' ); ?></label>
		<input type="search" id="trp-ev-filter" placeholder="<?php esc_attr_e( 'Filter by name or patrol…', 'troop_press' ); ?>">
		<?php if ( $has_any ) : ?>
			<?php if ( $everyone ) : ?>
				<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'view', 'id' => $id ) ) ); ?>"><?php esc_html_e( 'Show only people recorded', 'troop_press' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'view', 'id' => $id, 'everyone' => 1 ) ) ); ?>"><?php esc_html_e( 'Show everyone (to add people)', 'troop_press' ); ?></a>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! $locked ) : ?>
			<button type="button" class="button trp-ev-all-present"><?php esc_html_e( 'Mark all scouts shown as present', 'troop_press' ); ?></button>
		<?php endif; ?>
		<span class="trp-ev-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'troop_press' ); ?></span>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="trp-ev-sheet">
		<input type="hidden" name="action" value="trp_event_attendance">
		<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
		<input type="hidden" name="everyone" value="<?php echo $everyone ? 1 : 0; ?>">
		<?php wp_nonce_field( 'trp_event_' . $id ); ?>

		<h3><?php esc_html_e( 'Scouts', 'troop_press' ); ?> <span class="trp-ev-muted">(<?php echo count( $youth ); ?>)</span></h3>
		<?php trp_ev_sheet_table( $youth, $event, $locked, true ); ?>

		<?php if ( $adults || $everyone ) : ?>
			<details class="trp-ev-adults"<?php echo array_filter( wp_list_pluck( $adults, 'a_id' ) ) || ! $everyone ? ' open' : ''; ?>>
				<summary><h3><?php esc_html_e( 'Adults', 'troop_press' ); ?> <span class="trp-ev-muted">(<?php echo count( $adults ); ?>)</span></h3></summary>
				<?php trp_ev_sheet_table( $adults, $event, $locked, false ); ?>
			</details>
		<?php endif; ?>

		<?php if ( ! $locked ) : ?>
			<?php submit_button( __( 'Save attendance', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	<?php
	trp_ev_script();
}

/**
 * One table of the attendance sheet.
 *
 * @param array[] $people      Rows from trp_ev_sheet_people().
 * @param array   $event       Event row.
 * @param bool    $locked      Read-only.
 * @param bool    $show_patrol Patrol column (scouts).
 */
function trp_ev_sheet_table( $people, $event, $locked, $show_patrol ) {
	if ( ! $people ) {
		echo '<p class="trp-ev-muted">' . esc_html__( 'Nobody here yet.', 'troop_press' ) . '</p>';
		return;
	}
	$statuses = trp_attendance_statuses();
	$camping  = trp_event_camping_nights( $event );
	$multi    = count( $camping ) > 1;
	?>
	<table class="widefat striped trp-ev-table">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
			<?php if ( $show_patrol ) : ?>
				<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
			<?php if ( $multi ) : ?>
				<th><?php esc_html_e( 'Nights', 'troop_press' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Note', 'troop_press' ); ?></th>
			<th class="trp-ev-muted"><?php esc_html_e( 'Last change', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $people as $p ) : ?>
			<?php
			$rid  = (int) $p['id'];
			$name = trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] );
			$by   = '';
			if ( $p['a_id'] && $p['a_updated'] ) {
				$user = $p['a_by'] ? get_userdata( (int) $p['a_by'] ) : null;
				$who  = $p['a_by_name'] ? $p['a_by_name'] : ( $user ? $user->display_name : '' );
				$by   = trim( $who . ' · ' . mysql2date( 'M j g:i a', get_date_from_gmt( $p['a_updated'] ) ), ' ·' );
			}
			?>
			<tr class="trp-ev-row" data-search="<?php echo esc_attr( strtolower( $name . ' ' . $p['last_name'] . ' ' . $p['first_name'] . ' ' . $p['patrol'] ) ); ?>" data-youth="<?php echo (int) $p['is_youth']; ?>">
				<td>
					<a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $rid ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
					<input type="hidden" name="shown[]" value="<?php echo (int) $rid; ?>">
				</td>
				<?php if ( $show_patrol ) : ?>
					<td><?php echo esc_html( $p['patrol'] ? $p['patrol'] : '—' ); ?></td>
				<?php endif; ?>
				<td>
					<select name="att[<?php echo (int) $rid; ?>][status]" class="trp-ev-status" aria-label="<?php echo esc_attr( $name ); ?>"<?php disabled( $locked ); ?>>
						<option value=""><?php esc_html_e( '— not attending —', 'troop_press' ); ?></option>
						<?php foreach ( $statuses as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $p['a_status'] ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
				<?php if ( $multi ) : ?>
					<?php
					$there = $p['a_id'] ? trp_attendance_night_list(
						$event,
						array(
							'first_night'   => $p['a_first'],
							'last_night'    => $p['a_last'],
							'missed_nights' => $p['a_missed'],
						)
					) : $camping;
					?>
					<td class="trp-ev-nights">
						<input type="hidden" name="att[<?php echo (int) $rid; ?>][nights_on_form]" value="1">
						<details>
							<summary aria-label="<?php echo esc_attr( $name . ': ' . __( 'nights', 'troop_press' ) ); ?>">
								<?php
								/* translators: 1: nights there, 2: camping nights */
								printf( esc_html__( '%1$s of %2$s', 'troop_press' ), '<span class="trp-ev-ncount">' . count( $there ) . '</span>', count( $camping ) );
								?>
							</summary>
							<div class="trp-ev-checks">
								<?php foreach ( $camping as $night ) : ?>
									<label><input type="checkbox" name="att[<?php echo (int) $rid; ?>][nights][]" value="<?php echo esc_attr( $night ); ?>" <?php checked( in_array( $night, $there, true ) ); ?><?php disabled( $locked ); ?>> <?php echo esc_html( date_i18n( 'D M j', strtotime( $night ) ) ); ?></label>
								<?php endforeach; ?>
							</div>
						</details>
					</td>
				<?php endif; ?>
				<td><input type="text" name="att[<?php echo (int) $rid; ?>][note]" value="<?php echo esc_attr( (string) $p['a_note'] ); ?>" maxlength="255" class="trp-ev-note" aria-label="<?php echo esc_attr( $name . ': ' . __( 'note', 'troop_press' ) ); ?>"<?php disabled( $locked ); ?>></td>
				<td class="trp-ev-muted trp-ev-by"><?php echo esc_html( $by ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/* ----- Saving ----- */

/**
 * Save the attendance sheet (admin-post: trp_event_attendance). Only rows
 * that changed are written, so "last change" stays meaningful.
 */
function trp_ev_handle_attendance() {
	global $wpdb;
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_event_' . $id );

	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_die( esc_html__( 'Event not found.', 'troop_press' ) );
	}
	$back = trp_admin_url(
		'events',
		array_filter(
			array(
				'action'   => 'view',
				'id'       => $id,
				'everyone' => ! empty( $_POST['everyone'] ) ? 1 : 0,
			)
		)
	);
	if ( 'locked' === $event['attendance_status'] ) {
		trp_admin_flash(
			array(
				array(
					'type' => 'error',
					'html' => esc_html__( 'Attendance is locked, so nothing was changed.', 'troop_press' ),
				),
			)
		);
		wp_safe_redirect( $back );
		exit;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked below.
	$input   = isset( $_POST['att'] ) && is_array( $_POST['att'] ) ? wp_unslash( $_POST['att'] ) : array();
	$shown   = isset( $_POST['shown'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['shown'] ) ) : array();
	$changed = trp_ev_save_rows( $event, $shown, $input, get_current_user_id(), null, 'manual' );

	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				/* translators: %d: number of people */
				'html' => esc_html( $changed ? sprintf( _n( 'Attendance saved (%d change).', 'Attendance saved (%d changes).', $changed, 'troop_press' ), $changed ) : __( 'No changes to save.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_trp_event_attendance', 'trp_ev_handle_attendance' );

/**
 * Write attendance for some people: add, change or remove their rows.
 * Shared by the admin sheet and (later) the check-in page.
 *
 * @param array       $event   Event row.
 * @param int[]       $ids     Roster IDs the input covers.
 * @param array       $input   roster ID => status ('' removes), first, last, note.
 * @param int         $user_id Who is saving (0 if none).
 * @param string|null $name    Name given on a check-in link.
 * @param string      $source  manual, checkin, import…
 * @return int Rows added, changed or removed.
 */
function trp_ev_save_rows( $event, $ids, $input, $user_id, $name, $source ) {
	global $wpdb;
	$table    = trp_ev_table( 'attendance' );
	$statuses = trp_attendance_statuses();
	$nights   = trp_event_nights( $event );
	$camping  = trp_event_camping_nights( $event );
	$now      = current_time( 'mysql', true );
	$changed  = 0;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$existing = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d", $event['id'] ), OBJECT_K );
	$by_person = array();
	foreach ( $existing as $row ) {
		$by_person[ (int) $row->roster_id ] = $row;
	}
	// Only people on the roster.
	$valid = $ids ? array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . $wpdb->prefix . 'trp_roster WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	foreach ( array_unique( $valid ) as $rid ) {
		$in     = isset( $input[ $rid ] ) && is_array( $input[ $rid ] ) ? $input[ $rid ] : array();
		$status = isset( $in['status'] ) && is_scalar( $in['status'] ) ? (string) $in['status'] : '';
		$old    = isset( $by_person[ $rid ] ) ? $by_person[ $rid ] : null;

		if ( '' === $status || ! isset( $statuses[ $status ] ) ) {
			if ( $old && '' === $status ) {
				$wpdb->delete( $table, array( 'id' => (int) $old->id ), array( '%d' ) );
				++$changed;
			}
			continue;
		}

		// Nights: stored only when they differ from the whole event.
		$missed = $old ? $old->missed_nights : null;
		if ( ! empty( $in['nights_on_form'] ) ) {
			// Night checkboxes: the camping nights the person gets credit for.
			$ticked = isset( $in['nights'] ) && is_array( $in['nights'] ) ? array_values( array_intersect( $camping, array_map( 'strval', $in['nights'] ) ) ) : array();
			$fields = trp_attendance_nights_to_fields( $camping, $ticked );
			if ( ! $fields ) {
				// Present with no nights is a day visit.
				if ( 'present' === $status ) {
					$status = 'day_only';
				}
				$fields = array(
					'first_night'   => null,
					'last_night'    => null,
					'missed_nights' => null,
				);
			}
			$first  = $fields['first_night'];
			$last   = $fields['last_night'];
			$missed = $fields['missed_nights'];
		} else {
			// First / last night (e.g. the check-in page); missed nights are kept.
			$first = isset( $in['first'] ) && in_array( $in['first'], $nights, true ) ? $in['first'] : null;
			$last  = isset( $in['last'] ) && in_array( $in['last'], $nights, true ) ? $in['last'] : null;
			if ( $first && $last && $first > $last ) {
				list( $first, $last ) = array( $last, $first );
			}
			if ( $camping && $first === $camping[0] ) {
				$first = null;
			}
			if ( $camping && $last === end( $camping ) ) {
				$last = null;
			}
			if ( ! array_key_exists( 'first', $in ) && $old ) {
				$first = $old->first_night; // Not on this form (e.g. one-night event): keep.
			}
			if ( ! array_key_exists( 'last', $in ) && $old ) {
				$last = $old->last_night;
			}
		}
		$note = array_key_exists( 'note', $in ) && is_scalar( $in['note'] ) ? mb_substr( sanitize_text_field( (string) $in['note'] ), 0, 255 ) : ( $old ? (string) $old->note : '' );
		$note = '' === $note ? null : $note;

		$data = array(
			'status'        => $status,
			'first_night'   => $first,
			'last_night'    => $last,
			'missed_nights' => $missed,
			'note'          => $note,
		);
		if ( $old && $old->status === $status && $old->first_night === $first && $old->last_night === $last && $old->missed_nights === $missed && $old->note === $note ) {
			continue; // Unchanged.
		}
		$data += array(
			'updated_by'      => $user_id ? $user_id : null,
			'updated_by_name' => $name,
			'updated_at'      => $now,
		);
		if ( $old ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $old->id ) );
		} else {
			$wpdb->insert(
				$table,
				$data + array(
					'event_id'   => (int) $event['id'],
					'roster_id'  => $rid,
					'source'     => $source,
					'created_at' => $now,
				)
			);
		}
		++$changed;
	}

	// Attendance is "in progress" once anything is recorded, "not taken" if all removed.
	if ( 'locked' !== $event['attendance_status'] ) {
		$any   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d", $event['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$state = $any ? 'open' : 'none';
		if ( $state !== $event['attendance_status'] ) {
			$wpdb->update( trp_ev_table( 'events' ), array( 'attendance_status' => $state ), array( 'id' => (int) $event['id'] ) );
		}
	}
	return $changed;
}

/**
 * Save which nights count as camping (admin-post: trp_event_nights).
 */
function trp_ev_handle_nights() {
	global $wpdb;
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_event_' . $id );
	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_die( esc_html__( 'Event not found.', 'troop_press' ) );
	}
	$nights  = trp_event_nights( $event );
	$camping = isset( $_POST['camping'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['camping'] ) ) : array();
	$skip    = trp_ev_dates_join( array_diff( $nights, $camping ) );
	$wpdb->update( trp_ev_table( 'events' ), array( 'non_camping_nights' => $skip ), array( 'id' => $id ) );
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				'html' => esc_html__( 'Camping nights saved.', 'troop_press' ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id ) ) );
	exit;
}
add_action( 'admin_post_trp_event_nights', 'trp_ev_handle_nights' );

/**
 * Lock or unlock an event's attendance (admin-post: trp_event_lock).
 */
function trp_ev_handle_lock() {
	global $wpdb;
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_event_' . $id );
	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_die( esc_html__( 'Event not found.', 'troop_press' ) );
	}
	$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	if ( 'lock' === $op ) {
		$state = 'locked';
	} else {
		$any   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . ' WHERE event_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$state = $any ? 'open' : 'none';
	}
	$wpdb->update( trp_ev_table( 'events' ), array( 'attendance_status' => $state ), array( 'id' => $id ) );
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				'html' => esc_html( 'locked' === $state ? __( 'Attendance locked.', 'troop_press' ) : __( 'Attendance unlocked.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id ) ) );
	exit;
}
add_action( 'admin_post_trp_event_lock', 'trp_ev_handle_lock' );

/* ----- Styles and script ----- */

function trp_ev_styles() {
	?>
	<style>
	.trp-ev-back{margin:0 0 4px}
	.trp-ev-sub{font-size:14px;margin:8px 0 4px}
	.trp-ev-flags{margin:0 0 12px}
	.trp-ev-flag{display:inline-block;background:#f0f0f1;border-radius:10px;padding:1px 8px;font-size:12px;margin-right:4px}
	.trp-ev-head{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
	.trp-ev-head h2{margin:12px 0 8px}
	.trp-ev-inline{display:inline;margin:0}
	.trp-ev-state{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:400;background:#f0f0f1;color:#50575e;vertical-align:middle}
	.trp-ev-state-open{background:#fcf0cf;color:#6b4e00}
	.trp-ev-state-locked{background:#d1f0d9;color:#0a5c22}
	.trp-ev-counts{margin:4px 0 12px}
	.trp-ev-muted{color:#646970;font-weight:400}
	.trp-ev-tools{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:8px 0}
	.trp-ev-dirty{color:#b32d2e;font-weight:600}
	.trp-ev-table{max-width:1100px}
	.trp-ev-table td{vertical-align:middle}
	.trp-ev-note{width:100%;max-width:260px}
	.trp-ev-nights{white-space:nowrap}
	.trp-ev-nights summary{cursor:pointer;color:#2271b1}
	.trp-ev-checks label{display:inline-block;margin:2px 10px 2px 0;white-space:nowrap}
	.trp-ev-nights .trp-ev-checks label{display:block;margin:2px 0}
	.trp-ev-camping{margin:0 0 12px}
	.trp-ev-camping summary{cursor:pointer;color:#2271b1}
	.trp-ev-by{font-size:12px;white-space:nowrap}
	.trp-ev-adults summary{cursor:pointer;list-style:revert}
	.trp-ev-adults summary h3{display:inline}
	.trp-ev-row.is-hidden{display:none}
	</style>
	<?php
}

function trp_ev_script() {
	?>
	<script>
	( function () {
		var form = document.getElementById( "trp-ev-sheet" ), dirty = false;
		if ( ! form ) { return; }
		var flag = document.querySelector( ".trp-ev-dirty" );
		function markDirty() {
			if ( dirty ) { return; }
			dirty = true;
			if ( flag ) { flag.hidden = false; }
		}
		form.addEventListener( "change", markDirty );
		form.addEventListener( "change", function ( e ) {
			var cell = e.target.closest( ".trp-ev-nights" );
			if ( ! cell ) { return; }
			var count = cell.querySelector( ".trp-ev-ncount" );
			if ( count ) { count.textContent = cell.querySelectorAll( "input[type=checkbox]:checked" ).length; }
		} );
		form.addEventListener( "input", markDirty );
		form.addEventListener( "submit", function () { dirty = false; } );
		window.addEventListener( "beforeunload", function ( e ) {
			if ( dirty ) { e.preventDefault(); e.returnValue = ""; }
		} );

		var filter = document.getElementById( "trp-ev-filter" );
		if ( filter ) {
			filter.addEventListener( "input", function () {
				var q = this.value.toLowerCase().trim();
				form.querySelectorAll( ".trp-ev-row" ).forEach( function ( row ) {
					row.classList.toggle( "is-hidden", q !== "" && row.dataset.search.indexOf( q ) === -1 );
				} );
			} );
		}

		var all = document.querySelector( ".trp-ev-all-present" );
		if ( all ) {
			all.addEventListener( "click", function () {
				form.querySelectorAll( ".trp-ev-row[data-youth=\"1\"]:not(.is-hidden) .trp-ev-status" ).forEach( function ( select ) {
					if ( select.value === "" || select.value === "registered" ) {
						select.value = "present";
					}
				} );
				markDirty();
			} );
		}
	} )();
	</script>
	<?php
}
