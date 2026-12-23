<?php
/**
 * POR application form: [trp_por_application]
 *
 * Visitors must be logged in (any user account) to see the form. The scout
 * types their name and picks themselves from the matching roster entries; the
 * name search only answers logged-in users, so the roster is never public.
 * A user linked to a youth on the roster (Roster > Website user) is filled in
 * automatically.
 *
 * Submissions are handled on template_redirect: errors re-show the form with
 * what was typed; success redirects back with ?trp_applied=1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_APP_SHORTCODE = 'trp_por_application';

/**
 * May this visitor use the name search for this page?
 *
 * @param int $post_id Page with the form.
 * @return bool
 */
function trp_app_can_search( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! has_shortcode( $post->post_content, TRP_APP_SHORTCODE ) ) {
		return false;
	}
	return is_user_logged_in();

	/*
	 * Before: the page had to be password protected.
	 * if ( current_user_can( trp_admin_capability() ) ) {
	 *     return true;
	 * }
	 * return '' !== $post->post_password && ! post_password_required( $post );
	 */
}

/**
 * Lowercase letters/digits and single spaces, for comparing names.
 *
 * @param string $name Name.
 * @return string
 */
function trp_app_normalize_name( $name ) {
	$name = strtolower( remove_accents( (string) $name ) ); // Accents removed first, so plain strtolower is enough.
	$name = preg_replace( '/[^a-z0-9 ]+/', '', str_replace( array( '-', '.' ), ' ', $name ) );
	return trim( preg_replace( '/\s+/', ' ', $name ) );
}

/**
 * Active youth whose names match what was typed.
 *
 * @param string $typed Name as typed.
 * @param int    $limit Max results.
 * @return array[] Each: id, name, patrol, patrol_id, exact, prior (position IDs on record).
 */
function trp_app_find_people( $typed, $limit = 8 ) {
	global $wpdb;

	$typed  = trp_app_normalize_name( $typed );
	$tokens = array_slice( array_filter( explode( ' ', $typed ), 'strlen' ), 0, 4 );
	if ( strlen( str_replace( ' ', '', $typed ) ) < 2 || ! $tokens ) {
		return array();
	}

	$roster  = $wpdb->prefix . 'trp_roster';
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	$current = trp_term_current()['start'];

	$base = "SELECT r.id, r.first_name, r.middle_name, r.last_name, r.goes_by, r.suffix, p.id AS patrol_id, p.name AS patrol
		FROM {$roster} r
		LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
		LEFT JOIN {$patrols} p ON p.id = m.patrol_id
		WHERE r.member_type = 'youth' AND r.status = 'active'";

	$match = function ( $tokens, $glue ) use ( $wpdb ) {
		$parts = array();
		$args  = array();
		foreach ( $tokens as $token ) {
			$like    = $wpdb->esc_like( $token ) . '%';
			$parts[] = '(r.first_name LIKE %s OR r.goes_by LIKE %s OR r.last_name LIKE %s OR r.middle_name LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		return array( '(' . implode( " {$glue} ", $parts ) . ')', $args );
	};

	// Every word matches the start of a name; if nothing does (a typo in one
	// part), fall back to any word of three letters or more.
	list( $where, $args ) = $match( $tokens, 'AND' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "{$base} AND {$where} ORDER BY r.last_name, r.first_name LIMIT %d", array_merge( array( $current ), $args, array( $limit ) ) ), ARRAY_A );
	if ( ! $rows ) {
		$long = array_filter(
			$tokens,
			function ( $t ) {
				return strlen( $t ) >= 3;
			}
		);
		if ( $long ) {
			list( $where, $args ) = $match( $long, 'OR' );
			$rows = $wpdb->get_results( $wpdb->prepare( "{$base} AND {$where} ORDER BY r.last_name, r.first_name LIMIT %d", array_merge( array( $current ), $args, array( $limit ) ) ), ARRAY_A );
		}
	}
	// phpcs:enable

	$term   = trp_app_term();
	$people = array();
	foreach ( (array) $rows as $row ) {
		$firsts = array_filter( array( $row['first_name'], $row['goes_by'] ) );
		$forms  = array();
		foreach ( $firsts as $first ) {
			$forms[] = trp_app_normalize_name( $first . ' ' . $row['last_name'] );
			$forms[] = trp_app_normalize_name( $first . ' ' . $row['last_name'] . ' ' . $row['suffix'] );
			$forms[] = trp_app_normalize_name( $first . ' ' . $row['middle_name'] . ' ' . $row['last_name'] );
		}
		$people[] = array(
			'id'        => (int) $row['id'],
			'name'      => trp_app_roster_name( $row ),
			'patrol'    => (string) $row['patrol'],
			'patrol_id' => (int) $row['patrol_id'],
			'exact'     => in_array( $typed, $forms, true ),
			'prior'     => array_values( array_intersect( trp_app_positions_on_record( (int) $row['id'], $term['start'] ), array_keys( trp_app_prior_position_options() ) ) ),
		);
	}
	return $people;
}

/**
 * A roster person's name as an application stores it: "goes by" (or first)
 * name, last name, suffix.
 *
 * @param array $row Roster row (first_name, last_name, goes_by, suffix).
 * @return string
 */
function trp_app_roster_name( $row ) {
	$first = ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'];
	return trim( $first . ' ' . $row['last_name'] . ( ! empty( $row['suffix'] ) ? ' ' . $row['suffix'] : '' ) );
}

