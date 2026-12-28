<?php
/**
 * Profile: the Training card (0.4.43). Courses that expire come first
 * (current ones soonest first, then expired), then the rest by code.
 * Roster editors can add a course (any code, e.g. a Red Cross CPR card) and
 * remove a row. Rows added here have source 'manual'.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param array $person Roster row.
 */
function trp_profile_training_card( $person ) {
	$id   = (int) $person['id'];
	$bsa  = (int) $person['bsa_id'];
	$all  = trp_tr_for_person( $bsa );
	$edit = trp_can( 'roster', 'edit' );
	$soon = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +90 days' ) );
	$src  = array(
		'training' => __( 'Training report', 'troop_press' ),
		'msr'      => __( 'Roster Report', 'troop_press' ),
		'manual'   => __( 'Added by hand', 'troop_press' ),
	);
	if ( ! $bsa && ! $edit ) {
		return;
	}
	?>
	<section class="trp-profile-card trp-profile-training">
		<h2><?php esc_html_e( 'Training', 'troop_press' ); ?></h2>
		<?php if ( ! $bsa ) : ?>
			<p class="trp-profile-empty">
				<?php esc_html_e( 'Training is recorded by BSA ID.', 'troop_press' ); ?>
				<a href="<?php echo esc_url( trp_profile_edit_url( $id ) ); ?>"><?php esc_html_e( 'Add a BSA ID', 'troop_press' ); ?></a>
			</p>
		</section>
			<?php
			return;
		endif;
		?>

		<?php if ( ! $all['expiring'] && ! $all['other'] ) : ?>
			<p class="trp-profile-empty"><?php esc_html_e( 'None on record.', 'troop_press' ); ?></p>
		<?php endif; ?>

		<?php
		foreach ( array( 'expiring', 'other' ) as $group ) :
			if ( ! $all[ $group ] ) {
				continue;
			}
			?>
			<table class="widefat striped" style="margin-bottom:10px">
				<thead><tr>
					<th><?php esc_html_e( 'Course', 'troop_press' ); ?></th>
					<?php if ( 'expiring' === $group ) : ?>
						<th><?php esc_html_e( 'Expires', 'troop_press' ); ?></th>
					<?php else : ?>
						<th><?php esc_html_e( 'Completed', 'troop_press' ); ?></th>
					<?php endif; ?>
					<th class="trp-profile-noprint"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'troop_press' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $all[ $group ] as $r ) : ?>
					<?php
					$name = 0 === strpos( $r['name'], $r['code'] ) ? $r['name'] : $r['code'] . ' ' . $r['name'];
					$tag  = '';
					if ( 'expiring' === $group ) {
						if ( ! $r['current'] ) {
							$tag = $r['latest'] ? __( 'Expired', 'troop_press' ) : __( 'Renewed', 'troop_press' );
						} elseif ( $r['expires_on'] && $r['expires_on'] <= $soon ) {
							$tag = __( 'Expires soon', 'troop_press' );
						}
					}
					?>
					<tr class="<?php echo $r['current'] ? '' : 'trp-tr-old'; ?>">
						<td>
							<?php
							echo $r['icon'] ? trp_tr_icon( $r['icon'], $r['name'] ) . ' ' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
							echo esc_html( $name );
							if ( $r['certificate_url'] ) {
								echo ' · <a href="' . esc_url( $r['certificate_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Certificate', 'troop_press' ) . '</a>';
							}
							?>
							<?php if ( $tag ) : ?>
								<span class="trp-tr-tag<?php echo $r['current'] ? ' is-soon' : ''; ?>"><?php echo esc_html( $tag ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php
							if ( 'expiring' === $group ) {
								echo esc_html( $r['expires_on'] ? trp_profile_date( $r['expires_on'] ) : '—' );
								if ( $r['completed_on'] ) {
									/* translators: %s: date */
									echo '<br><small>' . esc_html( sprintf( __( 'completed %s', 'troop_press' ), trp_profile_date( $r['completed_on'] ) ) ) . '</small>';
								}
							} else {
								echo esc_html( $r['completed_on'] ? trp_profile_date( $r['completed_on'] ) : '—' );
							}
							?>
						</td>
						<td class="trp-profile-noprint" style="text-align:right;white-space:nowrap">
							<small title="<?php esc_attr_e( 'Where this came from', 'troop_press' ); ?>"><?php echo esc_html( $src[ $r['source'] ] ?? $r['source'] ); ?></small>
							<?php if ( $edit ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this training record?', 'troop_press' ) ) ); ?>);">
									<input type="hidden" name="action" value="trp_profile_training">
									<input type="hidden" name="op" value="delete">
									<input type="hidden" name="roster_id" value="<?php echo (int) $id; ?>">
									<input type="hidden" name="row" value="<?php echo (int) $r['id']; ?>">
									<?php wp_nonce_field( 'trp_profile_training_' . $id ); ?>
									· <button type="submit" class="button-link trp-profile-remove"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<?php if ( $edit ) : ?>
			<details class="trp-profile-noprint">
				<summary><?php esc_html_e( 'Add training', 'troop_press' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-profile-addrank">
					<input type="hidden" name="action" value="trp_profile_training">
					<input type="hidden" name="op" value="add">
					<input type="hidden" name="roster_id" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'trp_profile_training_' . $id ); ?>
					<label><?php esc_html_e( 'Course', 'troop_press' ); ?><br>
						<input type="text" name="code" list="trp-tr-codes-<?php echo (int) $id; ?>" required maxlength="30" placeholder="SCO_800" style="width:9em">
					</label>
					<datalist id="trp-tr-codes-<?php echo (int) $id; ?>">
						<?php foreach ( trp_tr_courses() as $code => $c ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $c['name'] ); ?></option>
						<?php endforeach; ?>
					</datalist>
					<label><?php esc_html_e( 'Name (for a new course)', 'troop_press' ); ?><br>
						<input type="text" name="name" maxlength="200" placeholder="<?php esc_attr_e( 'e.g. Red Cross CPR/AED', 'troop_press' ); ?>">
					</label>
					<label><?php esc_html_e( 'Completed', 'troop_press' ); ?><br>
						<input type="date" name="completed_on" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
					</label>
					<label><?php esc_html_e( 'Expires', 'troop_press' ); ?><br>
						<input type="date" name="expires_on">
					</label>
					<label><?php esc_html_e( 'Certificate link', 'troop_press' ); ?><br>
						<input type="url" name="certificate_url" maxlength="255" placeholder="https://">
					</label>
					<span><br><button type="submit" class="button"><?php esc_html_e( 'Add', 'troop_press' ); ?></button></span>
				</form>
				<p class="description"><?php esc_html_e( 'Courses added here are kept when training is imported. Leave Expires blank for a course that does not expire.', 'troop_press' ); ?></p>
			</details>
		<?php endif; ?>
	</section>
	<style>
		.trp-profile-training .trp-tr-ico { color: #2271b1; vertical-align: -3px; }
		.trp-profile-training .trp-tr-old td { color: #787c82; }
		.trp-tr-tag { display: inline-block; margin-left: 6px; padding: 0 6px; border-radius: 3px; font-size: 11px; background: #f0d2d2; color: #8a1f1f; }
		.trp-tr-tag.is-soon { background: #fcf0d0; color: #7a5300; }
		.trp-profile-training .trp-profile-addrank label { font-size: 12px; }
	</style>
	<?php
}

/**
 * Add or remove a training row from the profile.
 */
function trp_profile_handle_training() {
	global $wpdb;
	$id = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_profile_training_' . $id );

	$bsa   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT bsa_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	$flash = function ( $type, $text ) {
		trp_admin_flash(
			array(
				array(
					'type' => $type,
					'html' => esc_html( $text ),
				),
			)
		);
	};
	$date  = function ( $key ) {
		$v = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$d = DateTime::createFromFormat( '!Y-m-d', $v );
		return $d && $d->format( 'Y-m-d' ) === $v ? $v : ( '' === $v ? null : false );
	};

	if ( ! $bsa ) {
		$flash( 'error', __( 'Add a BSA ID before recording training.', 'troop_press' ) );
	} elseif ( 'add' === $op ) {
		$code      = trp_tr_clean_code( isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '' );
		$name      = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$completed = $date( 'completed_on' );
		$expires   = $date( 'expires_on' );
		$cert      = isset( $_POST['certificate_url'] ) ? esc_url_raw( wp_unslash( $_POST['certificate_url'] ) ) : '';
		if ( '' === $code ) {
			$flash( 'error', __( 'Enter a course code (letters, numbers, _ or -).', 'troop_press' ) );
		} elseif ( false === $completed || false === $expires || ( $completed && $completed > current_time( 'Y-m-d' ) ) ) {
			$flash( 'error', __( 'Check the dates (completed cannot be in the future).', 'troop_press' ) );
		} else {
			$known = isset( trp_tr_courses()[ $code ] );
			if ( ! $known || '' !== $name ) {
				trp_tr_save_course( $code, '' !== $name ? $name : $code, (bool) $expires, $known ? (bool) trp_tr_courses()[ $code ]['is_bsa'] : false );
			}
			$r = trp_tr_add( $bsa, $code, $expires, $completed, 'manual', $cert ? $cert : null );
			if ( 'error' === $r ) {
				$flash( 'error', __( 'The training could not be saved.', 'troop_press' ) );
			} elseif ( 'same' === $r ) {
				/* translators: %s: course */
				$flash( 'warning', sprintf( __( '%s with that expiry is already recorded.', 'troop_press' ), trp_tr_course_name( $code ) ) );
			} else {
				/* translators: %s: course */
				$flash( 'success', sprintf( __( '%s recorded.', 'troop_press' ), trp_tr_course_name( $code ) ) );
			}
		}
	} elseif ( 'delete' === $op ) {
		$row = isset( $_POST['row'] ) ? absint( $_POST['row'] ) : 0;
		if ( $wpdb->delete( trp_tr_table(), array( 'id' => $row, 'bsa_id' => $bsa ), array( '%d', '%d' ) ) ) {
			$flash( 'success', __( 'Training record removed.', 'troop_press' ) );
		}
	}

	wp_safe_redirect( trp_profile_url( $id ) );
	exit;
}
add_action( 'admin_post_trp_profile_training', 'trp_profile_handle_training' );
