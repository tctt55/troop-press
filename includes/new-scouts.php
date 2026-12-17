<?php
/**
 * New Scouts (1.19.0): the new-scout dashboard (dues, forms, NSCO, transfer,
 * welcome kit, name tag), filled from the two WS Form registration forms.
 *
 *   trp_new_scouts  One row per registration. wsf_submit_id is the WS Form
 *                   submission it came from (NULL when added by hand), so each
 *                   submission is brought in once.
 *
 * How registrations arrive: the WS Form forms stay as they are (they hand off
 * to WooCommerce and Square). TroopPress reads their saved submissions from WS
 * Form's own tables (trp_ns_sync()): when WS Form finishes a submission, when
 * a WooCommerce order is paid, every hour, and whenever the dashboard opens.
 * Only submissions from the "Bring in registrations from" date on are read.
 *
 * Each registration is also saved to the roster (trp_ns_save_roster()): the
 * scout is matched by BSA ID or name (and date of birth when known), else
 * added as an active youth. Blank roster fields are filled in. The scout's
 * email and the parents' emails and phones go in Contacts on the scout's
 * record, labelled Scout / Parent 1 / Parent 2 (trp_ns_save_contacts()).
 *
 * Who can see it: TroopPress admins, and anyone with the trp_new_scouts
 * capability (the "New Scout Coordinator" role).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_NS_CAP', 'trp_new_scouts' );

function trp_ns_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_new_scouts';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_new_scout_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_ns_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned DEFAULT NULL,
  wsf_submit_id bigint(20) unsigned DEFAULT NULL,
  wsf_form_id bigint(20) unsigned DEFAULT NULL,
  scout_year varchar(9) NOT NULL DEFAULT '',
  reg_type varchar(10) NOT NULL DEFAULT 'new',
  submitted_at datetime DEFAULT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  name_tag varchar(100) DEFAULT NULL,
  dob date DEFAULT NULL,
  bsa_id int(11) DEFAULT NULL,
  scout_email varchar(100) DEFAULT NULL,
  parent1_email varchar(100) DEFAULT NULL,
  parent1_phone varchar(30) DEFAULT NULL,
  parent2_email varchar(100) DEFAULT NULL,
  parent2_phone varchar(30) DEFAULT NULL,
  school varchar(150) DEFAULT NULL,
  grade tinyint(3) unsigned DEFAULT NULL,
  from_unit varchar(60) DEFAULT NULL,
  aol varchar(10) DEFAULT NULL,
  aol_date date DEFAULT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  national_dues varchar(20) NOT NULL DEFAULT '',
  troop_dues varchar(20) NOT NULL DEFAULT '',
  consent_release varchar(20) NOT NULL DEFAULT '',
  consent_medical varchar(20) NOT NULL DEFAULT '',
  medical_forms varchar(20) NOT NULL DEFAULT '',
  nsco tinyint(1) NOT NULL DEFAULT 0,
  parent_nsco tinyint(1) NOT NULL DEFAULT 0,
  transfer_done tinyint(1) NOT NULL DEFAULT 0,
  welcome_kit tinyint(1) NOT NULL DEFAULT 0,
  name_tag_done tinyint(1) NOT NULL DEFAULT 0,
  archived tinyint(1) NOT NULL DEFAULT 0,
  notes text,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY wsf_submit_id (wsf_submit_id),
  KEY roster_id (roster_id),
  KEY scout_year (scout_year)
) {$charset};"
	);
}

/* ----- Who can see it ----- */

function trp_add_new_scout_role() {
	if ( ! get_role( 'trp_new_scout_coordinator' ) ) {
		add_role(
			'trp_new_scout_coordinator',
			__( 'New Scout Coordinator', 'troop_press' ),
			array(
				'read'     => true,
				TRP_NS_CAP => true,
			)
		);
	}
}
add_action( 'init', 'trp_add_new_scout_role' );

