<?php
/**
 * Family registration links (0.4.36).
 *
 * One link per family per event: the event's registration link plus
 * &trp_family=CODE. The code is made from the family number and the event
 * with the site's secret key, so it says nothing about who is in the family,
 * cannot be guessed, and does not work for another event. Nothing is stored.
 *
 * On the form, "Who are you registering?" lists the family's active people
 * (registered or in the cart: shown but not choosable) and "Someone else".
 * Picking a person fills in their name and Scout/Adult; TroopPress checks the
 * pick against the family again when it is added to the cart, and takes the
 * name and scout/adult from the roster.
 *
 * The link is emailed to each family: the unit addresses of its active
 * scouts (they reach the scout and parents), or its active adults' own
 * addresses when it has no active scouts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A family's code for an event.
 *
 * @param int $family_id Family number.
 * @param int $event_id  Event.
 * @return string
 */
function trp_family_code( $family_id, $event_id ) {
	return substr( hash_hmac( 'sha256', 'trp-family:' . (int) $family_id . ':' . (int) $event_id, wp_salt( 'auth' ) ), 0, 20 );
}

/**
 * The family a code is for.
 *
 * @param string $code     Code.
 * @param int    $event_id Event.
 * @return int Family number, 0 if none.
 */
function trp_family_by_code( $code, $event_id ) {
	global $wpdb;
	$code = strtolower( preg_replace( '/[^a-f0-9]/i', '', (string) $code ) );
	if ( 20 !== strlen( $code ) || ! $event_id ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_col( "SELECT DISTINCT family_id FROM {$wpdb->prefix}trp_roster WHERE family_id IS NOT NULL AND status = 'active'" ) as $fid ) {
		if ( hash_equals( trp_family_code( (int) $fid, $event_id ), $code ) ) {
			return (int) $fid;
		}
	}
	return 0;
}

/**
 * A family's registration link for an event.
 *
 * @param int $family_id Family number.
 * @param int $event_id  Event.
 * @return string '' without a registration product.
 */
function trp_family_reg_url( $family_id, $event_id ) {
	$url = trp_reg_event_url( $event_id );
	return $url ? add_query_arg( 'trp_family', trp_family_code( $family_id, $event_id ), $url ) : '';
}

/**
 * Is this person registered (paid) for the event?
 *
 * @param int $roster_id Person.
 * @param int $event_id  Event.
 * @return bool
 */
function trp_reg_person_registered( $roster_id, $event_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_reg_people_table() . " WHERE event_id = %d AND roster_id = %d AND status = 'registered'", $event_id, $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Is this person in the cart for the event?
 *
 * @param int $roster_id Person.
 * @param int $event_id  Event.
 * @return bool
 */
function trp_reg_person_in_cart( $roster_id, $event_id ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( isset( $item['trp_reg'] ) && (int) $item['trp_reg']['event_id'] === (int) $event_id && (int) ( $item['trp_reg']['roster_id'] ?? 0 ) === (int) $roster_id ) {
			return true;
		}
	}
	return false;
}

/**
 * A family's active people for an event.
 *
 * @param int $family_id Family number.
 * @param int $event_id  Event.
 * @return array[] id, first, last, who (youth|adult), name, state ('' | registered | in_cart).
 */
function trp_reg_family_people( $family_id, $event_id ) {
	$out = array();
	foreach ( trp_family_members( $family_id, true ) as $p ) {
		$first = ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'];
		$state = '';
		if ( trp_reg_person_registered( (int) $p['id'], $event_id ) ) {
			$state = 'registered';
		} elseif ( trp_reg_person_in_cart( (int) $p['id'], $event_id ) ) {
			$state = 'in_cart';
		}
		$out[] = array(
			'id'    => (int) $p['id'],
			'first' => $first,
			'last'  => $p['last_name'],
			'who'   => 'youth' === $p['member_type'] ? 'youth' : 'adult',
			'name'  => trim( $first . ' ' . $p['last_name'] ),
			'state' => $state,
		);
	}
	return $out;
}

