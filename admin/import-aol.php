<?php
/**
 * Import > Old POR applications (one time): applications saved by the
 * "Apply Online" plugin (post types aol_ad and aol_application) in this
 * database become TroopPress applications. Nothing is read from a file.
 *
 *   - Position: the ad's title ("Quartermaster (Troop)", "OA Representative")
 *     matched to a TroopPress position; can be changed or skipped.
 *   - Term: the term that starts within about three months of the date the
 *     application was sent (November → January term, April/May → July
 *     term), else the term it was sent in.
 *   - Person: the scout email in Contacts first, then the name, matched like
 *     the Leadership History import. Unclear names are chosen on the review
 *     screen; unmatched applications keep the name as typed.
 *   - Rank, rank date, training and previous positions become the matching
 *     TroopPress values. Patrols are matched by name; a patrol that is not in
 *     TroopPress, the grade, and the ad's own questions (Arrow of Light,
 *     instrument, software…) are kept as answers, with the label the scout saw.
 *     "Why would you be a good …?" becomes the application's "why".
 *   - Status: "accepted" stays Accepted (no assignment is created), "filled
 *     by other" becomes Not selected. Any application whose scout holds that
 *     position that term in Assignments becomes Accepted. The rest ("pending")
 *     get the status chosen on the review screen.
 *   - Each old application is imported once (remembered in the option
 *     trp_aol_imported), and one already in TroopPress for the same term,
 *     position and scout is skipped. The old posts are not changed.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

const TRP_AOL_DONE_OPTION = 'trp_aol_imported';

function trp_aol_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-aol' ) );
}

function trp_aol_menu() {
	$hook = add_submenu_page( '', __( 'Import Old Applications', 'troop_press' ), __( 'Import Old Applications', 'troop_press' ), trp_admin_capability(), 'trp-import-aol', 'trp_aol_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Old Applications', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_aol_menu', 20 );

function trp_aol_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-aol' === $plugin_page ) {
		$submenu_file = 'trp-imports'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_aol_parent_file', 30 );

add_filter(
	'trp_importers',
	function ( $list ) {
		$list['aol'] = array(
			'title'  => __( 'Old POR applications (one time)', 'troop_press' ),
			'source' => __( 'Applications saved by the Apply Online plugin in this database.', 'troop_press' ),
			'what'   => __( 'Past position applications, matched to positions, terms and the roster.', 'troop_press' ),
			'url'    => trp_aol_page_url(),
		);
		return $list;
	}
);

/* ----- Reading ----- */

/**
 * A meta value that may be a serialized list ("a:2:{…}") as a list of strings.
 *
 * @param string|null $value Meta value.
 * @return string[]
 */
function trp_aol_list( $value ) {
	if ( null === $value || '' === $value ) {
		return array();
	}
	if ( is_serialized( $value ) ) {
		$v = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		return is_array( $v ) ? array_values( array_filter( array_map( 'trim', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ), 'strlen' ) ) : array();
	}
	return array( trim( (string) $value ) );
}

/**
 * The old applications, with their meta and the ad they answered.
 *
 * @return array[] post ID => { id, date_gmt, modified_gmt, status, ad_id, ad_title, meta[], labels[] }
 */
