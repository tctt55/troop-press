<?php
/**
 * The master event registration form (WS Form) (0.4.32).
 *
 * One form for every event: includes/forms/event-registration.json, built
 * by tools/build-reg-form.php and installed with trp_reg_form_install().
 * When the form is shown, and again when it is submitted, TroopPress fills
 * it in for the event (?trp_event=ID): the registrant types and add-ons
 * with their prices, the arrival choices and the cancellation deadline, and
 * leaves out the sections the event does not use. Fields are found by their
 * trp-* wrapper class, so the form can be restyled or reworded in WS Form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The master form's WS Form id. Kept in its own option (trp_reg_form_id):
 * the trp_settings option is rebuilt by the Settings page's sanitizer, which
 * drops keys it does not know (0.4.33; 0.4.32 kept it there and lost it).
 *
 * @return int
 */
function trp_reg_form_id() {
	static $looked = false;
	$id = (int) get_option( 'trp_reg_form_id', 0 );
	// if ( ! $id ) {
	// 	$id = (int) trp_get_setting( 'reg_form_id' ); // Never survived a save on a real site (0.4.32).
	// }
	// None remembered: use an installed copy (once per request).
	if ( ! $id && ! $looked ) {
		$looked = true;
		$found  = trp_reg_form_installed_ids();
		if ( $found ) {
			update_option( 'trp_reg_form_id', $found[0], false );
			$id = $found[0];
		}
	}
	return $id;
}

/** The label the master form is installed with (and found by). */
const TRP_REG_FORM_LABEL = 'Event Registration (TroopPress)';

/**
 * Installed copies of the master form (not in the trash), newest first.
 *
 * @return int[] WS Form ids.
 */
function trp_reg_form_installed_ids() {
	global $wpdb;
	$table = $wpdb->prefix . 'wsf_form';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array();
	}
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE label = %s AND status <> 'trash' ORDER BY id DESC", TRP_REG_FORM_LABEL ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Is the remembered form there? If not, adopt an installed copy (the
 * newest) so the form is never installed twice.
 *
 * @return int Form id, 0 if none installed.
 */
function trp_reg_form_ensure() {
	global $wpdb;
	$fid = (int) get_option( 'trp_reg_form_id', 0 );
	if ( $fid && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wsf_form WHERE id = %d AND status <> 'trash'", $fid ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $fid;
	}
	$found = trp_reg_form_installed_ids();
	if ( $found ) {
		update_option( 'trp_reg_form_id', $found[0], false );
		return $found[0];
	}
	return 0;
}

/**
 * Install the master form in WS Form and remember it. With a form id, that
 * form is replaced in place (same id, so product links stay).
 *
 * @param int $replace_id Form to replace (0 = a new form).
 * @return int|WP_Error Form id.
 */
function trp_reg_form_install( $replace_id = 0 ) {
	if ( ! class_exists( 'WS_Form_Form' ) || ! class_exists( 'WS_Form_Common' ) ) {
		return new WP_Error( 'wsform', __( 'WS Form is not active.', 'troop_press' ) );
	}
	// Already installed? Use it rather than making another.
	if ( ! $replace_id ) {
		$have = trp_reg_form_ensure();
		if ( $have ) {
			return $have;
		}
	}
	$json = file_get_contents( __DIR__ . '/forms/event-registration.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	try {
		$object = WS_Form_Common::get_object_from_json( $json, true, 'form' );
		$form = new WS_Form_Form();
		if ( $replace_id ) {
			$form->id = (int) $replace_id;
		} else {
			$form->db_create();
		}
		$form->db_import_reset();
		$form->db_update_from_object( $object, true, true );
		$form->db_conditional_repair();
		$form->db_action_repair();
		$form->db_meta_repair();
		$form->db_checksum();
		$form->db_style_resolve();
		$form->db_publish();
	} catch ( Exception $e ) {
		return new WP_Error( 'wsform', $e->getMessage() );
	}
	// $settings                = trp_get_settings();
	// $settings['reg_form_id'] = (int) $form->id;
	// update_option( 'trp_settings', $settings ); // Lost to the Settings sanitizer (0.4.32).
	update_option( 'trp_reg_form_id', (int) $form->id, false );
	update_option( 'trp_reg_form_hash', md5( $json ), false ); // Which bundled form is installed (0.4.35).
	// Replacing resets the form's settings, its product assignment with them.
	if ( $replace_id && function_exists( 'trp_reg_product_id' ) ) {
		$pid = trp_reg_product_id();
		if ( $pid ) {
			$linked = trp_reg_product_link_form( $pid, (int) $form->id );
			if ( is_wp_error( $linked ) ) {
				return $linked;
			}
		}
	}
	return (int) $form->id;
}