/* ----- The form ----- */

/**
 * The family code a form is opened or submitted with.
 *
 * @param object $form Form object.
 * @return string
 */
function trp_reg_form_family_code( $form ) {
	$fields = trp_reg_form_fields( $form );
	// phpcs:disable WordPress.Security.NonceVerification -- read only; WS Form checks its own nonce on submit.
	if ( isset( $fields['trp-family'] ) && ! empty( $_POST[ 'field_' . $fields['trp-family']->id ] ) ) {
		return sanitize_key( wp_unslash( $_POST[ 'field_' . $fields['trp-family']->id ] ) );
	}
	return isset( $_GET['trp_family'] ) ? sanitize_key( wp_unslash( $_GET['trp_family'] ) ) : '';
	// phpcs:enable
}

/**
 * One prefill conditional: when the list shows $value, do $then.
 *
 * @param int     $id    Row id.
 * @param string  $label Name.
 * @param int     $pick  List field id.
 * @param string  $value Value.
 * @param array[] $then  Actions: object_id, action, value.
 * @return object Data grid row.
 */
function trp_reg_form_pick_conditional( $id, $label, $pick, $value, $then ) {
	$acts = array();
	foreach ( array_values( $then ) as $i => $a ) {
		$acts[] = array(
			'id'            => $i + 1,
			'object'        => 'field',
			'object_id'     => (string) $a[0],
			'object_row_id' => '',
			'action'        => $a[1],
			'value'         => (string) $a[2],
		);
	}
	$cond = array(
		'if'   => array(
			array(
				'conditions'     => array(
					array(
						'id'             => 1,
						'object'         => 'field',
						'object_id'      => (string) $pick,
						'object_row_id'  => '',
						'logic'          => 'selected_value_equals',
						'value'          => (string) $value,
						'case_sensitive' => true,
						'logic_previous' => '||',
					),
				),
				'logic_previous' => '||',
			),
		),
		'then' => $acts,
		'else' => array(),
	);
	return (object) array(
		'id'       => $id,
		'default'  => '',
		'required' => '',
		'disabled' => '',
		'hidden'   => '',
		'data'     => array( $label, wp_json_encode( $cond ) ),
	);
}

/**
 * Fill in "Who are you registering?" for a family link, or leave it out
 * (and show the guest questions) without one. Called from
 * trp_reg_form_pre_render().
 *
 * @param object   $form     Form object.
 * @param object[] $fields   Marked fields.
 * @param int      $event_id Event.
 * @param string[] $drop     Fields to leave out (added to).
 */
