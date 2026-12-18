<?php
/**
 * Import > Leadership history (one time): past positions of responsibility
 * from a spreadsheet with the columns Term, Year, Dates, Position,
 * Patrol / Group, Name, Notes (one row per scout per position per term).
 *
 *   - Term: the start of "Dates" (e.g. "July 1 to Dec 31") in "Year", else
 *     Fall = July, Spring = January; then the TroopPress term that date is in.
 *   - Position: matched to a TroopPress position by title or abbreviation,
 *     ignoring "(MSP)", "(Troop)" and the like. Where the position has
 *     sub-positions (ASPL – Camping…), "Patrol / Group" picks the sub-position
 *     ("Campouts ASPL" → Camping). Unknown positions can be created or skipped.
 *   - Patrol / Group: a patrol name (Patrol Leaders, Troop Guides) becomes the
 *     assignment's patrol; old patrols can be created (inactive). Anything else
 *     ("Pack 88", "FCT Waffle Wizards") is kept in the assignment's note,
 *     with the Notes column.
 *   - Name: matched to the roster like Doubleknot registrations (nicknames,
 *     two-part last names, small spelling differences suggested). Scouts not on
 *     the roster can be added as alumni.
 *   - Patrol Leaders can also be recorded as members of their patrol that term.
 *   - An assignment that already exists (same term, person, position, patrol)
 *     is skipped, so running it twice adds nothing. Locked terms are skipped
 *     unless you tick the box.
 *
 * Every choice is made on one review screen before anything is saved.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_porh_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-por' ) );
}

function trp_porh_transient() {
	return 'trp_porh_' . get_current_user_id();
}

function trp_porh_menu() {
	$hook = add_submenu_page( '', __( 'Import Leadership History', 'troop_press' ), __( 'Import Leadership History', 'troop_press' ), trp_admin_capability(), 'trp-import-por', 'trp_porh_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Leadership History', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_porh_menu', 20 );

function trp_porh_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-por' === $plugin_page ) {
		$submenu_file = 'trp-imports'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_porh_parent_file', 30 );

add_filter(
	'trp_importers',
	function ( $list ) {
		$list['por_history'] = array(
			'title'  => __( 'Leadership history (one time)', 'troop_press' ),
			'source' => __( 'A spreadsheet of past positions (CSV): Term, Year, Dates, Position, Patrol / Group, Name, Notes.', 'troop_press' ),
			'what'   => __( 'Positions of responsibility in past terms, with patrols; scouts not on the roster can be added as alumni.', 'troop_press' ),
			'url'    => trp_porh_page_url(),
		);
		return $list;
	}
);

/* ----- Helpers ----- */

/** Lowercase letters and digits only, without accents or "(…)". */
function trp_porh_norm( $s ) {
	$s = preg_replace( '/\([^)]*\)/', '', (string) $s );
	return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $s ) ) );
}

/** "Quartermaster (Troop)" → "Quartermaster". */
function trp_porh_strip( $s ) {
	return trim( preg_replace( '/\s*\([^)]*\)\s*/', ' ', (string) $s ) );
}

/**
 * Length of the common start of two strings.
 */
function trp_porh_prefix( $a, $b ) {
	$n = min( strlen( $a ), strlen( $b ) );
	$i = 0;
	while ( $i < $n && $a[ $i ] === $b[ $i ] ) {
		++$i;
	}
	return $i;
}

/* ----- Parsing ----- */

/**
 * @param string $path File.
 * @return array|WP_Error { rows, warnings }
 */
function trp_porh_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_porh', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$cols     = null;
	$rows     = array();
	$warnings = array();
	$line     = 0;
	while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
		++$line;
		$cells = array_map( 'trim', array_map( 'strval', $cells ) );
		if ( 1 === $line ) {
			$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $cells[0] );
		}
		if ( ! array_filter( $cells, 'strlen' ) ) {
			continue;
		}
		if ( null === $cols ) {
			$map = array();
			foreach ( $cells as $i => $c ) {
				$h = trp_porh_norm( $c );
				foreach ( array( 'term', 'year', 'dates', 'position', 'name', 'notes' ) as $k ) {
					if ( $h === $k && ! isset( $map[ $k ] ) ) {
						$map[ $k ] = $i;
					}
				}
				if ( ! isset( $map['group'] ) && ( false !== strpos( $h, 'patrol' ) || false !== strpos( $h, 'group' ) ) ) {
					$map['group'] = $i;
				}
			}
			if ( isset( $map['position'], $map['name'] ) && ( isset( $map['term'] ) || isset( $map['dates'] ) ) ) {
				$cols = $map;
			}
			continue;
		}
		$get  = function ( $k ) use ( $cells, $cols ) {
			return isset( $cols[ $k ], $cells[ $cols[ $k ] ] ) ? $cells[ $cols[ $k ] ] : '';
		};
		$name = trp_import_clean_name( $get( 'name' ) );
		$pos  = $get( 'position' );
		if ( '' === $name || '' === $pos ) {
			continue;
		}
		$year = preg_match( '/(\d{4})/', $get( 'year' ) . ' ' . $get( 'term' ), $m ) ? $m[1] : '';
		$from = trim( preg_split( '/\s+(to|-|–)\s+/i', $get( 'dates' ) )[0] );
		$ts   = $year && $from ? strtotime( $from . ' ' . $year ) : false;
		if ( ! $ts && $year ) {
			$ts = strtotime( $year . ( preg_match( '/fall|autumn/i', $get( 'term' ) ) ? '-07-01' : '-01-01' ) );
		}
		if ( ! $ts ) {
			/* translators: %d: line number */
			$warnings[] = sprintf( __( 'Line %d: skipped, the term could not be worked out.', 'troop_press' ), $line );
			continue;
		}
		$rows[] = array(
			'line'     => $line,
			'term'     => trp_term_for_date( gmdate( 'Y-m-d', $ts ) )['start'],
			'label'    => $get( 'term' ),
			'position' => $pos,
			'group'    => $get( 'group' ),
			'name'     => $name,
			'notes'    => $get( 'notes' ),
		);
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( null === $cols ) {
		return new WP_Error( 'trp_porh', __( 'No header row with Position, Name and Term (or Dates) columns was found.', 'troop_press' ) );
	}
	if ( ! $rows ) {
		return new WP_Error( 'trp_porh', __( 'The file has no positions in it.', 'troop_press' ) );
	}
	return array(
		'rows'     => $rows,
		'warnings' => $warnings,
	);
}

