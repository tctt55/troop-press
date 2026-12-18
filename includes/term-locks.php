<?php
/**
 * Locked terms: once a term's POR assignments and patrols are final, it can
 * be locked so they are not changed by mistake. A locked term cannot be
 * changed anywhere (Assignments form and delete, Bulk Assign, Patrol
 * Assignments, copying into it) until it is unlocked.
 *
 * Stored in the trp_locked_terms option: term start => array( 'by' => user ID, 'at' => GMT datetime ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array term start => array( by, at )
 */
function trp_term_locks() {
	$locks = get_option( 'trp_locked_terms', array() );
	return is_array( $locks ) ? $locks : array();
}

/**
 * @param string $start Term start (Y-m-d).
 * @return bool
 */
function trp_term_is_locked( $start ) {
	return is_string( $start ) && '' !== $start && isset( trp_term_locks()[ $start ] );
}

/**
 * @param string $start  Term start (Y-m-d).
 * @param bool   $locked Lock or unlock.
 */
function trp_term_set_locked( $start, $locked ) {
	$locks = trp_term_locks();
	if ( $locked ) {
		$locks[ $start ] = array(
			'by' => get_current_user_id(),
			'at' => current_time( 'mysql', true ),
		);
	} else {
		unset( $locks[ $start ] );
	}
	update_option( 'trp_locked_terms', $locks, false );
}

/**
 * Error shown when something tries to change a locked term.
 *
 * @param string $start Term start.
 * @return string
 */
function trp_term_locked_message( $start ) {
	return sprintf(
		/* translators: %s: term label */
		__( 'The %s term is locked, so its assignments and patrols cannot be changed. Unlock it at the top of POR > Bulk Assign or Patrol Assignments first.', 'troop_press' ),
		trp_term_for_date( $start )['label']
	);
}

/**
 * Term dropdown label with a lock marker.
 *
 * @param string $start Term start.
 * @param string $label Label.
 * @return string
 */
function trp_term_option_label( $start, $label ) {
	return trp_term_is_locked( $start ) ? $label . ' 🔒' : $label;
}

/* ----- Lock / unlock (admin) ----- */

/**
 * Lock or unlock button and status for a term, for the top of a board.
 *
 * @param string $start Term start.
 * @param string $page  Admin page slug to return to.
 */
function trp_term_lock_control( $start, $page ) {
	$locks  = trp_term_locks();
	$locked = isset( $locks[ $start ] );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-term-lock"<?php echo $locked ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Unlock this term? Its assignments and patrols can then be changed again.', 'troop_press' ) ) ) . ');"' : ''; ?>>
		<input type="hidden" name="action" value="trp_term_lock">
		<input type="hidden" name="term" value="<?php echo esc_attr( $start ); ?>">
		<input type="hidden" name="lock" value="<?php echo $locked ? 0 : 1; ?>">
		<input type="hidden" name="return" value="<?php echo esc_attr( $page ); ?>">
		<?php wp_nonce_field( 'trp_term_lock' ); ?>
		<?php if ( $locked ) : ?>
			<?php submit_button( __( 'Unlock term', 'troop_press' ), 'secondary', '', false ); ?>
		<?php else : ?>
			<?php submit_button( __( 'Lock term', 'troop_press' ), 'secondary', '', false, array( 'title' => __( 'Stops this term\'s assignments and patrols from being changed until it is unlocked.', 'troop_press' ) ) ); ?>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * Notice shown on a board when the term is locked.
 *
 * @param string $start Term start.
 */
function trp_term_lock_notice( $start ) {
	$locks = trp_term_locks();
	if ( ! isset( $locks[ $start ] ) ) {
		return;
	}
	$user = ! empty( $locks[ $start ]['by'] ) ? get_userdata( (int) $locks[ $start ]['by'] ) : false;
	$when = ! empty( $locks[ $start ]['at'] ) ? get_date_from_gmt( $locks[ $start ]['at'], get_option( 'date_format' ) ) : '';
	$text = sprintf(
		/* translators: %s: term label */
		__( '🔒 The %s term is locked. Nothing here can be changed until it is unlocked.', 'troop_press' ),
		trp_term_for_date( $start )['label']
	);
	if ( $user && $when ) {
		/* translators: 1: person's name, 2: date */
		$text .= ' ' . sprintf( __( 'Locked by %1$s on %2$s.', 'troop_press' ), $user->display_name, $when );
	}
	echo '<div class="notice notice-info inline"><p>' . esc_html( $text ) . '</p></div>';
}

function trp_term_handle_lock() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_term_lock' );

	$term   = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$lock   = ! empty( $_POST['lock'] );
	$return = isset( $_POST['return'] ) ? sanitize_key( wp_unslash( $_POST['return'] ) ) : '';
	if ( 0 !== strpos( $return, 'trp-' ) ) {
		$return = 'trp-assignment-board';
	}

	if ( trp_term_is_start( $term ) ) {
		trp_term_set_locked( $term, $lock );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => $return, 'term' => $term ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_trp_term_lock', 'trp_term_handle_lock' );