/** TroopPress admins can always use the dashboard. */
function trp_ns_grant_admins( $allcaps ) {
	if ( ! empty( $allcaps[ trp_admin_capability() ] ) ) {
		$allcaps[ TRP_NS_CAP ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'trp_ns_grant_admins' );

/* ----- Lists ----- */

/** @return array code => label */
function trp_ns_types() {
	return array(
		'new'   => __( 'New Scout', 'troop_press' ),
		'cub'   => __( 'Transferring Cub', 'troop_press' ),
		'scout' => __( 'Transferring Scout', 'troop_press' ),
	);
}

/**
 * Choices for the dashboard's select columns.
 *
 * @return array column => [ code => label ]
 */
function trp_ns_choices() {
	$forms = array(
		''             => '—',
		'received'     => __( 'Received', 'troop_press' ),
		'not_received' => __( 'Not Received', 'troop_press' ),
	);
	return apply_filters(
		'trp_ns_choices',
		array(
			'national_dues'   => array(
				''        => '—',
				'paid'    => __( 'Paid', 'troop_press' ),
				'tbd'     => __( 'TBD if Required', 'troop_press' ),
				'current' => __( 'Transfer - Dues Current', 'troop_press' ),
				'due'     => __( 'Not Paid', 'troop_press' ),
			),
			'troop_dues'      => array(
				''             => '—',
				'received'     => __( 'Received', 'troop_press' ),
				'not_received' => __( 'Not Received', 'troop_press' ),
				'dual'         => __( 'Dual Registered (Ignore)', 'troop_press' ),
			),
			'consent_release' => $forms,
			'consent_medical' => $forms,
			'medical_forms'   => $forms,
		)
	);
}

/** @return array checkbox column => label */
function trp_ns_checks() {
	return array(
		'nsco'          => __( 'Registered for NSCO', 'troop_press' ),
		'parent_nsco'   => __( 'Parent registered for NSCO', 'troop_press' ),
		'transfer_done' => __( 'Transfer', 'troop_press' ),
		'welcome_kit'   => __( 'Welcome Kit', 'troop_press' ),
		'name_tag_done' => __( 'Name Tag', 'troop_press' ),
	);
}

/** Choice values that count as done. */
function trp_ns_done_values() {
	return array( 'paid', 'current', 'received', 'dual' );
}

/**
 * Items still to do for a row (for the "To do" column).
 *
 * @param array $row Row.
 * @return string[] Labels.
 */
function trp_ns_todo( $row ) {
	$labels = array(
		'national_dues'   => __( 'National dues', 'troop_press' ),
		'troop_dues'      => __( 'Troop dues', 'troop_press' ),
		'consent_release' => __( 'Consent and Hold Harmless', 'troop_press' ),
		'consent_medical' => __( 'Consent to Medical Care', 'troop_press' ),
	) + trp_ns_checks();
	$todo = array();
	foreach ( $labels as $key => $label ) {
		if ( 'transfer_done' === $key && 'new' === $row['reg_type'] ) {
			continue; // Only transfers are transferred.
		}
		if ( 'tbd' === $row[ $key ] ) {
			continue; // National dues not needed unless it turns out they are.
		}
		$done = isset( trp_ns_checks()[ $key ] ) ? (int) $row[ $key ] : in_array( $row[ $key ], trp_ns_done_values(), true );
		if ( ! $done ) {
			$todo[] = $label;
		}
	}
	return $todo;
}

/**
 * The troop (scout) year a date falls in: September to August.
 *
 * @param string $date Y-m-d….
 * @return string e.g. "2026-2027".
 */
function trp_ns_scout_year( $date ) {
	$start_month = (int) apply_filters( 'trp_ns_year_start_month', 9 );
	$y           = (int) substr( $date, 0, 4 );
	$m           = (int) substr( $date, 5, 2 );
	$first       = $m >= $start_month ? $y : $y - 1;
	return $first . '-' . ( $first + 1 );
}

/** Graduation year for a grade in the school year of a date (school years start in August). */
function trp_ns_grad_year( $grade, $date ) {
	$grade = (int) $grade;
	if ( $grade < 1 || $grade > 12 ) {
		return null;
	}
	$y     = (int) substr( $date, 0, 4 );
	$start = (int) substr( $date, 5, 2 ) >= 8 ? $y : $y - 1;
	return $start + 1 + ( 12 - $grade );
}

/* ----- WS Form ----- */

/**
 * The WS Form forms and which field holds what.
 *
 * Field IDs are the ones in the two forms ("Registering Scout (Integrated)"
 * and "Transferring Scout (Integrated)"). If a form is rebuilt and its field
 * IDs change, change them here with the trp_ns_wsf_forms filter.
 *
 * @return array form ID => { kind: register|transfer, fields: key => field ID }
 */
function trp_ns_wsf_forms() {
	$forms    = array();
	$register = (int) trp_get_setting( 'ns_form_register' );
	$transfer = (int) trp_get_setting( 'ns_form_transfer' );
	if ( $register ) {
		$forms[ $register ] = array(
			'kind'   => 'register',
			'fields' => array(
				'first_name'      => 480,
				'last_name'       => 481,
				'scout_email'     => 482,
				'parent1_email'   => 483,
				'parent1_phone'   => 484,
				'parent2_email'   => 485,
				'parent2_phone'   => 486,
				'school'          => 487,
				'grade'           => 488,
				'consent_release' => 490,
				'consent_medical' => 491,
			),
		);
	}
	if ( $transfer ) {
		$forms[ $transfer ] = array(
			'kind'   => 'transfer',
			'fields' => array(
				'first_name'      => 632,
				'last_name'       => 633,
				'name_tag'        => 718,
				'dob'             => 719,
				'bsa_id'          => 720,
				'from_unit_type'  => 721,
				'from_unit_no'    => 722,
				'aol'             => 723,
				'aol_date'        => 724,
				'scout_email'     => 634,
				'parent1_email'   => 635,
				'parent1_phone'   => 636,
				'parent2_email'   => 637,
				'parent2_phone'   => 638,
				'school'          => 639,
				'grade'           => 640,
				'consent_release' => 641,
				'consent_medical' => 642,
			),
		);
	}
	return apply_filters( 'trp_ns_wsf_forms', $forms );
}

/**
 * Submissions from this day on are brought in: the "Bring in registrations
 * from" setting, else the day the pull first ran (old registrations are not
 * brought in unless that date is moved back).
 *
 * @return string Y-m-d
 */
function trp_ns_since() {
	$since = (string) trp_get_setting( 'ns_since' );
	if ( '' === $since ) {
		$since = (string) get_option( 'trp_ns_started' );
		if ( '' === $since ) {
			$since = wp_date( 'Y-m-d' );
			update_option( 'trp_ns_started', $since, false );
		}
	}
	return $since;
}

/** @return bool WS Form's tables are in this database. */
function trp_ns_wsf_available() {
	global $wpdb;
	static $ok = null;
	if ( null === $ok ) {
		$ok = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wsf_submit_meta' ) ) );
	}
	return $ok;
}

/**
 * A submission's field values, by field ID. Uses WS Form itself when it can
 * (it handles encrypted submissions), else reads its table.
 *
 * @param int $submit_id Submission.
 * @return array field ID => raw value
 */
function trp_ns_wsf_values( $submit_id ) {
	global $wpdb;
	$values = array();
	if ( class_exists( 'WS_Form_Submit' ) ) {
		try {
			$submit     = new WS_Form_Submit();
			$submit->id = (int) $submit_id;
			$submit->db_read( true, true );
			foreach ( (array) $submit->meta as $key => $meta ) {
				if ( preg_match( '/^field_(\d+)$/', (string) $key, $m ) ) {
					$values[ (int) $m[1] ] = is_array( $meta ) && array_key_exists( 'value', $meta ) ? $meta['value'] : $meta;
				}
			}
		} catch ( Throwable $e ) {
			$values = array();
		}
	}
	if ( ! $values ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->prefix}wsf_submit_meta WHERE parent_id = %d", $submit_id ), ARRAY_A ) as $m ) {
			if ( preg_match( '/^field_(\d+)$/', $m['meta_key'], $k ) ) {
				$values[ (int) $k[1] ] = maybe_unserialize( $m['meta_value'] );
			}
		}
	}
	return $values;
}