/* ----- Matching ----- */

/**
 * Positions with their sub-positions.
 *
 * @return array { top: id => row (with subs), by_name: norm => id }
 */
function trp_porh_positions() {
	global $wpdb;
	$top = array();
	$all = $wpdb->get_results( "SELECT id, parent_id, title, abbreviation, category FROM {$wpdb->prefix}trp_positions ORDER BY sort_order, title", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $all as $p ) {
		if ( ! $p['parent_id'] ) {
			$top[ (int) $p['id'] ] = $p + array( 'subs' => array() );
		}
	}
	foreach ( $all as $p ) {
		if ( $p['parent_id'] && isset( $top[ (int) $p['parent_id'] ] ) ) {
			$top[ (int) $p['parent_id'] ]['subs'][ (int) $p['id'] ] = $p;
		}
	}
	$by = array();
	foreach ( $top as $id => $p ) {
		if ( 'adult' === $p['category'] ) {
			continue;
		}
		$by[ trp_porh_norm( $p['title'] ) ] = $id;
		if ( $p['abbreviation'] ) {
			$by += array( trp_porh_norm( $p['abbreviation'] ) => $id );
		}
	}
	return array(
		'top'     => $top,
		'by_name' => $by,
	);
}

/**
 * The sub-position a group names ("Campouts ASPL" → "Camping"), or 0.
 *
 * @param array  $parent Top position (with subs).
 * @param string $group  Group text.
 * @return int
 */
function trp_porh_sub_for( $parent, $group ) {
	$g = trp_porh_norm( $group );
	foreach ( array( $parent['abbreviation'], $parent['title'] ) as $x ) {
		if ( $x ) {
			$g = str_replace( trp_porh_norm( $x ), '', $g );
		}
	}
	// Old names for the same job: "First ASPL" was the Right Hand ASPL,
	// "OS Patrol ASPL" the OSP one.
	$aka = apply_filters(
		'trp_porh_group_synonyms',
		array(
			'first'       => 'righthand',
			'ospatrol'    => 'osp',
			'ospatrolpor' => 'osp',
			'olderscout'  => 'osp',
		)
	);
	if ( isset( $aka[ $g ] ) ) {
		$g = $aka[ $g ];
	}
	if ( '' === $g ) {
		return 0;
	}
	$best  = 0;
	$score = 0;
	foreach ( $parent['subs'] as $id => $s ) {
		// Compare with the sub-position's title and its abbreviation ("FCT ASPL" → fct).
		foreach ( array( $s['title'], $s['abbreviation'] ) as $name ) {
			$t = trp_porh_norm( $name );
			foreach ( array( $parent['abbreviation'], $parent['title'] ) as $x ) {
				if ( $x ) {
					$t = str_replace( trp_porh_norm( $x ), '', $t );
				}
			}
			if ( '' === $t ) {
				continue;
			}
			$sc = $g === $t ? 100 : ( strlen( $t ) >= 3 && strlen( $g ) >= 3 && ( false !== strpos( $g, $t ) || false !== strpos( $t, $g ) ) ? 80 : trp_porh_prefix( $g, $t ) * 10 );
			if ( $sc >= 40 && $sc > $score ) {
				$best  = (int) $id;
				$score = $sc;
			}
		}
	}
	return $best;
}

/**
 * Split "Diego Herrejón Treviño" both ways (first word / rest, and all but
 * the last word / last word) and ask the Doubleknot matcher about each.
 * Small spelling differences in the whole name are suggested too.
 *
 * @param string  $name   Full name.
 * @param array[] $roster Roster rows.
 * @return array roster ID => score, best first
 */
