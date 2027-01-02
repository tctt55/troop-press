<?php
/**
 * TroopPress > Settings: unit details and POR term dates.
 * Values are read with the helpers in includes/settings.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_settings_menu() {
	add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'TroopPress Settings', 'troop_press' ),
		__( 'Settings', 'troop_press' ),
		trp_admin_capability(),
		'trp-settings',
		'trp_settings_render_page'
	);
}
add_action( 'admin_menu', 'trp_settings_menu', 20 );

function trp_settings_register() {
	register_setting(
		'trp_settings_group',
		'trp_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'trp_settings_sanitize',
			'default'           => trp_settings_defaults(),
		)
	);
	// Email wording (Emails tab), saved with the same form.
	register_setting(
		'trp_settings_group',
		'trp_email_templates',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'trp_email_templates_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'trp_settings_register' );

/**
 * Email wording: plain text. Wording left the same as the default is stored
 * blank, so later improvements to the default wording still reach it.
 *
 * @param mixed $input key => array( subject, body ).
 * @return array
 */
function trp_email_templates_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$clean = array();
	foreach ( trp_email_templates() as $key => $t ) {
		// options.php has already unslashed the input.
		$subject = isset( $input[ $key ]['subject'] ) ? mb_substr( sanitize_text_field( (string) $input[ $key ]['subject'] ), 0, 200 ) : '';
		$body    = isset( $input[ $key ]['body'] ) ? mb_substr( sanitize_textarea_field( (string) $input[ $key ]['body'] ), 0, 5000 ) : '';
		$body    = str_replace( "\r\n", "\n", $body );
		$clean[ $key ] = array(
			'subject' => $subject === $t['subject'] ? '' : $subject,
			'body'    => trim( $body ) === trim( $t['body'] ) ? '' : $body,
		);
	}
	return $clean;
}

/**
 * "Send me a test" on the Emails tab: the wording as typed (not yet saved),
 * filled in with sample values, to the current user (admin-post: trp_email_test).
 */
function trp_email_handle_test() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_email_test' );
	$key  = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
	$all  = trp_email_templates();
	$user = wp_get_current_user();
	$ok   = false;
	if ( isset( $all[ $key ] ) && is_email( $user->user_email ) ) {
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body    = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
		$ok      = trp_email_send(
			$key,
			array( $user->user_email ),
			trp_email_sample_vars(),
			0,
			array(
				'subject' => '[' . __( 'TEST', 'troop_press' ) . '] ' . ( '' !== trim( $subject ) ? $subject : $all[ $key ]['subject'] ),
				'body'    => '' !== trim( $body ) ? $body : $all[ $key ]['body'],
			)
		);
	}
	wp_safe_redirect( admin_url( 'admin.php?page=trp-settings&trp_test=' . ( $ok ? 'sent' : 'failed' ) . '#emails' ) );
	exit;
}
add_action( 'admin_post_trp_email_test', 'trp_email_handle_test' );

/**
 * Made-up values for tests and the Settings preview.
 *
 * @return array
 */
function trp_email_sample_vars() {
	$date = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +20 days UTC' ) );
	return array(
		'first_name'     => 'Alex',
		'name'           => 'Alex Sample',
		'bsa_id'         => '123456789',
		'patrol'         => 'Flaming Arrows',
		'expires'        => mysql2date( get_option( 'date_format' ), $date ),
		'expires_phrase' => sprintf( /* translators: %s: date */ __( 'expires on %s', 'troop_press' ), mysql2date( get_option( 'date_format' ), $date ) ),
		'when'           => sprintf( /* translators: %d: days */ _n( 'in %d day', 'in %d days', 20, 'troop_press' ), 20 ),
		// Admin notifications (includes/notify.php).
		'positions'      => 'Assistant Scoutmaster',
		'profile_url'    => admin_url( 'admin.php?page=trp-roster' ),
		'how'            => __( 'made a new sign-in', 'troop_press' ),
		'user'           => 'Alex Sample (alexsample)',
		'email'          => 'alex@example.com',
		'invited_to'     => 'alex@example.com',
		'invited_by'     => 'Pat Leader',
		'sent_to'        => 'alexsample@example.com',
		'planner_url'    => home_url( '/meeting-planner/' ),
	);
}

/**
 * Let whoever can use TroopPress save these settings (options.php checks
 * manage_options by default).
 */
function trp_settings_capability() {
	return trp_admin_capability();
}
add_filter( 'option_page_capability_trp_settings_group', 'trp_settings_capability' );

/**
 * @param mixed $input Submitted values.
 * @return array
 */