/**
 * A field value as text: lists (selects, radios) joined, files as their names.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function trp_ns_text( $value ) {
	$value = maybe_unserialize( $value );
	if ( is_array( $value ) ) {
		$parts = array();
		foreach ( $value as $v ) {
			if ( is_array( $v ) || is_object( $v ) ) {
				$v = (array) $v;
				$v = isset( $v['name'] ) ? $v['name'] : ( isset( $v['value'] ) ? $v['value'] : '' );
			}
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$parts[] = trim( (string) $v );
			}
		}
		return implode( ', ', $parts );
	}
	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/** A typed date (m/d/Y, Y-m-d, "May 3, 2014") as Y-m-d, or null. */
function trp_ns_date( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return null;
	}
	if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', $text, $m ) ) {
		$y = strlen( $m[3] ) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
		return checkdate( (int) $m[1], (int) $m[2], $y ) ? sprintf( '%04d-%02d-%02d', $y, $m[1], $m[2] ) : null;
	}
	$ts = strtotime( $text );
	return $ts ? gmdate( 'Y-m-d', $ts ) : null;
}

/**
 * A dashboard row from a submission (not saved).
 *
 * @param array $form   Form definition from trp_ns_wsf_forms().
 * @param array $values Field ID => raw value.
 * @param array $submit Submission row (id, form_id, date_added).
 * @return array
 */