/**
 * AJAX (logged in or not): name search for the form.
 */
function trp_app_ajax_find() {
	check_ajax_referer( 'trp_app_find', 'nonce' );
	$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
	if ( ! trp_app_can_search( $post_id ) ) {
		wp_send_json_error( null, 403 );
	}
	$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	wp_send_json_success( trp_app_find_people( $name ) );
}
add_action( 'wp_ajax_trp_app_find', 'trp_app_ajax_find' );
// add_action( 'wp_ajax_nopriv_trp_app_find', 'trp_app_ajax_find' ); // Retired: the search is for logged-in users only.

/* ----- Submission ----- */

/**
 * Handle a submitted application before the page is output.
 */
function trp_app_handle_submit() {
	global $wpdb;

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked below.
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['trp_app_submit'] ) ) {
		return;
	}
	$post_id = isset( $_POST['trp_app_post'] ) ? absint( $_POST['trp_app_post'] ) : 0;
	$post    = get_post( $post_id );
	if ( ! $post || ! is_singular() || get_queried_object_id() !== $post_id || ! has_shortcode( $post->post_content, TRP_APP_SHORTCODE ) || post_password_required( $post ) || ! is_user_logged_in() ) {
		return;
	}

	$input  = isset( $_POST['trp_app'] ) && is_array( $_POST['trp_app'] ) ? wp_unslash( $_POST['trp_app'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
	$errors = array();
	// phpcs:enable

	if ( ! isset( $_POST['_trp_app_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_trp_app_nonce'] ), 'trp_app_submit_' . $post_id ) ) {
		$errors[] = __( 'The form expired. Please check your answers and submit again.', 'troop_press' );
	}
	// if ( ! trp_app_is_open() && ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_app_is_open() && ! trp_can( 'por', 'edit' ) ) {
		$errors[] = __( 'Sorry, applications are closed.', 'troop_press' );
	}

	// Bots fill in the hidden "website" field; pretend all is well.
	if ( ! empty( $input['website'] ) ) {
		wp_safe_redirect( add_query_arg( 'trp_applied', 1, get_permalink( $post_id ) ) );
		exit;
	}

	list( $data, $field_errors ) = trp_app_validate( $input );
	$errors = array_merge( $errors, $field_errors );

	/*
	Old: saved every submit, so a double-click made duplicate applications.
	if ( ! $errors ) {
		... $wpdb->insert( ... ) then trp_app_send_emails() and redirect ...
	}
	*/
	if ( ! $errors ) {
		$now                = current_time( 'mysql', true );
		$data['term_start'] = trp_app_term()['start'];
		$data['status']     = 'submitted';
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$done               = add_query_arg( 'trp_applied', 1, get_permalink( $post_id ) ) . '#trp-application';

		// One submit at a time per applicant and position, so two clicks
		// arriving together can't both pass the repeat check below.
		$lock = $wpdb->prefix . 'trp_app_' . md5( strtolower( $data['scout_email'] ) . '|' . $data['position_id'] . '|' . $data['term_start'] );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );

		if ( trp_app_recent_duplicate( $data ) ) {
			// Same application in the last minute (a repeated click): treat it as done.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			wp_safe_redirect( $done );
			exit;
		}

		$saved = $wpdb->insert( $wpdb->prefix . 'trp_applications', $data );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		if ( $saved ) {
			trp_app_send_emails( (int) $wpdb->insert_id );
			wp_safe_redirect( $done );
			exit;
		}
		$errors[] = __( 'Your application could not be saved. Please try again, or contact a leader.', 'troop_press' );
	}

	$GLOBALS['trp_app_form'] = array(
		'errors' => $errors,
		'input'  => $input,
	);
}
add_action( 'template_redirect', 'trp_app_handle_submit' );

/**
 * Was the same application (same person, position and term) saved within
 * the last minute? Catches repeated clicks on Submit.
 *
 * @param array $data Columns about to be inserted.
 * @return bool
 */
function trp_app_recent_duplicate( $data ) {
	global $wpdb;
	$seconds = (int) apply_filters( 'trp_app_duplicate_window', 60 );
	$since   = gmdate( 'Y-m-d H:i:s', strtotime( $data['created_at'] . ' UTC' ) - $seconds );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_applications WHERE term_start = %s AND position_id = %d AND scout_email = %s AND name_entered = %s AND created_at >= %s LIMIT 1", $data['term_start'], $data['position_id'], $data['scout_email'], $data['name_entered'], $since ) );
}

/**
 * Check and clean the submitted values.
 *
 * @param array $input Raw values (unslashed).
 * @return array { 0: array $data (columns), 1: string[] $errors }
 */