function trp_aol_load() {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$posts = $wpdb->get_results( "SELECT ID, post_title, post_status, post_date, post_date_gmt, post_modified_gmt, post_parent FROM {$wpdb->posts} WHERE post_type = 'aol_application' AND post_status NOT IN ('trash', 'auto-draft') ORDER BY post_date", ARRAY_A );
	if ( ! $posts ) {
		return array();
	}
	$apps = array();
	foreach ( $posts as $p ) {
		$apps[ (int) $p['ID'] ] = array(
			'id'           => (int) $p['ID'],
			'title'        => $p['post_title'],
			'date'         => $p['post_date'],
			'date_gmt'     => '0000-00-00 00:00:00' === $p['post_date_gmt'] ? get_gmt_from_date( $p['post_date'] ) : $p['post_date_gmt'],
			'modified_gmt' => $p['post_modified_gmt'],
			'status'       => $p['post_status'],
			'ad_id'        => (int) $p['post_parent'],
			'meta'         => array(),
			'labels'       => array(),
		);
	}
	foreach ( array_chunk( array_keys( $apps ), 500 ) as $ids ) {
		$rows = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')', ARRAY_A );
		foreach ( $rows as $m ) {
			$apps[ (int) $m['post_id'] ]['meta'][ $m['meta_key'] ] = $m['meta_value'];
		}
	}
	$ad_ids = array();
	foreach ( $apps as $id => $a ) {
		$ad = isset( $a['meta']['ad_id'] ) ? (int) $a['meta']['ad_id'] : 0;
		$apps[ $id ]['ad_id'] = $ad ? $ad : $a['ad_id'];
		$ad_ids[]             = $apps[ $id ]['ad_id'];
		// The ad's fields as they were when the scout applied: key => label.
		$transcript = isset( $a['meta']['ad_transcript'] ) ? @unserialize( $a['meta']['ad_transcript'], array( 'allowed_classes' => false ) ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		foreach ( is_array( $transcript ) ? $transcript : array() as $key => $field ) {
			$field = is_string( $field ) ? @unserialize( $field, array( 'allowed_classes' => false ) ) : $field; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			if ( is_array( $field ) && isset( $field['label'] ) ) {
				$apps[ $id ]['labels'][ $key ] = trim( (string) $field['label'] );
			}
		}
	}
	$titles = array();
	$ad_ids = array_filter( array_unique( $ad_ids ) );
	if ( $ad_ids ) {
		foreach ( $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_map( 'intval', $ad_ids ) ) . ')', ARRAY_A ) as $ad ) {
			$titles[ (int) $ad['ID'] ] = $ad['post_title'];
		}
	}
	// phpcs:enable
	foreach ( $apps as $id => $a ) {
		$apps[ $id ]['ad_title'] = isset( $titles[ $a['ad_id'] ] ) ? $titles[ $a['ad_id'] ] : $a['title'];
	}
	return $apps;
}

/* ----- Mapping helpers ----- */

/**
 * The term an application was for: the next term if it starts within about
 * three months of the date it was sent, else the term it was sent in.
 *
 * @param string $date Local date sent (Y-m-d…).
 * @return string Term start.
 */
function trp_aol_term_for( $date ) {
	$day  = substr( $date, 0, 10 );
	$term = trp_term_for_date( $day );
	$next = trp_term_for_date( gmdate( 'Y-m-d', strtotime( $term['end'] . ' +1 day' ) ) );
	$days = (int) apply_filters( 'trp_aol_term_lead_days', 95 );
	return ( strtotime( $next['start'] ) - strtotime( $day ) ) <= $days * DAY_IN_SECONDS ? $next['start'] : $term['start'];
}

/**
 * Suggested TroopPress position for an ad title, or 0.
 *
 * @param string $title Ad title.
 * @return int
 */
function trp_aol_position_for( $title ) {
	$pos = trp_porh_positions();
	$n   = trp_porh_norm( $title );
	$aka = apply_filters(
		'trp_aol_position_synonyms',
		array(
			'oarepresentative' => 'orderofthearrowrepresentative',
			'oarep'            => 'orderofthearrowrepresentative',
			'chaplainsaide'    => 'chaplainaide',
		)
	);
	foreach ( array( $n, isset( $aka[ $n ] ) ? $aka[ $n ] : '' ) as $try ) {
		if ( '' !== $try && isset( $pos['by_name'][ $try ] ) ) {
			return (int) $pos['by_name'][ $try ];
		}
	}
	return 0;
}

/** "First Class" → 3, by the names in trp_ranks. */
function trp_aol_rank_for( $name ) {
	$n = trp_porh_norm( $name );
	foreach ( trp_ranks() as $value => $rank ) {
		if ( trp_porh_norm( $rank ) === $n ) {
			return (int) $value;
		}
	}
	return null;
}

/** "National Youth Leadership Traning (NYLT)" → nylt. */
function trp_aol_training_for( $labels ) {
	$codes = array();
	foreach ( $labels as $label ) {
		foreach ( array_keys( trp_trainings() ) as $code ) {
			if ( preg_match( '/\b' . preg_quote( $code, '/' ) . '\b/i', $label ) ) {
				$codes[] = $code;
			}
		}
	}
	return array_values( array_unique( $codes ) );
}