function trp_porh_candidates( $name, $roster ) {
	$words = preg_split( '/\s+/', trim( $name ) );
	$tries = array();
	if ( count( $words ) > 1 ) {
		$tries[] = array( $words[0], implode( ' ', array_slice( $words, 1 ) ) );
		$tries[] = array( implode( ' ', array_slice( $words, 0, -1 ) ), end( $words ) );
	}
	$out = array();
	foreach ( $tries as $t ) {
		foreach ( trp_dk_candidates(
			array(
				'first' => $t[0],
				'last'  => $t[1],
				'adult' => false,
			),
			$roster
		) as $id => $sc ) {
			$out[ $id ] = max( isset( $out[ $id ] ) ? $out[ $id ] : 0, $sc );
		}
	}
	// Spelling: Fullanondo / Fullaondo, Hillard / Hilliard, Erikson / Erickson.
	$whole = trp_dk_norm( $name );
	foreach ( $roster as $p ) {
		$id = (int) $p['id'];
		if ( isset( $out[ $id ] ) && $out[ $id ] >= 80 ) {
			continue;
		}
		// Known by first and middle name: "Luca Bonnen" is Luca Bonnen Elkhouri.
		if ( count( $words ) > 1 && ! empty( $p['middle_name'] ) && trp_dk_norm( $words[0] ) === trp_dk_norm( $p['first_name'] ) && trp_dk_norm( implode( '', array_slice( $words, 1 ) ) ) === trp_dk_norm( $p['middle_name'] ) ) {
			$out[ $id ] = max( isset( $out[ $id ] ) ? $out[ $id ] : 0, 75 );
		}
		foreach ( array_filter( array( $p['first_name'], $p['goes_by'] ) ) as $f ) {
			$full = trp_dk_norm( $f . $p['last_name'] );
			if ( strlen( $whole ) >= 8 && levenshtein( $whole, $full ) <= 2 ) {
				$out[ $id ] = max( isset( $out[ $id ] ) ? $out[ $id ] : 0, 70 + ( 'youth' === $p['member_type'] ? 5 : 0 ) );
			}
		}
	}
	arsort( $out );
	return $out;
}

/* ----- Plan ----- */

/**
 * Everything to decide, with suggested answers.
 *
 * @param array[] $rows Parsed rows.
 * @return array
 */