function trp_app_validate( $input ) {
	global $wpdb;

	$errors = array();
	$get    = function ( $key ) use ( $input ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
	};

	$positions   = trp_app_open_positions();
	$position_id = absint( $get( 'position_id' ) );
	if ( ! isset( $positions[ $position_id ] ) ) {
		$errors[]    = __( 'Choose the position you are applying for.', 'troop_press' );
		$position_id = 0;
	}

	$name = mb_substr( sanitize_text_field( $get( 'name' ) ), 0, 150 );
	if ( '' === $name ) {
		$errors[] = __( 'Enter your full name.', 'troop_press' );
	}

	// Roster match: the person picked from the list, or an exact match on the typed name.
	$roster_id = absint( $get( 'roster_id' ) );
	if ( $roster_id ) {
		$ok = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d AND member_type = 'youth' AND status = 'active'", $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$roster_id = $ok ? $roster_id : 0;
	}
	if ( ! $roster_id && '' !== $name && '1' !== $get( 'not_listed' ) ) {
		$exact = array_values(
			array_filter(
				trp_app_find_people( $name ),
				function ( $p ) {
					return $p['exact'];
				}
			)
		);
		if ( 1 === count( $exact ) ) {
			$roster_id = $exact[0]['id'];
		}
	}
	// Matched to the roster: store the roster's name, not what was typed (often only part of it).
	if ( $roster_id ) {
		$person = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by, suffix FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $person ) {
			$name = mb_substr( trp_app_roster_name( $person ), 0, 150 );
		}
	}

	$scout_email = sanitize_email( $get( 'scout_email' ) );
	if ( ! is_email( $scout_email ) ) {
		$errors[] = __( 'Enter a valid scout email address.', 'troop_press' );
	}
	$parent_email = sanitize_email( $get( 'parent_email' ) );
	if ( ! is_email( $parent_email ) ) {
		$errors[] = __( 'Enter a valid parent email address.', 'troop_press' );
	}

	$patrols   = trp_app_patrol_options();
	$patrol_id = absint( $get( 'patrol_id' ) );
	if ( ! isset( $patrols[ $patrol_id ] ) ) {
		$patrol_id = 0;
		if ( $patrols ) {
			$errors[] = __( 'Choose your patrol.', 'troop_press' );
		}
	}

	$rank = $get( 'scout_rank' );
	if ( ! isset( trp_ranks()[ $rank ] ) ) {
		$errors[] = __( 'Choose your rank.', 'troop_press' );
		$rank     = '';
	}
	$rank_date = $get( 'rank_date' );
	if ( '' !== $rank_date ) {
		$date = DateTime::createFromFormat( '!Y-m-d', $rank_date );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $rank_date || $rank_date > wp_date( 'Y-m-d' ) ) {
			$errors[]  = __( 'Enter a valid date of rank (not in the future).', 'troop_press' );
			$rank_date = '';
		}
	}

	$prior = isset( $input['prior'] ) ? array_map( 'absint', (array) $input['prior'] ) : array();
	$prior = array_values( array_intersect( $prior, array_keys( trp_app_prior_position_options() ) ) );

	$training = isset( $input['training'] ) ? array_map( 'strval', (array) $input['training'] ) : array();
	$training = array_values( array_intersect( array_keys( trp_trainings() ), $training ) );

	// This position's own questions; answers are saved with their labels.
	$answers = array();
	if ( $position_id ) {
		$given = isset( $input['q'] ) && is_array( $input['q'] ) ? $input['q'] : array();
		foreach ( trp_app_questions( $positions[ $position_id ] ) as $q ) {
			$raw   = isset( $given[ $q['id'] ] ) ? $given[ $q['id'] ] : '';
			$value = '';
			switch ( $q['type'] ) {
				case 'checkboxes':
					$value = implode( ', ', array_values( array_intersect( $q['options'], array_map( 'strval', (array) $raw ) ) ) );
					break;
				case 'radio':
					$value = is_scalar( $raw ) && in_array( (string) $raw, $q['options'], true ) ? (string) $raw : '';
					break;
				case 'yesno':
					$value = is_scalar( $raw ) && in_array( (string) $raw, array( 'Yes', 'No' ), true ) ? (string) $raw : '';
					break;
				case 'number':
					$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					if ( '' !== $raw && ! is_numeric( $raw ) ) {
						/* translators: %s: question */
						$errors[] = sprintf( __( '"%s" must be a number.', 'troop_press' ), $q['label'] );
					} else {
						$value = $raw;
					}
					break;
				case 'textarea':
					$value = is_scalar( $raw ) ? mb_substr( sanitize_textarea_field( (string) $raw ), 0, 2000 ) : '';
					break;
				default:
					$value = is_scalar( $raw ) ? mb_substr( sanitize_text_field( (string) $raw ), 0, 200 ) : '';
			}
			if ( $q['required'] && '' === $value ) {
				/* translators: %s: question */
				$errors[] = sprintf( __( 'Please answer: %s', 'troop_press' ), $q['label'] );
			}
			$answers[] = array(
				'id'    => $q['id'],
				'label' => $q['label'],
				'value' => $value,
			);
		}
	}

	$why = mb_substr( sanitize_textarea_field( $get( 'why' ) ), 0, 5000 );
	if ( '' === $why ) {
		$errors[] = $position_id
			/* translators: %s: position */
			? sprintf( __( 'Tell us why you would be a good %s.', 'troop_press' ), $positions[ $position_id ]['label'] )
			: __( 'Tell us why you would be good in this position.', 'troop_press' );
	}

	$data = array(
		'position_id'     => $position_id,
		'roster_id'       => $roster_id ? $roster_id : null,
		'name_entered'    => $name,
		'scout_email'     => $scout_email,
		'parent_email'    => $parent_email,
		'patrol_id'       => $patrol_id ? $patrol_id : null,
		'scout_rank'      => '' !== $rank ? (int) $rank : null, // Rank number (trp_ranks).
		'rank_date'       => '' !== $rank_date ? $rank_date : null,
		'prior_positions' => $prior ? implode( ',', $prior ) : null,
		'training'        => $training ? implode( ',', $training ) : null,
		'answers'         => $answers ? wp_json_encode( $answers ) : null,
		'why'             => $why,
	);
	return array( $data, $errors );
}

