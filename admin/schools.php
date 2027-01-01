<?php
/**
 * TroopPress > Schools (0.4.58): the schools list (logos dropped, pasted or
 * chosen on a row), add / edit / merge, and school names from renewals and
 * the roster that still need adding or matching (includes/schools.php).
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TRP_SCHOOL_PAGE' ) ) {
	define( 'TRP_SCHOOL_PAGE', 'trp-schools' );
}

function trp_school_admin_menu() {
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Schools', 'troop_press' ), __( 'Schools', 'troop_press' ), trp_cap( 'roster' ), TRP_SCHOOL_PAGE, 'trp_school_render_page' );
}
add_action( 'admin_menu', 'trp_school_admin_menu', 20 );

/**
 * @param array $args Query args.
 * @return string
 */
function trp_school_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_SCHOOL_PAGE ) );
}

/**
 * Back to the page with a message.
 *
 * @param string $text Message.
 * @param string $type success|error|warning.
 * @param array  $args Query args.
 */
function trp_school_back( $text, $type = 'success', $args = array() ) {
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( $text ),
			),
		)
	);
	wp_safe_redirect( trp_school_url( $args ) );
	exit;
}

function trp_school_require_edit() {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
}

/**
 * The school fields from a form.
 *
 * @return array
 */
function trp_school_posted() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- each handler checks its nonce first.
	$t = function ( $k, $max ) {
		$v = isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
		return '' === $v ? null : mb_substr( $v, 0, $max );
	};
	$levels = isset( $_POST['levels'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['levels'] ) ) : array();
	$out    = array(
		'name'          => (string) $t( 'name', 150 ),
		'abbreviation'  => $t( 'abbreviation', 30 ),
		'city'          => $t( 'city', 100 ),
		'state'         => $t( 'state', 50 ),
		'is_elementary' => in_array( 'elementary', $levels, true ) ? 1 : 0,
		'is_middle'     => in_array( 'middle', $levels, true ) ? 1 : 0,
		'is_high'       => in_array( 'high', $levels, true ) ? 1 : 0,
	);
	if ( isset( $_POST['aliases'] ) ) {
		$list           = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( wp_unslash( $_POST['aliases'] ) ) ) ) );
		$out['aliases'] = $list ? implode( "\n", array_unique( $list ) ) : null;
	}
	// phpcs:enable
	return $out;
}

/**
 * Add a school.
 *
 * @param array $data Fields.
 * @return int|WP_Error
 */
function trp_school_insert( $data ) {
	global $wpdb;
	if ( '' === $data['name'] ) {
		return new WP_Error( 'school', __( 'Please give the school a name.', 'troop_press' ) );
	}
	if ( trp_school_find( $data['name'] ) ) {
		return new WP_Error( 'school', __( 'There is already a school with that name (or spelling).', 'troop_press' ) );
	}
	$now = current_time( 'mysql', true );
	$wpdb->insert( trp_schools_table(), $data + array( 'created_at' => $now, 'updated_at' => $now ) );
	trp_schools( true );
	return (int) $wpdb->insert_id;
}