function trp_ns_row_from_submission( $form, $values, $submit ) {
	$get   = function ( $key ) use ( $form, $values ) {
		$id = isset( $form['fields'][ $key ] ) ? (int) $form['fields'][ $key ] : 0;
		return $id && isset( $values[ $id ] ) ? trp_ns_text( $values[ $id ] ) : '';
	};
	$email = function ( $key ) use ( $get ) {
		$e = sanitize_email( $get( $key ) );
		return $e ? mb_substr( strtolower( $e ), 0, 100 ) : null;
	};
	$phone = function ( $key ) use ( $get ) {
		$p = sanitize_text_field( $get( $key ) );
		return '' !== $p ? mb_substr( $p, 0, 30 ) : null;
	};
	$date  = get_date_from_gmt( $submit['date_added'] );

	if ( 'transfer' === $form['kind'] ) {
		$type = false !== stripos( $get( 'from_unit_type' ), 'pack' ) ? 'cub' : 'scout';
	} else {
		$type = 'new';
	}
	$unit = trim( $get( 'from_unit_type' ) . ' ' . $get( 'from_unit_no' ) );
	$unit = trim( preg_replace( '/\s*\((Cub Scouts|Scouts BSA)\)/i', '', $unit ) );

	// The BSA ID box starts out filled with the scout's name: keep digits only.
	$bsa = preg_replace( '/\D/', '', $get( 'bsa_id' ) );
	$bsa = strlen( $bsa ) >= 6 && strlen( $bsa ) <= 10 ? (int) $bsa : null;

	$tag   = sanitize_text_field( $get( 'name_tag' ) );
	$first = mb_substr( sanitize_text_field( $get( 'first_name' ) ), 0, 100 );
	$last  = mb_substr( sanitize_text_field( $get( 'last_name' ) ), 0, 100 );
	if ( strcasecmp( trim( $tag ), trim( $first . ' ' . $last ) ) === 0 ) {
		$tag = '';
	}
	$file  = function ( $key ) use ( $get ) {
		return '' !== $get( $key ) ? 'received' : 'not_received';
	};
	$defaults = apply_filters(
		'trp_ns_dues_defaults',
		array(
			'new'   => array( 'paid', 'received' ),
			'cub'   => array( 'current', 'received' ),
			'scout' => array( 'current', 'received' ),
		)
	);
	$aol = $get( 'aol' );

	return array(
		'wsf_submit_id'   => (int) $submit['id'],
		'wsf_form_id'     => (int) $submit['form_id'],
		'scout_year'      => trp_ns_scout_year( $date ),
		'reg_type'        => $type,
		'submitted_at'    => $date,
		'first_name'      => $first,
		'last_name'       => $last,
		'name_tag'        => '' !== $tag ? mb_substr( $tag, 0, 100 ) : null,
		'dob'             => trp_ns_date( $get( 'dob' ) ),
		'bsa_id'          => $bsa,
		'scout_email'     => $email( 'scout_email' ),
		'parent1_email'   => $email( 'parent1_email' ),
		'parent1_phone'   => $phone( 'parent1_phone' ),
		'parent2_email'   => $email( 'parent2_email' ),
		'parent2_phone'   => $phone( 'parent2_phone' ),
		'school'          => ( $s = sanitize_text_field( $get( 'school' ) ) ) ? mb_substr( $s, 0, 150 ) : null,
		'grade'           => ( $g = (int) $get( 'grade' ) ) >= 1 && $g <= 12 ? $g : null,
		'from_unit'       => '' !== $unit ? mb_substr( sanitize_text_field( $unit ), 0, 60 ) : null,
		'aol'             => '' !== $aol ? ( 0 === stripos( $aol, 'yes' ) ? 'yes' : 'not_yet' ) : null,
		'aol_date'        => trp_ns_date( $get( 'aol_date' ) ),
		'national_dues'   => isset( $defaults[ $type ][0] ) ? $defaults[ $type ][0] : '',
		'troop_dues'      => isset( $defaults[ $type ][1] ) ? $defaults[ $type ][1] : '',
		'consent_release' => $file( 'consent_release' ),
		'consent_medical' => $file( 'consent_medical' ),
	);
}

