<?php
/**
 * Person profile: a read-only summary of one roster member, opened from the
 * roster (admin.php?page=trp-roster&action=view&id=N). Editing stays on the
 * Edit screen; rank records are added and removed here.
 *
 * Sections are cards. Later modules (e.g. attendance) add their own with the
 * 'trp_profile_sections' action, which gets the roster row.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param int   $id   Roster ID.
 * @param array $args Extra query args.
 * @return string
 */
function trp_profile_url( $id, $args = array() ) {
	return trp_admin_url( 'roster', array_merge( array( 'action' => 'view', 'id' => (int) $id ), $args ) );
}

/**
 * Edit link that comes back to the profile after saving.
 *
 * @param int $id Roster ID.
 * @return string
 */
function trp_profile_edit_url( $id ) {
	return trp_admin_url( 'roster', array( 'action' => 'edit', 'id' => (int) $id, 'from' => 'view' ) );
}

/**
 * Format a date with the site's date format, or '—'.
 *
 * @param string|null $date Y-m-d.
 * @return string
 */
function trp_profile_date( $date ) {
	return $date && '0000-00-00' !== $date ? mysql2date( get_option( 'date_format' ), $date ) : '—';
}

/**
 * The profile screen ('view_cb' of the roster entity).
 *
 * @param string $key    Entity key.
 * @param array  $entity Entity definition.
 * @param int    $id     Roster ID.
 */