/**
 * Active patrols for the form.
 *
 * @return array id => name
 */
function trp_app_patrol_options() {
	global $wpdb;
	// $rows    = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}trp_patrols WHERE is_active = 1 ORDER BY name", ARRAY_A );
	// Patrols active in the term being applied for (0.4.27).
	$rows    = $wpdb->get_results( "SELECT p.id, p.name FROM {$wpdb->prefix}trp_patrols p WHERE " . trp_patrol_active_sql( trp_app_term()['start'], 'p' ) . ' ORDER BY p.name', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$options = array();
	foreach ( (array) $rows as $row ) {
		$options[ (int) $row['id'] ] = $row['name'];
	}
	return $options;
}

/* ----- Form ----- */

function trp_app_shortcode() {
	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return '';
	}
	// $is_admin = current_user_can( trp_admin_capability() ); (permissions by position, 1.24.0)
	$is_admin = trp_can( 'por', 'edit' );
	$term     = trp_app_term();

	ob_start();
	echo '<div class="trp-app" id="trp-application">';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	if ( ! empty( $_GET['trp_applied'] ) ) {
		echo '<div class="trp-app-notice trp-app-success" role="status"><p><strong>' . esc_html__( 'Thank you! Your application was submitted.', 'troop_press' ) . '</strong></p>';
		echo '<p><a href="' . esc_url( get_permalink( $post_id ) . '#trp-application' ) . '">' . esc_html__( 'Apply for another position', 'troop_press' ) . '</a></p></div></div>';
		return ob_get_clean();
	}

	if ( ! is_user_logged_in() ) {
		echo '<div class="trp-app-notice"><p>' . esc_html__( 'Please log in to apply for a position.', 'troop_press' ) . '</p>';
		echo '<p><a href="' . esc_url( wp_login_url( get_permalink( $post_id ) ) ) . '">' . esc_html__( 'Log in', 'troop_press' ) . '</a></p></div></div>';
		return ob_get_clean();
	}

	if ( ! trp_app_is_open() ) {
		if ( ! $is_admin ) {
			echo '<div class="trp-app-notice"><p>' . esc_html__( 'We are not accepting POR applications right now.', 'troop_press' ) . '</p></div></div>';
			return ob_get_clean();
		}
		echo '<div class="trp-app-notice trp-app-admin"><p>' . esc_html__( 'Applications are closed. You can see the form because you are a TroopPress administrator; scouts see a "not accepting applications" message.', 'troop_press' ) . '</p></div>';
	}
	/*
	 * Retired: the form now requires a login instead of a page password.
	 * if ( $is_admin && '' === get_post_field( 'post_password', $post_id ) ) {
	 *     echo '... This page has no password, so the name list is turned off for visitors ...';
	 * }
	 */

	$positions = trp_app_open_positions();
	if ( ! $positions ) {
		echo '<div class="trp-app-notice"><p>' . esc_html__( 'No positions are taking applications right now.', 'troop_press' ) . '</p></div></div>';
		return ob_get_clean();
	}

	$state  = isset( $GLOBALS['trp_app_form'] ) ? $GLOBALS['trp_app_form'] : array();
	$errors = isset( $state['errors'] ) ? $state['errors'] : array();
	$in     = isset( $state['input'] ) ? $state['input'] : array();

	// A login linked to a youth on the roster: fill in their name and email.
	if ( ! $in ) {
		global $wpdb;
		$user = wp_get_current_user();
		$me   = $wpdb->get_row( $wpdb->prepare( "SELECT id, first_name, last_name, goes_by, suffix FROM {$wpdb->prefix}trp_roster WHERE wp_user_id = %d AND member_type = 'youth' AND status = 'active' LIMIT 1", $user->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $me ) {
			$in = array(
				'name'        => trim( ( $me['goes_by'] ? $me['goes_by'] : $me['first_name'] ) . ' ' . $me['last_name'] . ' ' . $me['suffix'] ),
				'roster_id'   => $me['id'],
				'scout_email' => $user->user_email,
			);
		}
	}
	$val    = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
	};
	$arr    = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) ? array_map( 'strval', (array) $in[ $key ] ) : array();
	};
	$chosen = absint( $val( 'position_id' ) );
	$patrols = trp_app_patrol_options();

	// Per-position info for the script: label, message, requirements, image.
	$info = array();
	foreach ( $positions as $id => $p ) {
		$info[ $id ] = array( 'label' => $p['label'] );
	}

	trp_app_register_assets();
	wp_enqueue_style( 'trp-app-form' );
	wp_enqueue_script( 'trp-app-form' );
	wp_add_inline_script(
		'trp-app-form',
		'var trpApp = ' . wp_json_encode(
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'post'      => $post_id,
				'nonce'     => wp_create_nonce( 'trp_app_find' ),
				'search'    => trp_app_can_search( $post_id ),
				'positions' => $info,
				'i18n'      => array(
					'why'       => __( 'Why would you be a good %s?', 'troop_press' ),
					'whyAny'    => __( 'Why would you be good in this position?', 'troop_press' ),
					'pick'      => __( 'Which of these is you?', 'troop_press' ),
					'notListed' => __( 'I am not on this list', 'troop_press' ),
					'none'      => __( 'We could not find that name on the troop roster. Check the spelling, or carry on and a leader will match you up.', 'troop_press' ),
					'matched'   => __( 'Found you on the roster:', 'troop_press' ),
					'change'    => __( 'Not you?', 'troop_press' ),
					'choose'    => __( 'Please choose your name from the list (or "I am not on this list").', 'troop_press' ),
					'sending'   => __( 'Submitting…', 'troop_press' ),
					'submit'    => __( 'Submit Application', 'troop_press' ),
				),
			)
		) . ';',
		'before'
	);
	?>
	<?php if ( $errors ) : ?>
		<div class="trp-app-notice trp-app-error" role="alert">
			<p><strong><?php esc_html_e( 'Please fix the following:', 'troop_press' ); ?></strong></p>
			<ul>
				<?php foreach ( $errors as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( get_permalink( $post_id ) . '#trp-application' ); ?>" class="trp-app-form">
		<input type="hidden" name="trp_app_submit" value="1">
		<input type="hidden" name="trp_app_post" value="<?php echo (int) $post_id; ?>">
		<?php wp_nonce_field( 'trp_app_submit_' . $post_id, '_trp_app_nonce', false ); ?>
		<div class="trp-app-hp" aria-hidden="true">
			<label><?php esc_html_e( 'Website', 'troop_press' ); ?> <input type="text" name="trp_app[website]" tabindex="-1" autocomplete="off"></label>
		</div>

		<p class="trp-app-term">
			<?php
			/* translators: %s: term label, e.g. "2027" */
			printf( esc_html__( 'Applying for the %s term.', 'troop_press' ), '<strong>' . esc_html( $term['label'] ) . '</strong>' );
			?>
		</p>

		<fieldset class="trp-app-section">
			<legend><?php esc_html_e( 'Position Sought', 'troop_press' ); ?></legend>
			<p class="trp-app-field">
				<label for="trp-app-position"><?php esc_html_e( 'Position', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
				<select id="trp-app-position" name="trp_app[position_id]" required>
					<option value=""><?php esc_html_e( '— Choose a position —', 'troop_press' ); ?></option>
					<?php foreach ( $positions as $id => $p ) : ?>
						<option value="<?php echo (int) $id; ?>" <?php selected( $chosen, $id ); ?>><?php echo esc_html( $p['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<?php foreach ( $positions as $id => $p ) : ?>
				<?php
				$reqs = trp_app_requirements( $p );
				?>
				<div class="trp-app-position-info" data-position="<?php echo (int) $id; ?>"<?php echo $chosen === $id ? '' : ' hidden'; ?>>
					<?php if ( $p['image_id'] ) : ?>
						<div class="trp-app-position-image"><?php echo wp_get_attachment_image( (int) $p['image_id'], 'medium' ); ?></div>
					<?php endif; ?>
					<div class="trp-app-position-text">
						<?php if ( $p['description'] ) : ?>
							<div class="trp-app-description"><?php echo wp_kses_post( wpautop( $p['description'] ) ); ?></div>
						<?php endif; ?>
						<?php if ( $reqs ) : ?>
							<p class="trp-app-req-title"><strong><?php esc_html_e( 'Requirements', 'troop_press' ); ?></strong></p>
							<ul class="trp-app-requirements">
								<?php foreach ( $reqs as $req ) : ?>
									<li><?php echo esc_html( $req['text'] ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<p class="trp-app-method trp-app-method-<?php echo esc_attr( $p['selection_method'] ); ?>"><?php echo esc_html( trp_app_method_message( $p ) ); ?></p>
					</div>
				</div>
			<?php endforeach; ?>
		</fieldset>

		<fieldset class="trp-app-section">
			<legend><?php esc_html_e( 'Applicant Contact Information', 'troop_press' ); ?></legend>
			<div class="trp-app-field trp-app-name">
				<label for="trp-app-name"><?php esc_html_e( 'Full Name', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
				<input type="text" id="trp-app-name" name="trp_app[name]" value="<?php echo esc_attr( $val( 'name' ) ); ?>" maxlength="150" autocomplete="off" required>
				<input type="hidden" name="trp_app[roster_id]" id="trp-app-roster-id" value="<?php echo esc_attr( absint( $val( 'roster_id' ) ) ?: '' ); ?>">
				<input type="hidden" name="trp_app[not_listed]" id="trp-app-not-listed" value="<?php echo '1' === $val( 'not_listed' ) ? '1' : ''; ?>">
				<div class="trp-app-matches" id="trp-app-matches" aria-live="polite"></div>
			</div>
			<p class="trp-app-field">
				<label for="trp-app-scout-email"><?php esc_html_e( 'Scout E-mail', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
				<input type="email" id="trp-app-scout-email" name="trp_app[scout_email]" value="<?php echo esc_attr( $val( 'scout_email' ) ); ?>" maxlength="100" autocomplete="email" required>
			</p>
			<p class="trp-app-field">
				<label for="trp-app-parent-email"><?php esc_html_e( 'Parent E-mail', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
				<input type="email" id="trp-app-parent-email" name="trp_app[parent_email]" value="<?php echo esc_attr( $val( 'parent_email' ) ); ?>" maxlength="100" required>
			</p>
		</fieldset>

		<fieldset class="trp-app-section">
			<legend><?php esc_html_e( 'Experience', 'troop_press' ); ?></legend>
			<?php if ( $patrols ) : ?>
				<p class="trp-app-field">
					<label for="trp-app-patrol"><?php esc_html_e( 'Patrol', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
					<select id="trp-app-patrol" name="trp_app[patrol_id]" required>
						<option value=""><?php esc_html_e( '— Choose —', 'troop_press' ); ?></option>
						<?php foreach ( $patrols as $id => $name ) : ?>
							<option value="<?php echo (int) $id; ?>" <?php selected( absint( $val( 'patrol_id' ) ), $id ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<p class="trp-app-field trp-app-half">
				<label for="trp-app-rank"><?php esc_html_e( 'Rank', 'troop_press' ); ?> <span class="trp-app-req">*</span></label>
				<select id="trp-app-rank" name="trp_app[scout_rank]" required>
					<option value=""><?php esc_html_e( '— Choose —', 'troop_press' ); ?></option>
					<?php foreach ( trp_ranks() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $val( 'scout_rank' ), $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="trp-app-field trp-app-half">
				<label for="trp-app-rank-date"><?php esc_html_e( 'Date of Rank', 'troop_press' ); ?></label>
				<input type="date" id="trp-app-rank-date" name="trp_app[rank_date]" value="<?php echo esc_attr( $val( 'rank_date' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
			</p>
			<fieldset class="trp-app-field trp-app-choices">
				<legend><?php esc_html_e( 'Previous Positions', 'troop_press' ); ?></legend>
				<p class="trp-app-help"><?php esc_html_e( 'Leave blank if no previous positions.', 'troop_press' ); ?></p>
				<?php foreach ( trp_app_prior_position_options() as $id => $title ) : ?>
					<label><input type="checkbox" name="trp_app[prior][]" value="<?php echo (int) $id; ?>" <?php checked( in_array( (string) $id, $arr( 'prior' ), true ) ); ?>> <?php echo esc_html( $title ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<fieldset class="trp-app-field trp-app-choices">
				<legend><?php esc_html_e( 'Training', 'troop_press' ); ?></legend>
				<p class="trp-app-help"><?php esc_html_e( 'Leave blank if no training.', 'troop_press' ); ?></p>
				<?php foreach ( trp_trainings() as $code => $label ) : ?>
					<label><input type="checkbox" name="trp_app[training][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( (string) $code, $arr( 'training' ), true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
		</fieldset>

		<?php
		$given = isset( $in['q'] ) && is_array( $in['q'] ) ? $in['q'] : array();
		foreach ( $positions as $id => $p ) :
			$questions = trp_app_questions( $p );
			if ( ! $questions ) {
				continue;
			}
			?>
			<fieldset class="trp-app-section trp-app-questions" data-position="<?php echo (int) $id; ?>"<?php echo $chosen === $id ? '' : ' hidden'; ?>>
				<legend><?php esc_html_e( 'Position Specific Questions', 'troop_press' ); ?></legend>
				<?php foreach ( $questions as $q ) : ?>
					<?php trp_app_render_question( $id, $q, ( $chosen === $id && isset( $given[ $q['id'] ] ) ) ? $given[ $q['id'] ] : '' ); ?>
				<?php endforeach; ?>
			</fieldset>
		<?php endforeach; ?>

		<fieldset class="trp-app-section">
			<p class="trp-app-field">
				<label for="trp-app-why" id="trp-app-why-label">
					<?php
					if ( $chosen && isset( $positions[ $chosen ] ) ) {
						/* translators: %s: position */
						echo esc_html( sprintf( __( 'Why would you be a good %s?', 'troop_press' ), $positions[ $chosen ]['label'] ) );
					} else {
						esc_html_e( 'Why would you be good in this position?', 'troop_press' );
					}
					?>
					<span class="trp-app-req">*</span>
				</label>
				<textarea id="trp-app-why" name="trp_app[why]" rows="6" maxlength="5000" required><?php echo esc_textarea( $val( 'why' ) ); ?></textarea>
			</p>
		</fieldset>

		<p class="trp-app-submit"><button type="submit"><?php esc_html_e( 'Submit Application', 'troop_press' ); ?></button></p>
	</form>
	<?php
	echo '</div>';
	return ob_get_clean();
}
add_shortcode( TRP_APP_SHORTCODE, 'trp_app_shortcode' );

/**
 * One position-specific question. Inputs carry data-required rather than
 * required, so the questions for positions not chosen do not block the
 * browser's checks; the script switches them on for the chosen position.
 *
 * @param int          $position_id Position.
 * @param array        $q           Question.
 * @param string|array $value       Previously entered value.
 */
function trp_app_render_question( $position_id, $q, $value ) {
	$id   = 'trp-app-' . $position_id . '-' . $q['id'];
	$name = 'trp_app[q][' . $q['id'] . ']';
	$req  = $q['required'] ? ' data-required="1"' : '';
	$star = $q['required'] ? ' <span class="trp-app-req">*</span>' : '';
	$help = $q['help'] ? '<p class="trp-app-help">' . esc_html( $q['help'] ) . '</p>' : '';

	if ( in_array( $q['type'], array( 'radio', 'checkboxes', 'yesno' ), true ) ) {
		$options = 'yesno' === $q['type'] ? array( 'Yes', 'No' ) : $q['options'];
		$labels  = 'yesno' === $q['type'] ? array( __( 'Yes', 'troop_press' ), __( 'No', 'troop_press' ) ) : $q['options'];
		$type    = 'checkboxes' === $q['type'] ? 'checkbox' : 'radio';
		$field   = 'checkbox' === $type ? $name . '[]' : $name;
		$values  = array_map( 'strval', (array) $value );
		echo '<fieldset class="trp-app-field trp-app-choices"><legend>' . esc_html( $q['label'] ) . $star . '</legend>' . $help; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $star/$help are built from escaped parts.
		foreach ( $options as $i => $option ) {
			printf(
				'<label><input type="%s" name="%s" value="%s"%s%s> %s</label>',
				esc_attr( $type ),
				esc_attr( $field ),
				esc_attr( $option ),
				checked( in_array( (string) $option, $values, true ), true, false ),
				'radio' === $type ? $req : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
				esc_html( $labels[ $i ] )
			);
		}
		echo '</fieldset>';
		return;
	}

	$value = is_scalar( $value ) ? (string) $value : '';
	echo '<p class="trp-app-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $q['label'] ) . $star . '</label>' . $help; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	if ( 'textarea' === $q['type'] ) {
		printf( '<textarea id="%s" name="%s" rows="4"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), $req, esc_textarea( $value ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
	} else {
		printf(
			'<input type="%s" id="%s" name="%s" value="%s"%s%s>',
			'number' === $q['type'] ? 'number' : 'text',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $value ),
			'number' === $q['type'] ? ' step="any" min="0"' : ' maxlength="200"',
			$req // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
		);
	}
	echo '</p>';
}

/* ----- Assets ----- */

/**
 * Register the form's style and script. Called from the shortcode as well as
 * on wp_enqueue_scripts: block themes render the page content (and so the
 * shortcode) before wp_enqueue_scripts runs, and inline data added to a
 * script that is not registered yet is silently dropped.
 */
function trp_app_register_assets() {
	if ( wp_script_is( 'trp-app-form', 'registered' ) ) {
		return; // Only once, or the inline code would be added twice.
	}
	wp_register_style( 'trp-app-form', false, array(), TRP_VERSION );
	wp_add_inline_style(
		'trp-app-form',
		'.trp-app-form fieldset{border:0;padding:0;margin:0 0 1.5em}
.trp-app-form .trp-app-section>legend{font-size:1.2em;font-weight:600;margin-bottom:.5em;padding:0}
.trp-app-field{margin:0 0 1em}
.trp-app-field>label,.trp-app-choices>legend{display:block;font-weight:600;margin-bottom:.25em;padding:0}
.trp-app-form input[type=text],.trp-app-form input[type=email],.trp-app-form input[type=number],.trp-app-form input[type=date],.trp-app-form select,.trp-app-form textarea{width:100%;max-width:32em;box-sizing:border-box}
.trp-app-form textarea{max-width:none}
.trp-app-choices label{display:block;font-weight:normal;margin:.15em 0}
.trp-app-help{margin:0 0 .35em;font-size:.9em;opacity:.8}
.trp-app-req{color:#b32d2e}
.trp-app-hp{position:absolute!important;left:-9999px;width:1px;height:1px;overflow:hidden}
.trp-app-position-info{display:flex;gap:1em;align-items:flex-start;margin:0 0 1em;padding:1em;background:rgba(0,0,0,.04);border-radius:4px}
.trp-app-position-info[hidden],.trp-app-questions[hidden]{display:none}
.trp-app-position-image img{max-width:160px;height:auto}
.trp-app-requirements{margin:.25em 0 .75em 1.25em}
.trp-app-method{margin:0;font-style:italic}
.trp-app-matches{margin-top:.5em}
.trp-app-matches label{display:block;font-weight:normal;margin:.15em 0}
.trp-app-matches .trp-app-matched{margin:0}
.trp-app-notice{padding:.75em 1em;margin:0 0 1.5em;border-left:4px solid #72aee6;background:rgba(0,0,0,.03)}
.trp-app-notice p{margin:.25em 0}
.trp-app-error{border-color:#d63638}
.trp-app-error ul{margin:.25em 0 .25em 1.25em}
.trp-app-success{border-color:#00a32a}
.trp-app-admin{border-color:#dba617}'
	);

	wp_register_script( 'trp-app-form', false, array(), TRP_VERSION, true );
	wp_add_inline_script(
		'trp-app-form',
		'( function () {
	var form = document.querySelector( ".trp-app-form" );
	if ( ! form || typeof trpApp === "undefined" ) { return; }
	var t = trpApp.i18n;
	var position = document.getElementById( "trp-app-position" );
	var whyLabel = document.getElementById( "trp-app-why-label" );
	var nameInput = document.getElementById( "trp-app-name" );
	var rosterId = document.getElementById( "trp-app-roster-id" );
	var notListed = document.getElementById( "trp-app-not-listed" );
	var box = document.getElementById( "trp-app-matches" );
	var patrol = document.getElementById( "trp-app-patrol" );
	var patrolTouched = !! ( patrol && patrol.value );
	var needsPick = false;

	/* Position: show its info and questions; only the shown questions are required. */
	function showPosition() {
		var id = position.value;
		form.querySelectorAll( ".trp-app-position-info, .trp-app-questions" ).forEach( function ( el ) {
			var on = el.getAttribute( "data-position" ) === id;
			el.hidden = ! on;
			el.querySelectorAll( "input, select, textarea" ).forEach( function ( input ) {
				input.disabled = ! on;
				if ( input.hasAttribute( "data-required" ) ) { input.required = on; }
			} );
		} );
		var star = whyLabel.querySelector( ".trp-app-req" );
		whyLabel.textContent = id && trpApp.positions[ id ] ? t.why.replace( "%s", trpApp.positions[ id ].label ) + " " : t.whyAny + " ";
		if ( star ) { whyLabel.appendChild( star ); }
	}
	position.addEventListener( "change", showPosition );
	showPosition();

	if ( patrol ) { patrol.addEventListener( "change", function () { patrolTouched = true; } ); }

	/* Name: find matching scouts on the roster and let them pick. */
	if ( ! trpApp.search ) { return; }
	var timer = null, lastQuery = "", people = [];

	function el( tag, text ) { var e = document.createElement( tag ); if ( text ) { e.textContent = text; } return e; }

	function choose( person ) {
		rosterId.value = person ? person.id : "";
		notListed.value = person ? "" : "1";
		needsPick = false;
		if ( ! person ) { return; }
		// Show the full roster name in the box (and do not search again for it).
		nameInput.value = person.name;
		lastQuery = person.name;
		if ( patrol && ! patrolTouched && person.patrol_id && patrol.querySelector( "option[value=\"" + person.patrol_id + "\"]" ) ) {
			patrol.value = String( person.patrol_id );
		}
		( person.prior || [] ).forEach( function ( id ) {
			var box = form.querySelector( "input[name=\"trp_app[prior][]\"][value=\"" + id + "\"]" );
			if ( box ) { box.checked = true; }
		} );
	}

	function label( p ) { return p.name + ( p.patrol ? " (" + p.patrol + ")" : "" ); }

	function showList() {
		box.innerHTML = "";
		var p = el( "p", t.pick );
		p.className = "trp-app-help";
		box.appendChild( p );
		people.concat( [ null ] ).forEach( function ( person ) {
			var l = el( "label" ), r = el( "input" );
			r.type = "radio";
			r.name = "trp_app_pick";
			r.checked = person ? String( person.id ) === rosterId.value : "1" === notListed.value;
			r.addEventListener( "change", function () {
				choose( person );
				if ( person ) { showMatched( person ); }
			} );
			l.appendChild( r );
			l.appendChild( document.createTextNode( " " + ( person ? label( person ) : t.notListed ) ) );
			box.appendChild( l );
		} );
		needsPick = ! rosterId.value && "1" !== notListed.value;
	}

	function showMatched( person ) {
		box.innerHTML = "";
		var p = el( "p", t.matched + " " ), a = el( "a", t.change );
		p.className = "trp-app-matched";
		p.appendChild( el( "strong", label( person ) ) );
		p.appendChild( document.createTextNode( " " ) );
		a.href = "#";
		a.addEventListener( "click", function ( e ) { e.preventDefault(); showList(); } );
		p.appendChild( a );
		box.appendChild( p );
	}

	function lookup() {
		var q = nameInput.value.trim();
		if ( q === lastQuery ) { return; }
		lastQuery = q;
		if ( q.replace( /\s/g, "" ).length < 3 ) { box.innerHTML = ""; rosterId.value = ""; needsPick = false; return; }
		var body = new URLSearchParams( { action: "trp_app_find", nonce: trpApp.nonce, post: trpApp.post, name: q } );
		fetch( trpApp.ajax, { method: "POST", credentials: "same-origin", body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( q !== nameInput.value.trim() || ! res.success ) { return; }
				people = res.data;
				var keep = people.filter( function ( p ) { return String( p.id ) === rosterId.value; } )[ 0 ];
				var exact = people.filter( function ( p ) { return p.exact; } );
				if ( ! people.length ) {
					rosterId.value = "";
					notListed.value = "1";
					needsPick = false;
					box.innerHTML = "";
					var p = el( "p", t.none );
					p.className = "trp-app-help";
					box.appendChild( p );
				} else if ( keep ) {
					showMatched( keep );
				} else if ( 1 === exact.length ) {
					choose( exact[ 0 ] );
					showMatched( exact[ 0 ] );
				} else {
					rosterId.value = "";
					notListed.value = "";
					showList();
				}
			} )
			.catch( function () {} );
	}

	nameInput.addEventListener( "input", function () {
		clearTimeout( timer );
		timer = setTimeout( lookup, 450 );
	} );
	nameInput.addEventListener( "change", lookup );
	if ( nameInput.value ) { lookup(); }

	form.addEventListener( "submit", function ( e ) {
		if ( needsPick ) {
			e.preventDefault();
			alert( t.choose );
			var first = box.querySelector( "input" );
			if ( first ) { first.focus(); }
			return;
		}
		// One submit only: lock the button while the page is sending.
		if ( form.dataset.sending ) {
			e.preventDefault();
			return;
		}
		form.dataset.sending = "1";
		var btn = form.querySelector( "button[type=submit]" );
		if ( btn ) {
			btn.disabled = true;
			btn.textContent = t.sending;
		}
	} );
	// Coming back with the browser Back button: unlock the form again.
	window.addEventListener( "pageshow", function () {
		delete form.dataset.sending;
		var btn = form.querySelector( "button[type=submit]" );
		if ( btn && btn.disabled ) {
			btn.disabled = false;
			btn.textContent = t.submit;
		}
	} );
} )();'
	);
}
add_action( 'wp_enqueue_scripts', 'trp_app_register_assets' );
