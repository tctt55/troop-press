<?php
/**
 * Scouts' unit addresses (e.g. first.last@troop55htx.com): a group address
 * that forwards to the scout and their parents. Saved per person in
 * trp_contacts (type 'email', label 'Unit', source 'unit'), so imports leave
 * it alone. When a scout has one, it is the address TroopPress sends to.
 *
 * The pattern in Settings > Patrol roster ("Scout email") suggests the
 * address; a saved one wins (for nicknames, hyphens, two scouts with the
 * same name, ...).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_UNIT_EMAIL_LABEL', 'Unit' );

/**
 * Every saved unit address, cached for the request.
 *
 * @param bool $reset Clear the cache (after a change).
 * @return array roster ID => address
 */
function trp_unit_email_all( $reset = false ) {
	static $all = null;
	if ( $reset ) {
		$all = null;
		return array();
	}
	if ( null === $all ) {
		global $wpdb;
		$all = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT roster_id, value FROM {$wpdb->prefix}trp_contacts WHERE type = 'email' AND label = %s ORDER BY id", TRP_UNIT_EMAIL_LABEL ), ARRAY_A ) as $r ) {
			$all[ (int) $r['roster_id'] ] = $r['value'];
		}
	}
	return $all;
}

/**
 * A person's saved unit address.
 *
 * @param int $roster_id Person.
 * @return string '' if none saved.
 */
function trp_unit_email_saved( $roster_id ) {
	$all = trp_unit_email_all();
	return isset( $all[ (int) $roster_id ] ) ? $all[ (int) $roster_id ] : '';
}

/**
 * Save (or, with '', remove) a person's unit address.
 *
 * @param int    $roster_id Person.
 * @param string $email     Address.
 * @return bool Saved or removed.
 */
function trp_unit_email_set( $roster_id, $email ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_contacts';
	$email = strtolower( trim( (string) $email ) );
	$where = array(
		'roster_id' => (int) $roster_id,
		'type'      => 'email',
		'label'     => TRP_UNIT_EMAIL_LABEL,
	);
	trp_unit_email_all( true );
	if ( '' === $email ) {
		return false !== $wpdb->delete( $table, $where );
	}
	if ( ! is_email( $email ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$have = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE roster_id = %d AND type = 'email' AND label = %s ORDER BY id LIMIT 1", $roster_id, TRP_UNIT_EMAIL_LABEL ) );
	if ( $have ) {
		return false !== $wpdb->update( $table, array( 'value' => $email ), array( 'id' => $have ) );
	}
	return (bool) $wpdb->insert(
		$table,
		$where + array(
			'value'      => $email,
			'source'     => 'unit',
			'created_at' => current_time( 'mysql' ),
		)
	);
}

/**
 * The address the Settings pattern gives a person ('' without a pattern).
 *
 * @param array $person Roster row (first_name, last_name).
 * @return string
 */
function trp_unit_email_suggest( $person ) {
	$pattern = (string) trp_get_setting( 'scout_email' );
	if ( '' === $pattern ) {
		return '';
	}
	$clean   = function ( $name ) {
		return preg_replace( '/[^a-z0-9-]/', '', strtolower( remove_accents( (string) $name ) ) );
	};
	$address = str_replace( array( '{first}', '{last}' ), array( $clean( $person['first_name'] ), $clean( $person['last_name'] ) ), $pattern );
	return is_email( $address ) ? $address : '';
}

/**
 * Save the pattern address for every active scout who has none yet.
 *
 * @return int How many were saved.
 */
function trp_unit_email_fill_missing() {
	global $wpdb;
	$n = 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_results( "SELECT id, first_name, last_name FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND status = 'active'", ARRAY_A ) as $p ) {
		if ( '' === trp_unit_email_saved( $p['id'] ) ) {
			$email = trp_unit_email_suggest( $p );
			if ( '' !== $email && trp_unit_email_set( $p['id'], $email ) ) {
				++$n;
			}
		}
	}
	return $n;
}

/**
 * How many active scouts have no unit address saved.
 *
 * @return int
 */
function trp_unit_email_missing_count() {
	global $wpdb;
	$all = trp_unit_email_all();
	$n   = 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND status = 'active'" ) as $id ) {
		if ( ! isset( $all[ (int) $id ] ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Settings > Patrol roster: "Save addresses for N scouts" (admin-post: trp_unit_email_fill).
 */
function trp_unit_email_handle_fill() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_unit_email_fill' );
	$n = trp_unit_email_fill_missing();
	wp_safe_redirect( admin_url( 'admin.php?page=trp-settings&trp_unit_filled=' . (int) $n . '#patrols' ) );
	exit;
}
add_action( 'admin_post_trp_unit_email_fill', 'trp_unit_email_handle_fill' );

/* ----- Roster Edit form ----- */

/**
 * Extra row on the roster Edit form (entity 'form_rows').
 *
 * @param int   $id     Roster ID (0 when adding).
 * @param array $values Field values shown.
 */
function trp_unit_email_form_row( $id, $values ) {
	$saved   = $id ? trp_unit_email_saved( $id ) : '';
	$typed   = isset( $_POST['trp_unit_email'] ) ? sanitize_text_field( wp_unslash( $_POST['trp_unit_email'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- redisplay only.
	$suggest = ! empty( $values['first_name'] ) ? trp_unit_email_suggest( $values ) : '';
	$pattern = (string) trp_get_setting( 'scout_email' );
	?>
	<tr><td colspan="2" style="padding-left:0;"><h2 style="margin:1em 0 0;"><?php esc_html_e( 'Unit email', 'troop_press' ); ?></h2></td></tr>
	<tr>
		<th scope="row"><label for="trp-unit-email"><?php esc_html_e( 'Unit email address', 'troop_press' ); ?></label></th>
		<td>
			<input type="email" id="trp-unit-email" name="trp_unit_email" class="regular-text" maxlength="150" value="<?php echo esc_attr( null !== $typed ? $typed : $saved ); ?>" placeholder="<?php echo esc_attr( $suggest ? $suggest : ( $pattern ? $pattern : 'first.last@example.org' ) ); ?>">
			<p class="description">
				<?php esc_html_e( 'Scouts: the troop group address that forwards to the scout and their parents. Emails to the scout go here. Leave blank to use the address from the pattern in Settings > Patrol roster.', 'troop_press' ); ?>
			</p>
		</td>
	</tr>
	<?php
}

/**
 * Save the unit address after the roster record is saved (entity 'after_save').
 *
 * @param int   $id   Roster ID.
 * @param array $data Saved fields.
 * @param array $old  Record before (null when added).
 * @return array[] Notices.
 */
function trp_unit_email_after_save( $id, $data, $old ) {
	if ( ! isset( $_POST['trp_unit_email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the roster form's nonce was checked.
		return array();
	}
	$email = strtolower( trim( sanitize_text_field( wp_unslash( $_POST['trp_unit_email'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$youth = isset( $data['member_type'] ) ? 'youth' === $data['member_type'] : ( $old && 'youth' === $old['member_type'] );
	if ( '' === $email && $youth ) {
		$email = trp_unit_email_suggest( $data + (array) $old );
	}
	if ( '' !== $email && ! is_email( $email ) ) {
		return array(
			array(
				'type' => 'warning',
				/* translators: %s: what was typed */
				'html' => esc_html( sprintf( __( '"%s" is not a valid email address, so the unit email was not changed.', 'troop_press' ), $email ) ),
			),
		);
	}
	trp_unit_email_set( $id, $email );
	return array();
}
