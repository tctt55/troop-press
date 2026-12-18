<?php
/**
 * TroopPress > New Scouts: the new-scout dashboard (like the "New Scout
 * Tracking" sheet). Registrations come in from WS Form (includes/new-scouts.php);
 * dues, forms and the check boxes are changed right in the table and saved
 * as you go. Anyone can also be added or edited by hand.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

const TRP_NS_PAGE = 'trp-new-scouts';

function trp_ns_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_NS_PAGE ) );
}

function trp_ns_menu() {
	// add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'New Scouts', 'troop_press' ), __( 'New Scouts', 'troop_press' ), TRP_NS_CAP, TRP_NS_PAGE, 'trp_ns_render_page' ); (permissions by position, 1.24.0)
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'New Scouts', 'troop_press' ), __( 'New Scouts', 'troop_press' ), trp_cap( 'new_scouts' ), TRP_NS_PAGE, 'trp_ns_render_page' );
}
add_action( 'admin_menu', 'trp_ns_menu', 20 );

/** Put "New Scouts" right after "Eagle Tracker" (or "Roster"). */
function trp_ns_menu_order() {
	global $submenu;
	$parent = 'trp-' . key( trp_admin_entities() );
	if ( empty( $submenu[ $parent ] ) ) {
		return;
	}
	$items = array_values( $submenu[ $parent ] );
	$slugs = wp_list_pluck( $items, 2 );
	$from  = array_search( TRP_NS_PAGE, $slugs, true );
	$after = array_search( defined( 'TRP_EAGLE_PAGE' ) && in_array( TRP_EAGLE_PAGE, $slugs, true ) ? TRP_EAGLE_PAGE : 'trp-roster', $slugs, true );
	if ( false === $from || false === $after ) {
		return;
	}
	$item = $items[ $from ];
	unset( $items[ $from ] );
	$items = array_values( $items );
	$after = array_search( $slugs[ $after ], wp_list_pluck( $items, 2 ), true );
	array_splice( $items, $after + 1, 0, array( $item ) );
	$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}
add_action( 'admin_menu', 'trp_ns_menu_order', 101 );

/** @return string[] New Scouts fields that are personal details (hidden for some positions). */
function trp_ns_personal_fields() {
	return array( 'dob', 'scout_email', 'parent1_email', 'parent1_phone', 'parent2_email', 'parent2_phone' );
}

/* ----- Saving one cell (AJAX) ----- */