/** Add or save a school from the form. */
function trp_school_handle_save() {
	global $wpdb;
	trp_school_require_edit();
	check_admin_referer( 'trp_school_save' );
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$data = trp_school_posted();
	if ( ! $id ) {
		$new = trp_school_insert( $data );
		if ( is_wp_error( $new ) ) {
			trp_school_back( $new->get_error_message(), 'error' );
		}
		$linked = trp_school_link_roster() + trp_school_retry_unmatched();
		/* translators: 1: school, 2: scouts linked */
		trp_school_back( sprintf( __( '%1$s added. %2$d scouts linked to it from what was typed.', 'troop_press' ), $data['name'], $linked ) );
	}
	if ( ! trp_school( $id ) ) {
		trp_school_back( __( 'School not found.', 'troop_press' ), 'error' );
	}
	if ( '' === $data['name'] ) {
		trp_school_back( __( 'Please give the school a name.', 'troop_press' ), 'error', array( 'edit' => $id ) );
	}
	$clash = trp_school_find( $data['name'] );
	if ( $clash && $clash !== $id ) {
		trp_school_back( __( 'Another school already has that name (or spelling).', 'troop_press' ), 'error', array( 'edit' => $id ) );
	}
	$wpdb->update( trp_schools_table(), $data + array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
	trp_schools( true );
	$linked = trp_school_link_roster() + trp_school_retry_unmatched();
	/* translators: 1: school, 2: scouts linked */
	trp_school_back( $linked ? sprintf( __( '%1$s saved. %2$d more scouts linked from what was typed.', 'troop_press' ), $data['name'], $linked ) : sprintf( __( '%s saved.', 'troop_press' ), $data['name'] ) );
}
add_action( 'admin_post_trp_school_save', 'trp_school_handle_save' );

/** Delete a school, or merge it into another. */
function trp_school_handle_delete() {
	global $wpdb;
	trp_school_require_edit();
	check_admin_referer( 'trp_school_delete' );
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$into = isset( $_POST['into'] ) ? absint( $_POST['into'] ) : 0;
	$s    = trp_school( $id );
	if ( ! $s ) {
		trp_school_back( __( 'School not found.', 'troop_press' ), 'error' );
	}
	$R     = $wpdb->prefix . 'trp_roster';
	$using = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$R} WHERE elementary_school_id = %d OR middle_school_id = %d OR high_school_id = %d", $id, $id, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $into && $into !== $id && trp_school( $into ) ) {
		foreach ( array_keys( trp_school_levels() ) as $l ) {
			$col = trp_school_column( $l );
			$wpdb->query( $wpdb->prepare( "UPDATE {$R} SET {$col} = %d WHERE {$col} = %d", $into, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		// Its name and spellings now mean the other school (freed from this one first).
		$wpdb->update( trp_schools_table(), array( 'name' => '#' . $id, 'abbreviation' => null, 'aliases' => null ), array( 'id' => $id ) );
		trp_schools( true );
		foreach ( array_merge( array( $s['name'], $s['abbreviation'] ), preg_split( '/\r\n|\r|\n/', (string) $s['aliases'] ) ) as $n ) {
			if ( '' !== trim( (string) $n ) ) {
				trp_school_add_alias( $into, $n );
			}
		}
	} elseif ( $using ) {
		/* translators: %d: scouts */
		trp_school_back( sprintf( __( '%d scouts have this school. Choose a school to merge it into.', 'troop_press' ), $using ), 'error', array( 'edit' => $id ) );
	}
	if ( $s['logo_id'] && trp_school_logo_is_ours( (int) $s['logo_id'], $id ) ) {
		wp_delete_attachment( (int) $s['logo_id'], true );
	}
	$wpdb->delete( trp_schools_table(), array( 'id' => $id ) );
	trp_schools( true );
	/* translators: 1: school, 2: other school */
	trp_school_back( $into ? sprintf( __( '%1$s merged into %2$s.', 'troop_press' ), $s['name'], trp_school( $into )['name'] ) : sprintf( __( '%s deleted.', 'troop_press' ), $s['name'] ) );
}
add_action( 'admin_post_trp_school_delete', 'trp_school_handle_delete' );

/** A name from renewals or the roster: add it as a school, match it, or ignore it. */
function trp_school_handle_resolve() {
	global $wpdb;
	trp_school_require_edit();
	check_admin_referer( 'trp_school_resolve' );
	$do   = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	$text = isset( $_POST['text'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['text'] ) ) ) : '';
	if ( '' === $text ) {
		trp_school_back( __( 'Nothing to do.', 'troop_press' ), 'warning' );
	}
	if ( 'ignore' === $do ) {
		$n = 0;
		foreach ( trp_school_unmatched() as $key => $g ) {
			if ( trp_school_key( $text ) === $key ) {
				foreach ( $g['rows'] as $r ) {
					$n += (int) $wpdb->update( trp_dues_table(), array( 'school_done' => 'ignored' ), array( 'id' => $r['id'] ) );
				}
			}
		}
		/* translators: %s: typed name */
		trp_school_back( sprintf( __( '"%s" ignored on those renewals.', 'troop_press' ), $text ) );
	}
	if ( 'add' === $do ) {
		$data = trp_school_posted();
		if ( '' === $data['name'] ) {
			$data['name'] = mb_substr( $text, 0, 150 );
		}
		$sid = trp_school_insert( $data );
		if ( is_wp_error( $sid ) ) {
			trp_school_back( $sid->get_error_message(), 'error' );
		}
	} else {
		$sid = isset( $_POST['school'] ) ? absint( $_POST['school'] ) : 0;
		if ( ! trp_school( $sid ) ) {
			trp_school_back( __( 'Choose a school to match it to.', 'troop_press' ), 'error' );
		}
	}
	trp_school_add_alias( $sid, $text ); // So the same spelling matches next time.
	$n = trp_school_retry_unmatched() + trp_school_link_roster();
	/* translators: 1: typed name, 2: school, 3: scouts */
	trp_school_back( sprintf( _n( '"%1$s" is now %2$s. %3$d scout linked.', '"%1$s" is now %2$s. %3$d scouts linked.', $n, 'troop_press' ), $text, trp_school( $sid )['name'], $n ) );
}
add_action( 'admin_post_trp_school_resolve', 'trp_school_handle_resolve' );

/** Logo dropped, pasted or chosen on the list (admin-ajax trp_school_logo). */
function trp_school_ajax_logo() {
	check_ajax_referer( 'trp_school_logo' );
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'troop_press' ) ), 403 );
	}
	$id = isset( $_POST['school'] ) ? absint( $_POST['school'] ) : 0;
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by trp_school_save_logo() and wp_handle_upload().
	$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
	if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		wp_send_json_error( array( 'message' => __( 'The logo did not arrive. Please try again.', 'troop_press' ) ) );
	}
	$att = trp_school_save_logo( $id, $file );
	if ( is_wp_error( $att ) ) {
		wp_send_json_error( array( 'message' => $att->get_error_message() ) );
	}
	wp_send_json_success(
		array(
			'html' => trp_school_logo( trp_school( $id ), 36 ),
			'file' => wp_basename( (string) get_attached_file( $att ) ),
		)
	);
}
add_action( 'wp_ajax_trp_school_logo', 'trp_school_ajax_logo' );