/**
 * Bring in new WS Form registrations. Safe to call often: a submission
 * already brought in is skipped, and only one run happens at a time.
 *
 * @return array { added, errors[] }
 */
function trp_ns_sync() {
	global $wpdb;
	$result = array(
		'added'  => 0,
		'errors' => array(),
	);
	$forms = trp_ns_wsf_forms();
	if ( ! $forms || ! trp_ns_wsf_available() ) {
		return $result;
	}
	if ( get_transient( 'trp_ns_sync_lock' ) ) {
		return $result;
	}
	set_transient( 'trp_ns_sync_lock', 1, MINUTE_IN_SECONDS );

	$since = trp_ns_since();
	$table = trp_ns_table();
	$ids   = implode( ',', array_map( 'intval', array_keys( $forms ) ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$subs = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT s.id, s.form_id, s.date_added FROM {$wpdb->prefix}wsf_submit s
			LEFT JOIN {$table} n ON n.wsf_submit_id = s.id
			WHERE s.form_id IN ({$ids}) AND s.status NOT IN ('draft', 'spam', 'trash') AND s.date_added >= %s AND n.id IS NULL
			ORDER BY s.id",
			get_gmt_from_date( $since . ' 00:00:00' )
		),
		ARRAY_A
	);
	// phpcs:enable
	$now = current_time( 'mysql', true );
	foreach ( (array) $subs as $s ) {
		$row = trp_ns_row_from_submission( $forms[ (int) $s['form_id'] ], trp_ns_wsf_values( (int) $s['id'] ), $s );
		if ( '' === $row['first_name'] && '' === $row['last_name'] ) {
			continue;
		}
		$row['created_at'] = $now;
		$row['updated_at'] = $now;
		if ( ! $wpdb->insert( $table, $row ) ) {
			/* translators: 1: submission ID, 2: database error */
			$result['errors'][] = sprintf( __( 'WS Form submission #%1$d: %2$s', 'troop_press' ), $s['id'], $wpdb->last_error );
			continue;
		}
		$id = (int) $wpdb->insert_id;
		trp_ns_save_roster( $id );
		++$result['added'];
		do_action( 'trp_ns_registration_added', $id, $row );
	}
	delete_transient( 'trp_ns_sync_lock' );
	if ( $result['added'] || $result['errors'] ) {
		update_option( 'trp_ns_last_sync', array( 'at' => current_time( 'mysql' ) ) + $result, false );
	}
	return $result;
}

