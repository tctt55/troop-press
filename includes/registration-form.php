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
 * Registrant types on an event that charges grub include it in the price
 * (scouts' or adults' grub, so each row is for one of them); a description
 * follows the price (0.4.38).
 *
 * @param array[]    $options Options of one kind.
 * @param array|null $reg     Event settings, for grub (types only).
 * @return array[]
 */
function trp_reg_form_option_rows( $options, $reg = null ) {
	$for  = array(
		'youth' => array( 'Scout' ),
		'adult' => array( 'Adult' ),
		'any'   => array( 'Scout', 'Adult' ),
	);
	$rows = array();
	foreach ( $options as $o ) {
		foreach ( $for[ $o['who'] ] ?? $for['any'] as $who ) {
			$grub  = $reg && 'type' === $o['kind'] ? trp_reg_grub_for( $reg, 'Adult' === $who ? 'adult' : 'youth' ) : 0;
			$price = (float) $o['price'] + $grub;
			// $label = $o['label'] . ' ($' . number_format( $price, 2 ) . ')'; (before 0.4.38)
			$label = $o['label'] . ' ($' . number_format( $price, 2 ) . ( $grub > 0 ? sprintf( /* translators: %s: amount */ __( ', includes $%s grub', 'troop_press' ), number_format( $grub, 2 ) ) : '' ) . ')';
			// if ( ! empty( $o['description'] ) ) {
			// 	$label .= ' — ' . $o['description']; (0.4.38; 0.4.39: descriptions are shown above the choices, trp_reg_form_options_info())
			// }
			$rows[] = array( $label, (string) (int) $o['id'], (string) $price, $who );
		}
	}
	return $rows;
}

/**
 * The choices' descriptions, above them (0.4.39): each type (and add-on) with
 * a description, its name and price, then the description (HTML).
 *
 * 0.4.41: with $only, just the options for scouts (youth) or adults, at
 * their price, under a title.
 *
 * @param array[] $types  Registrant types.
 * @param array[] $addons Add-ons.
 * @param array   $reg    Event settings (grub).
 * @param string  $only   '' (everyone), youth or adult.
 * @return string HTML ('' when none has a description).
 */
function trp_reg_form_options_info( $types, $addons, $reg, $only = '' ) {
	$who_note = array(
		'youth' => __( 'scouts', 'troop_press' ),
		'adult' => __( 'adults', 'troop_press' ),
	);
	$block    = function ( $options, $grub ) use ( $reg, $who_note, $only ) {
		$html = '';
		foreach ( $options as $o ) {
			if ( '' === trim( wp_strip_all_tags( (string) $o['description'] ) ) ) {
				continue;
			}
			if ( '' !== $only && ! in_array( $o['who'], array( $only, 'any' ), true ) ) {
				continue;
			}
			$prices = array();
			foreach ( '' !== $only ? array( $only ) : ( 'any' === $o['who'] ? array( 'youth', 'adult' ) : array( $o['who'] ) ) as $w ) {
				$prices[ $w ] = (float) $o['price'] + ( $grub ? trp_reg_grub_for( $reg, $w ) : 0 );
			}
			$prices = array_unique( $prices );
			$price  = 1 === count( $prices )
				? '$' . number_format( reset( $prices ), 2 )
				: sprintf( /* translators: 1: scout price, 2: adult price */ __( 'scouts $%1$s, adults $%2$s', 'troop_press' ), number_format( $prices['youth'], 2 ), number_format( $prices['adult'], 2 ) );
			$for    = '' === $only && isset( $who_note[ $o['who'] ] ) ? ' · ' . sprintf( /* translators: %s: scouts or adults */ __( 'for %s', 'troop_press' ), $who_note[ $o['who'] ] ) : '';
			$html  .= '<div class="trp-opt-info"><p class="trp-opt-name"><strong>' . esc_html( $o['label'] ) . '</strong> <span>(' . esc_html( $price . $for ) . ')</span></p>'
				. '<div class="trp-opt-desc">' . wpautop( wp_kses_post( (string) $o['description'] ) ) . '</div></div>';
		}
		return $html;
	};
	$html = $block( $types, true );
	$more = $block( $addons, false );
	if ( '' !== $more ) {
		$html .= '<p class="trp-opt-head"><strong>' . esc_html__( 'Extras', 'troop_press' ) . '</strong></p>' . $more;
	}
	if ( '' === $html ) {
		return '';
	}
	$titles = array(
		''      => __( 'Registration options', 'troop_press' ),
		'youth' => __( 'Scout registration options', 'troop_press' ),
		'adult' => __( 'Adult registration options', 'troop_press' ),
	);
	return '<p class="trp-opt-title">' . esc_html( $titles[ $only ] ?? $titles[''] ) . '</p>' . $html; // 0.4.41.
}