function trp_porh_build_plan( $rows ) {
	global $wpdb;
	$P       = $wpdb->prefix;
	$pos     = trp_porh_positions();
	$patrols = array();
	foreach ( $wpdb->get_results( "SELECT id, name, is_active FROM {$P}trp_patrols", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$patrols[ trp_porh_norm( $p['name'] ) ] = (int) $p['id'];
	}
	$roster = $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, goes_by, member_type, status, bsa_id FROM {$P}trp_roster", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$plan = array(
		'positions' => array(), // key => { position, group, count, suggest (id | 'new' | 0), new_title }
		'groups'    => array(), // norm => { text, count, suggest (patrol id | 'new' | 'note'), patrol_role }
		'people'    => array(), // norm => { name, count, cands, suggest (id | 'new' | 'skip'), terms }
		'terms'     => array(),
		'locked'    => array(),
	);
	foreach ( $rows as $r ) {
		$plan['terms'][ $r['term'] ] = true;
		// Position (and sub-position from the group).
		$top = isset( $pos['by_name'][ trp_porh_norm( $r['position'] ) ] ) ? $pos['by_name'][ trp_porh_norm( $r['position'] ) ] : 0;
		$key = trp_porh_strip( $r['position'] );
		$sub = 0;
		if ( $top && $pos['top'][ $top ]['subs'] && '' !== $r['group'] ) {
			$sub = trp_porh_sub_for( $pos['top'][ $top ], $r['group'] );
			$key = $key . ' | ' . $r['group'];
		}
		if ( ! isset( $plan['positions'][ $key ] ) ) {
			$plan['positions'][ $key ] = array(
				'position'  => $r['position'],
				'group'     => $top && $pos['top'][ $top ]['subs'] ? $r['group'] : '',
				'count'     => 0,
				'suggest'   => $sub ? $sub : ( $top ? $top : 'new' ),
				'new_title' => trp_porh_strip( $r['position'] ),
			);
		}
		++$plan['positions'][ $key ]['count'];

		// Group: a patrol, or a note.
		if ( '' !== $r['group'] && ! ( $top && $pos['top'][ $top ]['subs'] ) ) {
			$g    = trp_porh_norm( $r['group'] );
			$role = preg_match( '/^patrolleader/', trp_porh_norm( $r['position'] ) ) ? 'pl' : ( preg_match( '/^troopguide/', trp_porh_norm( $r['position'] ) ) ? 'tg' : 'other' );
			if ( ! isset( $plan['groups'][ $g ] ) ) {
				$plan['groups'][ $g ] = array(
					'text'    => trp_porh_strip( $r['group'] ),
					'count'   => 0,
					'suggest' => isset( $patrols[ $g ] ) ? $patrols[ $g ] : ( 'pl' === $role ? 'new' : 'note' ),
					'roles'   => array(),
				);
			}
			++$plan['groups'][ $g ]['count'];
			$plan['groups'][ $g ]['roles'][ $role ] = true;
			if ( 'pl' === $role && 'note' === $plan['groups'][ $g ]['suggest'] ) {
				$plan['groups'][ $g ]['suggest'] = 'new';
			}
		}

		// Person.
		$n = trp_dk_norm( $r['name'] );
		if ( ! isset( $plan['people'][ $n ] ) ) {
			$cands   = trp_porh_candidates( $r['name'], $roster );
			$top_ids = array_keys( $cands );
			$auto    = $cands && reset( $cands ) >= 80 && ( count( $cands ) < 2 || $cands[ $top_ids[1] ] < reset( $cands ) );
			$plan['people'][ $n ] = array(
				'name'    => $r['name'],
				'count'   => 0,
				'cands'   => array_slice( $cands, 0, 6, true ),
				'suggest' => $auto ? $top_ids[0] : ( $cands && reset( $cands ) >= 70 ? $top_ids[0] : 'new' ),
				'auto'    => $auto,
				'terms'   => array(),
			);
		}
		++$plan['people'][ $n ]['count'];
		$plan['people'][ $n ]['terms'][ $r['term'] ] = true;
	}
	// Names to add that are spelled two ways in the file (Ben / Benjamin
	// Carlson, Colin / Collin Callahan) become one new person: the fuller
	// spelling is added and the other is suggested as "same person as".
	$new = array_keys(
		array_filter(
			$plan['people'],
			function ( $p ) {
				return 'new' === $p['suggest'];
			}
		)
	);
	usort(
		$new,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	$bases = array();
	foreach ( $new as $n ) {
		$words  = preg_split( '/\s+/', $plan['people'][ $n ]['name'] );
		$pseudo = array();
		foreach ( $bases as $i => $bn ) {
			$bw       = preg_split( '/\s+/', $plan['people'][ $bn ]['name'] );
			$pseudo[] = array(
				'id'          => $i,
				'first_name'  => $bw[0],
				'middle_name' => '',
				'last_name'   => implode( ' ', array_slice( $bw, 1 ) ),
				'goes_by'     => '',
				'member_type' => 'youth',
				'status'      => 'alumni',
			);
		}
		$c = $pseudo && count( $words ) > 1 ? trp_porh_candidates( $plan['people'][ $n ]['name'], $pseudo ) : array();
		if ( $c && reset( $c ) >= 70 ) {
			$plan['people'][ $n ]['suggest'] = 'as:' . $bases[ key( $c ) ];
		} else {
			$bases[] = $n;
		}
	}

	foreach ( array_keys( $plan['terms'] ) as $t ) {
		if ( trp_term_is_locked( $t ) ) {
			$plan['locked'][] = $t;
		}
	}
	krsort( $plan['terms'] );
	ksort( $plan['positions'] );
	uasort(
		$plan['people'],
		function ( $a, $b ) {
			return strcmp( $a['name'], $b['name'] );
		}
	);
	return $plan;
}

/* ----- Apply ----- */

/**
 * Write the import with the reviewer's choices.
 *
 * @param array[] $rows    Parsed rows.
 * @param array   $choices pos (key => id|new|0), group (norm => id|new|note), person (norm => id|new|skip), locked (bool), pl_members (bool).
 * @return array Counts.
 */
function trp_porh_apply( $rows, $choices ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$now    = current_time( 'mysql', true );
	$plan   = trp_porh_build_plan( $rows );
	$pos    = trp_porh_positions();
	$result = array(
		'assigned'  => 0,
		'existing'  => 0,
		'skipped'   => 0,
		'locked'    => 0,
		'people'    => 0,
		'positions' => 0,
		'patrols'   => 0,
		'members'   => 0,
		'errors'    => array(),
	);

	// Positions to create.
	$pos_id = array();
	foreach ( $plan['positions'] as $key => $p ) {
		$c = isset( $choices['pos'][ $key ] ) ? $choices['pos'][ $key ] : $p['suggest'];
		if ( 'new' === $c ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$P}trp_positions WHERE parent_id IS NULL AND title = %s", $p['new_title'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $id ) {
				$wpdb->insert(
					$P . 'trp_positions',
					array(
						'title'                => mb_substr( $p['new_title'], 0, 150 ),
						'category'             => 'youth',
						'sort_order'           => 500,
						'allows_multiple'      => 1,
						'is_active'            => 1,
						'selection_method'     => 'coordinator',
						'accepts_applications' => 0,
					)
				);
				$id = (int) $wpdb->insert_id;
				++$result['positions'];
			}
			$c = $id;
		}
		$pos_id[ $key ] = (int) $c;
	}

	// Patrols to create.
	$grp = array();
	foreach ( $plan['groups'] as $g => $info ) {
		$c = isset( $choices['group'][ $g ] ) ? $choices['group'][ $g ] : $info['suggest'];
		if ( 'new' === $c ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$P}trp_patrols WHERE name = %s", $info['text'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $id ) {
				$wpdb->insert(
					$P . 'trp_patrols',
					array(
						'name'      => mb_substr( $info['text'], 0, 100 ),
						'is_active' => 0,
					)
				);
				$id = (int) $wpdb->insert_id;
				++$result['patrols'];
			}
			$c = $id;
		}
		$grp[ $g ] = 'note' === $c ? 'note' : (int) $c;
	}

	// People to add ("as:" names point at another name in the file; done after).
	$who  = array();
	$same = array();
	foreach ( $plan['people'] as $n => $info ) {
		$c = isset( $choices['person'][ $n ] ) ? $choices['person'][ $n ] : $info['suggest'];
		if ( is_string( $c ) && 0 === strpos( $c, 'as:' ) ) {
			$same[ $n ] = substr( $c, 3 );
			continue;
		}
		if ( 'new' === $c ) {
			$words = preg_split( '/\s+/', trim( $info['name'] ) );
			$wpdb->insert(
				$P . 'trp_roster',
				array(
					'member_type' => 'youth',
					'status'      => 'alumni',
					'first_name'  => mb_substr( $words[0], 0, 100 ),
					'last_name'   => mb_substr( count( $words ) > 1 ? implode( ' ', array_slice( $words, 1 ) ) : $words[0], 0, 100 ),
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			);
			$c = (int) $wpdb->insert_id;
			++$result['people'];
		}
		$who[ $n ] = 'skip' === $c ? 0 : (int) $c;
	}
	foreach ( $same as $n => $other ) {
		$who[ $n ] = isset( $who[ $other ] ) ? $who[ $other ] : 0;
	}

	// Assignments.
	$have = array();
	foreach ( $wpdb->get_results( "SELECT term_start, roster_id, position_id, COALESCE(patrol_id, 0) AS patrol_id FROM {$P}trp_assignments", ARRAY_A ) as $a ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$have[ $a['term_start'] . '|' . $a['roster_id'] . '|' . $a['position_id'] . '|' . $a['patrol_id'] ] = true;
	}
	$in_patrol = array();
	foreach ( $wpdb->get_results( "SELECT term_start, roster_id FROM {$P}trp_patrol_members", ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$in_patrol[ $m['term_start'] . '|' . $m['roster_id'] ] = true;
	}
	$order         = array();
	$merge_ongoing = array(); // Ongoing positions that got term rows (merged into runs at the end).
	foreach ( $rows as $r ) {
		$rid = $who[ trp_dk_norm( $r['name'] ) ];
		$key = trp_porh_strip( $r['position'] );
		$top = isset( $pos['by_name'][ trp_porh_norm( $r['position'] ) ] ) ? $pos['by_name'][ trp_porh_norm( $r['position'] ) ] : 0;
		if ( $top && $pos['top'][ $top ]['subs'] && '' !== $r['group'] ) {
			$key .= ' | ' . $r['group'];
		}
		$pid = isset( $pos_id[ $key ] ) ? $pos_id[ $key ] : 0;
		if ( ! $rid || ! $pid ) {
			++$result['skipped'];
			continue;
		}
		if ( in_array( $r['term'], $plan['locked'], true ) && empty( $choices['locked'] ) ) {
			++$result['locked'];
			continue;
		}
		$patrol = 0;
		$note   = array();
		if ( '' !== $r['group'] ) {
			$g = trp_porh_norm( $r['group'] );
			if ( isset( $grp[ $g ] ) && 'note' !== $grp[ $g ] && $grp[ $g ] ) {
				$patrol = $grp[ $g ];
			} elseif ( ! ( $top && $pos['top'][ $top ]['subs'] ) || ! trp_porh_sub_for( $pos['top'][ $top ], $r['group'] ) ) {
				$note[] = $r['group'];
			}
		}
		if ( '' !== $r['notes'] ) {
			$note[] = $r['notes'];
		}
		$k = $r['term'] . '|' . $rid . '|' . $pid . '|' . $patrol;
		if ( isset( $have[ $k ] ) ) {
			++$result['existing'];
			continue;
		}
		// Positions not limited to terms: a run covering the term is already there; otherwise the
		// term is added (closed at the term's end if it is past) and joined into runs below (includes/ongoing.php).
		$ongoing = trp_position_is_ongoing( $pid );
		if ( $ongoing && $wpdb->get_var( $wpdb->prepare( "SELECT a.id FROM {$P}trp_assignments a WHERE a.roster_id = %d AND a.position_id = %d AND ", $rid, $pid ) . trp_assignment_in_term_sql( $r['term'], 'a' ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			++$result['existing'];
			continue;
		}
		$order[ $r['term'] . '|' . $pid ] = isset( $order[ $r['term'] . '|' . $pid ] ) ? $order[ $r['term'] . '|' . $pid ] + 1 : 0;
		if ( $wpdb->insert(
			$P . 'trp_assignments',
			array(
				'term_start'  => $r['term'],
				'roster_id'   => $rid,
				'position_id' => $pid,
				'patrol_id'   => $patrol ? $patrol : null,
				'note'        => $note ? mb_substr( implode( ' · ', $note ), 0, 150 ) : null,
				'sort_order'  => $order[ $r['term'] . '|' . $pid ],
				'end_date'    => $ongoing && $r['term'] < trp_term_current()['start'] ? trp_term_for_date( $r['term'] )['end'] : null,
			)
		) ) {
			$have[ $k ] = true;
			++$result['assigned'];
			if ( $ongoing ) {
				$merge_ongoing[ $pid ] = true;
			}
		} else {
			/* translators: 1: line, 2: error */
			$result['errors'][] = sprintf( __( 'Line %1$d: %2$s', 'troop_press' ), $r['line'], $wpdb->last_error );
		}
		// Patrol Leaders are members of their patrol that term.
		if ( $patrol && ! empty( $choices['pl_members'] ) && preg_match( '/^patrolleader/', trp_porh_norm( $r['position'] ) ) && ! isset( $in_patrol[ $r['term'] . '|' . $rid ] ) ) {
			if ( $wpdb->insert(
				$P . 'trp_patrol_members',
				array(
					'term_start' => $r['term'],
					'patrol_id'  => $patrol,
					'roster_id'  => $rid,
				)
			) ) {
				$in_patrol[ $r['term'] . '|' . $rid ] = true;
				++$result['members'];
			}
		}
	}
	// Terms added to positions not limited to terms join the runs next to them.
	foreach ( array_keys( $merge_ongoing ) as $pid ) {
		trp_ongoing_merge( $pid, true );
	}
	return $result;
}

/* ----- Handlers ----- */

function trp_porh_fail( $message ) {
	set_transient( 'trp_porh_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_porh_page_url() );
	exit;
}

function trp_porh_handle_upload() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_porh_upload' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['porh_csv'] ) ? $_FILES['porh_csv'] : null;
	if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_porh_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) || $file['size'] > 5 * MB_IN_BYTES ) {
		trp_porh_fail( __( 'The file must be a .csv file of 5 MB or less.', 'troop_press' ) );
	}
	// phpcs:enable
	$parsed = trp_porh_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_porh_fail( $parsed->get_error_message() );
	}
	set_transient(
		trp_porh_transient(),
		$parsed + array(
			'token' => wp_generate_password( 20, false ),
			'file'  => sanitize_file_name( $file['name'] ),
		),
		2 * HOUR_IN_SECONDS
	);
	wp_safe_redirect( trp_porh_page_url( array( 'step' => 'review' ) ) );
	exit;
}
add_action( 'admin_post_trp_porh_upload', 'trp_porh_handle_upload' );