/** Run the pull after WS Form saves a submission or WooCommerce takes payment. */
function trp_ns_sync_soon() {
	if ( ! wp_next_scheduled( 'trp_ns_sync_event' ) ) {
		wp_schedule_single_event( time() + 30, 'trp_ns_sync_event' );
	}
}
add_action( 'wsf_submit_post_complete', 'trp_ns_sync_soon', 99 );
add_action( 'woocommerce_order_status_processing', 'trp_ns_sync_soon', 99 );
add_action( 'woocommerce_order_status_completed', 'trp_ns_sync_soon', 99 );
add_action( 'trp_ns_sync_event', 'trp_ns_sync' );

/** Hourly pull, in case the hooks above did not fire. */
function trp_ns_schedule() {
	if ( ! wp_next_scheduled( 'trp_ns_sync_hourly' ) && ( trp_get_setting( 'ns_form_register' ) || trp_get_setting( 'ns_form_transfer' ) ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'trp_ns_sync_hourly' );
	}
}
add_action( 'init', 'trp_ns_schedule' );
add_action( 'trp_ns_sync_hourly', 'trp_ns_sync' );

/* ----- Roster ----- */

/**
 * The roster youth a registration is, or 0: same BSA ID; else same last name
 * and first name (or nickname), and the same date of birth when both are known.
 *
 * @param array $row Registration.
 * @return int
 */
function trp_ns_find_roster( $row ) {
	global $wpdb;
	$roster = $wpdb->prefix . 'trp_roster';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! empty( $row['bsa_id'] ) ) {
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE bsa_id = %d", $row['bsa_id'] ) );
		if ( $id ) {
			return $id;
		}
	}
	$people = $wpdb->get_results( $wpdb->prepare( "SELECT id, first_name, goes_by, dob, bsa_id FROM {$roster} WHERE member_type = 'youth' AND last_name = %s", $row['last_name'] ), ARRAY_A );
	// phpcs:enable
	$norm  = function ( $s ) {
		return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
	};
	$tag   = ! empty( $row['name_tag'] ) ? strtok( $row['name_tag'], ' ' ) : '';
	$found = array();
	foreach ( $people as $p ) {
		$names = array_filter( array( $norm( $p['first_name'] ), $norm( $p['goes_by'] ) ) );
		if ( ! array_intersect( $names, array_filter( array( $norm( $row['first_name'] ), $norm( $tag ) ) ) ) ) {
			continue;
		}
		if ( ! empty( $row['dob'] ) && ! empty( $p['dob'] ) && $row['dob'] !== $p['dob'] ) {
			continue;
		}
		if ( ! empty( $row['bsa_id'] ) && ! empty( $p['bsa_id'] ) && (int) $row['bsa_id'] !== (int) $p['bsa_id'] ) {
			continue;
		}
		$found[] = (int) $p['id'];
	}
	return 1 === count( $found ) ? $found[0] : 0;
}

/**
 * Save a registration to the roster: link (or add) the scout, fill in blank
 * roster fields, add their email to Contacts and their destination patrol.
 *
 * @param int   $id        Registration.
 * @param array $overwrite Roster fields to replace even when filled in (the
 *                         ones just changed on the dashboard); others are
 *                         only filled in when blank.
 * @return int|WP_Error Roster ID.
 */