function trp_ns_ajax_set() {
	check_ajax_referer( 'trp_ns_set' );
	// if ( ! current_user_can( TRP_NS_CAP ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'new_scouts', 'edit' ) ) {
		wp_send_json_error( __( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	global $wpdb;
	$table = trp_ns_table();
	$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
	$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		wp_send_json_error( __( 'That registration was not found.', 'troop_press' ) );
	}
	$choices = trp_ns_choices();
	if ( isset( $choices[ $field ] ) ) {
		if ( ! isset( $choices[ $field ][ $value ] ) ) {
			wp_send_json_error( __( 'That is not one of the choices.', 'troop_press' ) );
		}
		$save = $value;
	} elseif ( isset( trp_ns_checks()[ $field ] ) ) {
		$save = '1' === $value ? 1 : 0;
	} elseif ( 'patrol_id' === $field ) {
		$save = absint( $value );
		if ( $save && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $save ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			wp_send_json_error( __( 'That patrol was not found.', 'troop_press' ) );
		}
		$save = $save ? $save : null;
	} else {
		wp_send_json_error( __( 'That column cannot be changed here.', 'troop_press' ) );
	}
	$wpdb->update(
		$table,
		array(
			$field       => $save,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => $id )
	);
	if ( 'patrol_id' === $field && $save && $row['roster_id'] ) {
		trp_ns_set_patrol( (int) $row['roster_id'], (int) $save );
	}
	$row[ $field ] = $save;
	$todo          = trp_ns_todo( $row );
	wp_send_json_success(
		array(
			'todo'  => count( $todo ),
			'title' => implode( ', ', $todo ),
		)
	);
}
add_action( 'wp_ajax_trp_ns_set', 'trp_ns_ajax_set' );

/* ----- Edit form ----- */

/** Registration fields edited on the form, and the roster field each one updates. */
function trp_ns_roster_fields() {
	return array(
		'first_name' => 'first_name',
		'last_name'  => 'last_name',
		'name_tag'   => 'goes_by',
		'dob'        => 'dob',
		'bsa_id'     => 'bsa_id',
		'school'     => 'school',
		'grade'      => 'grad_year',
	);
}

function trp_ns_handle_save() {
	// if ( ! current_user_can( TRP_NS_CAP ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'new_scouts', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_ns_save' );
	global $wpdb;
	$table = trp_ns_table();
	$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$old   = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $id && ! $old ) {
		wp_die( esc_html__( 'That registration was not found.', 'troop_press' ) );
	}
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- sanitized per field below.
	$in    = isset( $_POST['ns'] ) && is_array( $_POST['ns'] ) ? wp_unslash( $_POST['ns'] ) : array();
	$text  = function ( $key, $max ) use ( $in ) {
		$v = isset( $in[ $key ] ) ? mb_substr( sanitize_text_field( (string) $in[ $key ] ), 0, $max ) : '';
		return '' !== $v ? $v : null;
	};
	$email = function ( $key ) use ( $in ) {
		$v = isset( $in[ $key ] ) ? sanitize_email( (string) $in[ $key ] ) : '';
		return $v ? strtolower( $v ) : null;
	};
	$date  = function ( $key ) use ( $in ) {
		$v = isset( $in[ $key ] ) ? (string) $in[ $key ] : '';
		$d = '' !== $v ? DateTime::createFromFormat( '!Y-m-d', $v ) : false;
		return $d && $d->format( 'Y-m-d' ) === $v ? $v : null;
	};
	$choices = trp_ns_choices();
	$bsa     = isset( $in['bsa_id'] ) ? preg_replace( '/\D/', '', (string) $in['bsa_id'] ) : '';
	$grade   = isset( $in['grade'] ) ? (int) $in['grade'] : 0;
	$year    = isset( $in['scout_year'] ) && preg_match( '/^(\d{4})-(\d{4})$/', (string) $in['scout_year'], $m ) && (int) $m[2] === (int) $m[1] + 1 ? $in['scout_year'] : trp_ns_scout_year( current_time( 'mysql' ) );
	$data    = array(
		'reg_type'      => isset( $in['reg_type'] ) && isset( trp_ns_types()[ $in['reg_type'] ] ) ? $in['reg_type'] : 'new',
		'scout_year'    => $year,
		'first_name'    => (string) $text( 'first_name', 100 ),
		'last_name'     => (string) $text( 'last_name', 100 ),
		'name_tag'      => $text( 'name_tag', 100 ),
		'dob'           => $date( 'dob' ),
		'bsa_id'        => '' !== $bsa && strlen( $bsa ) <= 10 ? (int) $bsa : null,
		'scout_email'   => $email( 'scout_email' ),
		'parent1_email' => $email( 'parent1_email' ),
		'parent1_phone' => $text( 'parent1_phone', 30 ),
		'parent2_email' => $email( 'parent2_email' ),
		'parent2_phone' => $text( 'parent2_phone', 30 ),
		'school'        => $text( 'school', 150 ),
		'grade'         => $grade >= 1 && $grade <= 12 ? $grade : null,
		'from_unit'     => $text( 'from_unit', 60 ),
		'aol'           => isset( $in['aol'] ) && in_array( $in['aol'], array( 'yes', 'not_yet' ), true ) ? $in['aol'] : null,
		'aol_date'      => $date( 'aol_date' ),
		'patrol_id'     => ! empty( $in['patrol_id'] ) ? absint( $in['patrol_id'] ) : null,
		'notes'         => isset( $in['notes'] ) ? mb_substr( sanitize_textarea_field( (string) $in['notes'] ), 0, 5000 ) : null,
		'archived'      => empty( $in['archived'] ) ? 0 : 1,
		'updated_at'    => current_time( 'mysql', true ),
	);
	foreach ( $choices as $key => $options ) {
		$data[ $key ] = isset( $in[ $key ] ) && isset( $options[ $in[ $key ] ] ) ? $in[ $key ] : '';
	}
	foreach ( array_keys( trp_ns_checks() ) as $key ) {
		$data[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
	}
	// Someone whose position hides personal details was not shown them: keep what is saved.
	if ( ! trp_can_personal() ) {
		$data = array_diff_key( $data, array_flip( trp_ns_personal_fields() ) );
	}
	// Only TroopPress admins pick the roster person by hand.
	// if ( current_user_can( trp_admin_capability() ) && isset( $in['roster_id'] ) ) { (permissions by position, 1.24.0)
	if ( trp_can( 'roster', 'edit' ) && isset( $in['roster_id'] ) ) {
		$data['roster_id'] = absint( $in['roster_id'] ) ? absint( $in['roster_id'] ) : null;
	}
	// phpcs:enable
	if ( '' === $data['first_name'] || '' === $data['last_name'] ) {
		set_transient( 'trp_ns_msg_' . get_current_user_id(), array( 'error', __( 'First and last name are required.', 'troop_press' ) ), MINUTE_IN_SECONDS );
		wp_safe_redirect( trp_ns_url( array( 'action' => 'edit', 'id' => $id ) ) );
		exit;
	}

	if ( $old ) {
		$wpdb->update( $table, $data, array( 'id' => $id ) );
	} else {
		$data['submitted_at'] = current_time( 'mysql' );
		$data['created_at']   = $data['updated_at'];
		$wpdb->insert( $table, $data );
		$id = (int) $wpdb->insert_id;
	}

	// The roster gets the fields changed here (a new row: everything).
	$changed = array();
	foreach ( trp_ns_roster_fields() as $field => $roster_field ) {
		if ( ! array_key_exists( $field, $data ) ) {
			continue; // Not on the form (personal details hidden for this person).
		}
		if ( ! $old || (string) $old[ $field ] !== (string) $data[ $field ] ) {
			$changed[] = $roster_field;
		}
	}
	$rid = trp_ns_save_roster( $id, $changed );
	if ( is_wp_error( $rid ) ) {
		set_transient( 'trp_ns_msg_' . get_current_user_id(), array( 'warning', __( 'Saved. ', 'troop_press' ) . $rid->get_error_message() ), MINUTE_IN_SECONDS );
	} else {
		/* translators: %s: name */
		set_transient( 'trp_ns_msg_' . get_current_user_id(), array( 'success', sprintf( __( 'Saved %s, and updated the roster.', 'troop_press' ), $data['first_name'] . ' ' . $data['last_name'] ) ), MINUTE_IN_SECONDS );
	}
	wp_safe_redirect( trp_ns_url( array( 'year' => $data['scout_year'] ) ) );
	exit;
}
add_action( 'admin_post_trp_ns_save', 'trp_ns_handle_save' );

/** Delete a registration (admins; the roster is not changed). */
function trp_ns_handle_delete() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'new_scouts', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	check_admin_referer( 'trp_ns_delete_' . $id );
	global $wpdb;
	$wpdb->delete( trp_ns_table(), array( 'id' => $id ) );
	set_transient( 'trp_ns_msg_' . get_current_user_id(), array( 'success', __( 'Registration deleted. The scout is still on the roster.', 'troop_press' ) ), MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_ns_url() );
	exit;
}
add_action( 'admin_post_trp_ns_delete', 'trp_ns_handle_delete' );