/** A typed date ("May 26, 2022") as Y-m-d, or null. */
function trp_aol_date( $value ) {
	$value = trim( (string) $value );
	$ts    = '' !== $value ? strtotime( $value ) : false;
	return $ts && $ts > strtotime( '1990-01-01' ) && $ts < time() + YEAR_IN_SECONDS ? gmdate( 'Y-m-d', $ts ) : null;
}

/* ----- Plan ----- */

/**
 * What the import would do, without saving anything.
 *
 * @param array $choices pos (ad title => position id|0), person (norm => roster id|0), pending (status).
 * @return array { rows[], ads[], people[], terms[], counts[] }
 */
function trp_aol_build_plan( $choices = array() ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$apps = trp_aol_load();
	$done = get_option( TRP_AOL_DONE_OPTION, array() );
	$done = is_array( $done ) ? $done : array();

	$pending = isset( $choices['pending'] ) && isset( trp_app_statuses()[ $choices['pending'] ] ) ? $choices['pending'] : 'declined';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$roster = $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, goes_by, member_type, status, bsa_id FROM {$P}trp_roster", ARRAY_A );
	$by_id  = array();
	foreach ( $roster as $r ) {
		$by_id[ (int) $r['id'] ] = $r;
	}
	$youth_emails = array();
	foreach ( $wpdb->get_results( "SELECT c.roster_id, LOWER(c.value) AS email FROM {$P}trp_contacts c JOIN {$P}trp_roster r ON r.id = c.roster_id WHERE c.type = 'email' AND r.member_type = 'youth' AND COALESCE(c.label, '') NOT LIKE 'Parent%'", ARRAY_A ) as $c ) {
		$youth_emails[ $c['email'] ][ (int) $c['roster_id'] ] = true;
	}
	$patrols = array();
	foreach ( $wpdb->get_results( "SELECT id, name FROM {$P}trp_patrols", ARRAY_A ) as $pt ) {
		$patrols[ trp_porh_norm( preg_replace( '/\bpatrol\b/i', '', $pt['name'] ) ) ] = (int) $pt['id'];
	}
	// Who held what: term|roster|position (a sub-position counts as its parent).
	$held = array();
	foreach ( $wpdb->get_results( "SELECT a.term_start, a.roster_id, a.position_id, p.parent_id FROM {$P}trp_assignments a LEFT JOIN {$P}trp_positions p ON p.id = a.position_id", ARRAY_A ) as $a ) {
		$held[ $a['term_start'] . '|' . $a['roster_id'] . '|' . $a['position_id'] ] = true;
		if ( $a['parent_id'] ) {
			$held[ $a['term_start'] . '|' . $a['roster_id'] . '|' . $a['parent_id'] ] = true;
		}
	}
	// Applications already in TroopPress.
	$have = array();
	foreach ( $wpdb->get_results( "SELECT term_start, position_id, roster_id, LOWER(scout_email) AS email FROM {$P}trp_applications", ARRAY_A ) as $ap ) {
		$have[ $ap['term_start'] . '|' . $ap['position_id'] . '|e:' . $ap['email'] ] = true;
		if ( $ap['roster_id'] ) {
			$have[ $ap['term_start'] . '|' . $ap['position_id'] . '|r:' . $ap['roster_id'] ] = true;
		}
	}
	// phpcs:enable
	$prior_ids = array();
	foreach ( trp_porh_positions()['by_name'] as $norm => $id ) {
		$prior_ids[ $norm ] = (int) $id;
	}

	$plan = array(
		'rows'   => array(),
		'ads'    => array(),
		'people' => array(),
		'terms'  => array(),
		'counts' => array(
			'total'    => count( $apps ),
			'done'     => 0,
			'exists'   => 0,
			'held'     => 0,
			'matched'  => 0,
			'statuses' => array(),
		),
	);

	// Positions, by ad title.
	foreach ( $apps as $a ) {
		$t = $a['ad_title'];
		if ( ! isset( $plan['ads'][ $t ] ) ) {
			$suggest            = trp_aol_position_for( $t );
			$plan['ads'][ $t ] = array(
				'count'   => 0,
				'suggest' => $suggest,
				'chosen'  => isset( $choices['pos'][ $t ] ) ? (int) $choices['pos'][ $t ] : $suggest,
			);
		}
		++$plan['ads'][ $t ]['count'];
	}

	// People, by name as typed (the email decides when it is on file).
	foreach ( $apps as $a ) {
		$name  = trp_import_clean_name( isset( $a['meta']['_aol_app_name'] ) ? $a['meta']['_aol_app_name'] : '' );
		$n     = trp_dk_norm( $name );
		$email = strtolower( trim( isset( $a['meta']['_aol_app_email'] ) ? $a['meta']['_aol_app_email'] : '' ) );
		if ( '' === $n ) {
			continue;
		}
		if ( ! isset( $plan['people'][ $n ] ) ) {
			$cands = trp_porh_candidates( $name, $roster );
			$plan['people'][ $n ] = array(
				'name'   => $name,
				'count'  => 0,
				'cands'  => $cands,
				'emails' => array(),
			);
		}
		++$plan['people'][ $n ]['count'];
		if ( isset( $youth_emails[ $email ] ) && 1 === count( $youth_emails[ $email ] ) ) {
			$plan['people'][ $n ]['emails'][ key( $youth_emails[ $email ] ) ] = true;
		}
	}
	foreach ( $plan['people'] as $n => $p ) {
		$cands = $p['cands'];
		// A scout email on file for one youth decides, when the name agrees at all.
		foreach ( array_keys( $p['emails'] ) as $rid ) {
			if ( 1 === count( $p['emails'] ) && ( ! $cands || isset( $cands[ $rid ] ) ) ) {
				$cands = array( $rid => 100 ) + $cands;
			}
		}
		arsort( $cands );
		$ids  = array_keys( $cands );
		$auto = $cands && reset( $cands ) >= 80 && ( count( $cands ) < 2 || $cands[ $ids[1] ] < reset( $cands ) );
		$plan['people'][ $n ]['cands']   = array_slice( $cands, 0, 6, true );
		$plan['people'][ $n ]['auto']    = $auto;
		$plan['people'][ $n ]['suggest'] = $auto ? (int) $ids[0] : ( $cands && reset( $cands ) >= 70 ? (int) $ids[0] : 0 );
		$plan['people'][ $n ]['chosen']  = isset( $choices['person'][ $n ] ) ? (int) $choices['person'][ $n ] : $plan['people'][ $n ]['suggest'];
	}

	foreach ( $apps as $a ) {
		$m    = $a['meta'];
		$get  = function ( $k ) use ( $m ) {
			return isset( $m[ $k ] ) ? trim( (string) $m[ $k ] ) : '';
		};
		$pid  = $plan['ads'][ $a['ad_title'] ]['chosen'];
		$term = trp_aol_term_for( $a['date'] );
		$name = trp_import_clean_name( $get( '_aol_app_name' ) );
		$n    = trp_dk_norm( $name );
		$rid  = isset( $plan['people'][ $n ] ) ? $plan['people'][ $n ]['chosen'] : 0;
		$rid  = $rid && isset( $by_id[ $rid ] ) ? $rid : 0;

		$row = array(
			'aol_id' => $a['id'],
			'skip'   => '',
			'term'   => $term,
		);
		if ( isset( $done[ $a['id'] ] ) ) {
			$row['skip'] = 'done';
			++$plan['counts']['done'];
		} elseif ( ! $pid ) {
			$row['skip'] = 'position';
		}

		// Patrol: a TroopPress patrol, else kept as an answer.
		$patrol_text = $get( '_aol_app_patrol' );
		$patrol_norm = trp_porh_norm( preg_replace( '/\bpatrol\b/i', '', $patrol_text ) );
		$patrol_id   = '' !== $patrol_norm && isset( $patrols[ $patrol_norm ] ) ? $patrols[ $patrol_norm ] : 0;

		// Previous positions: TroopPress positions, the rest kept as an answer.
		$prior = array();
		$other = array();
		foreach ( trp_aol_list( isset( $m['_aol_app_prevpos'] ) ? $m['_aol_app_prevpos'] : null ) as $label ) {
			if ( 'none' === strtolower( $label ) ) {
				continue;
			}
			$id = trp_aol_position_for( $label );
			if ( $id ) {
				$prior[] = $id;
			} else {
				$other[] = $label;
			}
		}

		// Answers: grade, patrol not in TroopPress, other positions, the ad's own questions.
		$label   = function ( $key, $fallback ) use ( $a ) {
			return isset( $a['labels'][ $key ] ) && '' !== $a['labels'][ $key ] ? $a['labels'][ $key ] : $fallback;
		};
		$answers = array();
		$grade   = ltrim( $get( '_aol_app_grade' ), '0' );
		if ( '' !== $grade ) {
			$answers[] = array(
				'label' => $label( '_aol_app_grade', __( 'Grade', 'troop_press' ) ),
				'value' => $grade,
			);
		}
		if ( '' !== $patrol_text && ! $patrol_id ) {
			$answers[] = array(
				'label' => __( 'Patrol (as entered)', 'troop_press' ),
				'value' => $patrol_text,
			);
		}
		if ( $other ) {
			$answers[] = array(
				'label' => __( 'Other previous positions', 'troop_press' ),
				'value' => implode( ', ', $other ),
			);
		}
		$why     = '';
		$skipped = array( '_aol_app_name', '_aol_app_email', '_aol_app_parentemail', '_aol_app_rank', '_aol_app_rankdate', '_aol_app_grade', '_aol_app_patrol', '_aol_app_training', '_aol_app_prevpos' );
		foreach ( $m as $key => $value ) {
			if ( 0 !== strpos( $key, '_aol_app_' ) || in_array( $key, $skipped, true ) ) {
				continue;
			}
			$text = implode( ', ', trp_aol_list( $value ) );
			$q    = $label( $key, ucwords( str_replace( '_', ' ', substr( $key, 9 ) ) ) );
			// "Why would you be a good Scribe??" is TroopPress's own "why".
			if ( '' === $why && preg_match( '/^why would you be a good/i', $q ) ) {
				$why = $text;
				continue;
			}
			if ( '' !== $text ) {
				$answers[] = array(
					'label' => $q,
					'value' => $text,
				);
			}
		}

		// Status.
		if ( 'accepted' === $a['status'] ) {
			$status = 'accepted';
		} elseif ( 'filled_other' === $a['status'] ) {
			$status = 'declined';
		} else {
			$status = $pending;
		}
		if ( $rid && $pid && isset( $held[ $term . '|' . $rid . '|' . $pid ] ) && 'accepted' !== $status ) {
			$status = 'accepted';
			++$plan['counts']['held'];
		}

		$email = sanitize_email( $get( '_aol_app_email' ) );
		if ( ! $row['skip'] && ( isset( $have[ $term . '|' . $pid . '|e:' . strtolower( $email ) ] ) || ( $rid && isset( $have[ $term . '|' . $pid . '|r:' . $rid ] ) ) ) ) {
			$row['skip'] = 'exists';
			++$plan['counts']['exists'];
		}
		if ( $rid ) {
			++$plan['counts']['matched'];
		}
		$rank = trp_aol_rank_for( $get( '_aol_app_rank' ) );

		$row['data'] = array(
			'term_start'      => $term,
			'position_id'     => $pid,
			'roster_id'       => $rid ? $rid : null,
			'name_entered'    => mb_substr( $rid ? trp_app_roster_name( $by_id[ $rid ] ) : ( '' !== $name ? $name : __( '(no name)', 'troop_press' ) ), 0, 150 ),
			'scout_email'     => mb_substr( $email, 0, 100 ),
			'parent_email'    => ( $pe = sanitize_email( $get( '_aol_app_parentemail' ) ) ) ? mb_substr( $pe, 0, 100 ) : null,
			'patrol_id'       => $patrol_id ? $patrol_id : null,
			'scout_rank'      => $rank,
			'rank_date'       => trp_aol_date( $get( '_aol_app_rankdate' ) ),
			'prior_positions' => $prior ? mb_substr( implode( ',', array_unique( $prior ) ), 0, 255 ) : null,
			'training'        => ( $tr = trp_aol_training_for( trp_aol_list( isset( $m['_aol_app_training'] ) ? $m['_aol_app_training'] : null ) ) ) ? implode( ',', $tr ) : null,
			'answers'         => $answers ? wp_json_encode( $answers ) : null,
			'why'             => $why,
			'status'          => $status,
			/* translators: %d: old application ID */
			'reviewer_notes'  => sprintf( __( 'Imported from Apply Online (application #%d).', 'troop_press' ), $a['id'] ),
			'created_at'      => $a['date_gmt'],
			'updated_at'      => $a['modified_gmt'] ? $a['modified_gmt'] : $a['date_gmt'],
		);
		$plan['rows'][] = $row;
		if ( ! $row['skip'] ) {
			$plan['terms'][ $term ] = isset( $plan['terms'][ $term ] ) ? $plan['terms'][ $term ] + 1 : 1;
			$plan['counts']['statuses'][ $status ] = isset( $plan['counts']['statuses'][ $status ] ) ? $plan['counts']['statuses'][ $status ] + 1 : 1;
		}
	}
	krsort( $plan['terms'] );
	ksort( $plan['ads'] );
	uasort(
		$plan['people'],
		function ( $x, $y ) {
			return strcmp( $x['name'], $y['name'] );
		}
	);
	return $plan;
}

