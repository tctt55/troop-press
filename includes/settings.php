<?php
/**
 * Unit settings: stored in the trp_settings option, read anywhere with
 * trp_get_settings() / trp_get_setting(). The admin screen is in
 * admin/settings-page.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array
 */
function trp_settings_defaults() {
	return array(
		'unit_type'   => 'troop',
		'unit_number' => '',
		'council'     => '',
		'city'        => '',
		'state'       => '',
		'term_length' => 12, // Months: 12 or 6.
		'term1_month' => 1,
		'term1_day'   => 1,
		'term1_name'  => '', // Optional, e.g. "Spring": labels become "Spring 2027".
		'term2_month' => 7, // Only used for 6-month terms.
		'term2_day'   => 1,
		'term2_name'  => '',
		'name_sort'   => 'last', // POR lists: last or first (first name = "goes by" if set).

		// Roster list: filters applied when it is first opened ('' = all).
		'roster_default_type'   => 'youth',
		'roster_default_status' => 'active',

		// POR applications (form: [trp_por_application]).
		'apps_open'               => 0,
		'apps_term'               => 'next', // next or current.
		'apps_close'              => '', // Y-m-d, last day applications are accepted.
		'apps_emails'             => '', // Comma list; blank = site admin email.
		'apps_emails_elected'     => '', // Also notified, by how the position is filled.
		'apps_emails_spl'         => '',
		'apps_emails_coordinator' => '',
		'apps_cc_scout'           => 1,
		'apps_cc_parent'          => 1,

		// Elections: defaults for each new election (see includes/elections.php).
		'elections_enabled'   => 0,
		'elections_mode'      => 'offline', // offline or online (online not built yet).
		'elections_anonymous' => 0, // 1 = ballots do not show or record who voted.
		'elections_spl'       => 'troop_ranked',
		'elections_pl'        => 'patrol',

		// Patrol roster ([trp_patrols], [trp_patrol_roster]). Address patterns
		// fill in a patrol's blank email fields: {patrol} = name in lower case,
		// letters and digits only. Scout email: {first}, {last}.
		'patrol_email'        => '',
		'patrol_email_pl'     => '',
		'patrol_email_scouts' => '',
		'patrol_email_pasms'  => '',
		'scout_email'         => '',
		'patrols_note'        => '', // Shown under the email buttons, e.g. "Parents are copied…".
		'patrols_by_section'  => 0, // 0.4.59: [trp_patrols] / [trp_patrol_roster] grouped under section headings.
		'patrols_accent'      => '', // 0.4.60: colour for the patrols pages (#hex); blank = the theme's main colour.
		'patrol_sections'     => array(), // 0.4.59: sections in order: [ [ code, name ], … ] (code = the patrol's Section, e.g. RSP).
		'eagle_photo_folder'  => 'eagles', // Eagle portraits go in wp-content/uploads/{this}.
		'eagle_default_photo' => 0, // Media ID: the Eagles' Nest picture for no photo / Eagle privacy.
		'history_public'      => 0, // Troop history page: 0 = signed-in only, 1 = everyone.
		'ns_form_register'    => 33, // WS Form "Registering Scout (Integrated)" (New Scouts dashboard).
		'ns_form_transfer'    => 40, // WS Form "Transferring Scout (Integrated)".
		'ns_since'            => '', // Y-m-d: bring in submissions from this day on ('' = the day it was first used).
		'dues_forms'          => '58', // WS Form "Renewing Scout Dues (Integrated)": IDs, comma-separated (includes/dues.php, 0.4.54).

		// Notification emails (includes/emails.php; wording is in the trp_email_templates option).
		'email_from_name'     => '', // '' = the unit name.
		'email_reply_to'      => '', // '' = whoever sends the email.
		'notify_signins'      => 0,  // Email when someone uses a TroopPress invite (includes/invites.php).
		'notify_planner'      => 0,  // Email the first time a planner link is opened (includes/planner.php).
		'notify_picks'        => 1,  // Email when a scout saves their online patrol choices (includes/notify.php, 0.4.30).
		'notify_to'           => '', // Who gets those ('' = the site admin address), comma-separated.

		// Activity dots on Patrol Assignments (includes/activity.php). Counts over
		// the last activity_months; '' = that count is not used.
		'activity_months'          => 12,
		'activity_green_campouts'  => 4, // Green: at least this many campouts...
		'activity_green_meetings'  => '', // ...and at least this many meetings.
		// 'activity_red_campouts'    => 0,
		'activity_red_campouts'    => 1, // Red: at most this many campouts (none at all is grey)...
		'activity_red_meetings'    => '', // ...and at most this many meetings.

		// "Move to OSP" in online patrol selection (includes/patrol-picks.php), on the
		// term's first day: osp_age_rank and osp_rank or higher, or osp_age_any with
		// any rank. '' age = that way is not used.
		'osp_age_rank'             => 15,
		'osp_rank'                 => 5, // Rank value (Star).
		'osp_age_any'              => 15.5,

		// Event registration (includes/registration.php).
		'reg_offer_hours'          => 24, // A seat offered from the waitlist is held this long for payment.
		// 'reg_form_id'              => 0, // Now its own option, trp_reg_form_id: the Settings sanitizer dropped it (0.4.33).
		'shared_logins'            => 'scout', // Accounts many families share: WooCommerce treats them as guests (includes/woo-shared-login.php).
		// Grub (0.4.38): charged per person on events that charge grub; bringing
		// some or all of their own food (with a dietary restriction) subtracts.
		'reg_grub_scout'           => 20,
		'reg_grub_adult'           => 25,
		'reg_grub_some'            => 10,
		'reg_grub_all'             => 20,
		// Card processing fees (0.5.0): each paid order costs card_fee_fixed + card_fee_percent % of
		// its total, for net income on events. Orders paid by check, bank transfer or cash have none.
		'card_fee_fixed'           => 0.30,
		'card_fee_percent'         => 2.9,
		'reg_dietary_choices'      => "None\nLactose intolerant\nVegetarian\nVegan\nOther (explain below)",
		'reg_saved_options'        => array(), // Registrant types and add-ons to add to events: kind, label, description, who, price.
		// Shown on the registration form ({event}, {full_refund_by}, {cancel_by} are filled in).
		'reg_med_policy'           => '<p>If your scout requires medication, you must send that medicine with their <strong>NAME</strong>, <strong>MEDICATION NAME</strong> and <strong>DOSAGE</strong> clearly marked.</p>',
		'reg_conduct'              => '<p>Paste the troop\'s Code of Camping Conduct here (Settings &gt; Registration).</p>',
		'reg_cancel_policy'        => '<p>Refunds are available for most campouts if requested in a timely manner. Campout costs are typically divided into the following categories:</p>'
			. '<ul><li>Base registration and activity fee</li><li>Food (a.k.a. grub) costs</li><li>Transportation costs (if applicable)</li></ul>'
			. '<p><strong>Full refund (all costs):</strong> until {full_refund_by}.</p>'
			. '<p><strong>After that:</strong></p><ul><li>Food costs: not refundable, because food is bought in advance.</li>'
			. '<li>Transportation costs: refunds are not guaranteed, but may be given if a replacement is found from the waitlist.</li>'
			. '<li>Base and activity fees: may be refunded at the unit\'s discretion, depending on commitments made.</li></ul>'
			. '<p>Campouts with outside per-person registration fees (Camporee, Trail to Troop, etc.) may have stricter cancellation policies.</p>'
			. '<p><strong>No refunds after {cancel_by}.</strong></p>',

		// Expenses dashboard (includes/expenses.php).
		'expense_form_scout'       => 39, // WS Form "Grubmaster / Quartermaster / Other Expense Submission".
		'expense_form_adult'       => 25, // WS Form "Expense Reimbursement Request".
		'expense_grub_rate'        => 20, // Grub allowance per person, in dollars.
	);
}