/* ----- Page ----- */

/**
 * Level checkboxes.
 *
 * @param array $s    School (or guesses: is_elementary...).
 * @param bool  $edit Can edit.
 */
function trp_school_level_boxes( $s, $edit ) {
	foreach ( trp_school_levels() as $k => $label ) {
		echo '<label class="trp-sc-lv"><input type="checkbox" name="levels[]" value="' . esc_attr( $k ) . '" ' . checked( ! empty( $s[ 'is_' . $k ] ), true, false ) . disabled( ! $edit, true, false ) . '> ' . esc_html( $label ) . '</label> ';
	}
}

/**
 * Levels a group of renewals suggests, from their grades.
 *
 * @param array $grades Grades.
 * @return array is_* => 1
 */
function trp_school_guess_levels( $grades ) {
	$out = array();
	foreach ( array_filter( $grades, 'is_numeric' ) as $g ) {
		$out[ 'is_' . ( $g >= 9 ? 'high' : ( $g >= 6 ? 'middle' : 'elementary' ) ) ] = 1;
	}
	return $out;
}

/**
 * One "add or match" row.
 *
 * @param string $text   The name.
 * @param string $who    Scouts (escaped HTML).
 * @param array  $guess  Level guesses.
 * @param bool   $ignore Offer Ignore (renewals).
 * @param bool   $edit   Can edit.
 */