function trp_profile_render( $key, $entity, $id ) {
	global $wpdb;
	$P = $wpdb->prefix;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$person = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$P}trp_roster WHERE id = %d", $id ), ARRAY_A );
	if ( ! $person ) {
		echo '<h1>' . esc_html( $entity['plural'] ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Record not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
		echo '<p><a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( '← Back to list', 'troop_press' ) . '</a></p>';
		return;
	}

	$is_youth = 'youth' === $person['member_type'];
	$fields   = $entity['fields'];
	$current  = trp_term_current();

	$full = trim( implode( ' ', array_filter( array( $person['first_name'], $person['middle_name'], $person['last_name'], $person['suffix'] ) ) ) );

	// Current patrol and positions.
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$patrol_now = $wpdb->get_var( $wpdb->prepare( "SELECT p.name FROM {$P}trp_patrol_members m JOIN {$P}trp_patrols p ON p.id = m.patrol_id WHERE m.roster_id = %d AND m.term_start = %s", $id, $current['start'] ) );
	// $assignments = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.name AS patrol_name FROM {$P}trp_assignments a LEFT JOIN {$P}trp_patrols p ON p.id = a.patrol_id WHERE a.roster_id = %d ORDER BY a.term_start DESC, a.sort_order, a.id", $id ), ARRAY_A );
	$assignments = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.name AS patrol_name, pos.category AS position_category FROM {$P}trp_assignments a LEFT JOIN {$P}trp_patrols p ON p.id = a.patrol_id LEFT JOIN {$P}trp_positions pos ON pos.id = a.position_id WHERE a.roster_id = %d ORDER BY ( pos.ongoing = 1 AND a.end_date IS NULL ) DESC, a.term_start DESC, a.sort_order, a.id", $id ), ARRAY_A ); // Open runs (not limited to terms) first.
	$patrols     = $wpdb->get_results( $wpdb->prepare( "SELECT m.term_start, p.name, p.section FROM {$P}trp_patrol_members m JOIN {$P}trp_patrols p ON p.id = m.patrol_id WHERE m.roster_id = %d ORDER BY m.term_start DESC", $id ), ARRAY_A );
	$apps        = $wpdb->get_results( $wpdb->prepare( "SELECT id, term_start, position_id, status, scout_rank, rank_date, created_at FROM {$P}trp_applications WHERE roster_id = %d ORDER BY term_start DESC, created_at DESC", $id ), ARRAY_A );
	// phpcs:enable

	$positions_now = array();
	foreach ( $assignments as $a ) {
		// if ( $a['term_start'] === $current['start'] ) {
		// Positions not limited to terms: held now if the run covers today (includes/ongoing.php).
		$range = trp_assignment_range( $a );
		$now   = trp_position_is_ongoing( $a['position_id'] ) ? $range['start'] <= current_time( 'Y-m-d' ) && ( '' === $range['end'] || $range['end'] >= current_time( 'Y-m-d' ) ) : $a['term_start'] === $current['start'];
		if ( $now ) {
			$positions_now[] = trp_app_position_title( $a['position_id'] ) . ( $a['patrol_name'] ? ' – ' . $a['patrol_name'] : '' );
		}
	}

	// $record = $is_youth ? trp_rank_on_record( $id ) : null;
	$ranks  = trp_ranks( true );
	$record = trp_rank_on_record( $id );

	// An adult who was a scout here: show their youth record too.
	$youth_assignments = array();
	$adult_assignments = array();
	foreach ( $assignments as $a ) {
		if ( 'adult' === $a['position_category'] ) {
			$adult_assignments[] = $a;
		} else {
			$youth_assignments[] = $a;
		}
	}
	$was_youth = ! $is_youth && ( $record || $patrols || $youth_assignments || $apps );
	$months = trp_el_age_months( $person['dob'], current_time( 'Y-m-d' ) );

	trp_profile_styles();
	?>
	<div class="trp-profile">
		<p class="trp-profile-back"><a href="<?php echo esc_url( trp_admin_url( $key ) ); ?>"><?php esc_html_e( '← Roster', 'troop_press' ); ?></a></p>

		<h1 class="wp-heading-inline"><?php echo esc_html( $full ); ?></h1>
		<a href="<?php echo esc_url( trp_profile_edit_url( $id ) ); ?>" class="page-title-action"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a>
		<a href="<?php echo esc_url( trp_merge_url( $id, 0 ) ); ?>" class="page-title-action"><?php esc_html_e( 'Merge…', 'troop_press' ); ?></a>
		<a href="#" class="page-title-action" onclick="window.print();return false;"><?php esc_html_e( 'Print', 'troop_press' ); ?></a>
		<?php
		// Their Eagle Tracker page, when they have one (0.4.45).
		$eagle_row = function_exists( 'trp_eagle_for_roster' ) && current_user_can( TRP_EAGLE_CAP ) ? trp_eagle_for_roster( $id ) : null;
		if ( $eagle_row ) :
			?>
			<a href="<?php echo esc_url( trp_eagle_url( array( 'action' => 'edit', 'id' => (int) $eagle_row['id'] ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Eagle Tracker', 'troop_press' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php trp_admin_render_notices(); ?>

		<p class="trp-profile-sub">
			<?php
			$bits = array( $fields['member_type']['options'][ $person['member_type'] ] ?? $person['member_type'] );
			if ( $person['goes_by'] ) {
				/* translators: %s: nickname */
				$bits[] = sprintf( __( 'goes by %s', 'troop_press' ), $person['goes_by'] );
			}
			echo esc_html( implode( ' · ', $bits ) );
			$status = $person['status'];
			?>
			<span class="trp-profile-status trp-profile-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $fields['status']['options'][ $status ] ?? $status ); ?></span>
		</p>

		<div class="trp-profile-stats">
			<?php if ( $is_youth ) : ?>
				<div><span><?php esc_html_e( 'Rank', 'troop_press' ); ?></span>
					<strong>
					<?php
					if ( $record ) {
						echo esc_html( $ranks[ $record['rank'] ] ?? '#' . $record['rank'] );
					} else {
						esc_html_e( 'Not recorded', 'troop_press' );
					}
					?>
					</strong>
					<?php if ( $record ) : ?>
						<small><?php echo esc_html( ! $record['date'] && ! empty( $record['year'] ) ? (string) $record['year'] : trp_profile_date( $record['date'] ) ); ?></small>
					<?php endif; ?>
				</div>
				<div><span><?php esc_html_e( 'Patrol', 'troop_press' ); ?></span><strong><?php echo esc_html( $patrol_now ? $patrol_now : '—' ); ?></strong><small><?php echo esc_html( trp_term_label( $current['start'] ) ); ?></small></div>
			<?php elseif ( $record ) : ?>
				<div><span><?php esc_html_e( 'Rank as a scout', 'troop_press' ); ?></span>
					<strong><?php echo esc_html( $ranks[ $record['rank'] ] ?? '#' . $record['rank'] ); ?></strong>
					<small><?php echo esc_html( ! $record['date'] && ! empty( $record['year'] ) ? (string) $record['year'] : trp_profile_date( $record['date'] ) ); ?></small>
				</div>
			<?php endif; ?>
			<div><span><?php esc_html_e( 'Position', 'troop_press' ); ?></span><strong><?php echo esc_html( $positions_now ? implode( ', ', $positions_now ) : '—' ); ?></strong><small><?php echo esc_html( trp_term_label( $current['start'] ) ); ?></small></div>
			<div><span><?php esc_html_e( 'Age', 'troop_press' ); ?></span><strong><?php echo null === $months ? '—' : (int) intdiv( $months, 12 ); ?></strong>
				<?php // if ( $person['dob'] ) : ?>
				<?php if ( $person['dob'] && trp_can_personal() ) : ?>
					<small>
					<?php
					/* translators: %s: date of birth */
					echo esc_html( sprintf( __( 'born %s', 'troop_press' ), trp_profile_date( $person['dob'] ) ) );
					?>
					</small>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $is_youth || $was_youth ) : ?>
			<?php /* <section class="trp-profile-card trp-profile-timeline"> */ ?>
			<section class="trp-profile-card trp-profile-timeline trp-tl-export-root" data-tl-file="<?php echo esc_attr( sanitize_file_name( 'Timeline ' . $full . ' ' . current_time( 'Y-m-d' ) ) ); ?>">
				<h2 class="trp-profile-tl-head"><span><?php esc_html_e( 'Timeline', 'troop_press' ); ?></span><span class="trp-profile-tl-name"><?php echo esc_html( $full ); ?></span></h2>
				<?php // Just the timeline as a PDF (print) or a picture (0.4.44, modules/timeline/assets/timeline.js). ?>
				<p class="trp-tl-export trp-profile-noprint">
					<button type="button" class="button button-small" data-trp-tl-export="print"><?php esc_html_e( 'Print / PDF', 'troop_press' ); ?></button>
					<button type="button" class="button button-small" data-trp-tl-export="png"><?php esc_html_e( 'Save image', 'troop_press' ); ?></button>
				</p>
				<?php trp_timeline_render( $id ); ?>
			</section>
		<?php endif; ?>

		<div class="trp-profile-grid">

			<section class="trp-profile-card">
				<h2><?php esc_html_e( 'Details', 'troop_press' ); ?></h2>
				<dl class="trp-profile-dl">
					<?php
					$user  = $person['wp_user_id'] ? get_userdata( (int) $person['wp_user_id'] ) : null;
					$items = array(
						__( 'BSA ID', 'troop_press' )          => $person['bsa_id'] ? $person['bsa_id'] : '—',
						__( 'Date of birth', 'troop_press' )   => trp_profile_date( $person['dob'] ),
						__( 'School', 'troop_press' )          => $person['school'] ? $person['school'] : '—',
						__( 'Graduation year', 'troop_press' ) => $person['grad_year'] ? $person['grad_year'] : '—',
						__( 'Date joined', 'troop_press' )     => trp_profile_date( $person['date_joined'] ),
						// __( 'Website user', 'troop_press' )    => $user ? $user->display_name . ' (' . $user->user_login . ')' : '—', Now "TroopPress sign-in", below.
					);
					$personal = trp_can_personal(); // Hidden for positions set to hide personal details (includes/permissions.php).
					if ( ! $personal ) {
						unset( $items[ __( 'Date of birth', 'troop_press' ) ] );
					}
					if ( ! empty( $person['remote'] ) ) {
						$items[ __( 'Remote scout', 'troop_press' ) ] = __( 'Yes: left out of family registration links', 'troop_press' );
					}
					// Left the unit (1.27.0): "March 3, 2026 · Transferred to another unit · Troop 1000".
					if ( trp_date_left( $person ) ) {
						$why = trp_left_reasons();
						$items[ __( 'Date left', 'troop_press' ) ] = implode(
							' · ',
							array_filter(
								array(
									trp_profile_date( $person['date_left'] ),
									$person['left_reason'] ? ( isset( $why[ $person['left_reason'] ] ) ? $why[ $person['left_reason'] ] : $person['left_reason'] ) : '',
									(string) $person['left_note'],
								)
							)
						);
					}
					// From the my.scouting Roster Report import (admin/import-my-scouting.php).
					if ( $person['reg_expires'] || $person['reg_status'] ) {
						$items[ __( 'Registration', 'troop_press' ) ] = trim( ( $person['reg_expires'] ? sprintf( /* translators: %s: date */ __( 'expires %s', 'troop_press' ), trp_profile_date( $person['reg_expires'] ) ) : '' ) . ( $person['reg_status'] ? ' · ' . $person['reg_status'] : '' ), ' ·' );
					}
					/*
					Old: from the roster columns ypt_status / ypt_expires.
					if ( $person['ypt_status'] ) {
						$items[ __( 'Safeguarding Youth', 'troop_press' ) ] = $person['ypt_status'] . ( $person['ypt_expires'] ? ' · ' . sprintf( __( 'expires %s', 'troop_press' ), trp_profile_date( $person['ypt_expires'] ) ) : '' );
					}
					*/
					// The latest Safeguarding Youth expiry in the training table (includes/training.php).
					$ypt = trp_ypt_expires( $person['bsa_id'] );
					if ( $ypt ) {
						/* translators: 1: Current / Expires soon / Expired, 2: date */
						$items[ __( 'Safeguarding Youth', 'troop_press' ) ] = sprintf( __( '%1$s · expires %2$s', 'troop_press' ), trp_ypt_status( $ypt ), trp_profile_date( $ypt ) );
					}
					if ( null !== $person['renew_opt_out'] ) {
						$items[ __( 'Auto-renewal', 'troop_press' ) ] = $person['renew_opt_out'] ? __( 'Opted out', 'troop_press' ) . ( $person['renew_opt_out_reason'] ? ' · ' . $person['renew_opt_out_reason'] : '' ) : __( 'On', 'troop_press' );
					}
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					foreach ( $personal ? $wpdb->get_results( $wpdb->prepare( "SELECT type, value, label FROM {$P}trp_contacts WHERE roster_id = %d ORDER BY COALESCE(label, '') LIKE 'Parent%%', label, type, id", $id ), ARRAY_A ) : array() as $c ) {
						// Parents' contacts on a scout's record are shown under their label ("Parent 1 email").
						$k = 'email' === $c['type'] ? __( 'Email', 'troop_press' ) : __( 'Phone', 'troop_press' );
						if ( 'Unit' === $c['label'] ) {
							$k = __( 'Unit email (scout + parents)', 'troop_press' );
						} elseif ( $c['label'] && 0 === strpos( $c['label'], 'Parent' ) ) {
							$k = $c['label'] . ' ' . ( 'email' === $c['type'] ? __( 'email', 'troop_press' ) : __( 'phone', 'troop_press' ) );
						}
						$items[ $k ] = isset( $items[ $k ] ) ? $items[ $k ] . ', ' . $c['value'] : $c['value'];
					}
					if ( $person['bsa_synced_at'] ) {
						$items[ __( 'From my.scouting', 'troop_press' ) ] = sprintf( /* translators: %s: date */ __( 'last imported %s', 'troop_press' ), trp_profile_date( get_date_from_gmt( $person['bsa_synced_at'], 'Y-m-d' ) ) );
					}
					// Schools with logos (0.4.58) in place of the typed School, once any is set.
					$school_rows = function_exists( 'trp_school_profile_rows' ) ? trp_school_profile_rows( $person ) : '';
					if ( '' !== $school_rows ) {
						unset( $items[ __( 'School', 'troop_press' ) ] );
					}
					foreach ( $items as $label => $value ) {
						echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
						if ( __( 'Date of birth', 'troop_press' ) === $label || ( '' !== $school_rows && __( 'BSA ID', 'troop_press' ) === $label && ! isset( $items[ __( 'Date of birth', 'troop_press' ) ] ) ) ) {
							echo $school_rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
							$school_rows = '';
						}
					}
					echo $school_rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside; '' once shown.
					// Sign-in, with Invite / Unlink for WordPress admins (includes/invites.php).
					echo '<dt>' . esc_html__( 'TroopPress sign-in', 'troop_press' ) . '</dt><dd>' . trp_invite_status_html( $person ) . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					?>
				</dl>
			</section>

			<?php
			/*
			Old: the rank card was shown for youth only
			( if ( $is_youth ) trp_profile_rank_card( $person, $ranks, $apps ); ),
			and all positions were in one inline "Positions of responsibility"
			card (now trp_profile_positions_card()).
			*/
			if ( $is_youth || $was_youth ) {
				trp_profile_rank_card( $person, $ranks, $apps, $is_youth );
			}

			if ( $was_youth ) {
				trp_profile_positions_card( __( 'Positions of responsibility (as a scout)', 'troop_press' ), $youth_assignments );
				if ( $adult_assignments ) {
					trp_profile_positions_card( __( 'Adult positions', 'troop_press' ), $adult_assignments );
				}
			} else {
				trp_profile_positions_card( __( 'Positions of responsibility', 'troop_press' ), $assignments );
			}
			?>

			<?php trp_profile_training_card( $person ); // admin/profile-training.php. ?>

			<?php trp_profile_awards_card( $person ); // admin/awards.php (0.4.44). ?>

			<?php trp_profile_mbc_card( $person ); // admin/merit-badges.php (0.4.47). ?>

			<?php trp_profile_dues_card( $person ); // admin/dues.php (0.4.54). ?>

			<?php if ( $is_youth || $patrols ) : ?>
				<section class="trp-profile-card">
					<h2><?php esc_html_e( 'Patrols', 'troop_press' ); ?></h2>
					<?php if ( ! $patrols ) : ?>
						<p class="trp-profile-empty"><?php esc_html_e( 'None on record.', 'troop_press' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th><?php esc_html_e( 'Term', 'troop_press' ); ?></th><th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $patrols as $p ) : ?>
								<tr><td><?php echo esc_html( trp_term_label( $p['term_start'] ) ); ?></td><td><?php echo esc_html( $p['name'] . ( $p['section'] ? ' (' . $p['section'] . ')' : '' ) ); ?></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( $apps ) : ?>
				<section class="trp-profile-card">
					<h2><?php esc_html_e( 'POR applications', 'troop_press' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Term', 'troop_press' ); ?></th><th><?php esc_html_e( 'Position', 'troop_press' ); ?></th><th><?php esc_html_e( 'Status', 'troop_press' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $apps as $app ) : ?>
							<tr>
								<td><?php echo esc_html( trp_term_label( $app['term_start'] ) ); ?></td>
								<td><a href="<?php echo esc_url( trp_admin_url( 'applications', array( 'action' => 'edit', 'id' => (int) $app['id'] ) ) ); ?>"><?php echo esc_html( trp_app_position_title( $app['position_id'] ) ); ?></a></td>
								<td><span class="trp-status trp-status-<?php echo esc_attr( $app['status'] ); ?>"><?php echo esc_html( trp_app_status_label( $app['status'] ) ); ?></span></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</section>
			<?php endif; ?>

			<?php
			/**
			 * Add a card to the profile (e.g. attendance). Print a
			 * <section class="trp-profile-card"> with an <h2>.
			 *
			 * @param array $person Roster row.
			 */
			do_action( 'trp_profile_sections', $person );
			?>
		</div>
	</div>
	<?php
}