/* ----- Screens ----- */

function trp_ns_render_page() {
	// if ( ! current_user_can( TRP_NS_CAP ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'new_scouts', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-ns">';
	$msg = get_transient( 'trp_ns_msg_' . get_current_user_id() );
	if ( $msg ) {
		delete_transient( 'trp_ns_msg_' . get_current_user_id() );
	}
	if ( 'edit' === $action ) {
		trp_ns_render_edit( $msg );
	} else {
		trp_ns_render_list( $msg );
	}
	echo '</div>';
	trp_ns_styles();
}

/** @return array patrol ID => name (active first). */
function trp_ns_patrols() {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT id, name, is_active FROM {$wpdb->prefix}trp_patrols ORDER BY is_active DESC, name", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[ (int) $p['id'] ] = $p['name'] . ( $p['is_active'] ? '' : ' ' . __( '(inactive)', 'troop_press' ) );
	}
	return $out;
}

function trp_ns_render_list( $msg ) {
	$sync = trp_ns_sync();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$this_year = trp_ns_scout_year( current_time( 'mysql' ) );
	$year      = isset( $_GET['year'] ) ? sanitize_text_field( wp_unslash( $_GET['year'] ) ) : $this_year;
	$year      = 'all' === $year || preg_match( '/^\d{4}-\d{4}$/', $year ) ? $year : $this_year;
	$archived  = ! empty( $_GET['archived'] );
	// phpcs:enable
	$rows     = trp_ns_rows( 'all' === $year ? '' : $year, $archived );
	$years    = array_unique( array_merge( array( $this_year ), trp_ns_years() ) );
	rsort( $years );
	$patrols  = trp_ns_patrols();
	$choices  = trp_ns_choices();
	$checks   = trp_ns_checks();
	$types    = trp_ns_types();
	// $is_admin = current_user_can( trp_admin_capability() ); (permissions by position, 1.24.0)
	$is_admin = trp_can( 'roster', 'view' );
	$todo_n   = 0;
	foreach ( $rows as $r ) {
		$todo_n += trp_ns_todo( $r ) ? 1 : 0;
	}
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'New Scouts', 'troop_press' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( trp_ns_url( array( 'action' => 'edit' ) ) ); ?>"><?php esc_html_e( 'Add a scout', 'troop_press' ); ?></a>
	<hr class="wp-header-end">
	<?php if ( $msg ) : ?>
		<div class="notice notice-<?php echo esc_attr( $msg[0] ); ?> is-dismissible"><p><?php echo esc_html( $msg[1] ); ?></p></div>
	<?php endif; ?>
	<?php if ( $sync['added'] ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			/* translators: %d: count */
			echo esc_html( sprintf( _n( '%d new registration came in from the website and was added to the roster.', '%d new registrations came in from the website and were added to the roster.', $sync['added'], 'troop_press' ), $sync['added'] ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php foreach ( $sync['errors'] as $e ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $e ); ?></p></div>
	<?php endforeach; ?>
	<?php if ( ! trp_ns_wsf_available() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'WS Form is not installed on this site, so registrations are not coming in automatically. Scouts can still be added by hand.', 'troop_press' ); ?></p></div>
	<?php endif; ?>

	<form method="get" class="trp-ns-filter">
		<input type="hidden" name="page" value="<?php echo esc_attr( TRP_NS_PAGE ); ?>">
		<label><?php esc_html_e( 'Scout year', 'troop_press' ); ?>
			<select name="year" onchange="this.form.submit()">
				<?php foreach ( $years as $y ) : ?>
					<option value="<?php echo esc_attr( $y ); ?>" <?php selected( $year, $y ); ?>><?php echo esc_html( $y ); ?></option>
				<?php endforeach; ?>
				<option value="all" <?php selected( $year, 'all' ); ?>><?php esc_html_e( 'All years', 'troop_press' ); ?></option>
			</select>
		</label>
		<label><input type="checkbox" name="archived" value="1" <?php checked( $archived ); ?> onchange="this.form.submit()"> <?php esc_html_e( 'Show archived', 'troop_press' ); ?></label>
		<span class="trp-ns-muted">
			<?php
			/* translators: 1: scouts, 2: with something still to do */
			echo esc_html( sprintf( __( '%1$d scouts, %2$d with something still to do.', 'troop_press' ), count( $rows ), $todo_n ) );
			$since = trp_ns_since();
			echo ' ';
			/* translators: %s: date */
			echo esc_html( sprintf( __( 'Website registrations since %s.', 'troop_press' ), mysql2date( get_option( 'date_format' ), $since ) ) );
			?>
		</span>
	</form>

	<div class="trp-ns-scroll">
	<table class="widefat striped trp-ns-table">
		<thead><tr>
			<th><?php esc_html_e( 'Year', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
			<th class="trp-ns-name"><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'DOB', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Scout email', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Parent 1', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Parent 2', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'School / Grade', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Destination patrol', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'National / SHAC dues', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Troop dues', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Consent and Hold Harmless', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Consent to Medical Care', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Medical forms', 'troop_press' ); ?></th>
			<?php foreach ( $checks as $label ) : ?>
				<th class="trp-ns-check"><?php echo esc_html( $label ); ?></th>
			<?php endforeach; ?>
			<th><?php esc_html_e( 'To do', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="<?php echo 16 + count( $checks ); ?>"><?php esc_html_e( 'No new scouts for this year yet.', 'troop_press' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $rows as $r ) : ?>
			<?php $todo = trp_ns_todo( $r ); ?>
			<tr data-id="<?php echo (int) $r['id']; ?>" class="<?php echo $r['archived'] ? 'trp-ns-archived' : ''; ?>">
				<td><?php echo esc_html( $r['scout_year'] ); ?></td>
				<td class="trp-ns-type-<?php echo esc_attr( $r['reg_type'] ); ?>"><?php echo esc_html( isset( $types[ $r['reg_type'] ] ) ? $types[ $r['reg_type'] ] : $r['reg_type'] ); ?></td>
				<td class="trp-ns-name">
					<a href="<?php echo esc_url( trp_ns_url( array( 'action' => 'edit', 'id' => $r['id'] ) ) ); ?>"><strong><?php echo esc_html( $r['first_name'] . ' ' . $r['last_name'] ); ?></strong></a>
					<?php if ( $r['name_tag'] ) : ?>
						<br><span class="trp-ns-muted"><?php echo esc_html( '“' . $r['name_tag'] . '”' ); ?></span>
					<?php endif; ?>
					<?php if ( $is_admin && $r['roster_id'] && function_exists( 'trp_profile_url' ) ) : ?>
						<br><a class="trp-ns-muted" href="<?php echo esc_url( trp_profile_url( $r['roster_id'] ) ); ?>"><?php esc_html_e( 'Roster profile', 'troop_press' ); ?></a>
					<?php elseif ( ! $r['roster_id'] ) : ?>
						<br><span class="trp-ns-warn"><?php esc_html_e( 'Not on the roster', 'troop_press' ); ?></span>
					<?php endif; ?>
				</td>
				<?php // Personal details: a dash for positions that hide them (trp_personal()). ?>
				<td><?php echo trp_personal( esc_html( $r['dob'] ? date_i18n( 'n/j/Y', strtotime( $r['dob'] ) ) : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<td><?php echo esc_html( (string) $r['bsa_id'] ); ?></td>
				<td><?php echo trp_personal( $r['scout_email'] ? '<a href="mailto:' . esc_attr( $r['scout_email'] ) . '">' . esc_html( $r['scout_email'] ) . '</a>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<?php foreach ( array( 1, 2 ) as $n ) : ?>
					<td>
						<?php
						echo trp_personal( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
							( $r[ 'parent' . $n . '_email' ] ? '<a href="mailto:' . esc_attr( $r[ 'parent' . $n . '_email' ] ) . '">' . esc_html( $r[ 'parent' . $n . '_email' ] ) . '</a>' : '' )
							. ( $r[ 'parent' . $n . '_phone' ] ? '<br>' . esc_html( $r[ 'parent' . $n . '_phone' ] ) : '' )
						);
						?>
					</td>
				<?php endforeach; ?>
				<td><?php echo esc_html( trim( (string) $r['school'] . ( $r['grade'] ? ' · ' . $r['grade'] . trp_ns_ordinal( $r['grade'] ) : '' ), ' ·' ) ); ?></td>
				<td><select class="trp-ns-set" data-field="patrol_id" aria-label="<?php esc_attr_e( 'Destination patrol', 'troop_press' ); ?>">
					<option value="0">—</option>
					<?php foreach ( $patrols as $pid => $pname ) : ?>
						<option value="<?php echo (int) $pid; ?>" <?php selected( (int) $r['patrol_id'], $pid ); ?>><?php echo esc_html( $pname ); ?></option>
					<?php endforeach; ?>
				</select></td>
				<?php foreach ( $choices as $field => $options ) : ?>
					<td class="trp-ns-cell <?php echo esc_attr( trp_ns_cell_class( $r[ $field ] ) ); ?>"><select class="trp-ns-set" data-field="<?php echo esc_attr( $field ); ?>" aria-label="<?php echo esc_attr( $field ); ?>">
						<?php foreach ( $options as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $r[ $field ], $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td>
				<?php endforeach; ?>
				<?php foreach ( $checks as $field => $label ) : ?>
					<td class="trp-ns-check <?php echo 'transfer_done' === $field && 'new' === $r['reg_type'] ? 'trp-ns-na' : ''; ?>"><input type="checkbox" class="trp-ns-set" data-field="<?php echo esc_attr( $field ); ?>" value="1" <?php checked( (int) $r[ $field ], 1 ); ?> aria-label="<?php echo esc_attr( $label . ': ' . $r['first_name'] . ' ' . $r['last_name'] ); ?>"></td>
				<?php endforeach; ?>
				<td class="trp-ns-todo" title="<?php echo esc_attr( implode( ', ', $todo ) ); ?>"><?php echo $todo ? (int) count( $todo ) : '✔'; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<script>
	( function () {
		var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, nonce = <?php echo wp_json_encode( wp_create_nonce( 'trp_ns_set' ) ); ?>;
		var done = <?php echo wp_json_encode( trp_ns_done_values() ); ?>;
		document.querySelectorAll( '.trp-ns-set' ).forEach( function ( el ) {
			el.addEventListener( 'change', function () {
				var tr = el.closest( 'tr' ), td = el.closest( 'td' );
				var value = 'checkbox' === el.type ? ( el.checked ? '1' : '0' ) : el.value;
				var body = new URLSearchParams( { action: 'trp_ns_set', _ajax_nonce: nonce, id: tr.dataset.id, field: el.dataset.field, value: value } );
				td.classList.add( 'trp-ns-saving' );
				fetch( url, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
					td.classList.remove( 'trp-ns-saving' );
					if ( ! res.success ) { alert( res.data || 'Not saved.' ); return; }
					if ( td.classList.contains( 'trp-ns-cell' ) ) {
						td.classList.remove( 'is-done', 'is-missing', 'is-tbd' );
						td.classList.add( -1 !== done.indexOf( value ) ? 'is-done' : ( 'not_received' === value || 'due' === value ? 'is-missing' : ( 'tbd' === value ? 'is-tbd' : 'is-blank' ) ) );
					}
					var t = tr.querySelector( '.trp-ns-todo' );
					t.textContent = res.data.todo ? res.data.todo : '✔';
					t.title = res.data.title;
				} ).catch( function () { td.classList.remove( 'trp-ns-saving' ); alert( 'Not saved: the connection failed.' ); } );
			} );
		} );
	} )();
	</script>
	<?php
}

/** 1 → "st", 2 → "nd"… */
function trp_ns_ordinal( $n ) {
	$n = (int) $n;
	if ( $n % 100 >= 11 && $n % 100 <= 13 ) {
		return 'th';
	}
	return array( 'th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th' )[ $n % 10 ];
}

/** Cell color for a choice value. */
function trp_ns_cell_class( $value ) {
	if ( in_array( $value, trp_ns_done_values(), true ) ) {
		return 'is-done';
	}
	if ( 'tbd' === $value ) {
		return 'is-tbd';
	}
	return in_array( $value, array( 'not_received', 'due' ), true ) ? 'is-missing' : 'is-blank';
}

function trp_ns_render_edit( $msg ) {
	global $wpdb;
	$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$row = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_ns_table() . ' WHERE id = %d', $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( $id && ! $row ) {
		echo '<p>' . esc_html__( 'That registration was not found.', 'troop_press' ) . '</p>';
		return;
	}
	$blank = array_fill_keys( array( 'first_name', 'last_name', 'name_tag', 'dob', 'bsa_id', 'scout_email', 'parent1_email', 'parent1_phone', 'parent2_email', 'parent2_phone', 'school', 'grade', 'from_unit', 'aol', 'aol_date', 'patrol_id', 'notes', 'roster_id', 'wsf_submit_id', 'submitted_at' ), '' );
	$row   = $row ? $row : $blank + array(
		'reg_type'   => 'new',
		'scout_year' => trp_ns_scout_year( current_time( 'mysql' ) ),
		'archived'   => 0,
	) + array_fill_keys( array_keys( trp_ns_choices() ), '' ) + array_fill_keys( array_keys( trp_ns_checks() ), 0 );
	// $is_admin = current_user_can( trp_admin_capability() ); (permissions by position, 1.24.0)
	$is_admin = trp_can( 'roster', 'view' );
	$v        = function ( $key ) use ( $row ) {
		return isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
	};
	$personal = trp_can_personal();
	$input    = function ( $key, $label, $type = 'text', $extra = '' ) use ( $v, $personal ) {
		// Personal details: not shown (nor saved) for positions that hide them.
		if ( ! $personal && in_array( $key, trp_ns_personal_fields(), true ) ) {
			printf( '<tr><th scope="row">%s</th><td><span class="trp-ns-muted">%s</span></td></tr>', esc_html( $label ), esc_html__( 'Hidden for your position', 'troop_press' ) );
			return;
		}
		printf(
			'<tr><th scope="row"><label for="trp-ns-%1$s">%2$s</label></th><td><input type="%3$s" id="trp-ns-%1$s" name="ns[%1$s]" value="%4$s" class="regular-text" %5$s></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( $v( $key ) ),
			$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes.
		);
	};
	?>
	<p><a href="<?php echo esc_url( trp_ns_url( array( 'year' => $row['scout_year'] ) ) ); ?>"><?php esc_html_e( '← New Scouts', 'troop_press' ); ?></a></p>
	<h1><?php echo $id ? esc_html( $row['first_name'] . ' ' . $row['last_name'] ) : esc_html__( 'Add a scout', 'troop_press' ); ?></h1>
	<?php if ( $msg ) : ?>
		<div class="notice notice-<?php echo esc_attr( $msg[0] ); ?>"><p><?php echo esc_html( $msg[1] ); ?></p></div>
	<?php endif; ?>
	<?php if ( $row['wsf_submit_id'] ) : ?>
		<p class="trp-ns-muted">
			<?php
			/* translators: 1: date, 2: submission ID */
			echo esc_html( sprintf( __( 'Registered on the website %1$s (WS Form submission #%2$d).', 'troop_press' ), mysql2date( get_option( 'date_format' ), $row['submitted_at'] ), $row['wsf_submit_id'] ) );
			?>
			<?php // if ( $is_admin ) : ?>
			<?php if ( current_user_can( trp_admin_capability() ) ) : // WS Form's screens are for WordPress admins. ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ws-form-submit&id=' . (int) $row['wsf_form_id'] ) ); ?>"><?php esc_html_e( 'Uploaded forms are with the submission in WS Form.', 'troop_press' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_ns_save">
		<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
		<?php wp_nonce_field( 'trp_ns_save' ); ?>
		<p class="description"><?php esc_html_e( 'Name, nickname, date of birth, BSA ID, school and grade are saved to the roster too, and the emails and phones to the scout\'s Contacts.', 'troop_press' ); ?></p>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="trp-ns-reg_type"><?php esc_html_e( 'Status', 'troop_press' ); ?></label></th><td>
				<select id="trp-ns-reg_type" name="ns[reg_type]">
					<?php foreach ( trp_ns_types() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $row['reg_type'], $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label style="margin-left:1em"><?php esc_html_e( 'Scout year', 'troop_press' ); ?> <input type="text" name="ns[scout_year]" value="<?php echo esc_attr( $row['scout_year'] ); ?>" pattern="\d{4}-\d{4}" size="10"></label>
			</td></tr>
			<?php
			$input( 'first_name', __( 'First name', 'troop_press' ), 'text', 'required maxlength="100"' );
			$input( 'last_name', __( 'Last name', 'troop_press' ), 'text', 'required maxlength="100"' );
			$input( 'name_tag', __( 'Name for name tag', 'troop_press' ), 'text', 'maxlength="100"' );
			$input( 'dob', __( 'Date of birth', 'troop_press' ), 'date' );
			$input( 'bsa_id', __( 'BSA ID', 'troop_press' ), 'text', 'inputmode="numeric" maxlength="10"' );
			$input( 'scout_email', __( 'Scout email', 'troop_press' ), 'email' );
			$input( 'parent1_email', __( 'Parent 1 email', 'troop_press' ), 'email' );
			$input( 'parent1_phone', __( 'Parent 1 phone', 'troop_press' ), 'tel' );
			$input( 'parent2_email', __( 'Parent 2 email', 'troop_press' ), 'email' );
			$input( 'parent2_phone', __( 'Parent 2 phone', 'troop_press' ), 'tel' );
			$input( 'school', __( 'School', 'troop_press' ), 'text', 'maxlength="150"' );
			?>
			<tr><th scope="row"><label for="trp-ns-grade"><?php esc_html_e( 'Grade', 'troop_press' ); ?></label></th><td>
				<select id="trp-ns-grade" name="ns[grade]"><option value="">—</option>
					<?php for ( $g = 4; $g <= 12; $g++ ) : ?>
						<option value="<?php echo (int) $g; ?>" <?php selected( (int) $row['grade'], $g ); ?>><?php echo esc_html( $g . trp_ns_ordinal( $g ) ); ?></option>
					<?php endfor; ?>
				</select>
			</td></tr>
			<?php $input( 'from_unit', __( 'Transferring from', 'troop_press' ), 'text', 'maxlength="60" placeholder="e.g. Pack 55"' ); ?>
			<tr><th scope="row"><?php esc_html_e( 'Arrow of Light', 'troop_press' ); ?></th><td>
				<select name="ns[aol]" aria-label="<?php esc_attr_e( 'Arrow of Light', 'troop_press' ); ?>">
					<option value="">—</option>
					<option value="yes" <?php selected( $row['aol'], 'yes' ); ?>><?php esc_html_e( 'Earned', 'troop_press' ); ?></option>
					<option value="not_yet" <?php selected( $row['aol'], 'not_yet' ); ?>><?php esc_html_e( 'Not yet', 'troop_press' ); ?></option>
				</select>
				<label style="margin-left:1em"><?php esc_html_e( 'expected', 'troop_press' ); ?> <input type="date" name="ns[aol_date]" value="<?php echo esc_attr( $v( 'aol_date' ) ); ?>"></label>
			</td></tr>
			<tr><th scope="row"><label for="trp-ns-patrol"><?php esc_html_e( 'Destination patrol', 'troop_press' ); ?></label></th><td>
				<select id="trp-ns-patrol" name="ns[patrol_id]"><option value="">—</option>
					<?php foreach ( trp_ns_patrols() as $pid => $pname ) : ?>
						<option value="<?php echo (int) $pid; ?>" <?php selected( (int) $row['patrol_id'], $pid ); ?>><?php echo esc_html( $pname ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Also puts the scout in this patrol for the current term.', 'troop_press' ); ?></p>
			</td></tr>
			<?php
			$labels = array(
				'national_dues'   => __( 'National / SHAC dues', 'troop_press' ),
				'troop_dues'      => __( 'Troop dues', 'troop_press' ),
				'consent_release' => __( 'Consent and Hold Harmless', 'troop_press' ),
				'consent_medical' => __( 'Consent to Medical Care and Treatment', 'troop_press' ),
				'medical_forms'   => __( 'Medical forms', 'troop_press' ),
			);
			foreach ( trp_ns_choices() as $field => $options ) :
				?>
				<tr><th scope="row"><label for="trp-ns-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( isset( $labels[ $field ] ) ? $labels[ $field ] : $field ); ?></label></th><td>
					<select id="trp-ns-<?php echo esc_attr( $field ); ?>" name="ns[<?php echo esc_attr( $field ); ?>]">
						<?php foreach ( $options as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $row[ $field ], $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
			<?php endforeach; ?>
			<tr><th scope="row"><?php esc_html_e( 'Done', 'troop_press' ); ?></th><td>
				<?php foreach ( trp_ns_checks() as $field => $label ) : ?>
					<label style="display:block"><input type="checkbox" name="ns[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( (int) $row[ $field ], 1 ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</td></tr>
			<tr><th scope="row"><label for="trp-ns-notes"><?php esc_html_e( 'Notes', 'troop_press' ); ?></label></th><td>
				<textarea id="trp-ns-notes" name="ns[notes]" rows="4" class="large-text"><?php echo esc_textarea( $v( 'notes' ) ); ?></textarea>
			</td></tr>
			<?php if ( $is_admin ) : ?>
				<tr><th scope="row"><label for="trp-ns-roster"><?php esc_html_e( 'Roster', 'troop_press' ); ?></label></th><td>
					<select id="trp-ns-roster" name="ns[roster_id]">
						<option value="0"><?php esc_html_e( 'Find or add automatically', 'troop_press' ); ?></option>
						<?php foreach ( $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, status FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' ORDER BY last_name, first_name", ARRAY_A ) as $p ) : // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared ?>
							<option value="<?php echo (int) $p['id']; ?>" <?php selected( (int) $row['roster_id'], (int) $p['id'] ); ?>><?php echo esc_html( trp_import_person_label( $p ) . ' · ' . $p['status'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
			<?php endif; ?>
			<tr><th scope="row"><?php esc_html_e( 'Archive', 'troop_press' ); ?></th><td>
				<label><input type="checkbox" name="ns[archived]" value="1" <?php checked( (int) $row['archived'], 1 ); ?>> <?php esc_html_e( 'Hide from the dashboard (e.g. did not join)', 'troop_press' ); ?></label>
			</td></tr>
		</table>
		<p class="submit">
			<?php submit_button( __( 'Save', 'troop_press' ), 'primary', 'submit', false ); ?>
			<?php if ( $id && $is_admin ) : ?>
				<a class="button-link-delete" style="margin-left:1em" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=trp_ns_delete&id=' . $id ), 'trp_ns_delete_' . $id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this registration? The scout stays on the roster.', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Delete registration', 'troop_press' ); ?></a>
			<?php endif; ?>
		</p>
	</form>
	<?php
}

function trp_ns_styles() {
	?>
	<style>
		.trp-ns-filter { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; margin: 12px 0; }
		.trp-ns-muted { color: #646970; }
		.trp-ns-warn { color: #b32d2e; font-size: 12px; }
		.trp-ns-scroll { overflow-x: auto; }
		.trp-ns-table { font-size: 12px; }
		.trp-ns-table th { font-size: 11px; line-height: 1.3; vertical-align: bottom; }
		.trp-ns-table td { vertical-align: middle; white-space: nowrap; }
		.trp-ns-table td.trp-ns-name { white-space: normal; min-width: 140px; }
		.trp-ns-table select { font-size: 12px; min-height: 26px; max-width: 160px; }
		.trp-ns-check { text-align: center; background: #fff8e1; }
		.trp-ns-table td.trp-ns-na { background: #f6f7f7; }
		.trp-ns-cell.is-done select { color: #00703c; border-color: #8fd19e; }
		.trp-ns-cell.is-missing select { color: #b32d2e; border-color: #e5a1a1; }
		.trp-ns-cell.is-tbd select { color: #996800; }
		.trp-ns-saving { opacity: .5; }
		.trp-ns-type-new { color: #00703c; }
		.trp-ns-type-cub, .trp-ns-type-scout { color: #2271b1; }
		.trp-ns-todo { text-align: center; font-weight: 600; cursor: help; }
		.trp-ns-archived { opacity: .6; }
	</style>
	<?php
}