/**
 * A policy from Settings in a box that opens (<details>).
 *
 * @param string $summary What the box is ("Read the Code of Camping Conduct").
 * @param string $html    Policy HTML.
 * @return string
 */
function trp_reg_form_policy_box( $summary, $html ) {
	return '<details class="trp-policy"><summary>' . esc_html( $summary ) . '</summary><div class="trp-policy-body">' . $html . '</div></details>';
}

/**
 * Conditional data: show $targets while any of the fields has one of its rows
 * checked (the same shape as tools/build-reg-form.php's show_when()).
 *
 * @param array $tests   field id => row ids (fields not in the form are skipped).
 * @param int[] $targets Fields shown (hidden otherwise).
 * @return string|null JSON, or null when nothing is tested.
 */
function trp_reg_form_cond_checked( $tests, $targets ) {
	$if = array();
	foreach ( $tests as $field => $rows ) {
		$rows = array_values( array_map( 'strval', $rows ) );
		if ( ! $rows ) {
			continue;
		}
		$many = count( $rows ) > 1;
		$if[] = array(
			'conditions'     => array(
				array_merge(
					array(
						'id'             => 1,
						'object'         => 'field',
						'object_id'      => (string) $field,
						'object_row_id'  => $many ? $rows : $rows[0],
						'logic'          => 'checked',
						'value'          => '',
						'case_sensitive' => true,
						'logic_previous' => '||',
					),
					$many ? array( 'multiple' => true ) : array()
				),
			),
			'logic_previous' => '||',
		);
	}
	if ( ! $if ) {
		return null;
	}
	$act = function ( $on ) use ( $targets ) {
		$out = array();
		foreach ( array_values( $targets ) as $i => $t ) {
			$out[] = array(
				'id'            => $i + 1,
				'object'        => 'field',
				'object_id'     => (string) $t,
				'object_row_id' => '',
				'action'        => 'visibility',
				'value'         => $on ? '' : 'off',
			);
		}
		return $out;
	};
	return wp_json_encode(
		array(
			'if'   => $if,
			'then' => $act( true ),
			'else' => $act( false ),
		)
	);
}

/**
 * Replace (or, with null, remove) a conditional by its name.
 *
 * @param object      $form  Form object.
 * @param string      $label Name in the Conditional list.
 * @param string|null $json  Its data.
 */
function trp_reg_form_set_conditional( $form, $label, $json ) {
	if ( ! isset( $form->meta->conditional->groups[0]->rows ) ) {
		return;
	}
	$rows = array();
	foreach ( (array) $form->meta->conditional->groups[0]->rows as $row ) {
		if ( isset( $row->data[0] ) && $label === $row->data[0] ) {
			if ( null === $json ) {
				continue;
			}
			$row->data[1] = $json;
		}
		$rows[] = $row;
	}
	$form->meta->conditional->groups[0]->rows = $rows;
}

/**
 * Field ids still in the form.
 *
 * @param object $form Form object.
 * @return array id => true
 */