/**
 * A card listing position assignments.
 *
 * @param string  $title       Card heading.
 * @param array[] $assignments Assignment rows (with patrol_name).
 */
function trp_profile_positions_card( $title, $assignments ) {
	?>
	<section class="trp-profile-card">
		<h2><?php echo esc_html( $title ); ?></h2>
		<?php if ( ! $assignments ) : ?>
			<p class="trp-profile-empty"><?php esc_html_e( 'None on record.', 'troop_press' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Term', 'troop_press' ); ?></th><th><?php esc_html_e( 'Position', 'troop_press' ); ?></th><th><?php esc_html_e( 'Dates / note', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $assignments as $a ) : ?>
					<?php
					$dates   = array();
					$ongoing = trp_position_is_ongoing( $a['position_id'] );
					if ( $ongoing ) {
						// A run (not limited to terms): since when, and until when.
						$since   = trp_profile_date( $a['start_date'] ? $a['start_date'] : $a['term_start'] );
						/* translators: %s: date */
						$dates[] = $a['end_date'] ? $since . ' – ' . trp_profile_date( $a['end_date'] ) : sprintf( __( 'Since %s', 'troop_press' ), $since );
					} elseif ( $a['start_date'] || $a['end_date'] ) {
						$dates[] = ( $a['start_date'] ? trp_profile_date( $a['start_date'] ) : '…' ) . ' – ' . ( $a['end_date'] ? trp_profile_date( $a['end_date'] ) : '…' );
					}
					if ( $a['note'] ) {
						$dates[] = $a['note'];
					}
					?>
					<tr>
						<?php /* <td><?php echo esc_html( trp_term_label( $a['term_start'] ) ); ?></td> */ ?>
						<td><?php echo $ongoing ? trp_admin_render_assignment_term( $a ) : esc_html( trp_term_label( $a['term_start'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
						<td><?php echo esc_html( trp_app_position_title( $a['position_id'] ) . ( $a['patrol_name'] ? ' – ' . $a['patrol_name'] : '' ) ); ?></td>
						<td><?php echo esc_html( $dates ? implode( '; ', $dates ) : '' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Rank card: current rank, history, add/remove rank records.
 *
 * @param array   $person   Roster row.
 * @param array   $ranks    rank number => name (with No Rank).
 * @param array[] $apps     The person's applications (for a rank they reported).
 * @param bool    $is_youth False for an adult who was a scout: no "next rank".
 */
function trp_profile_rank_card( $person, $ranks, $apps, $is_youth = true ) {
	global $wpdb;
	$P  = $wpdb->prefix;
	$id = (int) $person['id'];

	$history = array();
	if ( $person['bsa_id'] ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$history = $wpdb->get_results( $wpdb->prepare( "SELECT rank_level, rank_date FROM {$P}trp_scout_ranks WHERE bsa_id = %d ORDER BY rank_level DESC", $person['bsa_id'] ), ARRAY_A );
	}
	$have = array_map( 'intval', wp_list_pluck( $history, 'rank_level' ) );
	$top  = $have ? max( $have ) : null;
	// Life / Eagle kept on their Eagle Tracker row (no BSA ID, or only an Eagle year), 0.4.45.
	$eagle_ranks = function_exists( 'trp_eagle_board_ranks' ) ? trp_eagle_board_ranks( $id, $have ) : array();
	foreach ( $eagle_ranks as $er ) {
		$top = max( (int) $top, (int) $er['rank_level'] );
	}

	// Next rank and the campouts it needs (trp_ranks.campouts_for_rank).
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$next = $wpdb->get_row( $wpdb->prepare( "SELECT rank_value, rank_name, campouts_for_rank FROM {$P}trp_ranks WHERE rank_value > %d ORDER BY rank_value LIMIT 1", null === $top ? 0 : $top ), ARRAY_A );

	// The rank on their latest application, if nothing is recorded.
	$reported = null;
	foreach ( $apps as $app ) {
		if ( null !== $app['scout_rank'] ) {
			$reported = $app;
			break;
		}
	}
	?>
	<section class="trp-profile-card">
		<h2><?php $is_youth ? esc_html_e( 'Rank', 'troop_press' ) : esc_html_e( 'Rank (as a scout)', 'troop_press' ); ?></h2>

		<?php if ( $eagle_ranks ) : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Rank', 'troop_press' ); ?></th><th><?php esc_html_e( 'Earned', 'troop_press' ); ?></th><th class="trp-profile-noprint"></th></tr></thead>
				<tbody>
				<?php foreach ( $eagle_ranks as $er ) : ?>
					<tr>
						<td><?php echo esc_html( $ranks[ (int) $er['rank_level'] ] ?? '#' . $er['rank_level'] ); ?></td>
						<td><?php echo esc_html( $er['rank_date'] ? trp_profile_date( $er['rank_date'] ) : ( $er['year'] ? (string) $er['year'] : '—' ) ); ?></td>
						<td class="trp-profile-noprint" style="text-align:right">
							<?php if ( current_user_can( TRP_EAGLE_CAP ) ) : ?>
								<a href="<?php echo esc_url( trp_eagle_url( array( 'action' => 'edit', 'id' => (int) $er['eagle_id'] ) ) ); ?>"><?php esc_html_e( 'Eagle Tracker', 'troop_press' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Eagle Tracker', 'troop_press' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php echo esc_html( $person['bsa_id'] ? __( 'Kept on their Eagle Tracker record: it has a year but no board date.', 'troop_press' ) : __( 'Kept on their Eagle Tracker record, because ranks here are recorded by BSA ID and they have none.', 'troop_press' ) ); ?></p>
		<?php endif; ?>

		<?php if ( ! $person['bsa_id'] ) : ?>
			<p class="trp-profile-empty">
				<?php esc_html_e( 'Ranks are recorded by BSA ID.', 'troop_press' ); ?>
				<a href="<?php echo esc_url( trp_profile_edit_url( $id ) ); ?>"><?php esc_html_e( 'Add a BSA ID', 'troop_press' ); ?></a>
			</p>
		<?php else : ?>
			<?php if ( $history ) : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Rank', 'troop_press' ); ?></th><th><?php esc_html_e( 'Earned', 'troop_press' ); ?></th><th class="trp-profile-noprint"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'troop_press' ); ?></span></th></tr></thead>
					<tbody>
					<?php foreach ( $history as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $ranks[ (int) $row['rank_level'] ] ?? '#' . $row['rank_level'] ); ?></td>
							<td><?php echo esc_html( trp_profile_date( $row['rank_date'] ) ); ?></td>
							<td class="trp-profile-noprint" style="text-align:right">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this rank record?', 'troop_press' ) ) ); ?>);">
									<input type="hidden" name="action" value="trp_profile_rank">
									<input type="hidden" name="op" value="delete">
									<input type="hidden" name="roster_id" value="<?php echo (int) $id; ?>">
									<input type="hidden" name="rank" value="<?php echo (int) $row['rank_level']; ?>">
									<?php wp_nonce_field( 'trp_profile_rank_' . $id ); ?>
									<button type="submit" class="button-link trp-profile-remove"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p class="trp-profile-empty">
					<?php
					esc_html_e( 'No ranks recorded yet.', 'troop_press' );
					if ( $reported ) {
						echo ' ' . esc_html(
							sprintf(
								/* translators: 1: rank, 2: term */
								__( 'Reported %1$s on their %2$s application.', 'troop_press' ),
								$ranks[ (int) $reported['scout_rank'] ] ?? '#' . $reported['scout_rank'],
								trp_term_label( $reported['term_start'] )
							)
						);
					}
					?>
				</p>
			<?php endif; ?>

			<?php if ( $next && $is_youth ) : ?>
				<p class="trp-profile-next">
					<?php
					/* translators: %s: rank */
					echo esc_html( sprintf( __( 'Next rank: %s', 'troop_press' ), $next['rank_name'] ) );
					if ( (int) $next['campouts_for_rank'] ) {
						/* translators: %d: number of campouts */
						echo esc_html( ' · ' . sprintf( _n( '%d campout required', '%d campouts required', (int) $next['campouts_for_rank'], 'troop_press' ), (int) $next['campouts_for_rank'] ) );
					}
					?>
				</p>
			<?php endif; ?>

			<?php
			$options = array_diff_key( trp_ranks(), array_flip( $have ) );
			if ( $options ) :
				$preset = $reported && ! $history && isset( $options[ (int) $reported['scout_rank'] ] ) ? $reported : null;
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-profile-addrank trp-profile-noprint">
					<input type="hidden" name="action" value="trp_profile_rank">
					<input type="hidden" name="op" value="add">
					<input type="hidden" name="roster_id" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'trp_profile_rank_' . $id ); ?>
					<label for="trp-profile-rank" class="screen-reader-text"><?php esc_html_e( 'Rank', 'troop_press' ); ?></label>
					<select id="trp-profile-rank" name="rank" required>
						<option value=""><?php esc_html_e( 'Add rank…', 'troop_press' ); ?></option>
						<?php foreach ( $options as $value => $label ) : ?>
							<option value="<?php echo (int) $value; ?>" <?php selected( $preset ? (int) $preset['scout_rank'] : ( $next ? (int) $next['rank_value'] : -1 ), $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="trp-profile-rank-date" class="screen-reader-text"><?php esc_html_e( 'Date earned', 'troop_press' ); ?></label>
					<input type="date" id="trp-profile-rank-date" name="rank_date" required max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( $preset && $preset['rank_date'] ? $preset['rank_date'] : '' ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Add or remove a rank record from the profile.
 */
function trp_profile_handle_rank() {
	global $wpdb;

	$id = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	// if ( ! current_user_can( trp_admin_capability() ) ) {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_profile_rank_' . $id );

	$P      = $wpdb->prefix;
	$bsa_id = $wpdb->get_var( $wpdb->prepare( "SELECT bsa_id FROM {$P}trp_roster WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	$rank   = isset( $_POST['rank'] ) ? sanitize_text_field( wp_unslash( $_POST['rank'] ) ) : '';
	$ranks  = trp_ranks();
	$error  = '';

	if ( ! $bsa_id ) {
		$error = __( 'Add a BSA ID before recording ranks.', 'troop_press' );
	} elseif ( ! isset( $ranks[ $rank ] ) ) {
		$error = __( 'Choose a rank.', 'troop_press' );
	} elseif ( 'add' === $op ) {
		$date = isset( $_POST['rank_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rank_date'] ) ) : '';
		$d    = DateTime::createFromFormat( '!Y-m-d', $date );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $date || $date > current_time( 'Y-m-d' ) ) {
			$error = __( 'Enter the date the rank was earned (not in the future).', 'troop_press' );
		} else {
			$wpdb->replace(
				$P . 'trp_scout_ranks',
				array(
					'bsa_id'     => (int) $bsa_id,
					'rank_level' => (int) $rank,
					'rank_date'  => $date,
				),
				array( '%d', '%d', '%s' )
			);
			trp_admin_flash(
				array(
					array(
						'type' => 'success',
						/* translators: %s: rank */
						'html' => esc_html( sprintf( __( '%s recorded.', 'troop_press' ), $ranks[ $rank ] ) ),
					),
				)
			);
		}
	} elseif ( 'delete' === $op ) {
		$wpdb->delete(
			$P . 'trp_scout_ranks',
			array(
				'bsa_id'     => (int) $bsa_id,
				'rank_level' => (int) $rank,
			),
			array( '%d', '%d' )
		);
		trp_admin_flash(
			array(
				array(
					'type' => 'success',
					/* translators: %s: rank */
					'html' => esc_html( sprintf( __( '%s removed.', 'troop_press' ), $ranks[ $rank ] ) ),
				),
			)
		);
	}

	delete_transient( 'trp_rank_medians' ); // Timeline medians.

	if ( $error ) {
		trp_admin_flash(
			array(
				array(
					'type' => 'error',
					'html' => esc_html( $error ),
				),
			)
		);
	}
	wp_safe_redirect( trp_profile_url( $id ) );
	exit;
}
add_action( 'admin_post_trp_profile_rank', 'trp_profile_handle_rank' );

function trp_profile_styles() {
	?>
	<style>
		.trp-profile { max-width: 1200px; }
		.trp-profile-back { margin: 4px 0 0; }
		.trp-profile-sub { margin: 4px 0 16px; color: #50575e; font-size: 14px; }
		.trp-profile-status { display: inline-block; margin-left: 8px; padding: 1px 8px; border-radius: 10px; font-size: 12px; background: #e7f5ea; color: #00632a; }
		.trp-profile-status-inactive { background: #f0f0f1; color: #50575e; }
		.trp-profile-status-alumni { background: #f0f6fc; color: #2271b1; }
		.trp-profile-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
		.trp-profile-stats > div { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 10px 14px; }
		.trp-profile-stats span { display: block; color: #646970; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
		.trp-profile-stats strong { display: block; font-size: 18px; line-height: 1.4; margin-top: 2px; }
		.trp-profile-stats small { color: #646970; }
		.trp-profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 16px; align-items: start; }
		.trp-profile-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 4px 16px 16px; }
		.trp-profile-card h2 { font-size: 15px; margin: 12px 0 10px; }
		.trp-profile-dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 16px; margin: 0; }
		.trp-profile-dl dt { color: #646970; }
		.trp-profile-dl dd { margin: 0; }
		.trp-profile-empty { color: #646970; margin: 0; }
		.trp-profile-timeline { margin-bottom: 16px; }
		.trp-profile-tl-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
		.trp-profile-tl-name { font-weight: 600; color: #50575e; text-align: right; }
		.trp-profile-next { color: #50575e; margin: 10px 0 0; }
		.trp-profile-addrank { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
		.trp-profile-remove { color: #b32d2e !important; }
		.trp-profile-card .widefat td, .trp-profile-card .widefat th { padding: 6px 8px; }
		@media (max-width: 782px) { .trp-profile-grid { grid-template-columns: 1fr; } }
		@media print {
			#adminmenumain, #wpadminbar, #wpfooter, .notice, .page-title-action, .trp-profile-back, .trp-profile-noprint { display: none !important; }
			#wpcontent { margin-left: 0 !important; padding: 0 !important; }
			html.wp-toolbar { padding-top: 0 !important; }
			.trp-profile-card, .trp-profile-stats > div { break-inside: avoid; }
			/* Print / PDF of just the timeline (0.4.44): the body gets trp-print-tl while printing. */
			.trp-print-tl .trp-profile > *:not(.trp-profile-timeline), .trp-print-tl #screen-meta, .trp-print-tl #screen-meta-links { display: none !important; }
			.trp-print-tl .trp-profile-timeline { margin: 0; border: 0; box-shadow: none; padding: 0; }
		}
		@media screen {
			.trp-profile-timeline { position: relative; }
			.trp-tl-export { position: absolute; top: 12px; right: 16px; margin: 0; display: flex; gap: 4px; }
			.trp-profile-timeline .trp-profile-tl-head { padding-right: 190px; }
		}
		@media screen and (max-width: 600px) { .trp-tl-export { position: static; margin: 0 0 8px; } .trp-profile-timeline .trp-profile-tl-head { padding-right: 0; } }
	</style>
	<?php
}