/* ----- Apply ----- */

/**
 * Save the import.
 *
 * @param array $choices See trp_aol_build_plan().
 * @return array Counts and errors.
 */
function trp_aol_apply( $choices ) {
	global $wpdb;
	$plan   = trp_aol_build_plan( $choices );
	$done   = get_option( TRP_AOL_DONE_OPTION, array() );
	$done   = is_array( $done ) ? $done : array();
	$result = array(
		'added'    => 0,
		'done'     => 0,
		'exists'   => 0,
		'position' => 0,
		'errors'   => array(),
	);
	foreach ( $plan['rows'] as $row ) {
		if ( $row['skip'] ) {
			++$result[ $row['skip'] ];
			continue;
		}
		if ( $wpdb->insert( $wpdb->prefix . 'trp_applications', $row['data'] ) ) {
			$done[ $row['aol_id'] ] = (int) $wpdb->insert_id;
			++$result['added'];
		} else {
			/* translators: 1: old application ID, 2: database error */
			$result['errors'][] = sprintf( __( 'Application #%1$d: %2$s', 'troop_press' ), $row['aol_id'], $wpdb->last_error );
		}
	}
	update_option( TRP_AOL_DONE_OPTION, $done, false );
	return $result;
}

/* ----- Handler ----- */

/**
 * The reviewer's choices from the form.
 *
 * @return array
 */