function trp_porh_handle_run() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_porh_run' );
	$pending = get_transient( trp_porh_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_porh_fail( __( 'That upload has expired or was replaced. Please upload the file again.', 'troop_press' ) );
	}
	$clean = function ( $key ) {
		$out = array();
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			foreach ( wp_unslash( $_POST[ $key ] ) as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized here.
				$v                                  = sanitize_text_field( $v );
				$out[ sanitize_text_field( $k ) ] = in_array( $v, array( 'new', 'skip', 'note' ), true ) || 0 === strpos( $v, 'as:' ) ? $v : absint( $v );
			}
		}
		return $out;
	};
	$result = trp_porh_apply(
		$pending['rows'],
		array(
			'pos'        => $clean( 'pos' ),
			'group'      => $clean( 'group' ),
			'person'     => $clean( 'person' ),
			'locked'     => ! empty( $_POST['locked'] ),
			'pl_members' => ! empty( $_POST['pl_members'] ),
		)
	);
	$result['file'] = $pending['file'];
	trp_import_log( 'por_history', $pending['file'] );
	delete_transient( trp_porh_transient() );
	set_transient( 'trp_porh_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_porh_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_porh_run', 'trp_porh_handle_run' );

/* ----- Screens ----- */

function trp_porh_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-porh">';
	echo '<p><a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( '← Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Leadership History', 'troop_press' ) . '</h1>';
	$message = get_transient( 'trp_porh_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_porh_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	if ( 'review' === $step ) {
		trp_porh_render_review();
	} elseif ( 'done' === $step ) {
		trp_porh_render_done();
	} else {
		trp_porh_render_upload();
	}
	echo '</div><style>.trp-porh h2{margin-top:1.6em}.trp-porh .widefat{max-width:1100px}.trp-porh-muted{color:#646970}.trp-porh select{max-width:420px}</style>';
}

