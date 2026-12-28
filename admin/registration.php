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
	<?php
	/*
	 * Before 0.5.0: "← Event" link, an h1 "Registration: <event>", the dates and status, and the notices.
	 * Now the event's header and tabs (admin/event-tabs.php), which show the notices.
	 */
	trp_ev_item_header( $event_id, 'registration' );
	?>
	<p class="description"><?php echo esc_html( trp_reg_status_text( $reg ) ); ?></p>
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
			<?php /* Before 0.4.38: one deadline, "Cancel for a refund by" (usually the Thursday before, 5 pm). */ ?>
			<tr>
				<th scope="row"><label for="trp-reg-full-refund"><?php esc_html_e( 'Full refund until', 'troop_press' ); ?></label></th>
				<td><input type="datetime-local" id="trp-reg-full-refund" name="full_refund_by" value="<?php echo esc_attr( trp_reg_input_dt( $reg['full_refund_by'] ?? '' ) ); ?>">
				<p class="description"><?php esc_html_e( 'All costs refunded until then. Usually the Tuesday before, 9:00 pm (filled in for a new event).', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="trp-reg-cancel"><?php esc_html_e( 'No refunds after', 'troop_press' ); ?></label></th>
				<td><input type="datetime-local" id="trp-reg-cancel" name="cancel_by" value="<?php echo esc_attr( trp_reg_input_dt( $reg['cancel_by'] ) ); ?>">
				<p class="description"><?php esc_html_e( 'In between, food is not refunded and the rest is up to the unit. Usually the Thursday before, 9:00 am.', 'troop_press' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Grub', 'troop_press' ); ?></th>
				<td><label><input type="checkbox" name="grub" value="1" <?php checked( trp_reg_charges_grub( $reg ) ); ?>> <?php esc_html_e( 'Charge grub', 'troop_press' ); ?></label>
				<?php $gp = trp_reg_grub_prices(); ?>
				<p class="description">
					<?php
					/* translators: 1: scout grub, 2: adult grub, 3: partial dietary, 4: full dietary */
					echo esc_html( sprintf( __( 'Adds grub to each person\'s price: scouts $%1$s, adults $%2$s; less $%3$s / $%4$s for bringing some / all of their own food.', 'troop_press' ), number_format( $gp['scout'], 2 ), number_format( $gp['adult'], 2 ), number_format( $gp['some'], 2 ), number_format( $gp['all'], 2 ) ) );
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#registration' ) ); ?>"><?php esc_html_e( 'Change in Settings', 'troop_press' ); ?></a>
				</p></td>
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
		<p class="description"><?php esc_html_e( 'As on Doubleknot: each person picks one registrant type (Bus Rider $100, Non Bus Rider $30, Adult Bus Captain $30), and only the types for them are offered (scouts, adults, or anyone). Add-ons are optional extras on top of the type. Places: blank = no limit. Waitlist: how many may wait once it is full; blank = no limit, 0 = no waitlist. Clear the name to remove a row.', 'troop_press' ); ?>
			<?php esc_html_e( 'Prices are before grub: with "Charge grub" ticked, grub is added for each person.', 'troop_press' ); ?></p>
		<?php
		$saved_opts = trp_reg_saved_options();
		if ( $saved_opts && $edit ) :
			?>
			<p>
				<label for="trp-reg-saved"><?php esc_html_e( 'Add from saved list:', 'troop_press' ); ?></label>
				<select id="trp-reg-saved">
					<option value=""><?php esc_html_e( 'Choose...', 'troop_press' ); ?></option>
					<?php foreach ( $saved_opts as $so ) : ?>
						<option value="<?php echo esc_attr( wp_json_encode( $so ) ); ?>"><?php echo esc_html( $so['label'] . ' ($' . number_format( $so['price'], 2 ) . ')' . ( 'addon' === $so['kind'] ? ' · ' . __( 'add-on', 'troop_press' ) : '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button" id="trp-reg-saved-add"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
				<span class="description"><?php esc_html_e( 'Fills the next empty row; then Save.', 'troop_press' ); ?></span>
			</p>
			<script>
			document.getElementById('trp-reg-saved-add').addEventListener('click', function () {
				var sel = document.getElementById('trp-reg-saved');
				if (!sel.value) { return; }
				var o = JSON.parse(sel.value), rows = document.querySelectorAll('#trp-reg-options tbody tr');
				for (var i = 0; i < rows.length; i++) {
					var label = rows[i].querySelector('[name$="[label]"]');
					if (label.value.trim() !== '') { continue; }
					label.value = o.label;
					rows[i].querySelector('[name$="[kind]"]').value = o.kind;
					rows[i].querySelector('[name$="[description]"]').value = o.description || '';
					rows[i].querySelector('[name$="[who]"]').value = o.who;
					rows[i].querySelector('[name$="[price]"]').value = Number(o.price).toFixed(2);
					rows[i].style.background = '#fff8c5';
					sel.value = '';
					return;
				}
				alert('<?php echo esc_js( __( 'No empty row left: save, then add more.', 'troop_press' ) ); ?>');
			});
			</script>
		<?php endif; ?>
		<table class="widefat striped" id="trp-reg-options" style="max-width:1100px">
			<thead><tr>
				<th><?php esc_html_e( 'Kind', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Description', 'troop_press' ); ?></th>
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
					<td><textarea maxlength="2000" rows="4" style="width:100%;min-width:260px" name="opt[<?php echo (int) $i; ?>][description]" placeholder="<?php esc_attr_e( 'Shown above the choices. HTML is OK: <strong>, <br>, <a href>...', 'troop_press' ); ?>"><?php echo esc_textarea( (string) ( $o['description'] ?? '' ) ); ?></textarea></td>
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
	<?php trp_reg_family_section( $event_id, $edit ); ?>
	<?php trp_reg_people_section( $event_id, $edit ); ?>
	</div>
	<?php
}

/**
 * Family links: one per family, to copy or email (0.4.36).
 *
 * @param int  $event_id Event.
 * @param bool $edit     May send.
 */
function trp_reg_family_section_0436( $event_id, $edit ) { // Old (before 0.4.43: every family in one list), not called.
	if ( '' === trp_reg_event_url( $event_id ) ) {
		return; // No product yet: the notice above says so.
	}
	$targets  = trp_reg_family_targets( $event_id );
	$sent     = trp_reg_family_sent( $event_id );
	$personal = trp_can_personal();
	$reg      = trp_reg_get( $event_id );
	$no_addr  = count(
		array_filter(
			$targets,
			function ( $t ) {
				return ! $t['to'];
			}
		)
	);
	?>
	<h2 id="family-links">
		<?php
		/* translators: %d: number of families */
		echo esc_html( sprintf( __( 'Family links (%d families)', 'troop_press' ), count( $targets ) ) );
		?>
	</h2>
	<?php if ( ! $targets ) : ?>
		<p class="description">
			<?php esc_html_e( 'No families yet.', 'troop_press' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-families' ) ); ?>"><?php esc_html_e( 'Set up families', 'troop_press' ); ?></a>
		</p>
		<?php
		return;
	endif;
	?>
	<p class="description">
		<?php esc_html_e( 'Each family gets its own link: it lists their people to choose from, plus Someone else. It goes to the unit email of each active scout in the family (or the adults\' addresses if it has no active scouts).', 'troop_press' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-families' ) ); ?>"><?php esc_html_e( 'Families', 'troop_press' ); ?></a>
	</p>
	<?php if ( ! trp_reg_is_open( $reg ) ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( /* translators: %s: status */ __( 'Registration is not open (%s): families who open their link now see that it is not open yet.', 'troop_press' ), trp_reg_status_text( $reg ) ) ); ?></p></div>
	<?php endif; ?>
	<?php if ( $edit ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:.5em 0">
			<input type="hidden" name="action" value="trp_reg_family_send">
			<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
			<input type="hidden" name="family" value="all">
			<?php wp_nonce_field( 'trp_reg_family_send_' . $event_id ); ?>
			<label><input type="checkbox" name="unsent" value="1" checked> <?php esc_html_e( 'Only families not sent their link yet', 'troop_press' ); ?></label>
			<button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Email the family links now?', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Email family links', 'troop_press' ); ?></button>
			<?php if ( $no_addr ) : ?>
				<span class="description">
					<?php
					/* translators: %d: number of families */
					echo esc_html( sprintf( _n( '%d family has no address and is skipped.', '%d families have no address and are skipped.', $no_addr, 'troop_press' ), $no_addr ) );
					?>
				</span>
			<?php endif; ?>
		</form>
	<?php endif; ?>
	<details>
		<summary><?php esc_html_e( 'Show each family\'s link', 'troop_press' ); ?></summary>
		<table class="widefat striped" style="max-width:1100px;margin-top:.5em">
			<thead><tr>
				<th><?php esc_html_e( 'Family', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Sends to', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Sent', 'troop_press' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $targets as $fid => $t ) : ?>
				<tr>
					<td>
						<?php
						$names = array();
						foreach ( $t['people'] as $p ) {
							$names[] = esc_html( $p['name'] ) . ( 'registered' === $p['state'] ? ' <span class="description">' . esc_html__( '(registered)', 'troop_press' ) . '</span>' : '' );
						}
						echo implode( ', ', $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						?>
					</td>
					<td><?php echo $t['to'] ? ( $personal ? esc_html( implode( ', ', $t['to'] ) ) : esc_html( sprintf( /* translators: %d: count */ _n( '%d address', '%d addresses', count( $t['to'] ), 'troop_press' ), count( $t['to'] ) ) ) ) : '<em>' . esc_html__( 'No address', 'troop_press' ) . '</em>'; ?></td>
					<td><?php echo isset( $sent[ $fid ] ) ? esc_html( date_i18n( 'M j, g:i a', strtotime( get_date_from_gmt( $sent[ $fid ] ) ) ) ) : '—'; ?></td>
					<td style="white-space:nowrap">
						<?php $link = trp_family_reg_url( (int) $fid, $event_id ); ?>
						<button type="button" class="button button-small" onclick="var b=this;(navigator.clipboard?navigator.clipboard.writeText(b.dataset.link):Promise.reject()).then(function(){b.textContent='<?php echo esc_js( __( 'Copied', 'troop_press' ) ); ?>';},function(){window.prompt('<?php echo esc_js( __( 'Copy this link', 'troop_press' ) ); ?>',b.dataset.link);});" data-link="<?php echo esc_attr( $link ); ?>"><?php esc_html_e( 'Copy link', 'troop_press' ); ?></button>
						<?php if ( $edit && $t['to'] ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<input type="hidden" name="action" value="trp_reg_family_send">
								<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
								<input type="hidden" name="family" value="<?php echo (int) $fid; ?>">
								<?php wp_nonce_field( 'trp_reg_family_send_' . $event_id ); ?>
								<button type="submit" class="button button-small"><?php echo esc_html( isset( $sent[ $fid ] ) ? __( 'Send again', 'troop_press' ) : __( 'Send', 'troop_press' ) ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</details>
	<?php
}

/**
 * Family links (0.4.43): families with an active scout and nobody registered
 * yet, by the scout's last name. Adult-only families are listed separately
 * (and left out of "Email family links"); families with someone registered
 * are only counted. Remote scouts are left out (trp_reg_family_targets()).
 *
 * @param int  $event_id Event.
 * @param bool $edit     May send.
 */
function trp_reg_family_section( $event_id, $edit ) {
	if ( '' === trp_reg_event_url( $event_id ) ) {
		return; // No product yet: the notice above says so.
	}
	$all      = trp_reg_family_targets( $event_id );
	$sent     = trp_reg_family_sent( $event_id );
	$personal = trp_can_personal();
	$reg      = trp_reg_get( $event_id );
	$lists    = trp_reg_family_lists( $all );
	$targets  = $lists['scouts'];
	$no_addr  = count(
		array_filter(
			$targets,
			function ( $t ) {
				return ! $t['to'];
			}
		)
	);
	$table = function ( $rows ) use ( $event_id, $edit, $sent, $personal ) {
		?>
		<table class="widefat striped" style="max-width:1100px;margin-top:.5em">
			<thead><tr>
				<th><?php esc_html_e( 'Family', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Sends to', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Sent', 'troop_press' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $fid => $t ) : ?>
				<tr>
					<td>
						<?php
						$names = array();
						foreach ( $t['people'] as $p ) {
							$names[] = esc_html( $p['name'] ) . ( 'adult' === $p['who'] && 'scouts' === $t['group'] ? ' <span class="description">' . esc_html__( '(adult)', 'troop_press' ) . '</span>' : '' );
						}
						echo implode( ', ', $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						?>
					</td>
					<td><?php echo $t['to'] ? ( $personal ? esc_html( implode( ', ', $t['to'] ) ) : esc_html( sprintf( /* translators: %d: count */ _n( '%d address', '%d addresses', count( $t['to'] ), 'troop_press' ), count( $t['to'] ) ) ) ) : '<em>' . esc_html__( 'No address', 'troop_press' ) . '</em>'; ?></td>
					<td><?php echo isset( $sent[ $fid ] ) ? esc_html( date_i18n( 'M j, g:i a', strtotime( get_date_from_gmt( $sent[ $fid ] ) ) ) ) : '—'; ?></td>
					<td style="white-space:nowrap">
						<?php $link = trp_family_reg_url( (int) $fid, $event_id ); ?>
						<button type="button" class="button button-small" onclick="var b=this;(navigator.clipboard?navigator.clipboard.writeText(b.dataset.link):Promise.reject()).then(function(){b.textContent='<?php echo esc_js( __( 'Copied', 'troop_press' ) ); ?>';},function(){window.prompt('<?php echo esc_js( __( 'Copy this link', 'troop_press' ) ); ?>',b.dataset.link);});" data-link="<?php echo esc_attr( $link ); ?>"><?php esc_html_e( 'Copy link', 'troop_press' ); ?></button>
						<?php if ( $edit && $t['to'] ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<input type="hidden" name="action" value="trp_reg_family_send">
								<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
								<input type="hidden" name="family" value="<?php echo (int) $fid; ?>">
								<?php wp_nonce_field( 'trp_reg_family_send_' . $event_id ); ?>
								<button type="submit" class="button button-small"><?php echo esc_html( isset( $sent[ $fid ] ) ? __( 'Send again', 'troop_press' ) : __( 'Send', 'troop_press' ) ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	};
	?>
	<h2 id="family-links">
		<?php
		/* translators: %d: number of families */
		echo esc_html( sprintf( __( 'Family links (%d families)', 'troop_press' ), count( $targets ) ) );
		?>
	</h2>
	<?php if ( ! $all ) : ?>
		<p class="description">
			<?php esc_html_e( 'No families yet.', 'troop_press' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-families' ) ); ?>"><?php esc_html_e( 'Set up families', 'troop_press' ); ?></a>
		</p>
		<?php
		return;
	endif;
	?>
	<p class="description">
		<?php esc_html_e( 'Families with an active scout and nobody registered yet, by the scout\'s last name. Each family gets its own link: it lists their people to choose from, plus Someone else. It goes to the unit email of each active scout in the family. Remote scouts are left out.', 'troop_press' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-families' ) ); ?>"><?php esc_html_e( 'Families', 'troop_press' ); ?></a>
	</p>
	<?php if ( $lists['registered'] ) : ?>
		<p class="description">
			<?php
			/* translators: %d: number of families */
			echo esc_html( sprintf( _n( '%d family already has someone registered and isn\'t listed.', '%d families already have someone registered and aren\'t listed.', $lists['registered'], 'troop_press' ), $lists['registered'] ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( ! trp_reg_is_open( $reg ) ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( /* translators: %s: status */ __( 'Registration is not open (%s): families who open their link now see that it is not open yet.', 'troop_press' ), trp_reg_status_text( $reg ) ) ); ?></p></div>
	<?php endif; ?>
	<?php if ( $edit && $targets ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:.5em 0">
			<input type="hidden" name="action" value="trp_reg_family_send">
			<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
			<input type="hidden" name="family" value="all">
			<?php wp_nonce_field( 'trp_reg_family_send_' . $event_id ); ?>
			<label><input type="checkbox" name="unsent" value="1" checked> <?php esc_html_e( 'Only families not sent their link yet', 'troop_press' ); ?></label>
			<button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Email the family links now?', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Email family links', 'troop_press' ); ?></button>
			<?php if ( $no_addr ) : ?>
				<span class="description">
					<?php
					/* translators: %d: number of families */
					echo esc_html( sprintf( _n( '%d family has no address and is skipped.', '%d families have no address and are skipped.', $no_addr, 'troop_press' ), $no_addr ) );
					?>
				</span>
			<?php endif; ?>
		</form>
	<?php endif; ?>
	<?php if ( $targets ) : ?>
		<details>
			<summary><?php esc_html_e( 'Show each family\'s link', 'troop_press' ); ?></summary>
			<?php $table( $targets ); ?>
		</details>
	<?php endif; ?>
	<?php if ( $lists['adults'] ) : ?>
		<details style="margin-top:.6em">
			<summary>
				<?php
				/* translators: %d: number of families */
				echo esc_html( sprintf( __( 'Adult-only families (%d): not included in Email family links', 'troop_press' ), count( $lists['adults'] ) ) );
				?>
			</summary>
			<?php $table( $lists['adults'] ); ?>
		</details>
	<?php endif; ?>
	<?php
}

/**
 * Split family targets for the links section (0.4.43).
 *
 * @param array $all From trp_reg_family_targets().
 * @return array scouts => targets, adults => targets, registered => count (left out of both).
 */
function trp_reg_family_lists( $all ) {
	$out = array(
		'scouts'     => array(),
		'adults'     => array(),
		'registered' => 0,
	);
	foreach ( $all as $fid => $t ) {
		if ( $t['registered'] ) {
			++$out['registered'];
		} else {
			$out[ 'adults' === $t['group'] ? 'adults' : 'scouts' ][ $fid ] = $t;
		}
	}
	return $out;
}

/** Email family links: one family, or all (not yet sent, or everyone). */
function trp_reg_handle_family_send() {
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	if ( ! trp_can( 'registrations', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_family_send_' . $event_id );
	$which   = isset( $_POST['family'] ) ? sanitize_key( wp_unslash( $_POST['family'] ) ) : '';
	$unsent  = ! empty( $_POST['unsent'] );
	$sent    = trp_reg_family_sent( $event_id );
	$ok      = 0;
	$errors  = array();
	// foreach ( trp_reg_family_targets( $event_id ) as $fid => $t ) { (0.4.43: "all" is the main list only)
	$all_t = trp_reg_family_targets( $event_id );
	$main  = trp_reg_family_lists( $all_t )['scouts'];
	foreach ( 'all' === $which ? $main : $all_t as $fid => $t ) {
		if ( 'all' !== $which && (int) $which !== (int) $fid ) {
			continue;
		}
		if ( 'all' === $which && ( ! $t['to'] || ( $unsent && isset( $sent[ $fid ] ) ) ) ) {
			continue;
		}
		$res = trp_reg_family_send( $event_id, (int) $fid, $t );
		if ( is_wp_error( $res ) ) {
			$errors[] = implode( ', ', wp_list_pluck( $t['people'], 'name' ) ) . ': ' . $res->get_error_message();
		} else {
			++$ok;
		}
	}
	$notes = array(
		array(
			'type' => 'success',
			/* translators: %d: number of families */
			'html' => esc_html( sprintf( _n( 'Sent to %d family.', 'Sent to %d families.', $ok, 'troop_press' ), $ok ) ),
		),
	);
	if ( $errors ) {
		$notes[] = array(
			'type' => 'error',
			'html' => implode( '<br>', array_map( 'esc_html', $errors ) ),
		);
	}
	trp_admin_flash( $notes );
	wp_safe_redirect( trp_reg_admin_url( $event_id ) . '#family-links' );
	exit;
}
add_action( 'admin_post_trp_reg_family_send', 'trp_reg_handle_family_send' );

/**
 * Roster choices for matching: active scouts or adults, by last name.
 *
 * @param string $who youth|adult.
 * @return array id => "Last, First"
 */
function trp_reg_roster_choices( $who ) {
	static $cache = array();
	if ( ! isset( $cache[ $who ] ) ) {
		global $wpdb;
		$type          = 'youth' === $who ? "member_type = 'youth'" : "member_type <> 'youth'";
		$cache[ $who ] = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_results( "SELECT id, first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE status = 'active' AND {$type} ORDER BY last_name, first_name", ARRAY_A ) as $p ) {
			$cache[ $who ][ (int) $p['id'] ] = $p['last_name'] . ', ' . ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] );
		}
	}
	return $cache[ $who ];
}

/**
 * The event's registrations, with matching to the roster (0.4.36).
 *
 * @param int  $event_id Event.
 * @param bool $edit     May change matches.
 */
function trp_reg_people_section( $event_id, $edit ) {
	$rows    = trp_reg_people( $event_id, true );
	$names   = array();
	foreach ( trp_reg_options( $event_id ) as $o ) {
		$names[ (int) $o['id'] ] = $o['label'];
	}
	$methods = trp_reg_match_methods();
	$active  = array_filter(
		$rows,
		function ( $r ) {
			return 'registered' === $r['status'];
		}
	);
	$unmatched = count(
		array_filter(
			$active,
			function ( $r ) {
				return empty( $r['match_method'] );
			}
		)
	);
	?>
	<h2 id="registrations">
		<?php
		/* translators: %d: number registered */
		echo esc_html( sprintf( __( 'Registered (%d)', 'troop_press' ), count( $active ) ) );
		?>
	</h2>
	<?php if ( ! $rows ) : ?>
		<p class="description"><?php esc_html_e( 'Nobody yet. People show here once their order is paid.', 'troop_press' ); ?></p>
		<?php
		return;
	endif;
	?>
	<?php if ( $unmatched ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %d: number of registrations */
			echo esc_html( sprintf( _n( '%d registration is not matched to the roster. Choose the person, or Guest if they are not on the roster.', '%d registrations are not matched to the roster. Choose each person, or Guest if they are not on the roster.', $unmatched, 'troop_press' ), $unmatched ) );
			?>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_reg_match">
		<input type="hidden" name="event" value="<?php echo (int) $event_id; ?>">
		<?php wp_nonce_field( 'trp_reg_match_' . $event_id ); ?>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr>
				<th><?php esc_html_e( 'Name (as entered)', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Scout / adult', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Registration', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Roster', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Guest email, age', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Order', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<?php
				$cancelled = 'registered' !== $r['status'];
				$what      = array( $names[ (int) $r['type_id'] ] ?? '' );
				foreach ( array_filter( explode( ',', (string) $r['addon_ids'] ) ) as $a ) {
					$what[] = $names[ (int) $a ] ?? '';
				}
				$choices = trp_reg_roster_choices( $r['who'] );
				$current = $r['roster_id'] ? (int) $r['roster_id'] : ( 'guest' === $r['match_method'] ? 'guest' : '' );
				if ( $r['roster_id'] && ! isset( $choices[ (int) $r['roster_id'] ] ) ) {
					$choices = array( (int) $r['roster_id'] => $r['r_last'] . ', ' . ( $r['r_goes_by'] ? $r['r_goes_by'] : $r['r_first'] ) ) + $choices;
				}
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $r['order_id'] ) : null;
				?>
				<tr<?php echo $cancelled ? ' style="opacity:.55"' : ''; ?>>
					<td>
						<?php echo esc_html( $r['first_name'] . ' ' . $r['last_name'] ); ?>
						<?php if ( $cancelled ) : ?><br><em><?php esc_html_e( 'Cancelled', 'troop_press' ); ?></em><?php endif; ?>
					</td>
					<td><?php echo esc_html( 'adult' === $r['who'] ? __( 'Adult', 'troop_press' ) : __( 'Scout', 'troop_press' ) ); ?></td>
					<td><?php echo esc_html( implode( ', ', array_filter( $what ) ) ); ?></td>
					<td>
						<?php if ( $edit && ! $cancelled ) : ?>
							<select name="match[<?php echo (int) $r['id']; ?>]">
								<option value="" <?php selected( $current, '' ); ?>><?php esc_html_e( '— Not matched —', 'troop_press' ); ?></option>
								<option value="guest" <?php selected( $current, 'guest' ); ?>><?php esc_html_e( 'Guest (not on the roster)', 'troop_press' ); ?></option>
								<?php foreach ( $choices as $cid => $cname ) : ?>
									<option value="<?php echo (int) $cid; ?>" <?php selected( $current, (int) $cid ); ?>><?php echo esc_html( $cname ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<?php echo esc_html( $r['roster_id'] ? ( $choices[ (int) $r['roster_id'] ] ?? '' ) : ( 'guest' === $r['match_method'] ? __( 'Guest', 'troop_press' ) : __( 'Not matched', 'troop_press' ) ) ); ?>
						<?php endif; ?>
						<?php if ( $r['match_method'] && 'guest' !== $r['match_method'] && isset( $methods[ $r['match_method'] ] ) ) : ?>
							<br><span class="description"><?php echo esc_html( $methods[ $r['match_method'] ] ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( trim( (string) $r['guest_email'] . ( $r['guest_age'] ? ', ' . (int) $r['guest_age'] : '' ), ', ' ) ); ?></td>
					<td>
						<?php if ( $order ) : ?>
							<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
						<?php else : ?>
							#<?php echo (int) $r['order_id']; ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $edit && $active ) : ?>
			<?php submit_button( __( 'Save matches', 'troop_press' ), 'secondary' ); ?>
		<?php endif; ?>
	</form>
	<?php
}

function trp_reg_handle_match() {
	$event_id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	if ( ! trp_can( 'registrations', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_reg_match_' . $event_id );
	$errors = array();
	$mine   = array();
	foreach ( trp_reg_people( $event_id ) as $r ) {
		$mine[ (int) $r['id'] ] = $r;
	}
	foreach ( (array) ( $_POST['match'] ?? array() ) as $id => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value checked below.
		$id    = absint( $id );
		$value = sanitize_text_field( wp_unslash( (string) $value ) );
		if ( ! isset( $mine[ $id ] ) ) {
			continue; // Not this event's, or cancelled.
		}
		$res = 'guest' === $value || '' === $value ? trp_reg_set_match( $id, 0, $value ) : trp_reg_set_match( $id, absint( $value ), 'manual' );
		if ( is_wp_error( $res ) ) {
			$errors[] = $mine[ $id ]['first_name'] . ' ' . $mine[ $id ]['last_name'] . ': ' . $res->get_error_message();
		}
	}
	trp_admin_flash(
		array(
			array(
				'type' => $errors ? 'error' : 'success',
				'html' => $errors ? implode( '<br>', array_map( 'esc_html', $errors ) ) : esc_html__( 'Matches saved.', 'troop_press' ),
			),
		)
	);
	wp_safe_redirect( trp_reg_admin_url( $event_id ) . '#registrations' );
	exit;
}
add_action( 'admin_post_trp_reg_match', 'trp_reg_handle_match' );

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
			'full_refund_by'  => $post['full_refund_by'] ?? '',
			'grub'            => ! empty( $post['grub'] ),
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
	if ( $reg['saved'] ) {
		/* translators: %d: number registered */
		$bits[] = sprintf( __( '%d registered', 'troop_press' ), trp_reg_count( (int) $event['id'] ) );
	}
	foreach ( $opts as $o ) {
		$bits[] = $o['label'] . ' $' . number_format( (float) $o['price'], (float) $o['price'] === floor( (float) $o['price'] ) ? 0 : 2 );
	}
	echo '<p class="trp-ev-reg"><strong>' . esc_html__( 'Registration:', 'troop_press' ) . '</strong> ' . esc_html( implode( ' · ', $bits ) )
		. ' <a href="' . esc_url( trp_reg_admin_url( $event['id'] ) ) . '">' . esc_html( $reg['saved'] ? __( 'Settings', 'troop_press' ) : __( 'Set up', 'troop_press' ) ) . '</a></p>';
}
