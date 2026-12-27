<?php
/**
 * Builds includes/forms/event-registration.json, the master event
 * registration form for WS Form (import it under WS Form > Import).
 * Run: php tools/build-reg-form.php
 *
 * One person per "Add to cart". TroopPress fills in each event's registrant
 * types, add-ons and arrival choices, and leaves out the sections the event
 * does not use (includes/registration-form.php). It finds fields by the
 * trp-* class on the field or section wrapper, so the form can be edited in
 * WS Form freely as long as those classes stay.
 *
 * Not shipped in the plugin zip (build.ps1 skips tools/).
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

/**
 * A WS Form data grid.
 *
 * @param string[] $columns Column labels.
 * @param array[]  $rows    Each row's data.
 * @param string   $label   Group label.
 * @return array
 */
function g( $columns, $rows, $label = 'Options' ) {
	$cols = array();
	foreach ( $columns as $i => $c ) {
		$cols[] = array(
			'id'    => $i,
			'label' => $c,
		);
	}
	$r = array();
	foreach ( $rows as $i => $data ) {
		$r[] = array(
			'id'       => $i + 1,
			'default'  => '',
			'required' => '',
			'disabled' => '',
			'hidden'   => '',
			'data'     => $data,
		);
	}
	return array(
		'rows_per_page' => 10,
		'group_index'   => 0,
		'default'       => array(),
		'columns'       => $cols,
		'groups'        => array(
			array(
				'label'        => $label,
				'page'         => 0,
				'disabled'     => '',
				'mask_group'   => '',
				'label_render' => 'on',
				'rows'         => $r,
			),
		),
	);
}

/** Mark every row of a grid required (a checkbox that must be ticked). */
function g_required( $grid ) {
	foreach ( $grid['groups'][0]['rows'] as &$row ) {
		$row['required'] = 'on';
	}
	return $grid;
}

$sort = 0;
/**
 * A field.
 *
 * @param int    $id    Field id (renumbered on import).
 * @param string $label Label.
 * @param string $type  WS Form type.
 * @param string $mark  trp-* wrapper class ('' for none).
 * @param array  $meta  More meta.
 * @return array
 */
function f( $id, $label, $type, $mark, $meta = array() ) {
	global $sort;
	// Only these show on the cart line and order (TroopPress names the line with
	// the person and type); medical and the rest stay in the WS Form submission.
	// $on_cart = array( 'trp-addons', 'trp-arrival' ); (before 0.4.40)
	// 0.4.40: the answers, so the cart, the order and its emails show them. The
	// line's name already gives the person, type and add-ons.
	$on_cart = array(
		'trp-guest-email',
		'trp-guest-age',
		'trp-adult-role',
		'trp-driving',
		'trp-driver-going',
		'trp-driver-name',
		'trp-arrival',
		'trp-dietary',
		'trp-own-food',
		'trp-medical',
		'trp-epipen',
		'trp-med-details',
		'trp-adult-ypt',
	);
	if ( ! in_array( $mark, $on_cart, true ) ) {
		$meta['wc_exclude_cart'] = 'on';
	}
	return array(
		'label'      => $label,
		'type'       => $type,
		'sort_index' => (string) ++$sort,
		'id'         => (string) $id,
		'meta'       => array_merge(
			array(
				'label_render'        => 'on',
				'required'            => '',
				'hidden'              => '',
				'help'                => '',
				'class_field_wrapper' => $mark,
				'class_field'         => '',
				'breakpoint_sizes'    => '',
			),
			$meta
		),
	);
}

/**
 * A section.
 *
 * @param int     $id     Section id.
 * @param string  $label  Label.
 * @param string  $mark   trp-sec-* class.
 * @param array[] $fields Fields.
 * @param int     $index  Sort index.
 * @return array
 */