/**
 * Capability needed to view and edit TroopPress data. The roster holds
 * youth personal data, so the default is administrators only.
 * (Moved here from admin/entities.php so the front end can use it too.)
 *
 * @return string
 */
function trp_admin_capability() {
	return apply_filters( 'trp_admin_capability', 'manage_options' );
}

/**
 * All settings, with defaults for anything not saved yet.
 *
 * @return array
 */
function trp_get_settings() {
	$saved = get_option( 'trp_settings', array() );
	return array_merge( trp_settings_defaults(), is_array( $saved ) ? $saved : array() );
}

/**
 * @param string $key Setting name.
 * @return mixed
 */
function trp_get_setting( $key ) {
	$settings = trp_get_settings();
	return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
}

/**
 * How names are sorted in POR lists: 'last' or 'first'.
 *
 * @return string
 */
function trp_name_sort() {
	return 'first' === trp_get_setting( 'name_sort' ) ? 'first' : 'last';
}

/**
 * ORDER BY expression for names, following the name sort setting. The first
 * name is the "goes by" name when there is one, as shown on the site.
 *
 * @param string $alias Roster table alias.
 * @return string
 */
function trp_name_order_sql( $alias = 'r' ) {
	$first = "COALESCE(NULLIF({$alias}.goes_by, ''), {$alias}.first_name)";
	return 'first' === trp_name_sort() ? "{$first}, {$alias}.last_name" : "{$alias}.last_name, {$first}";
}