function trp_ns_save_roster( $id, $overwrite = array() ) {
	global $wpdb;
	$table  = trp_ns_table();
	$roster = $wpdb->prefix . 'trp_roster';
	$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row || '' === trim( $row['first_name'] . $row['last_name'] ) ) {
		return new WP_Error( 'trp_ns', __( 'The registration has no name.', 'troop_press' ) );
	}
	$now = current_time( 'mysql', true );

	$goes_by = '';
	if ( $row['name_tag'] ) {
		$word = strtok( trim( $row['name_tag'] ), ' ' );
		if ( $word && strcasecmp( $word, $row['first_name'] ) !== 0 ) {
			$goes_by = mb_substr( $word, 0, 45 );
		}
	}
	$values = array(
		'first_name'  => $row['first_name'],
		'last_name'   => $row['last_name'],
		'goes_by'     => $goes_by,
		'dob'         => $row['dob'],
		'bsa_id'      => $row['bsa_id'] ? (int) $row['bsa_id'] : null,
		'school'      => $row['school'],
		'grad_year'   => $row['grade'] ? trp_ns_grad_year( $row['grade'], $row['submitted_at'] ? $row['submitted_at'] : $now ) : null,
		'date_joined' => $row['submitted_at'] ? substr( $row['submitted_at'], 0, 10 ) : null,
	);

	$rid = (int) $row['roster_id'];
	if ( $rid && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE id = %d", $rid ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rid = 0; // Removed from the roster since.
	}
	if ( ! $rid ) {
		$rid = trp_ns_find_roster( $row );
	}
	// A BSA ID already on someone else stops the save.
	if ( $values['bsa_id'] ) {
		$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE bsa_id = %d AND id <> %d", $values['bsa_id'], $rid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $other ) {
			/* translators: %d: BSA ID */
			return new WP_Error( 'trp_ns_bsa', sprintf( __( 'BSA ID %d belongs to someone else on the roster, so the roster was not changed.', 'troop_press' ), $values['bsa_id'] ) );
		}
	}

	if ( ! $rid ) {
		$insert = array_filter(
			$values,
			function ( $v ) {
				return null !== $v && '' !== $v;
			}
		) + array(
			'member_type' => 'youth',
			'status'      => 'active',
			'created_at'  => $now,
			'updated_at'  => $now,
		);
		if ( ! $wpdb->insert( $roster, $insert ) ) {
			return new WP_Error( 'trp_ns_insert', $wpdb->last_error );
		}
		$rid = (int) $wpdb->insert_id;
	} else {
		$current = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$roster} WHERE id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$update  = array();
		foreach ( $values as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			if ( 'date_joined' === $key && ! empty( $current[ $key ] ) ) {
				continue; // Keep the first join date.
			}
			if ( ( in_array( $key, (array) $overwrite, true ) || empty( $current[ $key ] ) ) && (string) $current[ $key ] !== (string) $value ) {
				$update[ $key ] = $value;
			}
		}
		if ( $update ) {
			$update['updated_at'] = $now;
			$wpdb->update( $roster, $update, array( 'id' => $rid ) );
		}
	}
	if ( (int) $row['roster_id'] !== $rid ) {
		$wpdb->update( $table, array( 'roster_id' => $rid ), array( 'id' => $id ) );
	}

	// Old: only the scout's own email went in Contacts; parents' stayed on the dashboard.
	// if ( $row['scout_email'] && is_email( $row['scout_email'] ) ) { … insert label 'Scout' … }
	trp_ns_save_contacts( $rid, $row );
	// Their unit address from the Settings pattern, unless one is saved already.
	if ( function_exists( 'trp_unit_email_saved' ) && '' === trp_unit_email_saved( $rid ) ) {
		$unit = trp_unit_email_suggest( array( 'first_name' => $row['first_name'], 'last_name' => $row['last_name'] ) );
		if ( '' !== $unit ) {
			trp_unit_email_set( $rid, $unit );
		}
	}

	if ( $row['patrol_id'] ) {
		trp_ns_set_patrol( $rid, (int) $row['patrol_id'] );
	}
	return $rid;
}

/**
 * Contact slots from a registration: registration column => [ type, label ].
 * Labels are stored as written here (not translated) so they can be matched;
 * "Parent…" labels mark a parent's contact on the scout's record.
 *
 * @return array
 */
function trp_ns_contact_slots() {
	return array(
		'scout_email'   => array( 'email', 'Scout' ),
		'parent1_email' => array( 'email', 'Parent 1' ),
		'parent1_phone' => array( 'phone', 'Parent 1' ),
		'parent2_email' => array( 'email', 'Parent 2' ),
		'parent2_phone' => array( 'phone', 'Parent 2' ),
	);
}

/**
 * Put a registration's emails and phones in Contacts on the scout's record
 * (source 'registration', labelled Scout / Parent 1 / Parent 2). Each slot
 * keeps one contact: a changed value replaces it, a cleared value removes
 * it. A value already on the record under any label is not added twice.
 * Contacts from other sources (the my.scouting import, typed in) are left alone.
 *
 * @param int   $rid Roster ID.
 * @param array $row Registration.
 */