function s( $id, $label, $mark, $fields, $index, $hidden = false ) {
	return array(
		'label'       => $label,
		'child_count' => '0',
		'sort_index'  => (string) $index,
		'id'          => (string) $id,
		'meta'        => array(
			'label_render'          => '' === $label ? '' : 'on',
			// 'hidden_section'        => '', (0.4.41: hidden until a conditional shows it)
			'hidden_section'        => $hidden ? 'on' : '',
			'section_repeatable'    => '',
			'class_section_wrapper' => $mark,
			'disabled_section'      => '',
			'breakpoint_sizes'      => '',
		),
		'fields'      => $fields,
	);
}

/**
 * A conditional: show $targets while $field has one of $rows checked or selected.
 *
 * @param string $label   Name in the Conditional list.
 * @param int    $field   Field tested.
 * @param int[]  $rows    Row ids.
 * @param int[]  $targets Fields shown (hidden otherwise).
 * @param string $logic   checked|selected.
 * @return array Data grid row data.
 */
function show_when( $label, $field, $rows, $targets, $logic = 'checked' ) {
	$then = array();
	$else = array();
	foreach ( array_values( $targets ) as $i => $t ) {
		$then[] = array(
			'id'            => $i + 1,
			'object'        => 'field',
			'object_id'     => (string) $t,
			'object_row_id' => '',
			'action'        => 'visibility',
			'value'         => '',
		);
		$else[] = array(
			'id'            => $i + 1,
			'object'        => 'field',
			'object_id'     => (string) $t,
			'object_row_id' => '',
			'action'        => 'visibility',
			'value'         => 'off',
		);
	}
	$many = count( $rows ) > 1;
	$cond = array(
		'if'   => array(
			array(
				'conditions'     => array(
					array_merge(
						array(
							'id'             => 1,
							'object'         => 'field',
							'object_id'      => (string) $field,
							'object_row_id'  => $many ? array_map( 'strval', $rows ) : (string) $rows[0],
							'logic'          => $logic,
							'value'          => '',
							'case_sensitive' => true,
							'logic_previous' => '||',
						),
						$many ? array( 'multiple' => true ) : array()
					),
				),
				'logic_previous' => '||',
			),
		),
		'then' => $then,
		'else' => $else,
	);
	return array( $label, json_encode( $cond ) );
}

/**
 * A conditional: show $targets while select $field's value is $value
 * (0.4.36; for rows TroopPress fills in, whose ids change).
 *
 * @param string $label   Name in the Conditional list.
 * @param int    $field   Field tested.
 * @param string $value   Value.
 * @param int[]  $targets Fields shown (hidden otherwise).
 * @return array Data grid row data.
 */
/**
 * A conditional: show $targets while any of several checkbox fields has one
 * of its rows checked (0.4.38; TroopPress rewrites it per event).
 *
 * @param string $label   Name in the Conditional list.
 * @param array  $tests   field id => row ids.
 * @param int[]  $targets Fields shown (hidden otherwise).
 * @return array Data grid row data.
 */
function show_when_any( $label, $tests, $targets ) {
	$cond = null;
	foreach ( $tests as $field => $rows ) {
		list( , $json ) = show_when( $label, $field, $rows, $targets );
		$one            = json_decode( $json, true );
		if ( null === $cond ) {
			$cond = $one;
		} else {
			$cond['if'][] = $one['if'][0];
		}
	}
	return array( $label, json_encode( $cond ) );
}

/**
 * Also show or hide whole sections with a conditional (0.4.41).
 *
 * @param array $row      show_when() result.
 * @param int[] $sections Section ids.
 * @return array
 */
function and_sections( $row, $sections ) {
	$cond = json_decode( $row[1], true );
	foreach ( $sections as $sid ) {
		foreach ( array( 'then' => '', 'else' => 'off' ) as $part => $value ) {
			$cond[ $part ][] = array(
				'id'            => count( $cond[ $part ] ) + 1,
				'object'        => 'section',
				'object_id'     => (string) $sid,
				'object_row_id' => '',
				'action'        => 'visibility',
				'value'         => $value,
			);
		}
	}
	return array( $row[0], json_encode( $cond ) );
}

/**
 * The youth driver warning's starting condition: a scout whose age (guest)
 * is 16 or more. TroopPress rewrites it per form, adding family scouts by
 * birth date (0.4.41).
 *
 * @return array Data grid row data.
 */