/**
 * Is the installed form older than the one that comes with TroopPress?
 * (A form installed before 0.4.35 has no record, so it counts as older.)
 *
 * @return bool
 */
function trp_reg_form_outdated() {
	$json = __DIR__ . '/forms/event-registration.json';
	return is_readable( $json ) && get_option( 'trp_reg_form_hash', '' ) !== md5( (string) file_get_contents( $json ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
}

/**
 * The trp-* marker in an object's wrapper class.
 *
 * @param object $obj Field or section.
 * @param string $key class_field_wrapper|class_section_wrapper.
 * @return string
 */
function trp_reg_form_mark( $obj, $key ) {
	$meta = isset( $obj->meta ) ? (object) $obj->meta : new stdClass();
	$cls  = isset( $meta->{$key} ) ? (string) $meta->{$key} : '';
	return preg_match( '/(?:^|\s)(trp-[a-z0-9_\-]+)/', $cls, $m ) ? $m[1] : '';
}

/**
 * Every marked field: marker => field object.
 *
 * @param object $form Form object.
 * @return object[]
 */
function trp_reg_form_fields( $form ) {
	$out = array();
	foreach ( (array) ( $form->groups ?? array() ) as $group ) {
		foreach ( (array) ( $group->sections ?? array() ) as $section ) {
			foreach ( (array) ( $section->fields ?? array() ) as $field ) {
				$mark = trp_reg_form_mark( $field, 'class_field_wrapper' );
				if ( '' !== $mark && ! isset( $out[ $mark ] ) ) {
					$out[ $mark ] = $field;
				}
			}
		}
	}
	return $out;
}

/**
 * The event this form is for: the hidden Event field when submitting,
 * ?trp_event when showing.
 *
 * @param object $form Form object.
 * @return int
 */
function trp_reg_form_event_id( $form ) {
	$id     = 0;
	$fields = trp_reg_form_fields( $form );
	// phpcs:disable WordPress.Security.NonceVerification -- read only; WS Form checks its own nonce on submit.
	if ( isset( $fields['trp-event'] ) && isset( $_POST[ 'field_' . $fields['trp-event']->id ] ) ) {
		$id = absint( wp_unslash( $_POST[ 'field_' . $fields['trp-event']->id ] ) );
	} elseif ( isset( $_GET['trp_event'] ) ) {
		$id = absint( wp_unslash( $_GET['trp_event'] ) );
	}
	// phpcs:enable
	return (int) apply_filters( 'trp_reg_form_event_id', $id, $form );
}

/**
 * Data grid rows from row data.
 *
 * @param array[] $rows Each row's data.
 * @return object[]
 */
function trp_reg_form_rows( $rows ) {
	$out = array();
	foreach ( array_values( $rows ) as $i => $data ) {
		$out[] = (object) array(
			'id'       => $i + 1,
			'default'  => '',
			'required' => '',
			'disabled' => '',
			'hidden'   => '',
			'data'     => array_values( $data ),
		);
	}
	return $out;
}

/**
 * Replace a field's grid rows.
 *
 * @param object  $field Field.
 * @param string  $grid  Grid meta key.
 * @param array[] $rows  Row data.
 */
function trp_reg_form_set_rows( $field, $grid, $rows ) {
	if ( ! isset( $field->meta->{$grid}->groups[0] ) ) {
		return;
	}
	$field->meta->{$grid}->groups[0]->rows = trp_reg_form_rows( $rows );
}

/**
 * Price rows for an event's options: Label, Value (option id), Price, For.
 * An option for anyone gets a row for scouts and one for adults.
 *
 * @param array[] $options Options of one kind.
 * @return array[]
 */
function trp_reg_form_option_rows( $options ) {
	$for  = array(
		'youth' => array( 'Scout' ),
		'adult' => array( 'Adult' ),
		'any'   => array( 'Scout', 'Adult' ),
	);
	$rows = array();
	foreach ( $options as $o ) {
		$price = (float) $o['price'];
		$label = $o['label'] . ' ($' . number_format( $price, 2 ) . ')';
		foreach ( $for[ $o['who'] ] ?? $for['any'] as $who ) {
			$rows[] = array( $label, (string) (int) $o['id'], (string) $price, $who );
		}
	}
	return $rows;
}

/**
 * Fill the master form in for its event (wsf_pre_render, on show and on submit).
 *
 * @param object $form    Form object.
 * @param bool   $preview WS Form preview.
 * @return object
 */
function trp_reg_form_pre_render( $form, $preview = false ) {
	if ( ! is_object( $form ) || ! isset( $form->id ) || (int) $form->id !== trp_reg_form_id() || ! trp_reg_form_id() ) {
		return $form;
	}
	$event_id = trp_reg_form_event_id( $form );
	$event    = $event_id ? trp_event_get( $event_id ) : null;
	$reg      = $event ? trp_reg_get( $event_id ) : null;
	$options  = $event ? trp_reg_options( $event_id ) : array();
	$types    = array_values(
		array_filter(
			$options,
			function ( $o ) {
				return 'type' === $o['kind'];
			}
		)
	);

	if ( ! $event || ! $types || ( ! $preview && ! trp_reg_is_open( $reg ) ) ) {
		if ( ! $event ) {
			$msg = __( 'Open this form from an event\'s registration link.', 'troop_press' );
		} elseif ( ! $types ) {
			$msg = __( 'Registration for this event is not set up yet.', 'troop_press' );
		} else {
			/* translators: 1: event, 2: status such as "Opens Wed, Oct 7, 1:00 pm" */
			$msg = sprintf( __( '%1$s: registration is not open. %2$s.', 'troop_press' ), $event['title'], trp_reg_status_text( $reg ) );
		}
		return trp_reg_form_message_only( $form, $msg );
	}

	$fields = trp_reg_form_fields( $form );
	if ( isset( $fields['trp-event'] ) ) {
		$fields['trp-event']->meta->default_value = (string) $event_id;
	}
	if ( isset( $fields['trp-type'] ) ) {
		trp_reg_form_set_rows( $fields['trp-type'], 'data_grid_radio_price', trp_reg_form_option_rows( $types ) );
	}
	$addons = array_values(
		array_filter(
			$options,
			function ( $o ) {
				return 'addon' === $o['kind'];
			}
		)
	);
	$drop = array();
	if ( isset( $fields['trp-addons'] ) ) {
		if ( $addons ) {
			trp_reg_form_set_rows( $fields['trp-addons'], 'data_grid_checkbox_price', trp_reg_form_option_rows( $addons ) );
		} else {
			$drop[] = 'trp-addons';
		}
	}
	// Who: a family link's people and "Someone else"; otherwise no list, and
	// the guest questions (email, age) always show (0.4.36).
	trp_reg_form_apply_family( $form, $fields, $event_id, $drop ); // includes/registration-family.php.
	$arrival = trp_reg_arrival_choices( $reg );
	if ( isset( $fields['trp-arrival'] ) && $arrival ) {
		trp_reg_form_set_rows(
			$fields['trp-arrival'],
			'data_grid_select',
			array_map(
				function ( $a ) {
					return array( $a );
				},
				$arrival
			)
		);
	}
	if ( isset( $fields['trp-cancel-text'] ) ) {
		$fields['trp-cancel-text']->meta->text_editor = '<p>' . esc_html( trp_reg_cancel_text( $reg ) ) . '</p>';
	}

	// Sections: the event's, plus who's going and the cart (always).
	$keep = array_merge( array( 'person', 'cart' ), (array) $reg['sections'] );
	if ( ! $arrival ) {
		$keep = array_diff( $keep, array( 'arrival' ) );
	}
	foreach ( $form->groups as $group ) {
		$sections = array();
		foreach ( (array) $group->sections as $section ) {
			$mark = trp_reg_form_mark( $section, 'class_section_wrapper' );
			if ( 0 === strpos( $mark, 'trp-sec-' ) && ! in_array( substr( $mark, 8 ), $keep, true ) ) {
				continue;
			}
			$section->fields = array_values(
				array_filter(
					(array) $section->fields,
					function ( $f ) use ( $drop ) {
						return ! in_array( trp_reg_form_mark( $f, 'class_field_wrapper' ), $drop, true );
					}
				)
			);
			$sections[] = $section;
		}
		$group->sections = $sections;
	}
	trp_reg_form_prune_conditionals( $form );
	return $form;
}
add_filter( 'wsf_pre_render', 'trp_reg_form_pre_render', 10, 2 );

/**
 * The cancellation policy in words.
 *
 * @param array $reg Settings.
 * @return string
 */
function trp_reg_cancel_text( $reg ) {
	if ( empty( $reg['cancel_by'] ) ) {
		return __( 'Registrations cannot be cancelled for a refund.', 'troop_press' );
	}
	/* translators: %s: date and time */
	return sprintf( __( 'Cancel by %s for a full refund. After that, the fee is not refunded.', 'troop_press' ), date_i18n( 'l, F j, g:i a', strtotime( $reg['cancel_by'] ) ) );
}

/**
 * The form with only a message (registration closed, no event).
 *
 * @param object $form Form object.
 * @param string $msg  Message.
 * @return object
 */
function trp_reg_form_message_only( $form, $msg ) {
	$keep = null;
	foreach ( (array) ( $form->groups ?? array() ) as $group ) {
		foreach ( (array) $group->sections as $section ) {
			foreach ( (array) $section->fields as $field ) {
				if ( 'trp-cancel-text' === trp_reg_form_mark( $field, 'class_field_wrapper' ) ) {
					$keep = array( $section, $field );
				}
			}
		}
	}
	if ( ! $keep || empty( $form->groups ) ) {
		return $form;
	}
	list( $section, $field ) = $keep;
	$field->meta->text_editor     = '<p>' . esc_html( $msg ) . '</p>';
	$field->label                 = '';
	$field->meta->label_render    = '';
	$section->fields              = array( $field );
	$section->label               = '';
	$section->meta->label_render  = '';
	$form->groups                 = array( $form->groups[0] );
	$form->groups[0]->sections    = array( $section );
	trp_reg_form_prune_conditionals( $form );
	return $form;
}

/**
 * Drop conditionals that refer to fields no longer in the form.
 *
 * @param object $form Form object.
 */
function trp_reg_form_prune_conditionals( $form ) {
	if ( ! isset( $form->meta->conditional->groups[0]->rows ) ) {
		return;
	}
	$present = array();
	foreach ( (array) $form->groups as $group ) {
		foreach ( (array) $group->sections as $section ) {
			foreach ( (array) $section->fields as $field ) {
				$present[ (string) $field->id ] = true;
			}
		}
	}
	$rows = array();
	foreach ( (array) $form->meta->conditional->groups[0]->rows as $row ) {
		$data = isset( $row->data[1] ) ? json_decode( (string) $row->data[1], true ) : null;
		$ids  = array();
		foreach ( (array) ( $data['if'] ?? array() ) as $if ) {
			foreach ( (array) ( $if['conditions'] ?? array() ) as $c ) {
				if ( 'field' === ( $c['object'] ?? '' ) ) {
					$ids[] = (string) $c['object_id'];
				}
			}
		}
		foreach ( array_merge( (array) ( $data['then'] ?? array() ), (array) ( $data['else'] ?? array() ) ) as $a ) {
			if ( 'field' === ( $a['object'] ?? '' ) ) {
				$ids[] = (string) $a['object_id'];
			}
		}
		$missing = array_diff( $ids, array_keys( $present ) );
		if ( ! $missing ) {
			$rows[] = $row;
		}
	}
	$form->meta->conditional->groups[0]->rows = $rows;
}