function trp_settings_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$clean = trp_get_settings();

	$text = function ( $key, $max ) use ( $input ) {
		return isset( $input[ $key ] ) ? mb_substr( sanitize_text_field( $input[ $key ] ), 0, $max ) : '';
	};

	if ( isset( $input['unit_type'] ) && isset( trp_unit_types()[ $input['unit_type'] ] ) ) {
		$clean['unit_type'] = $input['unit_type'];
	}
	$clean['unit_number'] = $text( 'unit_number', 10 );
	$clean['council']     = $text( 'council', 100 );
	$clean['city']        = $text( 'city', 100 );
	$clean['state']       = isset( $input['state'] ) && isset( trp_us_states()[ $input['state'] ] ) ? $input['state'] : '';

	$clean['term_length'] = isset( $input['term_length'] ) && 6 === (int) $input['term_length'] ? 6 : 12;
	$clean['term1_name']  = $text( 'term1_name', 30 );
	$clean['term2_name']  = $text( 'term2_name', 30 );
	$clean['name_sort']   = isset( $input['name_sort'] ) && 'first' === $input['name_sort'] ? 'first' : 'last';

	// Retired with the Roster tabs; the saved values are kept as they are.
	// $roster = trp_admin_entities()['roster']['fields'];
	// foreach ( array( 'type' => 'member_type', 'status' => 'status' ) as $key => $field ) {
	// 	$value = isset( $input[ 'roster_default_' . $key ] ) ? (string) $input[ 'roster_default_' . $key ] : '';
	// 	$clean[ 'roster_default_' . $key ] = '' === $value || isset( $roster[ $field ]['options'][ $value ] ) ? $value : '';
	// }

	foreach ( array( 'term1', 'term2' ) as $term ) {
		$month = isset( $input[ $term . '_month' ] ) ? (int) $input[ $term . '_month' ] : 0;
		$day   = isset( $input[ $term . '_day' ] ) ? (int) $input[ $term . '_day' ] : 0;
		if ( $month < 1 || $month > 12 || $day < 1 ) {
			continue; // Keep the previous value.
		}
		$max = trp_days_in_month( $month );
		if ( $day > $max ) {
			add_settings_error(
				'trp_settings',
				'trp_day_' . $term,
				/* translators: 1: month name, 2: last day used */
				sprintf( __( '%1$s does not have that many days, so %2$d was used.', 'troop_press' ), date_i18n( 'F', gmmktime( 0, 0, 0, $month, 1, 2001 ) ), $max ),
				'warning'
			);
			$day = $max;
		}
		$clean[ $term . '_month' ] = $month;
		$clean[ $term . '_day' ]   = $day;
	}

	if ( 6 === $clean['term_length'] && $clean['term1_month'] === $clean['term2_month'] && $clean['term1_day'] === $clean['term2_day'] ) {
		add_settings_error( 'trp_settings', 'trp_same_terms', __( 'The two terms cannot start on the same day. The second term was set to start six months after the first.', 'troop_press' ) );
		$clean['term2_month'] = ( ( $clean['term1_month'] + 5 ) % 12 ) + 1;
		$clean['term2_day']   = min( $clean['term1_day'], trp_days_in_month( $clean['term2_month'] ) );
	}

	// Applications.
	$clean['apps_open']      = empty( $input['apps_open'] ) ? 0 : 1;
	$clean['apps_cc_scout']  = empty( $input['apps_cc_scout'] ) ? 0 : 1;
	$clean['apps_cc_parent'] = empty( $input['apps_cc_parent'] ) ? 0 : 1;
	$clean['apps_term']      = isset( $input['apps_term'] ) && 'current' === $input['apps_term'] ? 'current' : 'next';

	$close = isset( $input['apps_close'] ) ? sanitize_text_field( $input['apps_close'] ) : '';
	$date  = '' !== $close ? DateTime::createFromFormat( '!Y-m-d', $close ) : false;
	if ( '' === $close || ( $date && $date->format( 'Y-m-d' ) === $close ) ) {
		$clean['apps_close'] = $close;
	} else {
		add_settings_error( 'trp_settings', 'trp_apps_close', __( 'The application closing date was not a valid date, so it was cleared.', 'troop_press' ) );
		$clean['apps_close'] = '';
	}

	foreach ( array( 'apps_emails', 'apps_emails_elected', 'apps_emails_spl', 'apps_emails_coordinator' ) as $key ) {
		$raw  = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
		$good = array();
		$bad  = array();
		foreach ( preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
			if ( is_email( $address ) ) {
				$good[] = sanitize_email( $address );
			} else {
				$bad[] = sanitize_text_field( $address );
			}
		}
		$clean[ $key ] = implode( ', ', array_unique( $good ) );
		if ( $bad ) {
			/* translators: %s: list of rejected addresses */
			add_settings_error( 'trp_settings', 'trp_' . $key, sprintf( __( 'These are not valid email addresses and were left out: %s', 'troop_press' ), implode( ', ', $bad ) ) );
		}
	}

	// Elections.
	$clean['elections_enabled']   = empty( $input['elections_enabled'] ) ? 0 : 1;
	$clean['elections_anonymous'] = empty( $input['elections_anonymous'] ) ? 0 : 1;
	$modes                        = trp_election_modes();
	$mode                         = isset( $input['elections_mode'] ) ? (string) $input['elections_mode'] : '';
	$clean['elections_mode']      = isset( $modes[ $mode ] ) && $modes[ $mode ]['available'] ? $mode : 'offline';
	if ( isset( $input['elections_spl'] ) && isset( trp_election_spl_methods()[ $input['elections_spl'] ] ) ) {
		$clean['elections_spl'] = $input['elections_spl'];
	}
	if ( isset( $input['elections_pl'] ) && isset( trp_election_pl_methods()[ $input['elections_pl'] ] ) ) {
		$clean['elections_pl'] = $input['elections_pl'];
	}
	// Patrol roster: address patterns.
	foreach ( array( 'patrol_email', 'patrol_email_pl', 'patrol_email_scouts', 'patrol_email_pasms', 'scout_email' ) as $key ) {
		$value = $text( $key, 150 );
		$value = preg_replace( '/\s+/', '', $value );
		$token = 'scout_email' === $key ? ( false !== strpos( $value, '{first}' ) || false !== strpos( $value, '{last}' ) ) : false !== strpos( $value, '{patrol}' );
		$test  = str_replace( array( '{patrol}', '{first}', '{last}' ), 'name', $value );
		if ( '' === $value || ( $token && is_email( $test ) ) ) {
			$clean[ $key ] = $value;
		} else {
			/* translators: %s: the pattern entered */
			add_settings_error( 'trp_settings', 'trp_' . $key, sprintf( __( '"%s" is not a usable address pattern (it needs {patrol}, or {first}/{last} for scouts, and an @), so it was not saved.', 'troop_press' ), $value ) );
		}
	}
	$clean['patrols_note'] = $text( 'patrols_note', 250 );
	// Patrol sections (0.4.59): names and order; a changed acronym renames it on its patrols.
	$clean['patrols_by_section'] = empty( $input['patrols_by_section'] ) ? 0 : 1;
	$clean['patrols_accent']     = isset( $input['patrols_accent'] ) ? (string) sanitize_hex_color( trim( (string) $input['patrols_accent'] ) ) : (string) $clean['patrols_accent'];
	if ( isset( $input['patrol_sections']['code'] ) && is_array( $input['patrol_sections']['code'] ) && function_exists( 'trp_patrol_sections_clean' ) ) {
		$clean['patrol_sections'] = trp_patrol_sections_clean( $input['patrol_sections'] );
	}
	// Eagle portraits folder, under uploads: letters, digits, - and _ only, / for subfolders.
	$folder = trim( preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $text( 'eagle_photo_folder', 80 ) ) ), '/' );
	$folder = preg_replace( '#/+#', '/', $folder );
	$clean['eagle_photo_folder'] = '' === $folder ? 'eagles' : $folder;
	$pic                          = isset( $input['eagle_default_photo'] ) ? absint( $input['eagle_default_photo'] ) : 0;
	$clean['eagle_default_photo'] = $pic && wp_attachment_is_image( $pic ) ? $pic : 0;
	$clean['history_public']      = empty( $input['history_public'] ) ? 0 : 1;

	// New Scouts: WS Form form IDs and the first day to bring in.
	$clean['ns_form_register'] = isset( $input['ns_form_register'] ) ? absint( $input['ns_form_register'] ) : 0;
	$clean['ns_form_transfer'] = isset( $input['ns_form_transfer'] ) ? absint( $input['ns_form_transfer'] ) : 0;
	$since                     = $text( 'ns_since', 10 );
	$since_date                = '' !== $since ? DateTime::createFromFormat( '!Y-m-d', $since ) : false;
	$clean['ns_since']         = $since_date && $since_date->format( 'Y-m-d' ) === $since ? $since : '';
	// Troop dues: renewal form IDs, comma-separated (0.4.54).
	$clean['dues_forms'] = implode( ',', array_unique( array_filter( array_map( 'absint', explode( ',', $text( 'dues_forms', 60 ) ) ) ) ) );

	// Emails: From name, and Reply-To (an address, or "Name <address>").
	$clean['email_from_name'] = $text( 'email_from_name', 100 );
	// $reply                    = $text( 'email_reply_to', 150 );
	// $reply_addr               = preg_match( '/<([^>]+)>\s*$/', $reply, $m ) ? $m[1] : $reply;
	// The "Name <address>" form is taken apart first: sanitize_text_field() would strip <address> as a tag.
	$raw_reply = isset( $input['email_reply_to'] ) ? trim( (string) $input['email_reply_to'] ) : '';
	if ( preg_match( '/^(.*)<([^<>]+)>\s*$/', $raw_reply, $m ) ) {
		$reply_name = trim( str_replace( array( '"', ',' ), '', sanitize_text_field( $m[1] ) ) );
		$reply_addr = sanitize_email( $m[2] );
		$reply      = '' !== $reply_name ? $reply_name . ' <' . $reply_addr . '>' : $reply_addr;
	} else {
		$reply_addr = sanitize_text_field( $raw_reply );
		$reply      = $reply_addr;
	}
	$reply = mb_substr( $reply, 0, 150 );
	if ( '' === $raw_reply || is_email( trim( $reply_addr ) ) ) {
		$clean['email_reply_to'] = $reply;
	} else {
		/* translators: %s: what was entered */
		add_settings_error( 'trp_settings', 'trp_email_reply_to', sprintf( __( '"%s" is not a valid reply-to address, so it was not saved.', 'troop_press' ), $reply ) );
	}

	// Admin notifications: on/off, and who gets them (addresses, comma-separated).
	$clean['notify_signins'] = empty( $input['notify_signins'] ) ? 0 : 1;
	$clean['notify_planner'] = empty( $input['notify_planner'] ) ? 0 : 1;
	$clean['notify_picks']   = empty( $input['notify_picks'] ) ? 0 : 1;
	$notify_raw              = isset( $input['notify_to'] ) ? (string) $input['notify_to'] : '';
	$notify_ok               = array();
	foreach ( preg_split( '/[\s,;]+/', $notify_raw, -1, PREG_SPLIT_NO_EMPTY ) as $addr ) {
		$addr = sanitize_email( $addr );
		if ( is_email( $addr ) ) {
			$notify_ok[] = $addr;
		} else {
			/* translators: %s: what was entered */
			add_settings_error( 'trp_settings', 'trp_notify_to', sprintf( __( '"%s" is not an email address, so it was left out of the notification addresses.', 'troop_press' ), $addr ) );
		}
	}
	$clean['notify_to'] = mb_substr( implode( ', ', array_unique( $notify_ok ) ), 0, 500 );

	// Activity dots: months, and counts ('' = not used).
	$months                   = isset( $input['activity_months'] ) ? absint( $input['activity_months'] ) : 12;
	$clean['activity_months'] = $months >= 1 && $months <= 60 ? $months : 12;
	foreach ( array( 'activity_green_campouts', 'activity_green_meetings', 'activity_red_campouts', 'activity_red_meetings' ) as $key ) {
		$raw           = isset( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		$clean[ $key ] = '' === $raw ? '' : min( 999, absint( $raw ) );
	}

	// Move to OSP: ages to a tenth ('' = not used) and a rank value.
	foreach ( array( 'osp_age_rank', 'osp_age_any' ) as $key ) {
		$raw           = isset( $input[ $key ] ) ? trim( str_replace( ',', '.', (string) $input[ $key ] ) ) : '';
		$age           = round( (float) $raw, 1 );
		$clean[ $key ] = '' === $raw || ! is_numeric( $raw ) || $age <= 0 || $age > 25 ? '' : $age;
	}
	$osp_rank          = isset( $input['osp_rank'] ) ? absint( $input['osp_rank'] ) : 5;
	$clean['osp_rank'] = array_key_exists( $osp_rank, trp_ranks() ) ? $osp_rank : 5;

	// Registration: shared logins (usernames; any not found are kept, with a warning) and the waitlist offer window.
	if ( isset( $input['shared_logins'] ) ) {
		$logins = array();
		foreach ( preg_split( '/[\s,;]+/', strtolower( (string) $input['shared_logins'] ), -1, PREG_SPLIT_NO_EMPTY ) as $login ) {
			$login = sanitize_user( $login, true );
			if ( '' === $login ) {
				continue;
			}
			if ( ! get_user_by( 'login', $login ) ) {
				/* translators: %s: username */
				add_settings_error( 'trp_settings', 'trp_shared_' . $login, sprintf( __( 'There is no user named "%s" (saved anyway).', 'troop_press' ), $login ), 'warning' );
			}
			$logins[] = $login;
		}
		$clean['shared_logins'] = mb_substr( implode( ', ', array_unique( $logins ) ), 0, 500 );
	}
	if ( isset( $input['reg_offer_hours'] ) ) {
		$hours                    = absint( $input['reg_offer_hours'] );
		$clean['reg_offer_hours'] = $hours >= 1 && $hours <= 168 ? $hours : 24;
	}
	// Registration (0.4.38): grub prices, dietary choices, saved types, policy texts.
	foreach ( array( 'reg_grub_scout', 'reg_grub_adult', 'reg_grub_some', 'reg_grub_all' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$amount        = round( (float) preg_replace( '/[^0-9.]/', '', (string) $input[ $key ] ), 2 );
			$clean[ $key ] = $amount >= 0 && $amount < 1000 ? $amount : 0;
		}
	}
	// Card fees (0.5.0).
	if ( isset( $input['card_fee_fixed'] ) ) {
		$fixed                   = round( (float) preg_replace( '/[^0-9.]/', '', (string) $input['card_fee_fixed'] ), 2 );
		$clean['card_fee_fixed'] = $fixed >= 0 && $fixed < 100 ? $fixed : 0.30;
	}
	if ( isset( $input['card_fee_percent'] ) ) {
		$pct                       = round( (float) preg_replace( '/[^0-9.]/', '', (string) $input['card_fee_percent'] ), 3 );
		$clean['card_fee_percent'] = $pct >= 0 && $pct < 20 ? $pct : 2.9;
	}
	if ( isset( $input['reg_dietary_choices'] ) ) {
		$lines = array_slice( array_values( array_filter( array_map( 'trim', array_map( 'sanitize_text_field', preg_split( '/\R/', (string) $input['reg_dietary_choices'] ) ) ), 'strlen' ) ), 0, 15 );
		if ( $lines && trp_reg_is_restriction( $lines[0] ) ) {
			array_unshift( $lines, 'None' ); // The first choice is always "no restriction".
		}
		$clean['reg_dietary_choices'] = implode( "\n", $lines ? $lines : array( 'None' ) );
	}
	if ( isset( $input['reg_saved_options'] ) && is_array( $input['reg_saved_options'] ) ) {
		$saved = array();
		foreach ( $input['reg_saved_options'] as $o ) {
			$label = is_array( $o ) && isset( $o['label'] ) ? mb_substr( sanitize_text_field( $o['label'] ), 0, 100 ) : '';
			if ( '' === $label ) {
				continue; // A blank name removes the row.
			}
			$saved[] = array(
				'kind'        => 'addon' === ( $o['kind'] ?? '' ) ? 'addon' : 'type',
				'label'       => $label,
				'description' => mb_substr( wp_kses_post( (string) ( $o['description'] ?? '' ) ), 0, 2000 ), // HTML (0.4.39).
				'who'         => isset( trp_reg_option_who()[ $o['who'] ?? '' ] ) ? $o['who'] : 'any',
				'price'       => round( max( 0, (float) preg_replace( '/[^0-9.]/', '', (string) ( $o['price'] ?? '0' ) ) ), 2 ),
			);
		}
		$clean['reg_saved_options'] = array_slice( $saved, 0, 50 );
	}
	foreach ( array( 'reg_med_policy', 'reg_conduct', 'reg_cancel_policy' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = wp_kses_post( (string) $input[ $key ] );
		}
	}

	// Expenses: WS Form IDs and the grub allowance per person.
	foreach ( array( 'expense_form_scout', 'expense_form_adult' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = absint( $input[ $key ] );
		}
	}
	if ( isset( $input['expense_grub_rate'] ) ) {
		$rate                       = round( (float) preg_replace( '/[^0-9.]/', '', (string) $input['expense_grub_rate'] ), 2 );
		$clean['expense_grub_rate'] = $rate > 0 && $rate < 1000 ? $rate : 20;
	}

	if ( $clean['elections_anonymous'] && 'troop_pool' === $clean['elections_pl'] ) {
		add_settings_error( 'trp_settings', 'trp_elections_anon', __( 'Anonymous ballots are on, but patrol leaders are chosen from one list with scouts joining their top choice\'s patrol. That needs each scout\'s name on their ballot, so scouts will have to be placed in patrols by hand.', 'troop_press' ), 'warning' );
	}

	return $clean;
}