function youth_driver_condition() {
	list( $label, $json ) = show_when( 'Youth driver', 1005, array( 1 ), array( 1066 ) );
	$cond                         = json_decode( $json, true );
	$cond['if'][0]['conditions'][] = array(
		'id'             => 2,
		'object'         => 'field',
		'object_id'      => '1062',
		'object_row_id'  => '',
		'logic'          => '>=',
		'value'          => '16',
		'case_sensitive' => true,
		'logic_previous' => '&&',
	);
	return array( $label, json_encode( $cond ) );
}

function show_when_value( $label, $field, $value, $targets ) {
	list( $l, $json ) = show_when( $label, $field, array( 0 ), $targets, 'selected_value_equals' );
	$cond = json_decode( $json, true );
	$cond['if'][0]['conditions'][0]['object_row_id'] = '';
	$cond['if'][0]['conditions'][0]['value']         = $value;
	return array( $l, json_encode( $cond ) );
}

$yes_no = g( array( 'Label' ), array( array( 'Yes' ), array( 'No' ) ), 'Radios' );

// ----- Who's going -----
$sort   = 0;
$person = array(
	f( 1001, 'Event', 'hidden', 'trp-event', array( 'default_value' => '' ) ),
	f( 1002, 'Person', 'hidden', 'trp-person', array( 'default_value' => '' ) ),
	f( 1063, 'Family', 'hidden', 'trp-family', array( 'default_value' => '' ) ), // The family link's code (0.4.36).
	// Family links (0.4.36): the family's people, then "Someone else" (value
	// "other"). TroopPress fills the rows, and leaves the field out without a family.
	f(
		1060,
		'Who are you registering?',
		'select',
		'trp-pick',
		array(
			'required'           => 'on',
			'placeholder_row'    => 'Select...',
			'data_grid_select'   => g( array( 'Label', 'Value' ), array( array( 'Someone else', 'other' ) ) ),
			'select_field_label' => '0',
			'select_field_value' => '1',
		)
	),
	// f( 1003, 'First name', 'text', 'trp-first', array( 'required' => 'on', 'breakpoint_size_25' => '6' ) ),
	// f( 1004, 'Last name', 'text', 'trp-last', array( 'required' => 'on', 'breakpoint_size_25' => '6' ) ),
	// 0.4.41: side by side from tablet width up, stacked on phones.
	f( 1003, 'First name', 'text', 'trp-first', array( 'required' => 'on', 'breakpoint_size_75' => '6' ) ),
	f( 1004, 'Last name', 'text', 'trp-last', array( 'required' => 'on', 'breakpoint_size_75' => '6' ) ),
	// Guests (0.4.36): someone not picked from a family. Shown for "Someone
	// else", and always on the plain event link.
	// f( 1061, 'Email', 'email', 'trp-guest-email', array( 'hidden' => 'on', 'required' => 'on', 'breakpoint_size_25' => '6', 'help' => 'For questions about this registration.' ) ),
	// f( 1062, 'Age', 'number', 'trp-guest-age', array( 'hidden' => 'on', 'required' => 'on', 'breakpoint_size_25' => '6', 'min' => '1', 'max' => '120', 'step' => '1' ) ),
	f( 1061, 'Email', 'email', 'trp-guest-email', array( 'hidden' => 'on', 'required' => 'on', 'breakpoint_size_75' => '6' ) ),
	f( 1062, 'Age', 'number', 'trp-guest-age', array( 'hidden' => 'on', 'required' => 'on', 'breakpoint_size_75' => '6', 'min' => '1', 'max' => '120', 'step' => '1' ) ),
	f(
		1005,
		'Scout or adult?',
		'radio',
		'trp-who',
		array(
			'required'          => 'on',
			'orientation'       => 'horizontal',
			'data_grid_radio'   => g( array( 'Label' ), array( array( 'Scout' ), array( 'Adult' ) ), 'Radios' ),
			'radio_field_label' => '0',
			'radio_field_value' => '0',
		)
	),
	// The types' (and add-ons') descriptions, above the choices; TroopPress fills it in, or leaves it out (0.4.39).
	// f( 1009, 'About the choices', 'texteditor', 'trp-type-info', array( 'label_render' => '', 'text_editor' => '<p>TroopPress fills in the descriptions.</p>' ) ),
	// 0.4.41: one for scouts and one for adults, shown once Scout or Adult is chosen.
	f( 1064, 'Scout options', 'texteditor', 'trp-type-info-scout', array( 'hidden' => 'on', 'label_render' => '', 'text_editor' => '<p>TroopPress fills in the scout options.</p>' ) ),
	f( 1065, 'Adult options', 'texteditor', 'trp-type-info-adult', array( 'hidden' => 'on', 'label_render' => '', 'text_editor' => '<p>TroopPress fills in the adult options.</p>' ) ),
	// Rows: Label, Value (TroopPress option id), Price, For (Scout|Adult). Filled per event; this row is only a sample.
	f(
		1006,
		'Registration',
		'price_radio',
		'trp-type',
		array(
			'required'                        => 'on',
			// 'help'                            => 'Shown once you choose scout or adult.', (removed 0.4.38)
			'data_grid_radio_price'           => g( array( 'Label', 'Value', 'Price', 'For' ), array( array( 'Patrol Camping ($20.00)', '0', '20', 'Scout' ) ), 'Radios' ),
			'radio_price_field_label'         => '0',
			'radio_price_field_value'         => '1',
			'radio_price_field_price'         => '2',
			'price_radio_cascade'             => 'on',
			'price_radio_cascade_field_id'    => '1005',
			'price_radio_cascade_field_filter' => '3',
		)
	),
	f(
		1007,
		'Extras',
		'price_checkbox',
		'trp-addons',
		array(
			'data_grid_checkbox_price'            => g( array( 'Label', 'Value', 'Price', 'For' ), array( array( 'Eat with the Goats ($25.00)', '0', '25', 'Adult' ) ), 'Checkboxes' ),
			'checkbox_price_field_label'          => '0',
			'checkbox_price_field_value'          => '1',
			'checkbox_price_field_price'          => '2',
			'price_checkbox_cascade'              => 'on',
			'price_checkbox_cascade_field_id'     => '1005',
			'price_checkbox_cascade_field_filter' => '3',
		)
	),
	f(
		1008,
		'Adult role',
		'radio',
		'trp-adult-role',
		array(
			'hidden'            => 'on',
			'orientation'       => 'horizontal',
			'data_grid_radio'   => g( array( 'Label' ), array( array( 'None' ), array( 'PASM' ), array( 'Scoutmaster' ), array( 'Adult Grubmaster' ), array( 'Medical Officer' ) ), 'Radios' ),
			'radio_field_label' => '0',
			'radio_field_value' => '0',
		)
	),
);