function trp_reg_form_present( $form ) {
	$present = array();
	foreach ( (array) $form->groups as $group ) {
		foreach ( (array) $group->sections as $section ) {
			foreach ( (array) $section->fields as $field ) {
				$present[ (string) $field->id ] = true;
			}
		}
	}
	return $present;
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
		// trp_reg_form_set_rows( $fields['trp-type'], 'data_grid_radio_price', trp_reg_form_option_rows( $types ) ); (0.4.38: with grub)
		trp_reg_form_set_rows( $fields['trp-type'], 'data_grid_radio_price', trp_reg_form_option_rows( $types, $reg ) );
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
	// Descriptions above the choices (0.4.39); left out when there are none.
	// 0.4.41: one block for scouts and one for adults (shown by the choice);
	// a form not yet updated has the one block for everyone.
	foreach ( array( 'trp-type-info-scout' => 'youth', 'trp-type-info-adult' => 'adult' ) as $mark => $only ) {
		if ( isset( $fields[ $mark ] ) ) {
			$info = trp_reg_form_options_info( $types, $addons, $reg, $only );
			if ( '' === $info ) {
				$drop[] = $mark;
			} else {
				$fields[ $mark ]->meta->text_editor = $info;
			}
		}
	}
	if ( isset( $fields['trp-type-info'] ) ) {
		$info = trp_reg_form_options_info( $types, $addons, $reg );
		if ( '' === $info ) {
			$drop[] = 'trp-type-info';
		} else {
			$fields['trp-type-info']->meta->text_editor = $info;
		}
	}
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
		// $fields['trp-cancel-text']->meta->text_editor = '<p>' . esc_html( trp_reg_cancel_text( $reg ) ) . '</p>'; (before 0.4.38)
		$fields['trp-cancel-text']->meta->text_editor = trp_reg_form_policy_box( __( 'Read the cancellation and refund policy', 'troop_press' ), trp_reg_policy_html( 'reg_cancel_policy', $reg ) );
	}
	// Policies from Settings > Registration (0.4.38).
	if ( isset( $fields['trp-conduct-text'] ) ) {
		$fields['trp-conduct-text']->meta->text_editor = trp_reg_form_policy_box( __( 'Read the Code of Camping Conduct', 'troop_press' ), trp_reg_policy_html( 'reg_conduct', $reg ) );
	}
	if ( isset( $fields['trp-med-policy-text'] ) ) {
		$fields['trp-med-policy-text']->meta->text_editor = trp_reg_policy_html( 'reg_med_policy', $reg );
	}
	// Dietary checkboxes from Settings; bringing their own food only on events that charge grub.
	$diet_rows = array();
	if ( isset( $fields['trp-dietary'] ) ) {
		$choices = trp_reg_dietary_choices();
		trp_reg_form_set_rows(
			$fields['trp-dietary'],
			'data_grid_checkbox',
			array_map(
				function ( $c ) {
					return array( $c );
				},
				$choices
			)
		);
		foreach ( $choices as $i => $c ) {
			if ( trp_reg_is_restriction( $c ) ) {
				$diet_rows[] = $i + 1; // Row ids are 1, 2, ... (trp_reg_form_rows()).
			}
		}
	}
	if ( isset( $fields['trp-own-food'] ) ) {
		if ( trp_reg_charges_grub( $reg ) && $diet_rows ) {
			$gp    = trp_reg_grub_prices();
			$names = trp_reg_own_food_choices();
			trp_reg_form_set_rows(
				$fields['trp-own-food'],
				'data_grid_select_price',
				array(
					array( $names['all'] . ' (-$' . number_format( $gp['all'], 2 ) . ')', 'all', (string) -$gp['all'] ),
					array( $names['some'] . ' (-$' . number_format( $gp['some'], 2 ) . ')', 'some', (string) -$gp['some'] ),
					array( $names['coordinated'], 'coordinated', '0' ),
				)
			);
		} else {
			$drop[] = 'trp-own-food';
		}
	}

	// Sections: the event's, plus who's going and the cart (always).
	$keep = array_merge( array( 'person', 'cart' ), (array) $reg['sections'] );
	if ( ! $arrival ) {
		$keep = array_diff( $keep, array( 'arrival' ) );
	}
	if ( array_intersect( array( 'dietary', 'medical' ), $keep ) ) {
		$keep[] = 'details'; // The shared "please explain" box (0.4.38).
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
	// "Please explain" and "own food" follow the dietary rows from Settings
	// and whichever of dietary / medical this event asks (0.4.38).
	$present = trp_reg_form_present( $form );
	$id      = function ( $mark ) use ( $fields, $present ) {
		return isset( $fields[ $mark ] ) && isset( $present[ (string) $fields[ $mark ]->id ] ) ? (string) $fields[ $mark ]->id : '';
	};
	if ( $id( 'trp-med-details' ) ) {
		$tests = array();
		if ( $id( 'trp-medical' ) ) {
			$med = array();
			foreach ( (array) ( $fields['trp-medical']->meta->data_grid_checkbox->groups[0]->rows ?? array() ) as $row ) {
				if ( ! preg_match( '/^\s*none\b/i', (string) ( $row->data[0] ?? '' ) ) ) {
					$med[] = (int) $row->id;
				}
			}
			$tests[ $id( 'trp-medical' ) ] = $med;
		}
		if ( $id( 'trp-dietary' ) ) {
			$tests[ $id( 'trp-dietary' ) ] = $diet_rows;
		}
		trp_reg_form_set_conditional( $form, 'Details', trp_reg_form_cond_checked( $tests, array( $id( 'trp-med-details' ) ) ) );
	}
	if ( $id( 'trp-own-food' ) && $id( 'trp-dietary' ) ) {
		trp_reg_form_set_conditional( $form, 'Own food', trp_reg_form_cond_checked( array( $id( 'trp-dietary' ) => $diet_rows ), array( $id( 'trp-own-food' ) ) ) );
	}
	trp_reg_form_youth_driver( $form, $fields, $event_id, (string) ( $event['start_date'] ?? '' ) ); // 0.4.41, includes/registration-family.php.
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
	// 0.4.41: sections too, and a conditional keeps the actions whose fields or
	// sections are still there (before, one missing target dropped it all, so
	// e.g. the adult role never showed on an event without Travel).
	$present = array(
		'field'   => array(),
		'section' => array(),
	);
	foreach ( (array) $form->groups as $group ) {
		foreach ( (array) $group->sections as $section ) {
			$present['section'][ (string) $section->id ] = true;
			foreach ( (array) $section->fields as $field ) {
				$present['field'][ (string) $field->id ] = true;
			}
		}
	}
	$gone = function ( $o ) use ( $present ) {
		$kind = (string) ( $o['object'] ?? '' );
		return isset( $present[ $kind ] ) && ! isset( $present[ $kind ][ (string) ( $o['object_id'] ?? '' ) ] );
	};
	$rows = array();
	foreach ( (array) $form->meta->conditional->groups[0]->rows as $row ) {
		$data = isset( $row->data[1] ) ? json_decode( (string) $row->data[1], true ) : null;
		if ( ! is_array( $data ) ) {
			continue;
		}
		// $ids = ...; $missing = array_diff( $ids, array_keys( $present ) ); if ( ! $missing ) { $rows[] = $row; } (before 0.4.41)
		$tested_gone = false;
		foreach ( (array) ( $data['if'] ?? array() ) as $if ) {
			foreach ( (array) ( $if['conditions'] ?? array() ) as $c ) {
				$tested_gone = $tested_gone || $gone( $c );
			}
		}
		if ( $tested_gone ) {
			continue; // Tests something not in the form.
		}
		$changed = false;
		foreach ( array( 'then', 'else' ) as $part ) {
			$keep = array();
			foreach ( (array) ( $data[ $part ] ?? array() ) as $a ) {
				if ( $gone( $a ) ) {
					$changed = true;
				} else {
					$keep[] = $a;
				}
			}
			$data[ $part ] = $keep;
		}
		if ( ! $data['then'] && ! $data['else'] ) {
			continue; // Nothing left to show or hide.
		}
		if ( $changed ) {
			$row->data[1] = wp_json_encode( $data );
		}
		$rows[] = $row;
	}
	$form->meta->conditional->groups[0]->rows = $rows;
}