function trp_ns_save_contacts( $rid, $row ) {
	global $wpdb;
	$contacts = $wpdb->prefix . 'trp_contacts';
	$now      = current_time( 'mysql', true );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( trp_ns_contact_slots() as $field => $slot ) {
		list( $type, $label ) = $slot;
		$value = isset( $row[ $field ] ) ? trim( (string) $row[ $field ] ) : '';
		if ( 'email' === $type && '' !== $value && ! is_email( $value ) ) {
			$value = '';
		}
		$mine = $wpdb->get_row( $wpdb->prepare( "SELECT id, value FROM {$contacts} WHERE roster_id = %d AND type = %s AND label = %s AND source = 'registration' ORDER BY id LIMIT 1", $rid, $type, $label ), ARRAY_A );
		if ( '' === $value ) {
			if ( $mine ) {
				$wpdb->delete( $contacts, array( 'id' => (int) $mine['id'] ) );
			}
			continue;
		}
		if ( $mine && strtolower( $mine['value'] ) === strtolower( $value ) ) {
			continue;
		}
		$elsewhere = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$contacts} WHERE roster_id = %d AND type = %s AND LOWER(value) = %s AND id <> %d", $rid, $type, strtolower( $value ), $mine ? (int) $mine['id'] : 0 ) );
		if ( $elsewhere ) {
			if ( $mine ) {
				$wpdb->delete( $contacts, array( 'id' => (int) $mine['id'] ) );
			}
			continue;
		}
		if ( $mine ) {
			$wpdb->update( $contacts, array( 'value' => mb_substr( $value, 0, 150 ) ), array( 'id' => (int) $mine['id'] ) );
		} else {
			$wpdb->insert(
				$contacts,
				array(
					'roster_id'  => $rid,
					'type'       => $type,
					'value'      => mb_substr( $value, 0, 150 ),
					'label'      => $label,
					'source'     => 'registration',
					'created_at' => $now,
				)
			);
		}
	}
	// phpcs:enable
}

/**
 * Put a scout in their destination patrol for the current term.
 *
 * @param int $roster_id Scout.
 * @param int $patrol_id Patrol.
 */
function trp_ns_set_patrol( $roster_id, $patrol_id ) {
	global $wpdb;
	$members = $wpdb->prefix . 'trp_patrol_members';
	$term    = trp_term_current()['start'];
	$current = $wpdb->get_row( $wpdb->prepare( "SELECT id, patrol_id FROM {$members} WHERE roster_id = %d AND term_start = %s", $roster_id, $term ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $current ) {
		$wpdb->insert(
			$members,
			array(
				'term_start' => $term,
				'patrol_id'  => $patrol_id,
				'roster_id'  => $roster_id,
			)
		);
	} elseif ( (int) $current['patrol_id'] !== $patrol_id ) {
		$wpdb->update( $members, array( 'patrol_id' => $patrol_id ), array( 'id' => (int) $current['id'] ) );
	}
}

/* ----- Reading ----- */

/**
 * Registrations for the dashboard.
 *
 * @param string $year     Scout year ("2026-2027") or '' for all.
 * @param bool   $archived Include archived rows.
 * @return array[]
 */
function trp_ns_rows( $year = '', $archived = false ) {
	global $wpdb;
	$table = trp_ns_table();
	$where = array( '1=1' );
	$args  = array();
	if ( '' !== $year ) {
		$where[] = 'n.scout_year = %s';
		$args[]  = $year;
	}
	if ( ! $archived ) {
		$where[] = 'n.archived = 0';
	}
	$sql = "SELECT n.*, p.name AS patrol_name, r.status AS roster_status FROM {$table} n
		LEFT JOIN {$wpdb->prefix}trp_patrols p ON p.id = n.patrol_id
		LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = n.roster_id
		WHERE " . implode( ' AND ', $where ) . ' ORDER BY n.scout_year DESC, n.last_name, n.first_name';
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
}

/** @return string[] Scout years with registrations, newest first. */
function trp_ns_years() {
	global $wpdb;
	return $wpdb->get_col( 'SELECT DISTINCT scout_year FROM ' . trp_ns_table() . " WHERE scout_year <> '' ORDER BY scout_year DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}