function trp_school_resolve_row( $text, $who, $guess, $ignore, $edit ) {
	$opts = trp_school_options_all();
	?>
	<tr>
		<td><strong><?php echo esc_html( '' !== $text ? $text : '—' ); ?></strong><div class="trp-sc-muted"><?php echo $who; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by caller. ?></div></td>
		<td>
			<?php if ( $edit ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-sc-resolve">
					<input type="hidden" name="action" value="trp_school_resolve">
					<input type="hidden" name="text" value="<?php echo esc_attr( $text ); ?>">
					<?php wp_nonce_field( 'trp_school_resolve' ); ?>
					<div>
						<input type="text" name="name" value="<?php echo esc_attr( $text ); ?>" maxlength="150" placeholder="<?php esc_attr_e( 'School name', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'School name', 'troop_press' ); ?>">
						<input type="text" name="abbreviation" maxlength="30" class="small-text" placeholder="<?php esc_attr_e( 'Abbr.', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'Abbreviation', 'troop_press' ); ?>">
						<?php trp_school_level_boxes( $guess, true ); ?>
						<button type="submit" name="do" value="add" class="button button-primary"><?php esc_html_e( 'Add as a new school', 'troop_press' ); ?></button>
					</div>
					<?php if ( $opts ) : ?>
						<div>
							<?php esc_html_e( 'or it means', 'troop_press' ); ?>
							<select name="school" aria-label="<?php esc_attr_e( 'School it means', 'troop_press' ); ?>">
								<option value=""><?php esc_html_e( '— choose —', 'troop_press' ); ?></option>
								<?php foreach ( $opts as $id => $n ) : ?>
									<option value="<?php echo (int) $id; ?>"><?php echo esc_html( $n ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" name="do" value="match" class="button"><?php esc_html_e( 'Match', 'troop_press' ); ?></button>
							<?php if ( $ignore ) : ?>
								<button type="submit" name="do" value="ignore" class="button-link"><?php esc_html_e( 'Ignore', 'troop_press' ); ?></button>
							<?php endif; ?>
						</div>
					<?php elseif ( $ignore ) : ?>
						<button type="submit" name="do" value="ignore" class="button-link"><?php esc_html_e( 'Ignore', 'troop_press' ); ?></button>
					<?php endif; ?>
				</form>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

function trp_school_render_page() {
	global $wpdb;
	if ( ! trp_can( 'roster', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$edit = trp_can( 'roster', 'edit' );
	if ( function_exists( 'trp_dues_sync' ) ) {
		trp_dues_sync(); // New renewals, and their schools.
	}
	trp_school_sync_renewals(); // Renewals matched before schools existed.
	$schools = trp_schools();
	$levels  = trp_school_levels();
	$R       = $wpdb->prefix . 'trp_roster';
	$counts  = array();
	foreach ( array_keys( $levels ) as $l ) {
		$col = trp_school_column( $l );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT {$col} AS sid, COUNT(*) AS n FROM {$R} WHERE {$col} IS NOT NULL AND member_type = 'youth' AND status = 'active' GROUP BY {$col}", ARRAY_A ) as $c ) {
			$counts[ (int) $c['sid'] ] = ( $counts[ (int) $c['sid'] ] ?? 0 ) + (int) $c['n'];
		}
	}
	$editing   = isset( $_GET['edit'] ) ? trp_school( absint( $_GET['edit'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$unmatched = trp_school_unmatched();
	$typed     = trp_school_roster_unlinked();
	$unit      = trim( trp_get_setting( 'city' ) . ( trp_get_setting( 'state' ) ? ', ' . trp_get_setting( 'state' ) : '' ), ', ' );
	?>
	<div class="wrap trp-sc">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Schools', 'troop_press' ); ?></h1>
		<?php if ( $edit && ! $editing ) : ?>
			<a href="#trp-sc-form" class="page-title-action"><?php esc_html_e( 'Add school', 'troop_press' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php trp_admin_render_notices(); ?>
		<p class="description"><?php esc_html_e( 'Each scout has an elementary, middle and high school, filled in from renewals (by their grade: 6th–8th middle, 9th–12th high) or on their roster record. Forms list these schools in any select field with the class trp-school (trp-school-middle or trp-school-high for one level; add trp-school-other for an "Other" choice).', 'troop_press' ); ?></p>

		<?php if ( $unmatched ) : ?>
			<h2><?php esc_html_e( 'Schools from renewals to add or match', 'troop_press' ); ?> <span class="trp-sc-count"><?php echo (int) count( $unmatched ); ?></span></h2>
			<p class="description"><?php esc_html_e( 'These renewals name a school that isn\'t on the list. Add it, or say which school it means: the spelling is remembered, so it matches next time.', 'troop_press' ); ?></p>
			<table class="widefat striped trp-sc-table"><tbody>
				<?php foreach ( $unmatched as $g ) : ?>
					<?php
					$who = implode(
						', ',
						array_map(
							function ( $r ) {
								return esc_html( $r['name'] . ( $r['grade'] ? ' (' . $r['grade'] . trp_school_ordinal_suffix( $r['grade'] ) . ')' : '' ) );
							},
							$g['rows']
						)
					);
					trp_school_resolve_row( $g['text'], $who, trp_school_guess_levels( wp_list_pluck( $g['rows'], 'grade' ) ), true, $edit );
					?>
				<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>

		<?php if ( $typed ) : ?>
			<details class="trp-sc-typed" <?php echo $schools ? '' : 'open'; ?>>
				<summary><strong><?php esc_html_e( 'School names typed on the roster', 'troop_press' ); ?></strong> <span class="trp-sc-count"><?php echo (int) count( $typed ); ?></span> <span class="trp-sc-muted"><?php esc_html_e( 'scouts not linked to a school yet', 'troop_press' ); ?></span></summary>
				<p class="description"><?php esc_html_e( 'Add each as a school (or match it to one) to link those scouts; which slot they go in follows their graduation year.', 'troop_press' ); ?></p>
				<table class="widefat striped trp-sc-table"><tbody>
					<?php
					foreach ( $typed as $g ) {
						/* translators: %d: scouts */
						trp_school_resolve_row( $g['text'], esc_html( sprintf( _n( '%d scout', '%d scouts', count( $g['ids'] ), 'troop_press' ), count( $g['ids'] ) ) ), array(), false, $edit );
					}
					?>
				</tbody></table>
			</details>
		<?php endif; ?>

		<h2><?php esc_html_e( 'All schools', 'troop_press' ); ?> <span class="trp-sc-count"><?php echo (int) count( $schools ); ?></span></h2>
		<?php if ( $edit && $schools ) : ?>
			<p class="description">
				<?php
				/* translators: %s: folder */
				echo esc_html( sprintf( __( 'Logos: drop an image on a school\'s row, click its logo to choose a file, or click the row and paste (Ctrl+V). Saved in uploads/%s, named after the school.', 'troop_press' ), trp_school_logo_folder() ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( ! $schools ) : ?>
			<p><?php esc_html_e( 'No schools yet. Add them below, or from the names above.', 'troop_press' ); ?></p>
		<?php else : ?>
			<input type="file" id="trp-sc-file" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
			<table class="widefat striped trp-sc-list<?php echo $edit ? ' is-droppable' : ''; ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( $edit ? wp_create_nonce( 'trp_school_logo' ) : '' ); ?>">
				<thead><tr>
					<th class="trp-sc-logocol"><?php esc_html_e( 'Logo', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'School', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Where', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Levels', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Active scouts', 'troop_press' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $schools as $id => $s ) : ?>
					<tr data-school="<?php echo (int) $id; ?>">
						<td class="trp-sc-logocol"><span class="trp-sc-logo" title="<?php esc_attr_e( 'Click to choose a logo, or drop / paste one', 'troop_press' ); ?>"><?php echo trp_school_logo( $s, 36 ) ?: '<span class="trp-sc-nologo dashicons dashicons-format-image"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></span></td>
						<td class="trp-sc-name"><strong><?php echo esc_html( $s['name'] ); ?></strong><?php echo '' !== (string) $s['abbreviation'] ? ' <span class="trp-sc-muted">' . esc_html( $s['abbreviation'] ) . '</span>' : ''; ?>
							<?php if ( '' !== trim( (string) $s['aliases'] ) ) : ?>
								<div class="trp-sc-muted"><?php echo esc_html( __( 'Also:', 'troop_press' ) . ' ' . implode( ' · ', array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $s['aliases'] ) ) ) ) ); ?></div>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( trp_school_place( $s ) ); ?><?php echo '' === trim( (string) $s['city'] ) ? ' <span class="trp-sc-muted">' . esc_html__( '(unit)', 'troop_press' ) . '</span>' : ''; ?></td>
						<td><?php echo esc_html( implode( ', ', array_intersect_key( $levels, array_filter( array( 'elementary' => $s['is_elementary'], 'middle' => $s['is_middle'], 'high' => $s['is_high'] ) ) ) ) ?: '—' ); ?></td>
						<td class="num"><?php echo (int) ( $counts[ $id ] ?? 0 ); ?></td>
						<td><?php if ( $edit ) : ?><a href="<?php echo esc_url( trp_school_url( array( 'edit' => $id ) ) ); ?>#trp-sc-form"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $edit ) : ?>
			<?php $f = $editing ? $editing : array( 'id' => 0, 'name' => '', 'abbreviation' => '', 'city' => '', 'state' => '', 'is_elementary' => 0, 'is_middle' => 0, 'is_high' => 0, 'aliases' => '' ); ?>
			<h2 id="trp-sc-form"><?php echo $editing ? esc_html( sprintf( /* translators: %s: school */ __( 'Edit %s', 'troop_press' ), $editing['name'] ) ) : esc_html__( 'Add a school', 'troop_press' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-sc-box">
				<input type="hidden" name="action" value="trp_school_save">
				<input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
				<?php wp_nonce_field( 'trp_school_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th><label for="trp-sc-name"><?php esc_html_e( 'Name', 'troop_press' ); ?></label></th><td><input type="text" id="trp-sc-name" name="name" value="<?php echo esc_attr( $f['name'] ); ?>" class="regular-text" maxlength="150" required></td></tr>
					<tr><th><label for="trp-sc-abbr"><?php esc_html_e( 'Abbreviation', 'troop_press' ); ?></label></th><td><input type="text" id="trp-sc-abbr" name="abbreviation" value="<?php echo esc_attr( (string) $f['abbreviation'] ); ?>" maxlength="30"> <span class="description"><?php esc_html_e( 'Shown where space is tight, e.g. on placement board cards.', 'troop_press' ); ?></span></td></tr>
					<tr><th><label for="trp-sc-city"><?php esc_html_e( 'City, state', 'troop_press' ); ?></label></th><td><input type="text" id="trp-sc-city" name="city" value="<?php echo esc_attr( (string) $f['city'] ); ?>" maxlength="100" placeholder="<?php echo esc_attr( trp_get_setting( 'city' ) ); ?>"> <input type="text" name="state" value="<?php echo esc_attr( (string) $f['state'] ); ?>" maxlength="50" class="small-text" placeholder="<?php echo esc_attr( trp_get_setting( 'state' ) ); ?>" aria-label="<?php esc_attr_e( 'State', 'troop_press' ); ?>">
						<?php /* translators: %s: unit city and state */ ?>
						<p class="description"><?php echo esc_html( sprintf( __( 'Only for schools outside %s; blank means the unit\'s city and state.', 'troop_press' ), '' !== $unit ? $unit : __( 'your area', 'troop_press' ) ) ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Levels', 'troop_press' ); ?></th><td><?php trp_school_level_boxes( $f, true ); ?><p class="description"><?php esc_html_e( 'Tick both Middle and High for a 6–12 school: the scout\'s grade decides which slot it fills.', 'troop_press' ); ?></p></td></tr>
					<tr><th><label for="trp-sc-aliases"><?php esc_html_e( 'Other spellings', 'troop_press' ); ?></label></th><td><textarea id="trp-sc-aliases" name="aliases" rows="3" class="regular-text"><?php echo esc_textarea( (string) $f['aliases'] ); ?></textarea><p class="description"><?php esc_html_e( 'One per line. What families type that means this school (matched ignoring case and punctuation).', 'troop_press' ); ?></p></td></tr>
				</table>
				<?php submit_button( $editing ? __( 'Save school', 'troop_press' ) : __( 'Add school', 'troop_press' ), 'primary', '', false ); ?>
				<?php if ( $editing ) : ?>
					<a href="<?php echo esc_url( trp_school_url() ); ?>" class="button"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></a>
				<?php endif; ?>
			</form>
			<?php if ( $editing ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-sc-box trp-sc-danger" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this school? Scouts with it move to the school you chose (if any).', 'troop_press' ) ) ); ?>);">
					<input type="hidden" name="action" value="trp_school_delete">
					<input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
					<?php wp_nonce_field( 'trp_school_delete' ); ?>
					<strong><?php esc_html_e( 'Delete or merge', 'troop_press' ); ?></strong>
					<?php /* translators: %d: scouts */ ?>
					<span class="trp-sc-muted"><?php echo esc_html( sprintf( _n( '%d active scout has this school.', '%d active scouts have this school.', (int) ( $counts[ $editing['id'] ] ?? 0 ), 'troop_press' ), (int) ( $counts[ $editing['id'] ] ?? 0 ) ) ); ?></span><br>
					<label><?php esc_html_e( 'Move its scouts and spellings to', 'troop_press' ); ?>
						<select name="into"><option value="0"><?php esc_html_e( '— nobody has it: just delete —', 'troop_press' ); ?></option>
							<?php foreach ( $schools as $oid => $o ) : ?>
								<?php if ( (int) $oid !== (int) $editing['id'] ) : ?>
									<option value="<?php echo (int) $oid; ?>"><?php echo esc_html( $o['name'] ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete school', 'troop_press' ); ?></button>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<style>
	.trp-sc-muted{color:#646970;font-size:12px;font-weight:400}
	.trp-sc-count{display:inline-block;min-width:18px;padding:0 6px;border-radius:9px;background:#dcdcde;font-size:12px;text-align:center;vertical-align:middle}
	.trp-sc-table,.trp-sc-list{max-width:1100px}
	.trp-sc-resolve div{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:2px 0}
	.trp-sc-lv{white-space:nowrap;margin-right:12px}
	.trp-sc-typed{margin:14px 0}
	.trp-sc-typed summary{cursor:pointer;padding:4px 0}
	.trp-sc-logocol{width:52px;text-align:center}
	.trp-sc-logo{display:inline-flex;width:40px;height:40px;align-items:center;justify-content:center;border-radius:4px;cursor:pointer}
	.trp-sc-logo img{width:36px;height:36px;object-fit:contain}
	.trp-sc-nologo{color:#c3c4c7;font-size:28px;width:28px;height:28px}
	.trp-sc-list.is-droppable tr.is-over td{background:#e7f0f8}
	.trp-sc-list tr.is-cur td{box-shadow:inset 0 0 0 9999px rgba(34,113,177,.06)}
	.trp-sc-list tr.is-busy{opacity:.6}
	.trp-sc-picmsg{display:block;font-size:11px}.trp-sc-picmsg.is-err{color:#b32d2e}.trp-sc-picmsg.is-ok{color:#00753a}
	.trp-sc-box{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:6px 16px 14px;max-width:1100px;margin-bottom:12px}
	.trp-sc-danger{padding:12px 16px}
	.trp-sc-list td.num,.trp-sc-list th.num{text-align:right}
	</style>
	<?php if ( $edit && $schools ) : ?>
	<script>
	(function(){
		var table=document.querySelector('.trp-sc-list.is-droppable');if(!table){return;}
		var input=document.getElementById('trp-sc-file'),cur=null,target=null;
		var msg={busy:<?php echo wp_json_encode( __( 'Saving…', 'troop_press' ) ); ?>,fail:<?php echo wp_json_encode( __( 'Could not save the logo.', 'troop_press' ) ); ?>,notimg:<?php echo wp_json_encode( __( 'That is not a picture.', 'troop_press' ) ); ?>};
		function status(tr,text,cls){var s=tr.querySelector('.trp-sc-picmsg');if(!s){s=document.createElement('small');tr.querySelector('.trp-sc-name').appendChild(s);}s.textContent=text;s.className='trp-sc-picmsg '+(cls||'');}
		function select(tr){if(cur){cur.classList.remove('is-cur');}cur=tr;if(tr){tr.classList.add('is-cur');}}
		function send(tr,file){
			if(!file||!/^image\/(png|jpe?g|gif|webp)$/.test(file.type)){status(tr,msg.notimg,'is-err');return;}
			var fd=new FormData();fd.append('action','trp_school_logo');fd.append('_ajax_nonce',table.getAttribute('data-nonce'));fd.append('school',tr.getAttribute('data-school'));fd.append('file',file,file.name||'pasted.png');
			status(tr,msg.busy);tr.classList.add('is-busy');
			fetch(table.getAttribute('data-ajax'),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
				tr.classList.remove('is-busy');
				if(j&&j.success){tr.querySelector('.trp-sc-logo').innerHTML=j.data.html;status(tr,j.data.file,'is-ok');}
				else{status(tr,(j&&j.data&&j.data.message)||msg.fail,'is-err');}
			}).catch(function(){tr.classList.remove('is-busy');status(tr,msg.fail,'is-err');});
		}
		table.addEventListener('click',function(e){
			var tr=e.target.closest('tr[data-school]');if(!tr||e.target.closest('a')){return;}
			select(tr);
			if(e.target.closest('.trp-sc-logo')){target=tr;input.value='';input.click();}
		});
		input.addEventListener('change',function(){if(target&&input.files[0]){send(target,input.files[0]);}});
		table.addEventListener('dragover',function(e){var tr=e.target.closest('tr[data-school]');if(!tr){return;}e.preventDefault();e.dataTransfer.dropEffect='copy';table.querySelectorAll('tr.is-over').forEach(function(x){if(x!==tr){x.classList.remove('is-over');}});tr.classList.add('is-over');});
		table.addEventListener('dragleave',function(e){var tr=e.target.closest('tr[data-school]');if(tr&&!tr.contains(e.relatedTarget)){tr.classList.remove('is-over');}});
		table.addEventListener('drop',function(e){var tr=e.target.closest('tr[data-school]');if(!tr){return;}e.preventDefault();tr.classList.remove('is-over');select(tr);var f=e.dataTransfer.files&&e.dataTransfer.files[0];if(f){send(tr,f);}});
		// Dropping outside a row should not open the image in the browser.
		window.addEventListener('dragover',function(e){if(e.dataTransfer&&Array.prototype.indexOf.call(e.dataTransfer.types,'Files')>-1){e.preventDefault();}});
		window.addEventListener('drop',function(e){if(!e.target.closest||!e.target.closest('.trp-sc-list')){e.preventDefault();}});
		document.addEventListener('paste',function(e){
			if(!cur){return;}
			var t=e.target;if(t&&(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.tagName==='SELECT'||t.isContentEditable)){return;}
			var items=(e.clipboardData&&e.clipboardData.items)||[];
			for(var i=0;i<items.length;i++){if(items[i].kind==='file'&&/^image\//.test(items[i].type)){e.preventDefault();send(cur,items[i].getAsFile());return;}}
		});
	})();
	</script>
	<?php endif; ?>
	<?php
}

/**
 * The School cell on the Roster list: the current school with its logo, else
 * the typed School.
 *
 * @param array $item Roster row.
 * @return string HTML.
 */
function trp_school_render_cell( $item ) {
	$s = trp_school_current( $item );
	if ( ! $s ) {
		return esc_html( (string) ( $item['school'] ?? '' ) );
	}
	return '<span class="trp-school-cell" title="' . esc_attr( $s['name'] ) . '">' . trp_school_logo( $s, 20 ) . esc_html( trp_school_short( $s ) ) . '</span><style>.trp-school-cell{display:inline-flex;align-items:center;gap:5px}.trp-school-cell img{object-fit:contain}</style>';
}

/**
 * Elementary / middle / high rows for a scout's profile (escaped HTML: dt/dd
 * pairs), or '' when none is set.
 *
 * @param array $person Roster row.
 * @return string
 */
function trp_school_profile_rows( $person ) {
	$mine = trp_school_for_person( $person );
	if ( ! $mine ) {
		return '';
	}
	$labels = array(
		'elementary' => __( 'Elementary school', 'troop_press' ),
		'middle'     => __( 'Middle school', 'troop_press' ),
		'high'       => __( 'High school', 'troop_press' ),
	);
	$now = trp_school_current( $person );
	$h   = '';
	foreach ( $mine as $l => $s ) {
		$h .= '<dt>' . esc_html( $labels[ $l ] ) . '</dt><dd><span class="trp-school-cell">' . trp_school_logo( $s, 24 ) . esc_html( $s['name'] ) . ( $now && (int) $now['id'] === (int) $s['id'] ? ' <span class="trp-sc-now">' . esc_html__( 'now', 'troop_press' ) . '</span>' : '' ) . '</span></dd>';
	}
	return $h . '<style>.trp-school-cell{display:inline-flex;align-items:center;gap:6px}.trp-school-cell img{object-fit:contain}.trp-sc-now{font-size:11px;padding:0 5px;border-radius:8px;background:#edf7ee;color:#00753a}</style>';
}

/**
 * "st", "nd", "rd", "th".
 *
 * @param int $n Number.
 * @return string
 */
function trp_school_ordinal_suffix( $n ) {
	$n = (int) $n;
	if ( in_array( $n % 100, array( 11, 12, 13 ), true ) ) {
		return 'th';
	}
	return array( 'th', 'st', 'nd', 'rd' )[ $n % 10 ] ?? 'th';
}