// ----- Travel -----
$sort   = 0;
$travel = array(
	// 0.4.41: for a scout 16 or older on the event's first day (TroopPress writes the condition from the roster's birth dates, or the guest's age).
	f( 1066, 'Youth driver warning', 'texteditor', 'trp-youth-driver', array( 'hidden' => 'on', 'label_render' => '', 'text_editor' => '<p class="trp-warn">It is against Scouting America policy for youth (under 18) to drive themselves to campouts.</p>' ) ),
	f( 1010, 'Is this adult driving to and from the campout?', 'radio', 'trp-driving', array( 'hidden' => 'on', 'data_grid_radio' => $yes_no, 'radio_field_label' => '0', 'radio_field_value' => '0' ) ),
	// f( 1011, 'Is the scout\'s driver going on the campout?', 'radio', 'trp-driver-going', array( 'hidden' => 'on', 'help' => 'Leave blank if they ride the bus.', 'data_grid_radio' => $yes_no, 'radio_field_label' => '0', 'radio_field_value' => '0' ) ), (bus options come later, 0.4.41)
	f( 1011, 'Is the scout\'s driver going on the campout?', 'radio', 'trp-driver-going', array( 'hidden' => 'on', 'data_grid_radio' => $yes_no, 'radio_field_label' => '0', 'radio_field_value' => '0' ) ),
	f( 1012, 'Name and phone number of the driver', 'textarea', 'trp-driver-name', array( 'hidden' => 'on' ) ),
);