function trp_reg_form_apply_family( $form, $fields, $event_id, &$drop ) {
	$code   = trp_reg_form_family_code( $form );
	$fid    = '' !== $code ? trp_family_by_code( $code, $event_id ) : 0;
	$people = $fid ? trp_reg_family_people( $fid, $event_id ) : array();
	if ( ! isset( $fields['trp-pick'] ) ) {
		return;
	}
	if ( ! $people ) {
		$drop[] = 'trp-pick';
		foreach ( array( 'trp-guest-email', 'trp-guest-age' ) as $g ) {
			if ( isset( $fields[ $g ] ) ) {
				$fields[ $g ]->meta->hidden = '';
			}
		}
		return;
	}
	if ( isset( $fields['trp-family'] ) ) {
		$fields['trp-family']->meta->default_value = $code;
	}
	$labels = array(
		'registered' => __( 'registered', 'troop_press' ),
		'in_cart'    => __( 'in your cart', 'troop_press' ),
	);
	$data = array();
	foreach ( $people as $p ) {
		$data[] = array( $p['name'] . ( '' !== $p['state'] ? ' (' . $labels[ $p['state'] ] . ')' : '' ), (string) $p['id'] );
	}
	$data[] = array( __( 'Someone else', 'troop_press' ), 'other' );
	trp_reg_form_set_rows( $fields['trp-pick'], 'data_grid_select', $data );
	foreach ( $fields['trp-pick']->meta->data_grid_select->groups[0]->rows as $i => $row ) {
		if ( isset( $people[ $i ] ) && '' !== $people[ $i ]['state'] ) {
			$row->disabled = 'on';
		}
	}

	// Prefill: picking a person fills in their name and Scout/Adult;
	// "Someone else" clears them.
	if ( ! isset( $form->meta->conditional->groups[0]->rows, $fields['trp-first'], $fields['trp-last'], $fields['trp-who'] ) ) {
		return;
	}
	$rows = &$form->meta->conditional->groups[0]->rows;
	$next = 1;
	foreach ( (array) $rows as $r ) {
		$next = max( $next, (int) $r->id + 1 );
	}
	$pick  = (int) $fields['trp-pick']->id;
	$first = (int) $fields['trp-first']->id;
	$last  = (int) $fields['trp-last']->id;
	$who   = (int) $fields['trp-who']->id;
	foreach ( $people as $p ) {
		if ( '' !== $p['state'] ) {
			continue;
		}
		$is = 'youth' === $p['who'] ? 'Scout' : 'Adult';
		$rows[] = trp_reg_form_pick_conditional(
			$next++,
			'Family: ' . $p['name'],
			$pick,
			(string) $p['id'],
			array(
				array( $first, 'value', $p['first'] ),
				array( $last, 'value', $p['last'] ),
				array( $who, 'value_row_uncheck_value', 'Scout' === $is ? 'Adult' : 'Scout' ),
				array( $who, 'value_row_check_value', $is ),
			)
		);
	}
	$rows[] = trp_reg_form_pick_conditional(
		$next,
		'Family: someone else',
		$pick,
		'other',
		array(
			array( $first, 'value', '' ),
			array( $last, 'value', '' ),
			array( $who, 'value_row_uncheck_value', 'Scout' ),
			array( $who, 'value_row_uncheck_value', 'Adult' ),
		)
	);
}

/**
 * On submit: the person picked from a family link, checked against that
 * family (filter trp_reg_submit_person).
 *
 * @param int    $roster_id Found so far.
 * @param object $submit    WS_Form_Submit.
 * @param int    $event_id  Event.
 * @return int|WP_Error Roster id, 0 for someone else, error for a bad pick.
 */
function trp_reg_family_submit_person( $roster_id, $submit, $event_id ) {
	$pick = trim( trp_reg_submit_value( $submit, 'trp-pick' ) );
	if ( '' === $pick || 'other' === $pick ) {
		return $roster_id;
	}
	$fid = trp_family_by_code( trp_reg_submit_value( $submit, 'trp-family' ), $event_id );
	if ( $fid && ctype_digit( $pick ) ) {
		foreach ( trp_family_members( $fid, true ) as $p ) {
			if ( (int) $p['id'] === (int) $pick ) {
				return (int) $pick;
			}
		}
	}
	return new WP_Error( 'family', __( 'This family link doesn\'t work any more. Ask a leader for a new one, or choose Someone else.', 'troop_press' ) );
}
add_filter( 'trp_reg_submit_person', 'trp_reg_family_submit_person', 10, 3 );

/* ----- Sending the links ----- */

/**
 * Families to send an event's links to, and where each goes.
 *
 * @param int $event_id Event.
 * @return array[] family_id => people[] (from trp_reg_family_people()), to[] (addresses), lead (roster id).
 */
function trp_reg_family_targets( $event_id ) {
	global $wpdb;
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_col( "SELECT DISTINCT family_id FROM {$wpdb->prefix}trp_roster WHERE family_id IS NOT NULL AND status = 'active' ORDER BY family_id" ) as $fid ) {
		$fid     = (int) $fid;
		$members = trp_family_members( $fid, true );
		if ( ! $members ) {
			continue;
		}
		$youth = array_filter(
			$members,
			function ( $p ) {
				return 'youth' === $p['member_type'];
			}
		);
		$to    = array();
		foreach ( $youth ? $youth : $members as $p ) {
			$addr = $youth ? ( function_exists( 'trp_scout_unit_email' ) ? trp_scout_unit_email( $p ) : '' ) : trp_er_email( (int) $p['id'] );
			if ( is_email( $addr ) ) {
				$to[] = strtolower( $addr );
			}
		}
		$out[ $fid ] = array(
			'people' => trp_reg_family_people( $fid, $event_id ),
			'to'     => array_values( array_unique( $to ) ),
			'lead'   => (int) $members[0]['id'],
		);
	}
	return $out;
}