function trp_aol_posted_choices() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce is checked by the caller; values are sanitized here.
	$choices = array(
		'pos'     => array(),
		'person'  => array(),
		'pending' => isset( $_POST['pending'] ) ? sanitize_key( wp_unslash( $_POST['pending'] ) ) : 'declined',
	);
	foreach ( array( 'pos', 'person' ) as $key ) {
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
			foreach ( wp_unslash( $_POST[ $key ] ) as $k => $v ) {
				$choices[ $key ][ 'pos' === $key ? sanitize_text_field( $k ) : sanitize_key( $k ) ] = absint( $v );
			}
		}
	}
	// phpcs:enable
	return $choices;
}

function trp_aol_handle_run() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_aol_run' );
	$result = trp_aol_apply( trp_aol_posted_choices() );
	trp_import_log( 'aol', __( 'Apply Online applications', 'troop_press' ) );
	set_transient( 'trp_aol_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_aol_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_aol_run', 'trp_aol_handle_run' );

/* ----- Screens ----- */

function trp_aol_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-porh">';
	echo '<p><a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( '← Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Old Applications', 'troop_press' ) . '</h1>';
	if ( 'done' === $step && trp_aol_render_done() ) {
		echo '</div>';
		return;
	}
	trp_aol_render_review();
	echo '</div><style>.trp-porh h2{margin-top:1.6em}.trp-porh .widefat{max-width:1100px}.trp-porh-muted{color:#646970}.trp-porh select{max-width:420px}</style>';
}