// ----- Arrival -----
$sort    = 0;
$arrival = array(
	f(
		1015,
		'When will they arrive?',
		'select',
		'trp-arrival',
		array(
			'required'           => 'on',
			'placeholder_row'    => 'Select...',
			'data_grid_select'   => g( array( 'Label' ), array( array( 'Friday night' ), array( 'Saturday morning' ) ) ),
			'select_field_label' => '0',
			'select_field_value' => '0',
		)
	),
);

// ----- Dietary -----
$sort    = 0;
$dietary = array(
	// f( 1020, 'Dietary restrictions or food allergies', 'textarea', 'trp-dietary', array( 'help' => 'Leave blank if none.' ) ), (before 0.4.38)
	// Checkboxes; TroopPress fills the rows from Settings > Registration (the first is "None").
	f(
		1020,
		'Does this person have any dietary restrictions?',
		'checkbox',
		'trp-dietary',
		array(
			'checkbox_min'         => '1', // Tick at least one ("None" counts).
			'help'                 => 'The grubmaster will do their best to accommodate dietary restrictions, but they may be asked to bring their own food.',
			'data_grid_checkbox'   => g( array( 'Label' ), array( array( 'None' ), array( 'Lactose intolerant' ), array( 'Vegetarian' ), array( 'Vegan' ), array( 'Other (explain below)' ) ), 'Checkboxes' ),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
	// Shown with a restriction on events that charge grub. Rows: Label, Value, Price (TroopPress fills in the amounts from Settings).
	f(
		1021,
		'Will they bring some or all of their own food?',
		'price_select',
		'trp-own-food',
		array(
			'hidden'                   => 'on',
			'required'                 => 'on',
			'placeholder_row'          => 'Select...',
			'data_grid_select_price'   => g(
				array( 'Label', 'Value', 'Price' ),
				array(
					array( 'All of their food (-$20.00)', 'all', '-20' ),
					array( 'Some of their food (-$10.00)', 'some', '-10' ),
					array( 'I have coordinated with the grubmaster and will have sufficient food', 'coordinated', '0' ),
				)
			),
			'select_price_field_label' => '0',
			'select_price_field_value' => '1',
			'select_price_field_price' => '2',
		)
	),
);

// ----- Medical -----
$sort    = 0;
$medical = array(
	f(
		1025,
		'Medical',
		'checkbox',
		'trp-medical',
		array(
			'data_grid_checkbox'   => g(
				array( 'Label' ),
				array(
					array( 'None' ),
					array( 'Takes daily prescription medication' ),
					array( 'Carries prescription medication (e.g. asthma inhaler)' ),
					array( 'Known allergies' ),
					array( 'Other medical condition adult leaders should know about' ),
				),
				'Checkboxes'
			),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
	// The policy's wording is in Settings > Registration (0.4.38).
	f( 1029, 'Medication policy', 'texteditor', 'trp-med-policy-text', array( 'hidden' => 'on', 'text_editor' => '<p>TroopPress fills in the medication policy.</p>' ) ),
	f(
		1026,
		// 'Medication policy: if a scout needs daily medication, send it with their NAME, the MEDICATION NAME and the DOSAGE clearly marked.', (before 0.4.38)
		'Medication policy',
		'checkbox',
		'trp-med-policy',
		array(
			'hidden'               => 'on',
			'data_grid_checkbox'   => g_required( g( array( 'Label' ), array( array( 'I understand this policy' ) ), 'Checkboxes' ) ),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
	// f( 1027, 'Please explain the conditions, medications or allergies', ... ) moved to its own section below (0.4.38).
	f( 1028, 'Do they carry an EpiPen?', 'radio', 'trp-epipen', array( 'hidden' => 'on', 'data_grid_radio' => $yes_no, 'radio_field_label' => '0', 'radio_field_value' => '0' ) ),
);

// ----- Details: one box for dietary and medical answers (0.4.38) -----
$sort    = 0;
$details = array(
	// f( 1027, 'You answered that this person has a medical condition, medication, allergy or dietary restriction. Please explain.', ... ) (0.4.38; shortened 0.4.40: it is the order's line label)
	f( 1027, 'Medical / dietary details', 'textarea', 'trp-med-details', array( 'hidden' => 'on', 'required' => 'on', 'help' => 'You ticked a medical condition, medication, allergy or dietary restriction: please explain.' ) ),
);

// ----- Adult registration -----
$sort  = 0;
$adult = array(
	f(
		1030,
		'Adult leaders',
		'checkbox',
		'trp-adult-ypt',
		array(
			'hidden'               => 'on',
			'data_grid_checkbox'   => g( array( 'Label' ), array( array( 'I am a registered adult leader' ), array( 'My Safeguarding Youth Training is current' ) ), 'Checkboxes' ),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
);

// ----- Code of conduct -----
$sort    = 0;
$conduct = array(
	// The code itself, from Settings > Registration, in a box that opens (0.4.38).
	f( 1036, 'Code of Camping Conduct', 'texteditor', 'trp-conduct-text', array( 'label_render' => '', 'text_editor' => '<p>TroopPress fills in the Code of Camping Conduct.</p>' ) ),
	f(
		1035,
		'Code of Camping Conduct',
		'checkbox',
		'trp-conduct',
		array(
			'label_render'         => '', // The section's heading says it (0.4.38).
			'data_grid_checkbox'   => g_required( g( array( 'Label' ), array( array( 'We have read and agree to the Code of Camping Conduct' ) ), 'Checkboxes' ) ),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
);

// ----- Cancellation -----
$sort   = 0;
$cancel = array(
	// f( 1040, 'Cancellation policy', 'texteditor', 'trp-cancel-text', array( 'text_editor' => '<p>TroopPress fills in this event\'s cancellation deadline.</p>' ) ), (before 0.4.38)
	f( 1040, 'Cancellation policy', 'texteditor', 'trp-cancel-text', array( 'label_render' => '', 'text_editor' => '<p>TroopPress fills in the cancellation and refund policy.</p>' ) ),
	f(
		1041,
		'Cancellation',
		'checkbox',
		'trp-cancel-ok',
		array(
			'label_render'         => '',
			'data_grid_checkbox'   => g_required( g( array( 'Label' ), array( array( 'I understand the cancellation policy' ) ), 'Checkboxes' ) ),
			'checkbox_field_label' => '0',
			'checkbox_field_value' => '0',
		)
	),
);

// ----- Cart -----
$sort = 0;
$cart = array(
	f( 1050, 'Total', 'cart_total', 'trp-total', array( 'text_align' => 'right' ) ),
	// f( 1051, 'Add to cart', 'wc_add_to_cart', 'trp-add', array( 'label_render' => '', 'class_field_button_type' => 'primary' ) ), (0.4.35: the label is the button's text)
	f( 1051, 'Add to cart', 'wc_add_to_cart', 'trp-add', array( 'class_field_button_type' => 'primary' ) ),
);

$sections = array(
	s( 101, 'Who\'s going', 'trp-sec-person', $person, 1 ),
	// s( 102, 'Travel', 'trp-sec-travel', $travel, 2 ),
	s( 102, 'Travel', 'trp-sec-travel', $travel, 2, true ), // 0.4.41: shown once Scout or Adult is chosen.
	s( 103, 'Arrival', 'trp-sec-arrival', $arrival, 3 ),
	s( 104, 'Dietary needs', 'trp-sec-dietary', $dietary, 4 ),
	s( 105, 'Medical', 'trp-sec-medical', $medical, 5 ),
	s( 110, '', 'trp-sec-details', $details, 6 ), // Kept when the event asks dietary or medical questions.
	// s( 106, 'Adult registration', 'trp-sec-adult_reg', $adult, 7 ),
	s( 106, 'Adult registration', 'trp-sec-adult_reg', $adult, 7, true ), // 0.4.41: shown for adults.
	s( 107, 'Code of Camping Conduct', 'trp-sec-conduct', $conduct, 8 ),
	s( 108, 'Cancellation policy', 'trp-sec-cancellation', $cancel, 9 ),
	s( 109, '', 'trp-sec-cart', $cart, 10 ),
);

$conditional = g(
	array( 'Condition', 'Data' ),
	array(
		// show_when( 'Adult questions', 1005, array( 2 ), array( 1008, 1010, 1030 ) ), (0.4.41: and the Adult registration section)
		and_sections( show_when( 'Adult questions', 1005, array( 2 ), array( 1008, 1010, 1030 ) ), array( 106 ) ),
		and_sections( show_when( 'Travel', 1005, array( 1, 2 ), array() ), array( 102 ) ),
		show_when( 'Scout options', 1005, array( 1 ), array( 1064 ) ),
		show_when( 'Adult options', 1005, array( 2 ), array( 1065 ) ),
		youth_driver_condition(),
		show_when( 'Scout driver', 1005, array( 1 ), array( 1011 ) ),
		show_when( 'Driver not going', 1011, array( 2 ), array( 1012 ) ),
		// show_when( 'Medication policy', 1025, array( 2, 3 ), array( 1026 ) ), (0.4.38: and its text)
		show_when( 'Medication policy', 1025, array( 2, 3 ), array( 1029, 1026 ) ),
		// show_when( 'Medical details', 1025, array( 2, 3, 4, 5 ), array( 1027 ) ), (0.4.38: dietary too)
		// TroopPress rewrites these two for each event (the dietary rows come from Settings).
		show_when_any( 'Details', array( 1025 => array( 2, 3, 4, 5 ), 1020 => array( 2, 3, 4, 5 ) ), array( 1027 ) ),
		show_when( 'Own food', 1020, array( 2, 3, 4, 5 ), array( 1021 ) ),
		show_when( 'EpiPen', 1025, array( 4 ), array( 1028 ) ),
		show_when_value( 'Guest details', 1060, 'other', array( 1061, 1062 ) ),
	),
	'Conditions'
);

$action = g(
	array( 'Action', 'Data' ),
	array(
		array(
			'Save Submission',
			json_encode(
				array(
					'id'     => 'database',
					'meta'   => array(
						'action_database_field_filter'         => '',
						'action_database_field_filter_mapping' => '',
						'action_database_expire'               => '',
						'action_database_expire_duration'      => '90',
					),
					'events' => array( 'save', 'submit' ),
				)
			),
		),
	),
	'Actions'
);

$form = array(
	'label'  => 'Event Registration (TroopPress)',
	'status' => 'draft',
	'id'     => '1',
	'groups' => array(
		array(
			'label'      => 'Registration',
			'sort_index' => '1',
			'id'         => '1',
			'sections'   => $sections,
			'meta'       => array( 'label_render' => '' ),
		),
	),
	'meta'   => array(
		'label_render'         => '',
		'submit_lock'          => 'on',
		'submit_unlock'        => 'on',
		'submit_show_errors'   => 'on',
		'invalid_field_focus'  => 'on',
		'error_type'           => 'danger',
		'error_method'         => 'after',
		'error_clear'          => 'on',
		'error_message_hide'   => 'on',
		'label_position_form'  => 'top',
		'label_required'       => 'on',
		'tracking_duration'    => 'on',
		'breakpoint'           => '25',
		'tab_index'            => 0,
		'action'               => $action,
		'conditional'          => $conditional,
		'style_id'             => 0,
		'export_object'        => 'form',
		'style_id_conv'        => 0,
	),
	'identifier' => 'ws_form',
	'version'    => '1.12.26',
	'time'       => time(),
);

// WS Form checks md5 of the JSON without the checksum (wp_json_encode = json_encode here).
$form['checksum'] = md5( json_encode( $form ) );

$out = dirname( __DIR__ ) . '/includes/forms/event-registration.json';
if ( ! is_dir( dirname( $out ) ) ) {
	mkdir( dirname( $out ), 0777, true );
}
file_put_contents( $out, json_encode( $form ) );
echo 'Wrote ', $out, ' (', count( $sections ), " sections)\n";