/**
 * When each family's link was last sent for an event.
 *
 * @param int $event_id Event.
 * @return array family_id => GMT time
 */
function trp_reg_family_sent( $event_id ) {
	$all = get_option( 'trp_reg_family_sent', array() );
	return isset( $all[ (int) $event_id ] ) ? (array) $all[ (int) $event_id ] : array();
}

/**
 * Email one family their link.
 *
 * @param int   $event_id Event.
 * @param int   $fid      Family.
 * @param array $target   From trp_reg_family_targets().
 * @return true|WP_Error
 */
function trp_reg_family_send( $event_id, $fid, $target ) {
	$event = trp_event_get( $event_id );
	$link  = trp_family_reg_url( $fid, $event_id );
	if ( ! $event || '' === $link ) {
		return new WP_Error( 'link', __( 'There is no registration link yet (set up the registration product).', 'troop_press' ) );
	}
	if ( ! $target['to'] ) {
		return new WP_Error( 'email', __( 'No email address', 'troop_press' ) );
	}
	$reg   = trp_reg_get( $event_id );
	$names = wp_list_pluck( $target['people'], 'name' );
	$ok    = trp_email_send(
		'reg_family_link',
		$target['to'],
		array(
			'event'  => $event['title'],
			'dates'  => trp_event_date_range( $event['start_date'], $event['end_date'] ),
			'names'  => implode( ', ', $names ),
			'link'   => $link,
			'closes' => ! empty( $reg['closes_at'] ) ? date_i18n( 'l, F j, g:i a', strtotime( $reg['closes_at'] ) ) : __( 'when the leaders close it', 'troop_press' ),
		),
		$target['lead']
	);
	if ( ! $ok ) {
		return new WP_Error( 'mail', __( 'The email could not be sent', 'troop_press' ) );
	}
	$all                                   = get_option( 'trp_reg_family_sent', array() );
	$all[ (int) $event_id ][ (int) $fid ] = current_time( 'mysql', true );
	update_option( 'trp_reg_family_sent', $all, false );
	return true;
}

/**
 * The email, editable in Settings > Emails.
 *
 * @param array $templates Templates.
 * @return array
 */
function trp_reg_family_email_template( $templates ) {
	$templates['reg_family_link'] = array(
		'label'       => __( 'Event registration: family link', 'troop_press' ),
		'description' => __( 'Sent from an event\'s Registration page to each family.', 'troop_press' ),
		'to'          => __( 'The unit email addresses of the family\'s active scouts (they reach the scout and parents); a family with no active scouts gets it at its adults\' addresses.', 'troop_press' ),
		'subject'     => __( '{unit}: register for {event}', 'troop_press' ),
		'body'        => __( "Hello,\n\nRegistration is open for {event} ({dates}).\n\nThis link is for your family ({names}):\n\n{link}\n\nChoose who you are registering, fill in the form and add them to the cart. Do the same for anyone else in the family who is going, then check out. Only register the people who are going.\n\nRegistration closes {closes}.\n\nPlease don't forward this link outside your family.\n\n{unit}", 'troop_press' ),
		'tags'        => array(
			'event'  => __( 'The event', 'troop_press' ),
			'dates'  => __( 'The event\'s dates', 'troop_press' ),
			'names'  => __( 'The family\'s active people', 'troop_press' ),
			'link'   => __( 'The family\'s registration link', 'troop_press' ),
			'closes' => __( 'When registration closes', 'troop_press' ),
			'unit'   => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_reg_family_email_template' );