/**
 * Month and day dropdowns for one term start.
 *
 * @param string $term     term1 or term2.
 * @param array  $settings Current settings.
 */
function trp_settings_month_day( $term, $settings ) {
	$label = 'term1' === $term ? __( 'First term starts', 'troop_press' ) : __( 'Second term starts', 'troop_press' );

	printf( '<label class="screen-reader-text" for="trp-%1$s-month">%2$s (%3$s)</label>', esc_attr( $term ), esc_html( $label ), esc_html__( 'month', 'troop_press' ) );
	printf( '<select id="trp-%1$s-month" name="trp_settings[%1$s_month]">', esc_attr( $term ) );
	for ( $m = 1; $m <= 12; $m++ ) {
		printf( '<option value="%d"%s>%s</option>', (int) $m, selected( $m, (int) $settings[ $term . '_month' ], false ), esc_html( date_i18n( 'F', gmmktime( 0, 0, 0, $m, 1, 2001 ) ) ) );
	}
	echo '</select> ';

	printf( '<label class="screen-reader-text" for="trp-%1$s-day">%2$s (%3$s)</label>', esc_attr( $term ), esc_html( $label ), esc_html__( 'day', 'troop_press' ) );
	printf( '<select id="trp-%1$s-day" name="trp_settings[%1$s_day]">', esc_attr( $term ) );
	for ( $d = 1; $d <= 31; $d++ ) {
		printf( '<option value="%d"%s>%d</option>', (int) $d, selected( $d, (int) $settings[ $term . '_day' ], false ), (int) $d );
	}
	echo '</select> ';

	printf(
		'<label for="trp-%1$s-name" style="margin-left:12px;">%2$s</label> <input type="text" id="trp-%1$s-name" name="trp_settings[%1$s_name]" value="%3$s" maxlength="30" style="width:10em;" placeholder="%4$s">',
		esc_attr( $term ),
		esc_html__( 'Name', 'troop_press' ),
		esc_attr( $settings[ $term . '_name' ] ),
		esc_attr( 'term1' === $term ? __( 'e.g. Spring', 'troop_press' ) : __( 'e.g. Fall', 'troop_press' ) )
	);
}