function trp_porh_render_upload() {
	$pending = get_transient( trp_porh_transient() );
	?>
	<p><?php esc_html_e( 'Upload a spreadsheet of past positions of responsibility, saved as CSV, with the columns Term, Year, Dates, Position, Patrol / Group, Name and Notes. You choose how positions, patrols and names are matched before anything is saved, and running it again only adds what is missing.', 'troop_press' ); ?></p>
	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
			?>
			<a href="<?php echo esc_url( trp_porh_page_url( array( 'step' => 'review' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_porh_upload">
		<?php wp_nonce_field( 'trp_porh_upload' ); ?>
		<p><input type="file" name="porh_csv" accept=".csv,text/csv" required aria-label="<?php esc_attr_e( 'Leadership history CSV', 'troop_press' ); ?>"></p>
		<?php submit_button( __( 'Upload and Review', 'troop_press' ) ); ?>
	</form>
	<?php
}

function trp_porh_render_review() {
	global $wpdb;
	$pending = get_transient( trp_porh_transient() );
	if ( ! is_array( $pending ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'There is no upload waiting for review. It may have expired.', 'troop_press' ) . '</p></div>';
		trp_porh_render_upload();
		return;
	}
	$plan    = trp_porh_build_plan( $pending['rows'] );
	$pos     = trp_porh_positions();
	$patrols = $wpdb->get_results( "SELECT id, name, is_active FROM {$wpdb->prefix}trp_patrols ORDER BY is_active DESC, name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$people  = array();
	foreach ( $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, member_type, status, bsa_id FROM {$wpdb->prefix}trp_roster ORDER BY last_name, first_name", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$people[ (int) $r['id'] ] = $r;
	}
	$label = function ( $id ) use ( $people ) {
		return isset( $people[ $id ] ) ? trp_import_person_label( $people[ $id ] ) . ' · ' . trp_import_type_label( $people[ $id ]['member_type'] ) . ' · ' . $people[ $id ]['status'] : '#' . $id;
	};
	$review = array_filter(
		$plan['people'],
		function ( $p ) {
			return ! $p['auto'];
		}
	);
	$auto   = array_diff_key( $plan['people'], $review );
	$terms  = array_keys( $plan['terms'] );
	?>
	<p>
		<?php
		printf(
			/* translators: 1: file, 2: rows, 3: people, 4: first term, 5: last term */
			esc_html__( '%1$s: %2$d positions held by %3$d people, %4$s to %5$s. Nothing has been saved yet.', 'troop_press' ),
			'<strong>' . esc_html( $pending['file'] ) . '</strong>',
			count( $pending['rows'] ),
			count( $plan['people'] ),
			esc_html( trp_term_label( end( $terms ) ) ),
			esc_html( trp_term_label( reset( $terms ) ) )
		);
		?>
	</p>
	<?php if ( $pending['warnings'] ) : ?>
		<div class="notice notice-warning inline"><ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( $pending['warnings'] as $w ) : ?>
				<li><?php echo esc_html( $w ); ?></li>
			<?php endforeach; ?>
		</ul></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_porh_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_porh_run' ); ?>

		<h2><?php esc_html_e( '1. Positions', 'troop_press' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'In the file', 'troop_press' ); ?></th><th><?php esc_html_e( 'Rows', 'troop_press' ); ?></th><th><?php esc_html_e( 'Record as', 'troop_press' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $plan['positions'] as $key => $p ) : ?>
				<tr>
					<td><?php echo esc_html( $key ); ?></td>
					<td><?php echo (int) $p['count']; ?></td>
					<td><select name="pos[<?php echo esc_attr( $key ); ?>]" aria-label="<?php echo esc_attr( $key ); ?>">
						<?php foreach ( $pos['top'] as $tid => $t ) : ?>
							<?php
							if ( 'adult' === $t['category'] ) {
								continue;
							}
							?>
							<option value="<?php echo (int) $tid; ?>" <?php selected( (string) $p['suggest'], (string) $tid ); ?>><?php echo esc_html( $t['title'] . ( $t['abbreviation'] ? ' (' . $t['abbreviation'] . ')' : '' ) ); ?></option>
							<?php foreach ( $t['subs'] as $sid => $s ) : ?>
								<option value="<?php echo (int) $sid; ?>" <?php selected( (string) $p['suggest'], (string) $sid ); ?>><?php echo esc_html( '— ' . ( $t['abbreviation'] ? $t['abbreviation'] : $t['title'] ) . ' – ' . $s['title'] ); ?></option>
							<?php endforeach; ?>
						<?php endforeach; ?>
						<option value="new" <?php selected( $p['suggest'], 'new' ); ?>>
							<?php
							/* translators: %s: title */
							echo esc_html( sprintf( __( 'New position: %s', 'troop_press' ), $p['new_title'] ) );
							?>
						</option>
						<option value="0"><?php esc_html_e( 'Skip these rows', 'troop_press' ); ?></option>
					</select></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $plan['groups'] ) : ?>
			<h2><?php esc_html_e( '2. Patrols and groups', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'A patrol becomes the position\'s patrol (e.g. Patrol Leader – Bison). Anything else is kept as a note on the position. New patrols are added as inactive.', 'troop_press' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Patrol / Group', 'troop_press' ); ?></th><th><?php esc_html_e( 'Rows', 'troop_press' ); ?></th><th><?php esc_html_e( 'Record as', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['groups'] as $g => $info ) : ?>
					<tr>
						<td><?php echo esc_html( $info['text'] ); ?></td>
						<td><?php echo (int) $info['count']; ?></td>
						<td><select name="group[<?php echo esc_attr( $g ); ?>]" aria-label="<?php echo esc_attr( $info['text'] ); ?>">
							<option value="note" <?php selected( $info['suggest'], 'note' ); ?>><?php esc_html_e( 'Not a patrol: keep as a note', 'troop_press' ); ?></option>
							<?php foreach ( $patrols as $pt ) : ?>
								<option value="<?php echo (int) $pt['id']; ?>" <?php selected( (string) $info['suggest'], (string) $pt['id'] ); ?>><?php echo esc_html( $pt['name'] . ( $pt['is_active'] ? '' : ' ' . __( '(inactive)', 'troop_press' ) ) ); ?></option>
							<?php endforeach; ?>
							<option value="new" <?php selected( $info['suggest'], 'new' ); ?>>
								<?php
								/* translators: %s: patrol name */
								echo esc_html( sprintf( __( 'New patrol: %s', 'troop_press' ), $info['text'] ) );
								?>
							</option>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( '3. People', 'troop_press' ); ?></h2>
		<p>
			<?php
			/* translators: 1: matched, 2: to check */
			echo esc_html( sprintf( __( '%1$d names matched the roster. %2$d need a look: choose the person, add them as an alumni scout, or skip them.', 'troop_press' ), count( $auto ), count( $review ) ) );
			?>
		</p>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Name in the file', 'troop_press' ); ?></th><th><?php esc_html_e( 'Terms', 'troop_press' ); ?></th><th><?php esc_html_e( 'Roster', 'troop_press' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $review as $n => $info ) : ?>
				<?php $t = array_keys( $info['terms'] ); ?>
				<tr>
					<td><?php echo esc_html( $info['name'] ); ?></td>
					<td class="trp-porh-muted"><?php echo esc_html( trp_term_label( min( $t ) ) . ( count( $t ) > 1 ? ' – ' . trp_term_label( max( $t ) ) : '' ) ); ?></td>
					<td><select name="person[<?php echo esc_attr( $n ); ?>]" aria-label="<?php echo esc_attr( $info['name'] ); ?>">
						<?php if ( is_string( $info['suggest'] ) && 0 === strpos( $info['suggest'], 'as:' ) && isset( $plan['people'][ substr( $info['suggest'], 3 ) ] ) ) : ?>
							<option value="<?php echo esc_attr( $info['suggest'] ); ?>" selected>
								<?php
								/* translators: %s: the other spelling in the file */
								echo esc_html( sprintf( __( 'Same person as “%s” (added as an alumni scout)', 'troop_press' ), $plan['people'][ substr( $info['suggest'], 3 ) ]['name'] ) );
								?>
							</option>
						<?php endif; ?>
						<option value="new" <?php selected( $info['suggest'], 'new' ); ?>><?php esc_html_e( 'Add to roster as an alumni scout', 'troop_press' ); ?></option>
						<option value="skip"><?php esc_html_e( 'Skip this name', 'troop_press' ); ?></option>
						<?php foreach ( $info['cands'] as $cid => $sc ) : ?>
							<option value="<?php echo (int) $cid; ?>" <?php selected( (string) $info['suggest'], (string) $cid ); ?>><?php echo esc_html( $label( $cid ) ); ?></option>
						<?php endforeach; ?>
					</select></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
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
								<option value="<?php echo (int) $cid; ?>" <?php selected( (string) $info['suggest'], (string) $cid ); ?>><?php echo esc_html( $label( $cid ) ); ?></option>
							<?php endforeach; ?>
							<option value="new"><?php esc_html_e( 'Add to roster as an alumni scout', 'troop_press' ); ?></option>
							<option value="skip"><?php esc_html_e( 'Skip this name', 'troop_press' ); ?></option>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			</details>
		<?php endif; ?>

		<h2><?php esc_html_e( '4. Options', 'troop_press' ); ?></h2>
		<p><label><input type="checkbox" name="pl_members" value="1" checked> <?php esc_html_e( 'Record each Patrol Leader as a member of their patrol that term (when they are not in a patrol for that term yet).', 'troop_press' ); ?></label></p>
		<?php if ( $plan['locked'] ) : ?>
			<p><label><input type="checkbox" name="locked" value="1">
				<?php
				/* translators: %s: terms */
				echo esc_html( sprintf( __( 'Also import into locked terms (%s). Otherwise their rows are skipped.', 'troop_press' ), implode( ', ', array_map( 'trp_term_label', $plan['locked'] ) ) ) );
				?>
			</label></p>
		<?php endif; ?>
		<p class="trp-porh-muted"><?php esc_html_e( 'Positions that are already recorded (same term, person, position and patrol) are skipped.', 'troop_press' ); ?></p>
		<p class="submit">
			<?php submit_button( __( 'Import', 'troop_press' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( trp_porh_page_url() ); ?>"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a>
		</p>
	</form>
	<?php
}

function trp_porh_render_done() {
	$key    = 'trp_porh_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		trp_porh_render_upload();
		return;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d position recorded.', '%d positions recorded.', $result['assigned'], 'troop_press' ), $result['assigned'] ),
		/* translators: %d: count */
		sprintf( _n( '%d was already recorded.', '%d were already recorded.', $result['existing'], 'troop_press' ), $result['existing'] ),
		/* translators: 1: people, 2: positions, 3: patrols */
		sprintf( __( 'Added %1$d alumni scouts, %2$d positions and %3$d patrols.', 'troop_press' ), $result['people'], $result['positions'], $result['patrols'] ),
		/* translators: %d: count */
		sprintf( _n( '%d Patrol Leader recorded as a patrol member.', '%d Patrol Leaders recorded as patrol members.', $result['members'], 'troop_press' ), $result['members'] ),
	);
	if ( $result['skipped'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d row skipped as you chose.', '%d rows skipped as you chose.', $result['skipped'], 'troop_press' ), $result['skipped'] );
	}
	if ( $result['locked'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d row skipped because its term is locked.', '%d rows skipped because their terms are locked.', $result['locked'], 'troop_press' ), $result['locked'] );
	}
	?>
	<div class="notice <?php echo $result['errors'] ? 'notice-warning' : 'notice-success'; ?>">
		<p>
			<?php
			/* translators: %s: file */
			printf( esc_html__( 'Imported %s.', 'troop_press' ), '<strong>' . esc_html( $result['file'] ) . '</strong>' );
			?>
		</p>
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( array_merge( $lines, $result['errors'] ) as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( trp_admin_url( 'assignments' ) ); ?>"><?php esc_html_e( 'View Assignments', 'troop_press' ); ?></a>
		<a class="button" href="<?php echo esc_url( trp_imports_url() ); ?>"><?php esc_html_e( 'Back to Import', 'troop_press' ); ?></a>
	</p>
	<?php
}
