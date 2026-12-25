<?php
/**
 * Emails and phones on the roster Edit form ("Emails and phones").
 *
 * Contacts live in trp_contacts, several per person. Where each came from
 * (source) decides what can be changed here:
 *   - 'bsa': the my.scouting roster import. Shown but not editable: the next
 *     import puts it back, so fix it in my.scouting.
 *   - 'unit': the Unit email field just above (includes/unit-email.php).
 *   - anything else ('registration', 'reminder', 'manual'): editable. A row
 *     changed here becomes 'manual', so a later sync does not overwrite it.
 * Typed-in addresses are used before the imported one when TroopPress sends
 * (senders order by source = 'bsa' last).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How each source is described next to a contact.
 *
 * @return array source => text
 */
function trp_contact_sources() {
	return array(
		'bsa'          => __( 'From my.Scouting', 'troop_press' ),
		'registration' => __( 'From the registration form', 'troop_press' ),
		'reminder'     => __( 'Typed on the Expiring page', 'troop_press' ),
		'manual'       => __( 'Typed in', 'troop_press' ),
	);
}

/**
 * Labels offered in the Label box (anything can be typed).
 *
 * @return string[]
 */
function trp_contact_label_choices() {
	return array( 'Home', 'Cell', 'Work', 'Scout', 'Parent 1', 'Parent 2' );
}

/**
 * A person's contacts, except their unit address (it has its own field).
 *
 * @param int $roster_id Person.
 * @return array[] Rows: id, type, value, label, source.
 */
function trp_contacts_for( $roster_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, type, value, label, source FROM {$wpdb->prefix}trp_contacts WHERE roster_id = %d AND NOT ( type = 'email' AND COALESCE(label, '') = %s ) ORDER BY type, ( source = 'bsa' ), id", $roster_id, TRP_UNIT_EMAIL_LABEL ), ARRAY_A );
}

/**
 * Clean a typed value.
 *
 * @param string $type  email|phone.
 * @param string $value Typed.
 * @return string '' if not valid.
 */
function trp_contact_clean_value( $type, $value ) {
	$value = trim( sanitize_text_field( (string) $value ) );
	if ( 'email' === $type ) {
		$value = strtolower( $value );
		return is_email( $value ) ? mb_substr( $value, 0, 150 ) : '';
	}
	$value = trim( preg_replace( '/[^0-9+().\-\sxX#]/', '', $value ) );
	return strlen( preg_replace( '/\D/', '', $value ) ) >= 7 ? mb_substr( $value, 0, 40 ) : '';
}

/**
 * Clean a typed label ('' allowed).
 *
 * @param string $label Typed.
 * @return string
 */
function trp_contact_clean_label( $label ) {
	$label = trim( sanitize_text_field( (string) $label ) );
	if ( 0 === strcasecmp( $label, TRP_UNIT_EMAIL_LABEL ) ) {
		$label = ''; // "Unit" is the Unit email field's.
	}
	return mb_substr( $label, 0, 30 );
}

/* ----- Roster Edit form ----- */

/**
 * The roster form's extra rows: Unit email, then Emails and phones.
 *
 * @param int   $id     Roster ID (0 when adding).
 * @param array $values Field values shown.
 */
function trp_roster_form_rows( $id, $values ) {
	trp_unit_email_form_row( $id, $values );
	trp_contacts_form_row( $id, $values );
	if ( function_exists( 'trp_family_form_row' ) ) {
		trp_family_form_row( $id, $values ); // Family (admin/families.php, 0.4.36).
	}
}

/**
 * After the roster record is saved: Unit email, then Emails and phones.
 *
 * @param int   $id   Roster ID.
 * @param array $data Saved fields.
 * @param array $old  Record before (null when added).
 * @return array[] Notices.
 */
function trp_roster_after_save( $id, $data, $old ) {
	// return array_merge( (array) trp_unit_email_after_save( $id, $data, $old ), (array) trp_contacts_after_save( $id, $data, $old ) ); (0.4.36: and Family)
	return array_merge(
		(array) trp_unit_email_after_save( $id, $data, $old ),
		(array) trp_contacts_after_save( $id, $data, $old ),
		function_exists( 'trp_family_after_save' ) ? (array) trp_family_after_save( $id, $data, $old ) : array()
	);
}

/**
 * One editable row of the box.
 *
 * @param string     $i Row key.
 * @param array|null $c Contact (null for a blank row).
 */