function trp_settings_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}

	$s      = trp_get_settings();
	$states = trp_us_states();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'TroopPress Settings', 'troop_press' ); ?></h1>
		<?php settings_errors(); ?>
		<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only. ?>
		<?php if ( isset( $_GET['trp_test'] ) ) : ?>
			<div class="notice notice-<?php echo 'sent' === $_GET['trp_test'] ? 'success' : 'error'; ?> is-dismissible"><p>
				<?php
				echo esc_html(
					'sent' === $_GET['trp_test']
						/* translators: %s: email address */
						? sprintf( __( 'Test email sent to %s. Your changes on the Emails tab are not saved until you click Save Changes.', 'troop_press' ), wp_get_current_user()->user_email )
						: __( 'The test email could not be sent. Check that your WordPress account has an email address and that this site can send mail.', 'troop_press' )
				);
				?>
			</p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['trp_unit_filled'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				$filled = absint( $_GET['trp_unit_filled'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/* translators: %d: number of scouts */
				echo esc_html( sprintf( _n( 'Unit email saved for %d scout.', 'Unit emails saved for %d scouts.', $filled, 'troop_press' ), $filled ) );
				?>
			</p></div>
		<?php endif; ?>
		<?php // phpcs:enable ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'trp_settings_group' ); ?>

			<?php
			// Sections are tabs (switched in the browser; one form, so every
			// setting is still sent on Save). Without JavaScript they show one after another.
			$tabs = array(
				'unit'         => __( 'Unit', 'troop_press' ),
				'por'          => __( 'Positions of Responsibility', 'troop_press' ),
				'applications' => __( 'POR Applications', 'troop_press' ),
				'elections'    => __( 'Elections', 'troop_press' ),
				'patrols'      => __( 'Patrol roster', 'troop_press' ),
				'eagles'       => __( 'Eagle Tracker', 'troop_press' ),
				'history'      => __( 'Troop history', 'troop_press' ),
				'activity'     => __( 'Scout activity', 'troop_press' ),
				'new-scouts'   => __( 'New Scouts', 'troop_press' ),
				'expenses'     => __( 'Expenses', 'troop_press' ),
				'events'       => __( 'Events', 'troop_press' ), // Event roles (0.5.0; was a tab on Events).
				'training'     => __( 'Training', 'troop_press' ), // Campout training icons (0.4.43).
				'registration' => __( 'Registration', 'troop_press' ),
				'emails'       => __( 'Emails', 'troop_press' ),
				'shortcodes'   => __( 'Shortcodes', 'troop_press' ),
			);
			?>
			<nav class="nav-tab-wrapper trp-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'troop_press' ); ?>" hidden>
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="#<?php echo esc_attr( $key ); ?>" class="nav-tab" data-tab="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="trp-settings-panel" data-tab="unit">
			<h2><?php esc_html_e( 'Unit', 'troop_press' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-unit-type"><?php esc_html_e( 'Unit type', 'troop_press' ); ?></label></th>
					<td>
						<select id="trp-unit-type" name="trp_settings[unit_type]">
							<?php foreach ( trp_unit_types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $s['unit_type'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-unit-number"><?php esc_html_e( 'Unit number', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-unit-number" name="trp_settings[unit_number]" value="<?php echo esc_attr( $s['unit_number'] ); ?>" class="small-text" maxlength="10">
						<p class="description"><?php esc_html_e( 'e.g. 55', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-council"><?php esc_html_e( 'Council', 'troop_press' ); ?></label></th>
					<td><input type="text" id="trp-council" name="trp_settings[council]" value="<?php echo esc_attr( $s['council'] ); ?>" class="regular-text" maxlength="100"></td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-city"><?php esc_html_e( 'City', 'troop_press' ); ?></label></th>
					<td><input type="text" id="trp-city" name="trp_settings[city]" value="<?php echo esc_attr( $s['city'] ); ?>" class="regular-text" maxlength="100"></td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-state"><?php esc_html_e( 'State', 'troop_press' ); ?></label></th>
					<td>
						<select id="trp-state" name="trp_settings[state]">
							<option value=""><?php esc_html_e( '— Select —', 'troop_press' ); ?></option>
							<?php foreach ( $states as $abbr => $name ) : ?>
								<option value="<?php echo esc_attr( $abbr ); ?>" <?php selected( $abbr, $s['state'] ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</table>

			<?php
			/*
			Retired: the Roster now opens on the Youth tab (Youth | Adult | Alumni |
			Inactive tabs replaced the Type and Status filters), so "Roster opens
			showing" no longer does anything.
			*/
			if ( false ) :
			?>
			<h2 id="roster"><?php esc_html_e( 'Roster', 'troop_press' ); ?></h2>
			<?php $roster_fields = trp_admin_entities()['roster']['fields']; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Roster opens showing', 'troop_press' ); ?></th>
					<td>
						<?php
						foreach ( array(
							'type'   => array( 'member_type', __( 'Type', 'troop_press' ), __( 'All types', 'troop_press' ) ),
							'status' => array( 'status', __( 'Status', 'troop_press' ), __( 'All statuses', 'troop_press' ) ),
						) as $key => $def ) :
							$name = 'roster_default_' . $key;
							?>
							<label class="screen-reader-text" for="trp-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $def[1] ); ?></label>
							<select id="trp-<?php echo esc_attr( $name ); ?>" name="trp_settings[<?php echo esc_attr( $name ); ?>]">
								<option value=""><?php echo esc_html( $def[2] ); ?></option>
								<?php foreach ( $roster_fields[ $def[0] ]['options'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $s[ $name ] ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'The filters applied when you open the Roster. You can still pick "All" there to see everyone.', 'troop_press' ); ?></p>
					</td>
				</tr>
			</table>
			<?php endif; // Retired Roster settings. ?>
			</div>

			<div class="trp-settings-panel" data-tab="por">
			<h2><?php esc_html_e( 'Positions of Responsibility', 'troop_press' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Term length', 'troop_press' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Term length', 'troop_press' ); ?></legend>
							<label><input type="radio" name="trp_settings[term_length]" value="12" <?php checked( 12, (int) $s['term_length'] ); ?>> <?php esc_html_e( '1 year', 'troop_press' ); ?></label><br>
							<label><input type="radio" name="trp_settings[term_length]" value="6" <?php checked( 6, (int) $s['term_length'] ); ?>> <?php esc_html_e( '6 months (two terms a year)', 'troop_press' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'First term starts', 'troop_press' ); ?></th>
					<td><?php trp_settings_month_day( 'term1', $s ); ?></td>
				</tr>
				<tr id="trp-term2-row"<?php echo 6 === (int) $s['term_length'] ? '' : ' style="display:none"'; ?>>
					<th scope="row"><?php esc_html_e( 'Second term starts', 'troop_press' ); ?></th>
					<td><?php trp_settings_month_day( 'term2', $s ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Terms', 'troop_press' ); ?></th>
					<td>
						<?php foreach ( trp_term_ranges( $s ) as $i => $range ) : ?>
							<?php
							$name = trim( $s[ 'term' . ( $i + 1 ) . '_name' ] );
							/* translators: 1: term name or number, 2: date range */
							printf( esc_html__( '%1$s: %2$s', 'troop_press' ), esc_html( '' !== $name ? $name : sprintf( __( 'Term %d', 'troop_press' ), $i + 1 ) ), esc_html( $range['label'] ) );
							?>
							<br>
						<?php endforeach; ?>
						<p>
							<?php
							$current = trp_term_current();
							/* translators: 1: term label, 2: start date, 3: end date */
							printf( esc_html__( 'Current term: %1$s (%2$s – %3$s)', 'troop_press' ), '<strong>' . esc_html( $current['label'] ) . '</strong>', esc_html( mysql2date( get_option( 'date_format' ), $current['start'] ) ), esc_html( mysql2date( get_option( 'date_format' ), $current['end'] ) ) );
							?>
						</p>
						<p class="description"><?php esc_html_e( 'Each term ends the day before the next one starts. Updated when you save. Changing these dates later does not move existing assignments or patrols; they keep the term they were saved in.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sort names by', 'troop_press' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Sort names by', 'troop_press' ); ?></legend>
							<label><input type="radio" name="trp_settings[name_sort]" value="last" <?php checked( 'last', $s['name_sort'] ); ?>> <?php esc_html_e( 'Last name', 'troop_press' ); ?></label><br>
							<label><input type="radio" name="trp_settings[name_sort]" value="first" <?php checked( 'first', $s['name_sort'] ); ?>> <?php esc_html_e( 'First name', 'troop_press' ); ?></label>
							<p class="description"><?php esc_html_e( 'Order of names within each position on the POR list ([trp_por_roster]) and on Bulk Assign. Names you have put in a set order on Bulk Assign keep that order; use its A–Z button to go back to name order.', 'troop_press' ); ?></p>
						</fieldset>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="applications">
			<h2 id="applications"><?php esc_html_e( 'POR Applications', 'troop_press' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Put %s on a page to show the application form. Visitors must be logged in (any account) to see it, because scouts pick their name from the roster on the form. If a scout\'s login is linked to them on the Roster (Website user), their name and email are filled in for them.', 'troop_press' ),
					'<code>[trp_por_application]</code>'
				);
				?>
			</p>
			<?php $app_term = trp_app_term( $s ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Accepting applications', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[apps_open]" value="1" <?php checked( 1, (int) $s['apps_open'] ); ?>> <?php esc_html_e( 'The form is open', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'When closed, the form shows a "not accepting applications" message (administrators still see the form, to check it).', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-apps-close"><?php esc_html_e( 'Last day to apply', 'troop_press' ); ?></label></th>
					<td>
						<input type="date" id="trp-apps-close" name="trp_settings[apps_close]" value="<?php echo esc_attr( $s['apps_close'] ); ?>">
						<p class="description"><?php esc_html_e( 'Optional. The form closes automatically after this day.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Applying for', 'troop_press' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Applying for', 'troop_press' ); ?></legend>
							<label><input type="radio" name="trp_settings[apps_term]" value="next" <?php checked( 'next', $s['apps_term'] ); ?>> <?php esc_html_e( 'The next term', 'troop_press' ); ?></label><br>
							<label><input type="radio" name="trp_settings[apps_term]" value="current" <?php checked( 'current', $s['apps_term'] ); ?>> <?php esc_html_e( 'The current term', 'troop_press' ); ?></label>
							<p class="description">
								<?php
								/* translators: %s: term label */
								printf( esc_html__( 'Applications now go to: %s', 'troop_press' ), '<strong>' . esc_html( $app_term['label'] ) . '</strong>' );
								?>
							</p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-apps-emails"><?php esc_html_e( 'Send applications to', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-apps-emails" name="trp_settings[apps_emails]" value="<?php echo esc_attr( $s['apps_emails'] ); ?>" class="large-text">
						<p class="description">
							<?php
							/* translators: %s: site admin email address */
							printf( esc_html__( 'Every application. Separate addresses with commas. If blank, the site admin address (%s) is used.', 'troop_press' ), esc_html( get_option( 'admin_email' ) ) );
							?>
						</p>
					</td>
				</tr>
				<?php foreach ( trp_selection_methods() as $method => $method_label ) : ?>
					<tr>
						<th scope="row">
							<label for="trp-apps-emails-<?php echo esc_attr( $method ); ?>">
								<?php
								/* translators: %s: how the position is filled, e.g. "Elected" */
								printf( esc_html__( 'Also send "%s" positions to', 'troop_press' ), esc_html( $method_label ) );
								?>
							</label>
						</th>
						<td><input type="text" id="trp-apps-emails-<?php echo esc_attr( $method ); ?>" name="trp_settings[apps_emails_<?php echo esc_attr( $method ); ?>]" value="<?php echo esc_attr( $s[ 'apps_emails_' . $method ] ); ?>" class="large-text"></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Confirmation email', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[apps_cc_scout]" value="1" <?php checked( 1, (int) $s['apps_cc_scout'] ); ?>> <?php esc_html_e( 'Send a copy to the scout', 'troop_press' ); ?></label><br>
						<label><input type="checkbox" name="trp_settings[apps_cc_parent]" value="1" <?php checked( 1, (int) $s['apps_cc_parent'] ); ?>> <?php esc_html_e( 'Send a copy to the parent', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'The copy shows what was submitted. It does not include the requirements check, which only goes to the addresses above.', 'troop_press' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="elections">
			<h2 id="elections"><?php esc_html_e( 'Elections', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'Defaults for new elections. Each election can be set differently when you create it.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Elections', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[elections_enabled]" value="1" <?php checked( 1, (int) $s['elections_enabled'] ); ?>> <?php esc_html_e( 'Run POR elections in TroopPress', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'Shows Elections under POR, where you set up each election, print ballots, enter them and count the votes. (Elections screens are still being built.)', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Voting', 'troop_press' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Voting', 'troop_press' ); ?></legend>
							<?php foreach ( trp_election_modes() as $value => $mode ) : ?>
								<label<?php echo $mode['available'] ? '' : ' style="color:#646970"'; ?>><input type="radio" name="trp_settings[elections_mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $s['elections_mode'] ); ?><?php disabled( ! $mode['available'] ); ?>> <?php echo esc_html( $mode['label'] ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Anonymous ballots', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[elections_anonymous]" value="1" <?php checked( 1, (int) $s['elections_anonymous'] ); ?>> <?php esc_html_e( 'Ballots do not show or record who voted', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'When off, each ballot is printed with the scout\'s name and patrol, and it is recorded who voted (not shown on results). Needed if scouts join the patrol of the patrol leader they ranked first.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-elections-spl"><?php esc_html_e( 'Senior Patrol Leader', 'troop_press' ); ?></label></th>
					<td>
						<select id="trp-elections-spl" name="trp_settings[elections_spl]">
							<?php foreach ( trp_election_spl_methods() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $s['elections_spl'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Ranked choice: scouts number the candidates in order. If no one has more than half of the first choices, the candidate with the fewest is dropped and those ballots go to their next choice, until someone has a majority.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-elections-pl"><?php esc_html_e( 'Patrol Leaders', 'troop_press' ); ?></label></th>
					<td>
						<select id="trp-elections-pl" name="trp_settings[elections_pl]">
							<?php foreach ( trp_election_pl_methods() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $s['elections_pl'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="patrols">
			<h2 id="patrols"><?php esc_html_e( 'Patrol roster', 'troop_press' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: public shortcode, 2: roster shortcode */
					esc_html__( 'Put %1$s on a public page for a list of patrols (names and logos only), and %2$s on a page for logged-in visitors: each patrol with its PASMs, scouts, ranks and positions, and email buttons. The roster only shows to visitors who are logged in.', 'troop_press' ),
					'<code>[trp_patrols roster="/patrols/roster/"]</code>',
					'<code>[trp_patrol_roster]</code>'
				);
				?>
			</p>
			<table class="form-table" role="presentation">
				<?php
				$patterns = array(
					'patrol_email'        => array( __( 'Whole patrol', 'troop_press' ), 'e.g. {patrol}@troop55htx.com' ),
					'patrol_email_pl'     => array( __( 'Patrol Leader', 'troop_press' ), 'e.g. {patrol}.pl@troop55htx.com' ),
					'patrol_email_scouts' => array( __( 'Scouts', 'troop_press' ), 'e.g. {patrol}.scouts@troop55htx.com' ),
					'patrol_email_pasms'  => array( __( 'PASMs', 'troop_press' ), 'e.g. {patrol}.pasms@troop55htx.com' ),
				);
				$first = true;
				foreach ( $patterns as $key => $def ) :
					?>
					<tr>
						<th scope="row"><label for="trp-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $first ? __( 'Patrol email patterns', 'troop_press' ) . ': ' . $def[0] : $def[0] ); ?></label></th>
						<td>
							<input type="text" id="trp-<?php echo esc_attr( $key ); ?>" name="trp_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $s[ $key ] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $def[1] ); ?>">
							<?php if ( $first ) : ?>
								<p class="description"><?php esc_html_e( 'Optional. Used for any patrol whose address is blank on its Patrols page. {patrol} is the patrol name in lower case with only letters and digits ("Flaming Arrows" becomes flamingarrows). Leave blank if your unit has no group addresses.', 'troop_press' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php
					$first = false;
				endforeach;
				?>
				<tr>
					<th scope="row"><label for="trp-scout-email"><?php esc_html_e( 'Scout email pattern', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-scout-email" name="trp_settings[scout_email]" value="<?php echo esc_attr( $s['scout_email'] ); ?>" class="regular-text" placeholder="e.g. {first}.{last}@troop55htx.com">
						<?php /* <p class="description"><?php esc_html_e( 'Optional. Each scout\'s unit email address, shown on the roster. {first} and {last} are their first and last name in lower case, letters, digits and hyphens only.', 'troop_press' ); ?></p> */ ?>
						<p class="description"><?php esc_html_e( 'Optional. Each scout\'s unit email address (a group that forwards to the scout and parents). {first} and {last} are their first and last name in lower case, letters, digits and hyphens only. It fills in a scout\'s Unit email when their roster record is saved with it blank; a different address can be typed on the record.', 'troop_press' ); ?></p>
						<?php
						$missing = trp_unit_email_missing_count();
						if ( $s['scout_email'] && $missing ) :
							?>
							<p>
								<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=trp_unit_email_fill' ), 'trp_unit_email_fill' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Save the pattern address for every active scout who has no unit email yet? (Uses the pattern as saved, so save any change to it first.)', 'troop_press' ) ); ?>');">
									<?php
									/* translators: %d: number of scouts */
									echo esc_html( sprintf( _n( 'Save unit email for %d active scout without one', 'Save unit emails for %d active scouts without one', $missing, 'troop_press' ), $missing ) );
									?>
								</a>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-patrols-note"><?php esc_html_e( 'Note under the email buttons', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-patrols-note" name="trp_settings[patrols_note]" value="<?php echo esc_attr( $s['patrols_note'] ); ?>" class="large-text" maxlength="250" placeholder="<?php esc_attr_e( 'e.g. Parents are copied whenever a scout is emailed.', 'troop_press' ); ?>">
					</td>
				</tr>
				<?php // Sections (0.4.59). ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Layout', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[patrols_by_section]" value="1" <?php checked( ! empty( $s['patrols_by_section'] ) ); ?>> <?php esc_html_e( 'Display by section', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'Groups patrols under a heading for each section, in the order below, on the Patrols page and the patrol roster. Off: one list, by name.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-patrols-accent"><?php esc_html_e( 'Colour', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-patrols-accent" name="trp_settings[patrols_accent]" value="<?php echo esc_attr( (string) $s['patrols_accent'] ); ?>" style="width:7em" placeholder="#9a6634">
						<input type="color" value="<?php echo esc_attr( '' !== (string) $s['patrols_accent'] ? (string) $s['patrols_accent'] : '#1e4e79' ); ?>" oninput="document.getElementById('trp-patrols-accent').value=this.value" aria-label="<?php esc_attr_e( 'Pick a colour', 'troop_press' ); ?>">
						<p class="description"><?php esc_html_e( "Buttons, badges and highlights on the Patrols, patrol roster and Positions pages. Blank: use the theme's main colour when it has one.", 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sections', 'troop_press' ); ?></th>
					<td>
						<?php trp_patrol_sections_editor(); ?>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="eagles">
			<h2 id="eagles"><?php esc_html_e( 'Eagle Tracker', 'troop_press' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-eagle-photo-folder"><?php esc_html_e( 'Eagle portraits folder', 'troop_press' ); ?></label></th>
					<td>
						<code><?php echo esc_html( trailingslashit( wp_upload_dir( null, false )['basedir'] ) ); ?></code><input type="text" id="trp-eagle-photo-folder" name="trp_settings[eagle_photo_folder]" value="<?php echo esc_attr( $s['eagle_photo_folder'] ); ?>" class="regular-text" maxlength="80">
						<p class="description"><?php esc_html_e( 'Photos uploaded on the Eagle Tracker are saved here, named by Eagle date and name (e.g. 20250211-Mason-Lum.jpg), not in the monthly media folders.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Picture when there is no photo', 'troop_press' ); ?></th>
					<td>
						<?php
						wp_enqueue_media();
						$pic_id  = (int) $s['eagle_default_photo'];
						$pic_url = $pic_id ? wp_get_attachment_image_url( $pic_id, 'medium' ) : '';
						?>
						<div class="trp-eg-default-pic">
							<input type="hidden" name="trp_settings[eagle_default_photo]" value="<?php echo esc_attr( $pic_url ? $pic_id : '' ); ?>">
							<span class="trp-eg-default-preview"><?php echo $pic_url ? '<img src="' . esc_url( $pic_url ) . '" alt="" style="max-width:90px;height:auto;display:block;margin-bottom:6px">' : ''; ?></span>
							<button type="button" class="button trp-eg-default-choose"><?php esc_html_e( 'Choose picture', 'troop_press' ); ?></button>
							<button type="button" class="button-link button-link-delete trp-eg-default-remove"<?php echo $pic_url ? '' : ' style="display:none"'; ?>><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Shown on the Eagles\' Nest page for Eagles with no photo, and for Eagles with Eagle privacy on. A portrait shape (about 4 by 5) fits best, e.g. the Eagle badge or the troop logo.', 'troop_press' ); ?></p>
						<script>
						( function () {
							var wrap = document.querySelector( ".trp-eg-default-pic" );
							if ( ! wrap ) { return; }
							var input = wrap.querySelector( "input" ), prev = wrap.querySelector( ".trp-eg-default-preview" ), rm = wrap.querySelector( ".trp-eg-default-remove" );
							wrap.querySelector( ".trp-eg-default-choose" ).addEventListener( "click", function () {
								if ( ! window.wp || ! wp.media ) { return; }
								var frame = wp.media( { title: <?php echo wp_json_encode( __( 'Picture when there is no photo', 'troop_press' ) ); ?>, library: { type: "image" }, button: { text: <?php echo wp_json_encode( __( 'Use this picture', 'troop_press' ) ); ?> }, multiple: false } );
								frame.on( "select", function () {
									var a = frame.state().get( "selection" ).first().toJSON(), img = document.createElement( "img" );
									img.src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
									img.alt = "";
									img.style.cssText = "max-width:90px;height:auto;display:block;margin-bottom:6px";
									input.value = a.id;
									prev.innerHTML = "";
									prev.appendChild( img );
									rm.style.display = "";
								} );
								frame.open();
							} );
							rm.addEventListener( "click", function () { input.value = ""; prev.innerHTML = ""; rm.style.display = "none"; } );
						} )();
						</script>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="history">
			<h2 id="history"><?php esc_html_e( 'Troop history', 'troop_press' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'History page', 'troop_press' ); ?></th>
					<td>
						<label><input type="checkbox" name="trp_settings[history_public]" value="1" <?php checked( ! empty( $s['history_public'] ) ); ?>> <?php esc_html_e( 'Visitors who are not signed in can see it', 'troop_press' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off: only people signed in see the history page ([trp_history]) and the history links on the Eagles\' Nest. Items marked "Leaders only" are only ever seen by people with View or Edit for Troop history (Permissions). When on, current youth and Eagles with Eagle privacy are named as first name and last initial to visitors.', 'troop_press' ); ?></p>
						<p class="description"><?php esc_html_e( 'Newspaper clippings and obituaries may still be under the paper\'s copyright, so think about that before making the page public.', 'troop_press' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="activity">
			<h2 id="activity"><?php esc_html_e( 'Scout activity', 'troop_press' ); ?></h2>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'Each scout\'s card on Patrol Assignments gets a green, yellow, red or grey dot showing how active they have been. Campouts are overnight events they were marked present at; meetings are Troop Meetings they attended. Leave a count blank to not use it.', 'troop_press' ); ?></p>
			<?php
			$act_num = function ( $key ) use ( $s ) {
				printf( '<input type="number" min="0" max="999" step="1" class="small-text" id="trp-%1$s" name="trp_settings[%2$s]" value="%3$s">', esc_attr( str_replace( '_', '-', $key ) ), esc_attr( $key ), esc_attr( (string) $s[ $key ] ) );
			};
			?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-activity-months"><?php esc_html_e( 'Count the last', 'troop_press' ); ?></label></th>
					<td><input type="number" min="1" max="60" step="1" class="small-text" id="trp-activity-months" name="trp_settings[activity_months]" value="<?php echo (int) $s['activity_months']; ?>"> <?php esc_html_e( 'months', 'troop_press' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><span class="trp-act-dot is-green"></span> <?php esc_html_e( 'Green', 'troop_press' ); ?></th>
					<td>
						<?php esc_html_e( 'At least', 'troop_press' ); ?> <?php $act_num( 'activity_green_campouts' ); ?> <label for="trp-activity-green-campouts"><?php esc_html_e( 'campouts', 'troop_press' ); ?></label>
						&nbsp;<?php esc_html_e( 'and at least', 'troop_press' ); ?> <?php $act_num( 'activity_green_meetings' ); ?> <label for="trp-activity-green-meetings"><?php esc_html_e( 'meetings', 'troop_press' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><span class="trp-act-dot is-yellow"></span> <?php esc_html_e( 'Yellow', 'troop_press' ); ?></th>
					<td><?php esc_html_e( 'Everyone in between.', 'troop_press' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><span class="trp-act-dot is-red"></span> <?php esc_html_e( 'Red', 'troop_press' ); ?></th>
					<td>
						<?php esc_html_e( 'At most', 'troop_press' ); ?> <?php $act_num( 'activity_red_campouts' ); ?> <label for="trp-activity-red-campouts"><?php esc_html_e( 'campouts', 'troop_press' ); ?></label>
						&nbsp;<?php esc_html_e( 'and at most', 'troop_press' ); ?> <?php $act_num( 'activity_red_meetings' ); ?> <label for="trp-activity-red-meetings"><?php esc_html_e( 'meetings', 'troop_press' ); ?></label>
						<?php /* <p class="description"><?php esc_html_e( 'e.g. 0 campouts and 0 meetings: red only for scouts who have come to neither.', 'troop_press' ); ?></p> */ ?>
						<p class="description"><?php esc_html_e( 'e.g. 1 campout: red for scouts who have been on just one.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><span class="trp-act-dot is-grey"></span> <?php esc_html_e( 'Grey', 'troop_press' ); ?></th>
					<td><?php esc_html_e( 'No campouts and no meetings at all in that time.', 'troop_press' ); ?></td>
				</tr>
			</table>
			<p class="trp-act-preview" aria-live="polite"></p>
			<?php trp_activity_styles(); ?>
			<script>
			( function () {
				var people = <?php echo wp_json_encode( trp_activity_preview_data() ); ?>;
				var today = <?php echo wp_json_encode( current_time( 'Y-m-d' ) ); ?>;
				var words = <?php echo wp_json_encode( array( 'green' => __( 'Green', 'troop_press' ), 'yellow' => __( 'Yellow', 'troop_press' ), 'red' => __( 'Red', 'troop_press' ), 'grey' => __( 'Grey', 'troop_press' ), /* translators: %d: number of scouts */ 'of' => __( 'of %d active scouts, with these numbers (counted now, before saving).', 'troop_press' ) ) ); ?>;
				var out = document.querySelector( ".trp-act-preview" );
				if ( ! out ) { return; }
				var val = function ( id ) { var el = document.getElementById( id ); return el && el.value.trim() !== "" ? parseInt( el.value, 10 ) : null; };
				function cutoff( months ) {
					var p = today.split( "-" ), d = new Date( Date.UTC( +p[0], +p[1] - 1 - months, +p[2] ) );
					return d.toISOString().slice( 0, 10 );
				}
				function update() {
					var months = Math.max( 1, val( "trp-activity-months" ) || 12 ), from = cutoff( months ), n = { green: 0, yellow: 0, red: 0, grey: 0 };
					var rule = { green: { campouts: val( "trp-activity-green-campouts" ), meetings: val( "trp-activity-green-meetings" ) }, red: { campouts: val( "trp-activity-red-campouts" ), meetings: val( "trp-activity-red-meetings" ) } };
					people.forEach( function ( p ) {
						var c = { campouts: p.c.filter( function ( d ) { return d >= from; } ).length, meetings: p.m.filter( function ( d ) { return d >= from; } ).length };
						if ( ! c.campouts && ! c.meetings ) { n.grey++; return; }
					var g = null, r = null;
						[ "campouts", "meetings" ].forEach( function ( k ) {
							if ( rule.green[ k ] !== null ) { g = ( g === null ? true : g ) && c[ k ] >= rule.green[ k ]; }
							if ( rule.red[ k ] !== null ) { r = ( r === null ? true : r ) && c[ k ] <= rule.red[ k ]; }
						} );
						n[ g ? "green" : ( r ? "red" : "yellow" ) ]++;
					} );
					out.innerHTML = "";
					[ "green", "yellow", "red", "grey" ].forEach( function ( k ) {
						var s = document.createElement( "span" );
						s.className = "trp-act-count";
						s.innerHTML = '<span class="trp-act-dot is-' + k + '"></span> ';
						s.appendChild( document.createTextNode( words[ k ] + ": " ) );
						var b = document.createElement( "strong" );
						b.textContent = n[ k ];
						s.appendChild( b );
						out.appendChild( s );
					} );
					out.appendChild( document.createTextNode( words.of.replace( "%d", people.length ) ) );
				}
				document.querySelectorAll( '[id^="trp-activity-"]' ).forEach( function ( el ) { el.addEventListener( "input", update ); } );
				update();
			} )();
			</script>
			<style>.trp-act-preview{font-size:14px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:10px 12px;max-width:760px}.trp-act-count{margin-right:18px;white-space:nowrap}</style>

			<?php /* <h3 id="osp"><?php esc_html_e( 'Move to OSP', 'troop_press' ); ?></h3> */ ?>
			<h3 id="osp"><?php esc_html_e( 'Older Scout Program (ballots and patrol selection)', 'troop_press' ); ?></h3>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'Who can choose "Move to OSP", counted on the first day of the term. On election ballots, scouts who qualify (and are not already in an OSP patrol) get the Move to OS Patrol option. In online patrol selection they can rank Move to OSP with the patrols, and can be placed in an OSP patrol. Ages are in years to a tenth (15.5 is fifteen and a half). Leave an age blank to not use that way.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-osp-age-rank"><?php esc_html_e( 'Age and rank', 'troop_press' ); ?></label></th>
					<td>
						<?php esc_html_e( 'At least', 'troop_press' ); ?>
						<input type="number" min="0" max="25" step="0.1" class="small-text" id="trp-osp-age-rank" name="trp_settings[osp_age_rank]" value="<?php echo esc_attr( (string) $s['osp_age_rank'] ); ?>">
						<?php esc_html_e( 'years old and', 'troop_press' ); ?>
						<select id="trp-osp-rank" name="trp_settings[osp_rank]" aria-label="<?php esc_attr_e( 'Rank', 'troop_press' ); ?>">
							<?php foreach ( trp_ranks() as $value => $label ) : ?>
								<option value="<?php echo (int) $value; ?>" <?php selected( (int) $s['osp_rank'], (int) $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php esc_html_e( 'or higher', 'troop_press' ); ?>
						<p class="description"><?php esc_html_e( 'The rank has to be earned by the term\'s first day.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-osp-age-any"><?php esc_html_e( 'Or age alone', 'troop_press' ); ?></label></th>
					<td>
						<?php esc_html_e( 'At least', 'troop_press' ); ?>
						<input type="number" min="0" max="25" step="0.1" class="small-text" id="trp-osp-age-any" name="trp_settings[osp_age_any]" value="<?php echo esc_attr( (string) $s['osp_age_any'] ); ?>">
						<?php esc_html_e( 'years old, any rank', 'troop_press' ); ?>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="new-scouts">
			<h2 id="new-scouts"><?php esc_html_e( 'New Scouts', 'troop_press' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'WS Form forms', 'troop_press' ); ?></th>
					<td>
						<label><?php esc_html_e( 'Registering scout form ID', 'troop_press' ); ?> <input type="number" min="0" name="trp_settings[ns_form_register]" value="<?php echo esc_attr( $s['ns_form_register'] ); ?>" class="small-text"></label>
						&nbsp; <label><?php esc_html_e( 'Transferring scout form ID', 'troop_press' ); ?> <input type="number" min="0" name="trp_settings[ns_form_transfer]" value="<?php echo esc_attr( $s['ns_form_transfer'] ); ?>" class="small-text"></label>
						<p class="description"><?php esc_html_e( 'Registrations sent with these WS Form forms are added to the New Scouts dashboard and the roster. 0 turns a form off.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-ns-since"><?php esc_html_e( 'Bring in registrations from', 'troop_press' ); ?></label></th>
					<td>
						<input type="date" id="trp-ns-since" name="trp_settings[ns_since]" value="<?php echo esc_attr( $s['ns_since'] ); ?>">
						<p class="description">
							<?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'Earlier submissions are left out. Blank: from the day the dashboard was first used (%s).', 'troop_press' ), get_option( 'trp_ns_started' ) ? get_option( 'trp_ns_started' ) : __( 'not used yet', 'troop_press' ) ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-dues-forms"><?php esc_html_e( 'Troop dues renewal form', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-dues-forms" name="trp_settings[dues_forms]" value="<?php echo esc_attr( $s['dues_forms'] ); ?>" class="regular-text" placeholder="58">
						<p class="description"><?php esc_html_e( 'WS Form ID of the "Renewing Scout Dues" form (several, comma-separated, if you copy it each year). Its renewals show on the Roster, the Expiring page and each scout\'s page once their order is paid. Blank turns troop dues off.', 'troop_press' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="expenses">
			<h2><?php esc_html_e( 'Expenses', 'troop_press' ); ?></h2>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'The Expenses dashboard reads reimbursement requests from these two WS Form forms. Its field IDs are set for the current forms; if a form is rebuilt from scratch, the field IDs change too.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-expense-form-scout"><?php esc_html_e( 'Scout expense form ID', 'troop_press' ); ?></label></th>
					<td><input type="number" min="0" step="1" class="small-text" id="trp-expense-form-scout" name="trp_settings[expense_form_scout]" value="<?php echo (int) $s['expense_form_scout']; ?>">
						<p class="description"><?php esc_html_e( 'Grubmaster / Quartermaster / Other Expense Submission. 0 = not used.', 'troop_press' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-expense-form-adult"><?php esc_html_e( 'Adult expense form ID', 'troop_press' ); ?></label></th>
					<td><input type="number" min="0" step="1" class="small-text" id="trp-expense-form-adult" name="trp_settings[expense_form_adult]" value="<?php echo (int) $s['expense_form_adult']; ?>">
						<p class="description"><?php esc_html_e( 'Expense Reimbursement Request. 0 = not used.', 'troop_press' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-expense-grub-rate"><?php esc_html_e( 'Grub allowance', 'troop_press' ); ?></label></th>
					<td>$<input type="number" min="1" max="999" step="0.01" class="small-text" id="trp-expense-grub-rate" name="trp_settings[expense_grub_rate]" value="<?php echo esc_attr( (string) $s['expense_grub_rate'] ); ?>"> <?php esc_html_e( 'per person', 'troop_press' ); ?>
						<p class="description"><?php esc_html_e( 'Used for the grubmaster check: patrol members marked present at the campout times this amount.', 'troop_press' ); ?></p></td>
				</tr>
			</table>
			</div>

			<div class="trp-settings-panel" data-tab="events">
			<h2><?php esc_html_e( 'Event roles', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The roles adults can be given on an event (Campmaster, Trailer Puller...), assigned on each event\'s Roles tab. Roles that can check people in get a check-in link.', 'troop_press' ); ?></p>
			<?php
			$er_roles = function_exists( 'trp_event_roles' ) ? trp_event_roles() : array();
			if ( $er_roles ) :
				?>
				<table class="widefat striped" style="max-width:700px">
					<thead><tr>
						<th><?php esc_html_e( 'Role', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Every event', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Check-in', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Multiple', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Active', 'troop_press' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $er_roles as $er ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( trp_admin_url( 'event_roles', array( 'action' => 'edit', 'id' => (int) $er['id'] ) ) ); ?>"><?php echo esc_html( $er['name'] ); ?></a></td>
							<td><?php echo (int) $er['show_default'] ? '✓' : '—'; ?></td>
							<td><?php echo (int) $er['can_checkin'] ? '✓' : '—'; ?></td>
							<td><?php echo (int) $er['allows_multiple'] ? '✓' : '—'; ?></td>
							<td><?php echo (int) $er['is_active'] ? '✓' : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p>
				<a class="button" href="<?php echo esc_url( trp_admin_url( 'event_roles' ) ); ?>"><?php esc_html_e( 'Manage event roles', 'troop_press' ); ?></a>
				<a class="button" href="<?php echo esc_url( trp_admin_url( 'event_roles', array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add a role', 'troop_press' ); ?></a>
				<span class="description"><?php esc_html_e( 'Manage to change the order (drag the rows) or retire a role.', 'troop_press' ); ?></span>
			</p>
			</div>

			<div class="trp-settings-panel" data-tab="training">
			<?php trp_tr_settings_panel(); // admin/settings-training.php. ?>
			</div>

			<div class="trp-settings-panel" data-tab="registration">
			<h2><?php esc_html_e( 'Event registration', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Each event\'s registration (dates, types, prices) is set on the event: Events > the event > Registration.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-shared-logins"><?php esc_html_e( 'Shared logins', 'troop_press' ); ?></label></th>
					<td><input type="text" class="regular-text" id="trp-shared-logins" name="trp_settings[shared_logins]" value="<?php echo esc_attr( (string) $s['shared_logins'] ); ?>" placeholder="scout">
						<p class="description"><?php esc_html_e( 'Usernames that many families sign in with (comma separated). WooCommerce treats them as guests: each browser gets its own cart, orders are guest orders, and nothing is saved to or filled in from the account.', 'troop_press' ); ?></p>
						<?php
						$found = array();
						foreach ( trp_wc_shared_logins() as $login ) {
							$found[] = get_user_by( 'login', $login ) ? $login : sprintf( /* translators: %s: username */ __( '%s (no such user)', 'troop_press' ), $login );
						}
						if ( $found ) {
							/* translators: %s: usernames */
							echo '<p class="description">' . esc_html( sprintf( __( 'Now: %s', 'troop_press' ), implode( ', ', $found ) ) ) . '</p>';
						}
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-reg-offer-hours"><?php esc_html_e( 'Waitlist offers', 'troop_press' ); ?></label></th>
					<td><input type="number" min="1" max="168" class="small-text" id="trp-reg-offer-hours" name="trp_settings[reg_offer_hours]" value="<?php echo esc_attr( (string) $s['reg_offer_hours'] ); ?>"> <?php esc_html_e( 'hours', 'troop_press' ); ?>
						<p class="description"><?php esc_html_e( 'How long someone offered a seat from the waitlist has to pay before it goes to the next person.', 'troop_press' ); ?></p></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Card fees', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'What the card processor keeps from each paid order, so events show net income. Orders paid by check, bank transfer or cash have no fee.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-card-fee-fixed"><?php esc_html_e( 'Per transaction', 'troop_press' ); ?></label></th>
					<td>$<input type="number" min="0" max="99" step="0.01" class="small-text" id="trp-card-fee-fixed" name="trp_settings[card_fee_fixed]" value="<?php echo esc_attr( number_format( (float) $s['card_fee_fixed'], 2, '.', '' ) ); ?>">
						+ <input type="number" min="0" max="19.999" step="0.001" class="small-text" id="trp-card-fee-percent" name="trp_settings[card_fee_percent]" value="<?php echo esc_attr( (string) (float) $s['card_fee_percent'] ); ?>" aria-label="<?php esc_attr_e( 'Percent of the order', 'troop_press' ); ?>"> <?php esc_html_e( '% of the order', 'troop_press' ); ?>
						<p class="description"><?php esc_html_e( 'For example $0.30 + 2.9%. An order with several people is one transaction: its fee is shared between them by price.', 'troop_press' ); ?></p></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Grub', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Added to each person\'s registration on events that charge grub (ticked on the event). Bringing their own food is only offered to someone who ticks a dietary restriction.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<?php
				$grub_rows = array(
					'reg_grub_scout' => array( __( 'Scout grub', 'troop_press' ), __( 'per scout', 'troop_press' ) ),
					'reg_grub_adult' => array( __( 'Adult grub', 'troop_press' ), __( 'per adult', 'troop_press' ) ),
					'reg_grub_some'  => array( __( 'Partial dietary', 'troop_press' ), __( 'taken off when they bring some of their own food', 'troop_press' ) ),
					'reg_grub_all'   => array( __( 'Full dietary', 'troop_press' ), __( 'taken off when they bring all of their own food', 'troop_press' ) ),
				);
				foreach ( $grub_rows as $key => $row ) :
					?>
					<tr>
						<th scope="row"><label for="trp-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $row[0] ); ?></label></th>
						<td>$<input type="number" min="0" max="999" step="0.01" class="small-text" id="trp-<?php echo esc_attr( $key ); ?>" name="trp_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( number_format( (float) $s[ $key ], 2, '.', '' ) ); ?>"> <?php echo esc_html( $row[1] ); ?></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="trp-reg-dietary"><?php esc_html_e( 'Dietary choices', 'troop_press' ); ?></label></th>
					<td><textarea id="trp-reg-dietary" name="trp_settings[reg_dietary_choices]" rows="6" cols="40"><?php echo esc_textarea( (string) $s['reg_dietary_choices'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Checkboxes on the form, one per line. The first line is "None" (no restriction).', 'troop_press' ); ?></p></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Saved registrant types and add-ons', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Programs (New Scout, Patrol Camping, RSP Backpacking...) and add-ons (transportation...) you use again and again. On an event\'s Registration page, pick them from "Add from saved list": they are copied to the event, where you can change them for that event. Prices here are before grub. Clear a name to remove a row.', 'troop_press' ); ?></p>
			<table class="widefat striped" style="max-width:1000px">
				<thead><tr>
					<th><?php esc_html_e( 'Kind', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Description', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'For', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Price ($)', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				$saved_rows = trp_reg_saved_options();
				for ( $i = 0; $i < 3; $i++ ) {
					$saved_rows[] = array(
						'kind'        => 'type',
						'label'       => '',
						'description' => '',
						'who'         => 'any',
						'price'       => '',
					);
				}
				foreach ( $saved_rows as $i => $o ) :
					$n = 'trp_settings[reg_saved_options][' . (int) $i . ']';
					?>
					<tr>
						<td><select name="<?php echo esc_attr( $n ); ?>[kind]">
							<?php foreach ( trp_reg_option_kinds() as $k => $kl ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['kind'], $k ); ?>><?php echo esc_html( $kl ); ?></option>
							<?php endforeach; ?>
						</select></td>
						<td><input type="text" maxlength="100" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $o['label'] ); ?>"></td>
						<td><textarea maxlength="2000" rows="4" style="width:100%;min-width:280px" name="<?php echo esc_attr( $n ); ?>[description]"><?php echo esc_textarea( $o['description'] ); ?></textarea></td>
						<td><select name="<?php echo esc_attr( $n ); ?>[who]">
							<?php foreach ( trp_reg_option_who() as $w => $wl ) : ?>
								<option value="<?php echo esc_attr( $w ); ?>" <?php selected( $o['who'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
							<?php endforeach; ?>
						</select></td>
						<td><input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( $n ); ?>[price]" value="<?php echo esc_attr( '' === $o['label'] ? '' : number_format( (float) $o['price'], 2, '.', '' ) ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Shown on the registration form', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'In an event\'s form these are filled in: {event} (its name), {full_refund_by} and {cancel_by} (its refund deadlines). The code of conduct and cancellation policy show as boxes people can open, each with an "I agree" checkbox.', 'troop_press' ); ?></p>
			<?php
			$policy_editors = array(
				'reg_conduct'       => __( 'Code of Camping Conduct', 'troop_press' ),
				'reg_cancel_policy' => __( 'Cancellation and refund policy', 'troop_press' ),
				'reg_med_policy'    => __( 'Medication policy (shown when someone ticks a medication)', 'troop_press' ),
			);
			foreach ( $policy_editors as $key => $label ) :
				?>
				<h3><?php echo esc_html( $label ); ?></h3>
				<?php
				wp_editor(
					(string) $s[ $key ],
					'trp_' . $key,
					array(
						'textarea_name' => 'trp_settings[' . $key . ']',
						'textarea_rows' => 'reg_med_policy' === $key ? 4 : 10,
						'media_buttons' => false,
						'teeny'         => true,
					)
				);
			endforeach;
			?>
			</div>

			<div class="trp-settings-panel" data-tab="emails">
			<h2 id="emails"><?php esc_html_e( 'Emails', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'The wording of emails TroopPress sends. Words in {braces} are filled in for each person; the list under each email shows which ones it can use. Emails are plain text. Clear a box to go back to the default wording.', 'troop_press' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="trp-email-from-name"><?php esc_html_e( 'From name', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-email-from-name" name="trp_settings[email_from_name]" value="<?php echo esc_attr( $s['email_from_name'] ); ?>" class="regular-text" maxlength="100" placeholder="<?php echo esc_attr( trp_unit_name() ); ?>">
						<p class="description"><?php esc_html_e( 'Who the emails appear to come from. Blank: your unit name. The address is the site\'s own, so the emails are less likely to be marked as spam.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-email-reply-to"><?php esc_html_e( 'Replies go to', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-email-reply-to" name="trp_settings[email_reply_to]" value="<?php echo esc_attr( $s['email_reply_to'] ); ?>" class="regular-text" maxlength="150" placeholder="<?php esc_attr_e( 'e.g. membership@troop55htx.com', 'troop_press' ); ?>">
						<p class="description"><?php esc_html_e( 'Blank: replies go to whoever sent the email.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Tell me when', 'troop_press' ); ?></th>
					<td>
						<fieldset>
							<label><input type="checkbox" name="trp_settings[notify_signins]" value="1" <?php checked( ! empty( $s['notify_signins'] ) ); ?>> <?php esc_html_e( 'Someone uses their TroopPress invite (makes a sign-in, or links one they had)', 'troop_press' ); ?></label><br>
							<label><input type="checkbox" name="trp_settings[notify_planner]" value="1" <?php checked( ! empty( $s['notify_planner'] ) ); ?>> <?php esc_html_e( 'A scout opens their meeting planner link for the first time', 'troop_press' ); ?></label><br>
							<label><input type="checkbox" name="trp_settings[notify_picks]" value="1" <?php checked( ! empty( $s['notify_picks'] ) ); ?>> <?php esc_html_e( 'A scout saves their choices in online patrol selection (each time they save)', 'troop_press' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'The email says who it was, which roster person and positions it is connected to, and links to their profile. Wording: "Admin: …" below.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-notify-to"><?php esc_html_e( 'Send them to', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-notify-to" name="trp_settings[notify_to]" value="<?php echo esc_attr( $s['notify_to'] ); ?>" class="regular-text" maxlength="500" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'One or more addresses, separated by commas. Blank: the site\'s admin address (Settings > General).', 'troop_press' ); ?></p>
					</td>
				</tr>
			</table>
			<?php
			$saved_emails = trp_email_saved();
			foreach ( trp_email_templates() as $ekey => $et ) :
				$cur = trp_email_template( $ekey );
				?>
				<div class="trp-email-tpl" data-template="<?php echo esc_attr( $ekey ); ?>">
					<h3><?php echo esc_html( $et['label'] ); ?></h3>
					<p class="description"><?php echo esc_html( $et['description'] . ' ' . __( 'Goes to:', 'troop_press' ) . ' ' . $et['to'] ); ?></p>
					<p>
						<label for="trp-email-<?php echo esc_attr( $ekey ); ?>-subject"><strong><?php esc_html_e( 'Subject', 'troop_press' ); ?></strong></label><br>
						<input type="text" class="large-text trp-email-subject" id="trp-email-<?php echo esc_attr( $ekey ); ?>-subject" name="trp_email_templates[<?php echo esc_attr( $ekey ); ?>][subject]" value="<?php echo esc_attr( $cur['subject'] ); ?>" maxlength="200" data-default="<?php echo esc_attr( $et['subject'] ); ?>">
					</p>
					<p>
						<label for="trp-email-<?php echo esc_attr( $ekey ); ?>-body"><strong><?php esc_html_e( 'Message', 'troop_press' ); ?></strong></label><br>
						<textarea class="large-text trp-email-body" rows="12" id="trp-email-<?php echo esc_attr( $ekey ); ?>-body" name="trp_email_templates[<?php echo esc_attr( $ekey ); ?>][body]" data-default="<?php echo esc_attr( $et['body'] ); ?>"><?php echo esc_textarea( $cur['body'] ); ?></textarea>
					</p>
					<details class="trp-email-tags">
						<summary><?php esc_html_e( 'Words you can use', 'troop_press' ); ?></summary>
						<ul>
							<?php foreach ( $et['tags'] as $tag => $meaning ) : ?>
								<li><code>{<?php echo esc_html( $tag ); ?>}</code> <?php echo esc_html( $meaning ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
					<p class="trp-email-actions">
						<button type="button" class="button trp-email-test"><?php esc_html_e( 'Send me a test', 'troop_press' ); ?></button>
						<button type="button" class="button-link trp-email-reset"><?php esc_html_e( 'Restore the default wording', 'troop_press' ); ?></button>
						<?php if ( ! empty( $saved_emails[ $ekey ]['subject'] ) || ! empty( $saved_emails[ $ekey ]['body'] ) ) : ?>
							<span class="trp-email-custom"><?php esc_html_e( 'Customized', 'troop_press' ); ?></span>
						<?php endif; ?>
					</p>
				</div>
			<?php endforeach; ?>
			</div>

			<div class="trp-settings-panel" data-tab="shortcodes">
			<h2 id="shortcodes"><?php esc_html_e( 'Shortcodes', 'troop_press' ); ?></h2>
			<?php trp_shortcodes_panel(); // admin/shortcodes.php ?>
			</div>

			<?php submit_button(); ?>
		</form>
		<?php // "Send me a test" posts this form, filled from the template's boxes (they may not be saved yet). ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="trp-email-test-form" hidden>
			<input type="hidden" name="action" value="trp_email_test">
			<input type="hidden" name="template" value="">
			<input type="hidden" name="subject" value="">
			<input type="hidden" name="body" value="">
			<?php wp_nonce_field( 'trp_email_test' ); ?>
		</form>
	</div>
	<style>
		.trp-email-tpl{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:4px 16px 8px;margin:0 0 16px;max-width:900px}
		.trp-email-tpl h3{margin:12px 0 4px}
		.trp-email-tags summary{cursor:pointer;color:#2271b1}
		.trp-email-tags ul{margin:6px 0 0 1em}
		.trp-email-actions{display:flex;gap:12px;align-items:center}
		.trp-email-custom{font-size:12px;background:#f0f6fc;color:#0a4b78;border-radius:10px;padding:1px 8px}
	</style>
	<script>
	( function () {
		var testForm = document.getElementById( 'trp-email-test-form' );
		document.querySelectorAll( '.trp-email-tpl' ).forEach( function ( box ) {
			var subject = box.querySelector( '.trp-email-subject' ), body = box.querySelector( '.trp-email-body' );
			box.querySelector( '.trp-email-reset' ).addEventListener( 'click', function () {
				subject.value = subject.dataset.default;
				body.value = body.dataset.default;
			} );
			box.querySelector( '.trp-email-test' ).addEventListener( 'click', function () {
				testForm.elements.template.value = box.dataset.template;
				testForm.elements.subject.value = subject.value;
				testForm.elements.body.value = body.value;
				testForm.submit();
			} );
		} );
	} )();
	</script>
	<style>
		.trp-settings-tabs-on .trp-settings-panel { display: none; }
		.trp-settings-tabs-on .trp-settings-panel.is-active { display: block; }
		.trp-settings-tabs-on .trp-settings-panel > h2:first-child { display: none; }
	</style>
	<script>
	( function () {
		// Tabs: the one in the URL (#elections), else the last one used, else the first.
		var form = document.querySelector( '.trp-settings-nav' ).closest( 'form' );
		var nav = form.querySelector( '.trp-settings-nav' );
		var tabs = nav.querySelectorAll( '.nav-tab' ), panels = form.querySelectorAll( '.trp-settings-panel' );
		function show( key, push ) {
			var found = false;
			panels.forEach( function ( p ) { var on = p.dataset.tab === key; p.classList.toggle( 'is-active', on ); found = found || on; } );
			if ( ! found ) { return show( panels[0].dataset.tab, push ); }
			tabs.forEach( function ( t ) { var on = t.dataset.tab === key; t.classList.toggle( 'nav-tab-active', on ); t.setAttribute( 'aria-current', on ? 'page' : 'false' ); } );
			try { sessionStorage.setItem( 'trpSettingsTab', key ); } catch ( e ) {}
			if ( push && history.replaceState ) { history.replaceState( null, '', '#' + key ); }
		}
		tabs.forEach( function ( t ) {
			t.addEventListener( 'click', function ( e ) { e.preventDefault(); show( t.dataset.tab, true ); } );
		} );
		// A field the browser rejects on Save may be on a hidden tab: open that tab.
		form.addEventListener( 'invalid', function ( e ) {
			var p = e.target.closest( '.trp-settings-panel' );
			if ( p && ! p.classList.contains( 'is-active' ) ) { show( p.dataset.tab, true ); }
		}, true );
		// A link to an anchor inside a section (#applications) opens that section.
		var hash = location.hash.replace( '#', '' ), start = '';
		if ( hash ) {
			var target = document.getElementById( hash );
			var panel = target ? target.closest( '.trp-settings-panel' ) : form.querySelector( '.trp-settings-panel[data-tab="' + hash + '"]' );
			start = panel ? panel.dataset.tab : '';
		}
		if ( ! start ) { try { start = sessionStorage.getItem( 'trpSettingsTab' ) || ''; } catch ( e ) {} }
		form.classList.add( 'trp-settings-tabs-on' );
		nav.hidden = false;
		show( start || panels[0].dataset.tab, false );
	} )();
	( function () {
		var row = document.getElementById( 'trp-term2-row' );
		document.querySelectorAll( 'input[name="trp_settings[term_length]"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				var six = '6' === radio.value && radio.checked;
				row.style.display = six ? '' : 'none';
				// Suggest a second term six months after the first, if it is still the same as the first.
				var m1 = document.getElementById( 'trp-term1-month' ), d1 = document.getElementById( 'trp-term1-day' );
				var m2 = document.getElementById( 'trp-term2-month' ), d2 = document.getElementById( 'trp-term2-day' );
				if ( six && m1.value === m2.value && d1.value === d2.value ) {
					m2.value = String( ( ( parseInt( m1.value, 10 ) + 5 ) % 12 ) + 1 );
				}
			} );
		} );
	} )();
	</script>
	<?php
}