/**
 * Lower-case sort key for a roster row, matching trp_name_order_sql().
 *
 * @param array $row first_name, last_name, goes_by.
 * @return string
 */
function trp_name_sort_key( $row ) {
	$first = ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'];
	$key   = 'first' === trp_name_sort() ? $first . ' ' . $row['last_name'] : $row['last_name'] . ' ' . $first;
	return strtolower( remove_accents( $key ) );
}

/**
 * @return array slug => label
 */
function trp_unit_types() {
	return apply_filters(
		'trp_unit_types',
		array(
			'troop' => __( 'Troop', 'troop_press' ),
			'crew'  => __( 'Crew', 'troop_press' ),
			'ship'  => __( 'Ship', 'troop_press' ),
		)
	);
}

/**
 * Why someone left the unit (roster: left_reason, with date_left; 1.27.0).
 *
 * @return array key => label
 */
function trp_left_reasons() {
	return apply_filters(
		'trp_left_reasons',
		array(
			'transferred' => __( 'Transferred to another unit', 'troop_press' ),
			'moved'       => __( 'Moved away', 'troop_press' ),
			'aged_out'    => __( 'Aged out', 'troop_press' ),
			'dropped'     => __( 'Stopped coming', 'troop_press' ),
			'other'       => __( 'Other', 'troop_press' ),
		)
	);
}

/**
 * When and why someone left, as one line: "Left March 3, 2026 · Transferred
 * to another unit · Troop 1000". '' when no date is recorded or they are Active
 * (a date left from before they came back is kept, but not used).
 *
 * @param array $person Roster row (status, date_left, left_reason, left_note).
 * @return string
 */
function trp_left_text( $person ) {
	$left = trp_date_left( $person );
	if ( ! $left ) {
		return '';
	}
	$reasons = trp_left_reasons();
	$parts   = array( sprintf( /* translators: %s: date */ __( 'Left %s', 'troop_press' ), mysql2date( get_option( 'date_format' ), $left ) ) );
	if ( ! empty( $person['left_reason'] ) ) {
		$parts[] = isset( $reasons[ $person['left_reason'] ] ) ? $reasons[ $person['left_reason'] ] : $person['left_reason'];
	}
	if ( ! empty( $person['left_note'] ) ) {
		$parts[] = $person['left_note'];
	}
	return implode( ' · ', $parts );
}

/**
 * The date someone left, if they are not Active and one is recorded.
 *
 * @param array $person Roster row.
 * @return string|null Y-m-d
 */
function trp_date_left( $person ) {
	if ( empty( $person['date_left'] ) || '0000-00-00' === $person['date_left'] || ( isset( $person['status'] ) && 'active' === $person['status'] ) ) {
		return null;
	}
	return $person['date_left'];
}

/**
 * e.g. "Troop 55", or just "Troop" if no number is set.
 *
 * @return string
 */
function trp_unit_name() {
	$settings = trp_get_settings();
	$types    = trp_unit_types();
	$type     = isset( $types[ $settings['unit_type'] ] ) ? $types[ $settings['unit_type'] ] : '';
	return trim( $type . ' ' . $settings['unit_number'] );
}