function trp_contacts_input_row( $i, $c ) {
	$name   = 'trp_contacts[' . $i . ']';
	$type   = $c ? $c['type'] : 'email';
	$source = trp_contact_sources();
	?>
	<tr class="trp-contact-row">
		<td>
			<?php if ( $c ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo (int) $c['id']; ?>">
			<?php endif; ?>
			<select name="<?php echo esc_attr( $name ); ?>[type]" aria-label="<?php esc_attr_e( 'Type', 'troop_press' ); ?>">
				<option value="email" <?php selected( $type, 'email' ); ?>><?php esc_html_e( 'Email', 'troop_press' ); ?></option>
				<option value="phone" <?php selected( $type, 'phone' ); ?>><?php esc_html_e( 'Phone', 'troop_press' ); ?></option>
			</select>
		</td>
		<td><input type="text" name="<?php echo esc_attr( $name ); ?>[value]" value="<?php echo esc_attr( $c ? $c['value'] : '' ); ?>" maxlength="150" class="regular-text" aria-label="<?php esc_attr_e( 'Email or phone', 'troop_press' ); ?>"></td>
		<td><input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $c ? (string) $c['label'] : '' ); ?>" maxlength="30" list="trp-contact-labels" style="width:8em;" aria-label="<?php esc_attr_e( 'Label', 'troop_press' ); ?>"></td>
		<td>
			<?php if ( $c ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[remove]" value="1"> <?php esc_html_e( 'Remove', 'troop_press' ); ?></label>
				<?php if ( isset( $source[ (string) $c['source'] ] ) && 'manual' !== $c['source'] ) : ?>
					<br><span class="description"><?php echo esc_html( $source[ $c['source'] ] ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/**
 * "Emails and phones" on the roster Edit form. Only for people who may see
 * personal details (trp_can_personal()).
 *
 * @param int   $id     Roster ID (0 when adding).
 * @param array $values Field values shown.
 */
function trp_contacts_form_row( $id, $values ) {
	if ( ! trp_can_personal() ) {
		return;
	}
	$all    = $id ? trp_contacts_for( $id ) : array();
	$bsa    = array();
	$mine   = array();
	$source = trp_contact_sources();
	foreach ( $all as $c ) {
		if ( 'bsa' === $c['source'] ) {
			$bsa[] = $c;
		} else {
			$mine[] = $c;
		}
	}
	?>
	<tr><td colspan="2" style="padding-left:0;"><h2 id="trp-contacts" style="margin:1em 0 0;"><?php esc_html_e( 'Emails and phones', 'troop_press' ); ?></h2></td></tr>
	<?php if ( $bsa ) : ?>
		<tr>
			<th scope="row"><?php esc_html_e( 'From my.Scouting', 'troop_press' ); ?></th>
			<td>
				<?php foreach ( $bsa as $c ) : ?>
					<div><?php echo esc_html( ( 'email' === $c['type'] ? __( 'Email', 'troop_press' ) : __( 'Phone', 'troop_press' ) ) . ': ' . $c['value'] ); ?></div>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Updated by each my.Scouting roster import, so change these in my.Scouting. An email typed below is used before this one.', 'troop_press' ); ?></p>
			</td>
		</tr>
	<?php endif; ?>
	<tr>
		<th scope="row"><?php echo esc_html( $bsa ? __( 'Typed in', 'troop_press' ) : __( 'Contacts', 'troop_press' ) ); ?></th>
		<td>
			<input type="hidden" name="trp_contacts_on" value="1">
			<datalist id="trp-contact-labels">
				<?php foreach ( trp_contact_label_choices() as $l ) : ?>
					<option value="<?php echo esc_attr( $l ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<table class="trp-contacts-edit" style="border-collapse:collapse;">
				<thead>
					<tr>
						<th style="padding:0 6px 4px 0;font-weight:600;"><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
						<th style="padding:0 6px 4px 0;font-weight:600;"><?php esc_html_e( 'Email or phone', 'troop_press' ); ?></th>
						<th style="padding:0 6px 4px 0;font-weight:600;"><?php esc_html_e( 'Label', 'troop_press' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody id="trp-contacts-rows">
					<?php
					foreach ( $mine as $n => $c ) {
						trp_contacts_input_row( 'c' . $n, $c );
					}
					trp_contacts_input_row( 'n0', null );
					?>
				</tbody>
			</table>
			<p><button type="button" class="button" id="trp-contacts-more"><?php esc_html_e( 'Add another', 'troop_press' ); ?></button></p>
			<p class="description"><?php esc_html_e( 'Label is optional (Home, Cell, Parent 1, ...). On a scout\'s record, label parents\' contacts "Parent ..." so emails meant for the scout don\'t go to them.', 'troop_press' ); ?></p>
			<script>
			( function () {
				var b = document.getElementById( 'trp-contacts-more' ), body = document.getElementById( 'trp-contacts-rows' ), n = 1;
				if ( ! b || ! body ) { return; }
				b.addEventListener( 'click', function () {
					var last = body.querySelector( 'tr:last-child' ), row = last.cloneNode( true );
					row.querySelectorAll( 'input, select' ).forEach( function ( el ) {
						el.name = el.name.replace( /^trp_contacts\[[^\]]+\]/, 'trp_contacts[a' + ( n ) + ']' );
						if ( 'hidden' === el.type ) { el.remove(); } else if ( 'checkbox' === el.type ) { el.checked = false; } else if ( 'SELECT' !== el.tagName ) { el.value = ''; }
					} );
					var extra = row.querySelector( 'td:last-child' );
					if ( extra ) { extra.innerHTML = ''; }
					n++;
					body.appendChild( row );
					row.querySelector( 'input[type=text]' ).focus();
				} );
			}() );
			</script>
		</td>
	</tr>
	<?php
}

/**
 * Save the box (entity 'after_save'). Rows from my.Scouting and the unit
 * address are never touched here, whatever is posted.
 *
 * @param int   $id   Roster ID.
 * @param array $data Saved fields.
 * @param array $old  Record before.
 * @return array[] Notices.
 */
function trp_contacts_after_save( $id, $data, $old ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the roster form's nonce was checked.
	if ( empty( $_POST['trp_contacts_on'] ) || ! trp_can_personal() ) {
		return array();
	}
	$posted = isset( $_POST['trp_contacts'] ) && is_array( $_POST['trp_contacts'] ) ? wp_unslash( $_POST['trp_contacts'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cleaned below.
	// phpcs:enable
	return trp_contacts_save( $id, $posted );
}

/**
 * Apply posted rows to a person's contacts.
 *
 * @param int   $id     Roster ID.
 * @param array $posted Rows: id (existing), type, value, label, remove.
 * @return array[] Notices.
 */
function trp_contacts_save( $id, $posted ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_contacts';
	$id    = (int) $id;
	$mine  = array();
	foreach ( trp_contacts_for( $id ) as $c ) {
		if ( 'bsa' !== $c['source'] ) {
			$mine[ (int) $c['id'] ] = $c;
		}
	}
	$bad = array();
	$now = current_time( 'mysql' );
	foreach ( (array) $posted as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$cid   = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$type  = isset( $row['type'] ) && 'phone' === $row['type'] ? 'phone' : 'email';
		$typed = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
		$value = trp_contact_clean_value( $type, $typed );
		$label = trp_contact_clean_label( isset( $row['label'] ) ? $row['label'] : '' );
		if ( $cid ) {
			if ( ! isset( $mine[ $cid ] ) ) {
				continue; // Not this person's, or from my.Scouting.
			}
			$c = $mine[ $cid ];
			if ( ! empty( $row['remove'] ) || '' === $typed ) {
				$wpdb->delete( $table, array( 'id' => $cid ), array( '%d' ) );
				continue;
			}
			if ( '' === $value ) {
				$bad[] = $typed;
				continue;
			}
			if ( $c['type'] !== $type || $c['value'] !== $value || (string) $c['label'] !== $label ) {
				$wpdb->update(
					$table,
					array(
						'type'   => $type,
						'value'  => $value,
						'label'  => '' === $label ? null : $label,
						'source' => 'manual',
					),
					array( 'id' => $cid )
				);
			}
			continue;
		}
		if ( '' === $typed ) {
			continue;
		}
		if ( '' === $value ) {
			$bad[] = $typed;
			continue;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE roster_id = %d AND type = %s AND LOWER(value) = %s", $id, $type, strtolower( $value ) ) ) ) {
			continue; // Already on the record.
		}
		$wpdb->insert(
			$table,
			array(
				'roster_id'  => $id,
				'type'       => $type,
				'value'      => $value,
				'label'      => '' === $label ? null : $label,
				'source'     => 'manual',
				'created_at' => $now,
			)
		);
	}
	if ( ! $bad ) {
		return array();
	}
	return array(
		array(
			'type' => 'warning',
			/* translators: %s: what was typed */
			'html' => esc_html( sprintf( __( 'Not saved, not a valid email or phone number: %s', 'troop_press' ), implode( ', ', $bad ) ) ),
		),
	);
}