function trp_aol_render_review() {
	global $wpdb;
	$plan = trp_aol_build_plan();
	$c    = $plan['counts'];
	if ( ! $c['total'] ) {
		echo '<p>' . esc_html__( 'No Apply Online applications were found in this database.', 'troop_press' ) . '</p>';
		return;
	}
	$to_add = array_sum( $plan['terms'] );
	$pos    = trp_porh_positions();
	$people = array();
	foreach ( $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, member_type, status FROM {$wpdb->prefix}trp_roster", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$people[ (int) $r['id'] ] = $r;
	}
	$label  = function ( $id ) use ( $people ) {
		return isset( $people[ $id ] ) ? trp_import_person_label( $people[ $id ] ) . ' · ' . trp_import_type_label( $people[ $id ]['member_type'] ) . ' · ' . $people[ $id ]['status'] : '#' . $id;
	};
	$review = array_filter(
		$plan['people'],
		function ( $p ) {
			return ! $p['auto'];
		}
	);
	$auto   = array_diff_key( $plan['people'], $review );
	?>
	<p>
		<?php
		/* translators: 1: applications found, 2: to import */
		echo esc_html( sprintf( __( '%1$d Apply Online applications found; %2$d would be imported. Nothing has been saved yet, and the old applications are not changed.', 'troop_press' ), $c['total'], $to_add ) );
		?>
	</p>
	<?php if ( $c['done'] || $c['exists'] ) : ?>
		<p class="trp-porh-muted">
			<?php
			/* translators: 1: imported before, 2: already in TroopPress */
			echo esc_html( sprintf( __( 'Skipped: %1$d imported before, %2$d already in TroopPress (same term, position and scout).', 'troop_press' ), $c['done'], $c['exists'] ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( ! $to_add && $c['done'] ) : ?>
		<p><a class="button button-primary" href="<?php echo esc_url( trp_admin_url( 'applications' ) ); ?>"><?php esc_html_e( 'View Applications', 'troop_press' ); ?></a></p>
		<?php return; ?>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_aol_run">
		<?php wp_nonce_field( 'trp_aol_run' ); ?>

		<h2><?php esc_html_e( '1. Positions', 'troop_press' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Apply Online ad', 'troop_press' ); ?></th><th><?php esc_html_e( 'Applications', 'troop_press' ); ?></th><th><?php esc_html_e( 'TroopPress position', 'troop_press' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $plan['ads'] as $title => $ad ) : ?>
				<tr>
					<td><?php echo esc_html( $title ); ?></td>
					<td><?php echo (int) $ad['count']; ?></td>
					<td><select name="pos[<?php echo esc_attr( $title ); ?>]" aria-label="<?php echo esc_attr( $title ); ?>">
						<?php foreach ( $pos['top'] as $tid => $t ) : ?>
							<?php
							if ( 'adult' === $t['category'] ) {
								continue;
							}
							?>
							<option value="<?php echo (int) $tid; ?>" <?php selected( $ad['suggest'], $tid ); ?>><?php echo esc_html( $t['title'] ); ?></option>
						<?php endforeach; ?>
						<option value="0" <?php selected( $ad['suggest'], 0 ); ?>><?php esc_html_e( 'Skip these applications', 'troop_press' ); ?></option>
					</select></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( '2. Scouts', 'troop_press' ); ?></h2>
		<p>
			<?php
			/* translators: 1: matched, 2: to check */
			echo esc_html( sprintf( __( '%1$d names matched the roster (by scout email or name). %2$d need a look: choose the scout, or leave the application unmatched (it keeps the name as typed).', 'troop_press' ), count( $auto ), count( $review ) ) );
			?>
		</p>
		<?php if ( $review ) : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Name as typed', 'troop_press' ); ?></th><th><?php esc_html_e( 'Applications', 'troop_press' ); ?></th><th><?php esc_html_e( 'Roster', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $review as $n => $info ) : ?>
					<tr>
						<td><?php echo esc_html( $info['name'] ); ?></td>
						<td><?php echo (int) $info['count']; ?></td>
						<td><select name="person[<?php echo esc_attr( $n ); ?>]" aria-label="<?php echo esc_attr( $info['name'] ); ?>">
							<option value="0" <?php selected( $info['suggest'], 0 ); ?>><?php esc_html_e( 'Leave unmatched', 'troop_press' ); ?></option>
							<?php foreach ( $info['cands'] as $cid => $sc ) : ?>
								<option value="<?php echo (int) $cid; ?>" <?php selected( $info['suggest'], $cid ); ?>><?php echo esc_html( $label( $cid ) ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php if ( $auto ) : ?>
			<details style="margin-top:1em"><summary style="cursor:pointer">
				<?php
				/* translators: %d: count */
				echo esc_html( sprintf( __( 'Matched automatically (%d): change any of them here', 'troop_press' ), count( $auto ) ) );
				?>
			</summary>
				<table class="widefat striped" style="margin-top:.5em"><tbody>
				<?php foreach ( $auto as $n => $info ) : ?>
					<tr>
						<td><?php echo esc_html( $info['name'] ); ?></td>
						<td><select name="person[<?php echo esc_attr( $n ); ?>]" aria-label="<?php echo esc_attr( $info['name'] ); ?>">
							<?php foreach ( $info['cands'] as $cid => $sc ) : ?>
								<option value="<?php echo (int) $cid; ?>" <?php selected( $info['suggest'], $cid ); ?>><?php echo esc_html( $label( $cid ) ); ?></option>
							<?php endforeach; ?>
							<option value="0"><?php esc_html_e( 'Leave unmatched', 'troop_press' ); ?></option>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			</details>
		<?php endif; ?>

		<h2><?php esc_html_e( '3. Status', 'troop_press' ); ?></h2>
		<p><?php esc_html_e( 'Accepted applications stay Accepted (no assignment is created) and "filled by other" becomes Not selected. An application whose scout holds that position that term in Assignments becomes Accepted.', 'troop_press' ); ?></p>
		<p><label><?php esc_html_e( 'Applications still "pending" in Apply Online become:', 'troop_press' ); ?>
			<select name="pending">
				<?php foreach ( array( 'declined', 'withdrawn', 'submitted' ) as $s ) : ?>
					<option value="<?php echo esc_attr( $s ); ?>" <?php selected( 'declined', $s ); ?>><?php echo esc_html( trp_app_statuses()[ $s ] . ( 'submitted' === $s ? ' ' . __( '(adds them to the count waiting for review)', 'troop_press' ) : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label></p>

		<h2><?php esc_html_e( '4. Terms', 'troop_press' ); ?></h2>
		<p class="trp-porh-muted"><?php esc_html_e( 'Each application is filed under the term that starts within about three months of the day it was sent, else the term it was sent in.', 'troop_press' ); ?></p>
		<table class="widefat striped" style="max-width:420px"><tbody>
			<?php foreach ( $plan['terms'] as $term => $n ) : ?>
				<tr><td><?php echo esc_html( trp_term_label( $term ) ); ?></td><td><?php echo (int) $n; ?></td></tr>
			<?php endforeach; ?>
		</tbody></table>

		<p class="submit">
			<?php
			/* translators: %d: count */
			submit_button( sprintf( __( 'Import %d applications', 'troop_press' ), $to_add ), 'primary', 'submit', false );
			?>
		</p>
	</form>
	<?php
}

/**
 * @return bool True if a result was shown.
 */
function trp_aol_render_done() {
	$key    = 'trp_aol_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		return false;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d application imported.', '%d applications imported.', $result['added'], 'troop_press' ), $result['added'] ),
	);
	if ( $result['done'] + $result['exists'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( __( '%d skipped: imported before or already in TroopPress.', 'troop_press' ), $result['done'] + $result['exists'] );
	}
	if ( $result['position'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d skipped as you chose (no position).', '%d skipped as you chose (no position).', $result['position'], 'troop_press' ), $result['position'] );
	}
	?>
	<div class="notice <?php echo $result['errors'] ? 'notice-warning' : 'notice-success'; ?>">
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( array_merge( $lines, $result['errors'] ) as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( trp_admin_url( 'applications' ) ); ?>"><?php esc_html_e( 'View Applications', 'troop_press' ); ?></a>
		<a class="button" href="<?php echo esc_url( trp_imports_url() ); ?>"><?php esc_html_e( 'Back to Import', 'troop_press' ); ?></a>
	</p>
	<?php
	return true;
}