/**
 * Number of days in a month, ignoring leap years so a saved date works every year.
 *
 * @param int $month 1-12.
 * @return int
 */
function trp_days_in_month( $month ) {
	return (int) gmdate( 't', gmmktime( 0, 0, 0, (int) $month, 1, 2001 ) );
}

/**
 * The POR terms in a year. Each term ends the day before the next one starts.
 *
 * @param array|null $settings Settings (defaults to the saved ones).
 * @return array[] Each: array( 'start' => array( month, day ), 'end' => array( month, day ), 'label' => 'January 1 – June 30' ).
 */
function trp_term_ranges( $settings = null ) {
	$settings = $settings ? $settings : trp_get_settings();

	$starts = array( array( (int) $settings['term1_month'], (int) $settings['term1_day'] ) );
	if ( 6 === (int) $settings['term_length'] ) {
		$starts[] = array( (int) $settings['term2_month'], (int) $settings['term2_day'] );
	}

	$ranges = array();
	foreach ( $starts as $i => $start ) {
		$next  = $starts[ ( $i + 1 ) % count( $starts ) ];
		$end_t = gmmktime( 0, 0, 0, $next[0], $next[1] - 1, 2001 ); // Day before the next start.
		$end   = array( (int) gmdate( 'n', $end_t ), (int) gmdate( 'j', $end_t ) );

		$end_label = date_i18n( 'F j', $end_t );
		if ( 3 === $next[0] && 1 === $next[1] ) {
			$end_label .= '/29'; // Ends on the last day of February, which is the 29th in leap years.
		}

		$ranges[] = array(
			'start' => $start,
			'end'   => $end,
			'label' => date_i18n( 'F j', gmmktime( 0, 0, 0, $start[0], $start[1], 2001 ) ) . ' – ' . $end_label,
		);
	}
	return $ranges;
}

/**
 * @return array abbreviation => name
 */
function trp_us_states() {
	return array(
		'AL' => 'Alabama',
		'AK' => 'Alaska',
		'AZ' => 'Arizona',
		'AR' => 'Arkansas',
		'CA' => 'California',
		'CO' => 'Colorado',
		'CT' => 'Connecticut',
		'DE' => 'Delaware',
		'DC' => 'District of Columbia',
		'FL' => 'Florida',
		'GA' => 'Georgia',
		'HI' => 'Hawaii',
		'ID' => 'Idaho',
		'IL' => 'Illinois',
		'IN' => 'Indiana',
		'IA' => 'Iowa',
		'KS' => 'Kansas',
		'KY' => 'Kentucky',
		'LA' => 'Louisiana',
		'ME' => 'Maine',
		'MD' => 'Maryland',
		'MA' => 'Massachusetts',
		'MI' => 'Michigan',
		'MN' => 'Minnesota',
		'MS' => 'Mississippi',
		'MO' => 'Missouri',
		'MT' => 'Montana',
		'NE' => 'Nebraska',
		'NV' => 'Nevada',
		'NH' => 'New Hampshire',
		'NJ' => 'New Jersey',
		'NM' => 'New Mexico',
		'NY' => 'New York',
		'NC' => 'North Carolina',
		'ND' => 'North Dakota',
		'OH' => 'Ohio',
		'OK' => 'Oklahoma',
		'OR' => 'Oregon',
		'PA' => 'Pennsylvania',
		'RI' => 'Rhode Island',
		'SC' => 'South Carolina',
		'SD' => 'South Dakota',
		'TN' => 'Tennessee',
		'TX' => 'Texas',
		'UT' => 'Utah',
		'VT' => 'Vermont',
		'VA' => 'Virginia',
		'WA' => 'Washington',
		'WV' => 'West Virginia',
		'WI' => 'Wisconsin',
		'WY' => 'Wyoming',
		'AS' => 'American Samoa',
		'GU' => 'Guam',
		'MP' => 'Northern Mariana Islands',
		'PR' => 'Puerto Rico',
		'VI' => 'U.S. Virgin Islands',
	);
}
