<?php
/**
 * Events > an event > Registration: what the master form offers for this
 * event (0.4.32). Settings live in includes/registration.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param int   $event_id Event.
 * @param array $args     More query args.
 * @return string
 */
function trp_reg_admin_url( $event_id, $args = array() ) {
	return add_query_arg( array_merge( array( 'event' => (int) $event_id ), $args ), admin_url( 'admin.php?page=trp-event-registration' ) );
}

function trp_reg_admin_menu() {
	$hook = add_submenu_page( '', __( 'Event registration', 'troop_press' ), __( 'Event registration', 'troop_press' ), trp_cap( 'registrations' ), 'trp-event-registration', 'trp_reg_admin_render' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Event registration', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_reg_admin_menu', 30 );

/**
 * @param array $pages page => area.
 * @return array
 */
function trp_reg_page_area( $pages ) {
	$pages['trp-event-registration'] = 'registrations';
	return $pages;
}
add_filter( 'trp_admin_page_areas', 'trp_reg_page_area' );

/**
 * datetime-local value from Y-m-d H:i:s.
 *
 * @param string|null $dt Stored value.
 * @return string
 */
function trp_reg_input_dt( $dt ) {
	return $dt ? gmdate( 'Y-m-d\TH:i', strtotime( $dt ) ) : '';
}

function trp_reg_admin_render() {
	$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$event    = $event_id ? trp_event_get( $event_id ) : null;
	echo '<div class="wrap">';
	if ( ! $event ) {
		echo '<h1>' . esc_html__( 'Event registration', 'troop_press' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Event not found. Open an event under Events and choose Registration.', 'troop_press' ) . '</p></div></div>';
		return;
	}
	$reg     = trp_reg_get( $event_id );
	$options = trp_reg_options( $event_id );
	if ( ! $reg['saved'] && ! $options ) {
		$options = trp_reg_default_options();
	}
	$kinds = trp_reg_option_kinds();
	$whos  = trp_reg_option_who();
	$edit  = trp_can( 'registrations', 'edit' );
	// Three blank rows to add options.
	for ( $i = 0; $i < 3; $i++ ) {
		$options[] = array(
			'kind'  => 'type',
			'label' => '',
		);
	}
	?>
	<p><a href="<?php echo esc_url( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $event_id ) ) ); ?>"><?php esc_html_e( '← Event', 'troop_press' ); ?></a></p>
	<h1>
		<?php
		/* translators: %s: event title */
		echo esc_html( sprintf( __( 'Registration: %s', 'troop_press' ), $event['title'] ) );
		?>
	</h1>
	<p class="description"><?php echo esc_html( trp_event_date_range( $event['start_date'], $event['end_date'] ) . ' · ' . trp_reg_status_text( $reg ) ); ?></p>
	<?php trp_admin_render_notices(); ?>
	<?php trp_reg_form_notice( $event_id ); ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_reg_save">
		<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
		<?php wp_nonce_field( 'trp_reg_save_' . $event_id ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Registration', 'troop_press' ); ?></th>
				<td><label><input type="checkbox" name="enabled" value="1" <?php checked( (int) $reg['enabled'] ); ?>> <?php esc_html_e( 'Take registrations for this event', 'troop_press' ); ?></label>
				<p class="description"><?php esc_html_e( 'While this is off nobody can register, whatever the dates below.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-opens"><?php esc_html_e( 'Opens', 'troop_press' ); ?></label></th>
				<td><input type="datetime-local" id="trp-reg-opens" name="opens_at" value="<?php echo esc_attr( trp_reg_input_dt( $reg['opens_at'] ) ); ?>">
				<p class="description"><?php esc_html_e( 'Blank: as soon as it is turned on.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-closes"><?php esc_html_e( 'Closes', 'troop_press' ); ?></label></th>
				<td><input type="datetime-local" id="trp-reg-closes" name="closes_at" value="<?php echo esc_attr( trp_reg_input_dt( $reg['closes_at'] ) ); ?>">
				<p class="description"><?php esc_html_e( 'Blank: until it is turned off.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-cancel"><?php esc_html_e( 'Cancel for a refund by', 'troop_press' ); ?></label></th>
				<td><input type="datetime-local" id="trp-reg-cancel" name="cancel_by" value="<?php echo esc_attr( trp_reg_input_dt( $reg['cancel_by'] ) ); ?>">
				<p class="description"><?php esc_html_e( 'Usually the Thursday before, 5 pm (filled in for a new event).', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-cap"><?php esc_html_e( 'Places', 'troop_press' ); ?></label></th>
				<td><input type="number" min="0" class="small-text" id="trp-reg-cap" name="capacity" value="<?php echo esc_attr( (string) $reg['capacity'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional cap on everyone going, whatever their type. Blank: only each registrant type\'s places limit it.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Form sections', 'troop_press' ); ?></th>
				<td><fieldset>
					<?php foreach ( trp_reg_sections() as $key => $label ) : ?>
						<label><input type="checkbox" name="sections[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $reg['sections'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Name, contact and program are always asked.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-arrival"><?php esc_html_e( 'Arrival choices', 'troop_press' ); ?></label></th>
				<td><textarea id="trp-reg-arrival" name="arrival_choices" rows="4" cols="50" placeholder="<?php esc_attr_e( "Friday night\nSaturday morning", 'troop_press' ); ?>"><?php echo esc_textarea( (string) $reg['arrival_choices'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, for the Arrival time section.', 'troop_press' ); ?></p></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Registrant types and prices', 'troop_press' ); ?></h2>
		<p class="description"><?php esc_html_e( 'As on Doubleknot: each person picks one registrant type (Bus Rider $100, Non Bus Rider $30, Adult Bus Captain $30), and only the types for them are offered (scouts, adults, or anyone). Add-ons are optional extras on top of the type. Places: blank = no limit. Waitlist: how many may wait once it is full; blank = no limit, 0 = no waitlist. Clear the name to remove a row.', 'troop_press' ); ?></p>
		<table class="widefat striped" style="max-width:900px">
			<thead><tr>
				<th><?php esc_html_e( 'Kind', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'For', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Price ($)', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Places', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Waitlist', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_values( $options ) as $i => $o ) : ?>
				<tr>
					<td>
						<input type="hidden" name="opt[<?php echo (int) $i; ?>][id]" value="<?php echo (int) ( $o['id'] ?? 0 ); ?>">
						<select name="opt[<?php echo (int) $i; ?>][kind]">
							<?php foreach ( $kinds as $k => $kl ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['kind'] ?? 'type', $k ); ?>><?php echo esc_html( $kl ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
					<td><input type="text" maxlength="100" name="opt[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( $o['label'] ?? '' ); ?>"></td>
					<td>
						<select name="opt[<?php echo (int) $i; ?>][who]">
							<?php foreach ( $whos as $w => $wl ) : ?>
								<option value="<?php echo esc_attr( $w ); ?>" <?php selected( $o['who'] ?? 'any', $w ); ?>><?php echo esc_html( $wl ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
					<td><input type="text" inputmode="decimal" class="small-text" name="opt[<?php echo (int) $i; ?>][price]" value="<?php echo esc_attr( isset( $o['price'] ) && '' !== $o['label'] ? number_format( (float) $o['price'], 2, '.', '' ) : '' ); ?>"></td>
					<td><input type="number" min="0" class="small-text" name="opt[<?php echo (int) $i; ?>][capacity]" value="<?php echo esc_attr( isset( $o['capacity'] ) ? (string) $o['capacity'] : '' ); ?>"></td>
					<td><input type="number" min="0" class="small-text" name="opt[<?php echo (int) $i; ?>][waitlist_max]" value="<?php echo esc_attr( isset( $o['waitlist_max'] ) ? (string) $o['waitlist_max'] : '' ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $edit ) : ?>
			<?php submit_button( __( 'Save registration settings', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	</div>
	<?php
}

function trp_reg_handle_save() {
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	if ( ! trp_can( 'registrations', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_save_' . $event_id );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- trp_reg_save() sanitizes each value.
	// phpcs:enable
	$res = trp_reg_save(
		$event_id,
		array(
			'enabled'         => ! empty( $post['enabled'] ),
			'opens_at'        => $post['opens_at'] ?? '',
			'closes_at'       => $post['closes_at'] ?? '',
			'cancel_by'       => $post['cancel_by'] ?? '',
			'capacity'        => $post['capacity'] ?? '',
			'sections'        => isset( $post['sections'] ) ? (array) $post['sections'] : array(),
			'arrival_choices' => $post['arrival_choices'] ?? '',
		),
		isset( $post['opt'] ) && is_array( $post['opt'] ) ? $post['opt'] : array()
	);
	trp_admin_flash(
		array(
			array(
				'type' => is_wp_error( $res ) ? 'error' : 'success',
				'html' => esc_html( is_wp_error( $res ) ? $res->get_error_message() : __( 'Registration settings saved.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_reg_admin_url( $event_id ) );
	exit;
}
add_action( 'admin_post_trp_reg_save', 'trp_reg_handle_save' );

/**
 * Is the master form installed? If not, a button to install it.
 *
 * @param int $event_id Event (to come back to).
 */
function trp_reg_form_notice( $event_id ) {
	if ( ! class_exists( 'WS_Form_Form' ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Registration uses WS Form, which is not active.', 'troop_press' ) . '</p></div>';
		return;
	}
	// The remembered form, or an installed copy adopted (0.4.33).
	$fid = trp_reg_form_ensure();
	if ( $fid ) {
		/* translators: %d: WS Form form id */
		// echo '<p class="description">' . esc_html( sprintf( __( 'Registration form: WS Form #%d. Link it to the registration product in WooCommerce (product > WS Form tab); the event\'s link adds ?trp_event=', 'troop_press' ), $fid ) . $event_id ) . '</p>'; (0.4.34: product and link below)
		/* translators: %d: WS Form form id */
		echo '<p class="description">' . esc_html( sprintf( __( 'Registration form: WS Form #%d.', 'troop_press' ), $fid ) ) . '</p>';
		if ( trp_reg_form_outdated() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'TroopPress has a newer version of the registration form. Updating replaces the form (same WS Form id, still on the product); changes made to it in WS Form are lost.', 'troop_press' ) . ' ';
			if ( trp_can( 'registrations', 'edit' ) && current_user_can( 'manage_options' ) ) {
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="trp_reg_update_form">
					<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
					<?php wp_nonce_field( 'trp_reg_update_form' ); ?>
					<button type="submit" class="button button-small"><?php esc_html_e( 'Update the form', 'troop_press' ); ?></button>
				</form>
				<?php
			}
			echo '</p></div>';
		}
		$copies = array_diff( trp_reg_form_installed_ids(), array( $fid ) );
		if ( $copies ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html(
				sprintf(
					/* translators: 1: other form ids, 2: form in use */
					__( 'There is another copy of the registration form (WS Form #%1$s). TroopPress uses #%2$d; move the other copy to the trash in WS Form, and make sure the product\'s WS Form tab uses #%2$d.', 'troop_press' ),
					implode( ', #', $copies ),
					$fid
				)
			) . '</p></div>';
		}
		trp_reg_product_notice( $event_id, $fid );
		return;
	}
	?>
	<div class="notice notice-warning inline"><p>
		<?php esc_html_e( 'The master registration form is not installed in WS Form yet.', 'troop_press' ); ?>
		<?php if ( trp_can( 'registrations', 'edit' ) && current_user_can( 'manage_options' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="trp_reg_install_form">
				<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
				<?php wp_nonce_field( 'trp_reg_install_form' ); ?>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Install it', 'troop_press' ); ?></button>
			</form>
		<?php endif; ?>
	</p></div>
	<?php
}

function trp_reg_handle_install_form() {
	if ( ! trp_can( 'registrations', 'edit' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_install_form' );
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	$res      = trp_reg_form_install();
	trp_admin_flash(
		array(
			array(
				'type' => is_wp_error( $res ) ? 'error' : 'success',
				/* translators: %d: WS Form form id */
				'html' => esc_html( is_wp_error( $res ) ? $res->get_error_message() : sprintf( __( 'Registration form installed (WS Form #%d).', 'troop_press' ), $res ) ),
			),
		)
	);
	wp_safe_redirect( trp_reg_admin_url( $event_id ) );
	exit;
}
add_action( 'admin_post_trp_reg_install_form', 'trp_reg_handle_install_form' );

/** Replace the installed form with TroopPress's newer one (0.4.35). */
function trp_reg_handle_update_form() {
	if ( ! trp_can( 'registrations', 'edit' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_update_form' );
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	$fid      = trp_reg_form_ensure();
	$res      = $fid ? trp_reg_form_install( $fid ) : new WP_Error( 'form', __( 'The registration form is not installed.', 'troop_press' ) );
	trp_admin_flash(
		array(
			array(
				'type' => is_wp_error( $res ) ? 'error' : 'success',
				/* translators: %d: WS Form form id */
				'html' => esc_html( is_wp_error( $res ) ? $res->get_error_message() : sprintf( __( 'Registration form updated (WS Form #%d).', 'troop_press' ), $res ) ),
			),
		)
	);
	wp_safe_redirect( trp_reg_admin_url( $event_id ) );
	exit;
}
add_action( 'admin_post_trp_reg_update_form', 'trp_reg_handle_update_form' );

/**
 * The registration product, and this event's link (0.4.34). A button to
 * create the product, or to connect the form to it, when that is missing.
 *
 * @param int $event_id Event.
 * @param int $fid      Master form.
 */
function trp_reg_product_notice( $event_id, $fid ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Registration uses WooCommerce, which is not active.', 'troop_press' ) . '</p></div>';
		return;
	}
	$pid    = trp_reg_product_id();
	$linked = $pid && trp_reg_product_form_id( $pid ) === (int) $fid;
	$can    = trp_can( 'registrations', 'edit' ) && current_user_can( 'manage_options' );
	$button = function ( $label ) use ( $event_id ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
			<input type="hidden" name="action" value="trp_reg_setup_product">
			<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
			<?php wp_nonce_field( 'trp_reg_setup_product' ); ?>
			<button type="submit" class="button button-small"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	};
	if ( ! $pid ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'There is no registration product in WooCommerce yet. One product serves every event: the link picks the event and TroopPress sets the prices.', 'troop_press' ) . ' ';
		if ( $can ) {
			$button( __( 'Create it', 'troop_press' ) );
		}
		echo '</p></div>';
		return;
	}
	$edit = get_edit_post_link( $pid );
	echo '<p class="description">' . esc_html__( 'Registration product:', 'troop_press' ) . ' <a href="' . esc_url( (string) $edit ) . '">' . esc_html( get_the_title( $pid ) ) . ' (#' . (int) $pid . ')</a></p>';
	if ( ! $linked ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html(
			sprintf(
				/* translators: %d: WS Form form id */
				__( 'The product does not show the registration form (WS Form #%d).', 'troop_press' ),
				$fid
			)
		) . ' ';
		if ( $can ) {
			$button( __( 'Connect it', 'troop_press' ) );
		}
		echo '</p></div>';
		return;
	}
	$url = trp_reg_event_url( $event_id );
	?>
	<p>
		<label for="trp-reg-link"><strong><?php esc_html_e( 'Registration link for this event:', 'troop_press' ); ?></strong></label><br>
		<input type="text" id="trp-reg-link" class="large-text code" readonly value="<?php echo esc_attr( $url ); ?>" onclick="this.select()" style="max-width:640px">
		<button type="button" class="button" onclick="var i=document.getElementById('trp-reg-link');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).then(function(){},function(){document.execCommand('copy');});this.textContent='<?php echo esc_js( __( 'Copied', 'troop_press' ) ); ?>';"><?php esc_html_e( 'Copy', 'troop_press' ); ?></button>
	</p>
	<p class="description"><?php esc_html_e( 'While registration is open, the Register button on the campouts page and the event page goes here, unless the event has its own Registration link (e.g. Doubleknot).', 'troop_press' ); ?></p>
	<?php
}

function trp_reg_handle_setup_product() {
	if ( ! trp_can( 'registrations', 'edit' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_setup_product' );
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	$res      = trp_reg_product_setup();
	trp_admin_flash(
		array(
			array(
				'type' => is_wp_error( $res ) ? 'error' : 'success',
				/* translators: %d: product id */
				'html' => esc_html( is_wp_error( $res ) ? $res->get_error_message() : sprintf( __( 'Registration product ready (#%d), showing the registration form.', 'troop_press' ), $res ) ),
			),
		)
	);
	wp_safe_redirect( trp_reg_admin_url( $event_id ) );
	exit;
}
add_action( 'admin_post_trp_reg_setup_product', 'trp_reg_handle_setup_product' );

/**
 * Edit Event form: an Online registration row with where it stands and a link.
 *
 * @param int   $id     Event (0 = new).
 * @param array $values Form values.
 */
function trp_reg_event_form_row( $id, $values ) {
	if ( ! trp_can( 'registrations', 'view' ) ) {
		return;
	}
	?>
	<tr><td colspan="2" style="padding-left:0;"><h2 style="margin:1em 0 0;"><?php esc_html_e( 'Online registration', 'troop_press' ); ?></h2></td></tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Registration', 'troop_press' ); ?></th>
		<td>
			<?php if ( ! $id ) : ?>
				<p class="description"><?php esc_html_e( 'Save the event first, then set up registration here or on the event\'s page.', 'troop_press' ); ?></p>
			<?php else : ?>
				<?php $reg = trp_reg_get( $id ); ?>
				<?php echo esc_html( trp_reg_status_text( $reg ) ); ?>
				&nbsp;<a class="button button-secondary" href="<?php echo esc_url( trp_reg_admin_url( $id ) ); ?>"><?php echo esc_html( $reg['saved'] ? __( 'Registration settings', 'troop_press' ) : __( 'Set up registration', 'troop_press' ) ); ?></a>
				<p class="description"><?php esc_html_e( 'Opens, closes, refund deadline, registrant types and prices, form sections. Update this form first if you changed anything above.', 'troop_press' ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/**
 * The event page's Registration line (called from trp_ev_render_view()).
 *
 * @param array $event Event row.
 */
function trp_reg_event_summary( $event ) {
	if ( ! trp_can( 'registrations', 'view' ) ) {
		return;
	}
	$reg  = trp_reg_get( $event['id'] );
	$opts = trp_reg_options( $event['id'] );
	$bits = array( trp_reg_status_text( $reg ) );
	foreach ( $opts as $o ) {
		$bits[] = $o['label'] . ' $' . number_format( (float) $o['price'], (float) $o['price'] === floor( (float) $o['price'] ) ? 0 : 2 );
	}
	echo '<p class="trp-ev-reg"><strong>' . esc_html__( 'Registration:', 'troop_press' ) . '</strong> ' . esc_html( implode( ' · ', $bits ) )
		. ' <a href="' . esc_url( trp_reg_admin_url( $event['id'] ) ) . '">' . esc_html( $reg['saved'] ? __( 'Settings', 'troop_press' ) : __( 'Set up', 'troop_press' ) ) . '</a></p>';
}
