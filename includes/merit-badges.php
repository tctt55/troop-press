<?php
/**
 * Merit badges and merit badge counselors (0.4.47, DB 1.43.0).
 *
 *   trp_merit_badges   Every merit badge: name, Eagle-required (with the
 *                      either/or groups), other spellings (my.scouting writes
 *                      "Cit. in Comm."), an optional picture, discontinued.
 *   trp_mbc            One row per counselor, keyed by roster ID: shown on
 *                      the finder page or not, a note for scouts, whether they
 *                      were on the latest import. Survey answers come later.
 *   trp_mbc_badges     Which badges each counselor is approved for. Rows from
 *                      the import (source 'import') are marked when a newer
 *                      file leaves them out; rows added by hand stay.
 *   trp_mbc_contacts   Each "contact this counselor" message sent from the
 *                      finder page.
 *
 * Safeguarding Youth comes from trp_training (course Y01), joined by BSA ID.
 * Names, status and email come from the roster. Nothing is copied.
 *
 * The finder page is the [trp_mbc_finder] shortcode. It shows counselors who
 * are on the active roster; those whose Safeguarding Youth has expired are
 * greyed out with no Contact button. Email addresses are never shown: the
 * Contact form sends one email to the counselor and the scout's unit address.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $name badges|counselors|links|contacts.
 * @return string
 */
function trp_mbc_table( $name ) {
	global $wpdb;
	$tables = array(
		'badges'     => 'trp_merit_badges',
		'counselors' => 'trp_mbc',
		'links'      => 'trp_mbc_badges',
		'contacts'   => 'trp_mbc_contacts',
	);
	return $wpdb->prefix . $tables[ $name ];
}

/**
 * Create the tables (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_mbc_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_mbc_table( 'badges' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  slug varchar(100) NOT NULL,
  eagle tinyint(1) NOT NULL DEFAULT 0,
  eagle_group varchar(20) DEFAULT NULL,
  aliases varchar(500) DEFAULT NULL,
  icon_id bigint(20) unsigned DEFAULT NULL,
  discontinued tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_mbc_table( 'counselors' ) . " (
  roster_id bigint(20) unsigned NOT NULL,
  listed tinyint(1) NOT NULL DEFAULT 1,
  public_note varchar(255) DEFAULT NULL,
  source varchar(10) NOT NULL DEFAULT 'import',
  on_latest tinyint(1) NOT NULL DEFAULT 1,
  last_seen date DEFAULT NULL,
  frequency varchar(40) DEFAULT NULL,
  class_size varchar(40) DEFAULT NULL,
  survey_note text DEFAULT NULL,
  surveyed_at datetime DEFAULT NULL,
  link_code varchar(40) DEFAULT NULL,
  active tinyint(1) DEFAULT NULL,
  survey_sent_at datetime DEFAULT NULL,
  survey_opened_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (roster_id),
  KEY link_code (link_code)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_mbc_table( 'links' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned NOT NULL,
  badge_id bigint(20) unsigned NOT NULL,
  source varchar(10) NOT NULL DEFAULT 'import',
  on_latest tinyint(1) NOT NULL DEFAULT 1,
  counseling tinyint(1) DEFAULT NULL,
  status varchar(12) DEFAULT NULL,
  taught tinyint(1) DEFAULT NULL,
  shadow tinyint(1) DEFAULT NULL,
  class_size smallint(5) unsigned DEFAULT NULL,
  class_count smallint(5) unsigned DEFAULT NULL,
  class_length varchar(40) DEFAULT NULL,
  added_on date DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY roster_badge (roster_id,badge_id),
  KEY badge_id (badge_id)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_mbc_table( 'contacts' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scout_id bigint(20) unsigned NOT NULL,
  counselor_id bigint(20) unsigned NOT NULL,
  badge_id bigint(20) unsigned NOT NULL,
  message text DEFAULT NULL,
  ok tinyint(1) NOT NULL DEFAULT 1,
  status varchar(12) NOT NULL DEFAULT 'sent',
  typed_name varchar(100) DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY scout_id (scout_id),
  KEY counselor_id (counselor_id),
  KEY sent_at (sent_at)
) {$charset};"
	);
}

/* ----- The badge list ----- */

/** @return array group => label (Eagle either/or groups). */
function trp_mbc_eagle_groups() {
	return array(
		'emergency'   => __( 'Emergency Preparedness or Lifesaving', 'troop_press' ),
		'environment' => __( 'Environmental Science or Sustainability', 'troop_press' ),
		'fitness'     => __( 'Swimming, Hiking or Cycling', 'troop_press' ),
	);
}

/**
 * The badges added on install: name => [ eagle (1, a group key, or 0), other spellings, discontinued ].
 * The other spellings are how the my.scouting counselor report writes them.
 *
 * @return array
 */
function trp_mbc_seed_list() {
	$list = array(
		'American Business'            => array( 0, 'Amer. Business' ),
		'American Cultures'            => array( 0, 'Amer. Cultures' ),
		'American Heritage'            => array( 0, 'Amer. Heritage' ),
		'American Labor'               => array( 0, 'Amer. Labor' ),
		'Animal Science'               => array(),
		'Animation'                    => array(),
		'Archaeology'                  => array(),
		'Archery'                      => array(),
		'Architecture'                 => array(),
		'Art'                          => array(),
		'Artificial Intelligence'      => array(),
		'Astronomy'                    => array(),
		'Athletics'                    => array(),
		'Automotive Maintenance'       => array( 0, 'Automotive Maint.' ),
		'Aviation'                     => array(),
		'Backpacking'                  => array(),
		'Basketry'                     => array(),
		'Bird Study'                   => array(),
		'Bugling'                      => array(),
		'Camping'                      => array( 1 ),
		'Canoeing'                     => array(),
		'Chemistry'                    => array(),
		'Chess'                        => array(),
		// No longer Eagle-required, and no new starts, from February 27, 2026.
		'Citizenship in Society'       => array( 0, '', 1 ),
		'Citizenship in the Community' => array( 1, 'Cit. in Comm.' ),
		'Citizenship in the Nation'    => array( 1, 'Cit. in Nation' ),
		'Citizenship in the World'     => array( 1, 'Cit. in World' ),
		'Climbing'                     => array(),
		'Coin Collecting'              => array(),
		'Collections'                  => array(),
		'Communication'                => array( 1 ),
		'Composite Materials'          => array(),
		'Cooking'                      => array( 1 ),
		'Crime Prevention'             => array(),
		'Cybersecurity'                => array(),
		'Cycling'                      => array( 'fitness' ),
		'Dentistry'                    => array(),
		'Digital Technology'           => array( 0, 'Digital Tech' ),
		'Disabilities Awareness'       => array( 0, 'Disabilities Awar.' ),
		'Dog Care'                     => array(),
		'Drafting'                     => array(),
		'Electricity'                  => array(),
		'Electronics'                  => array(),
		'Emergency Preparedness'       => array( 'emergency', 'Emergency Prep.' ),
		'Energy'                       => array(),
		'Engineering'                  => array(),
		'Entrepreneurship'             => array(),
		'Environmental Science'        => array( 'environment', 'Enviro. Science' ),
		'Exploration'                  => array(),
		'Family Life'                  => array( 1 ),
		'Farm Mechanics'               => array(),
		'Fingerprinting'               => array(),
		'Fire Safety'                  => array(),
		'First Aid'                    => array( 1 ),
		'Fish and Wildlife Management' => array( 0, 'Fish & Wildlife Mgmt.' ),
		'Fishing'                      => array(),
		'Fly Fishing'                  => array(),
		'Forestry'                     => array(),
		'Game Design'                  => array(),
		'Gardening'                    => array(),
		'Genealogy'                    => array(),
		'Geocaching'                   => array(),
		'Geology'                      => array(),
		'Golf'                         => array(),
		'Graphic Arts'                 => array(),
		'Health Care Professions'      => array( 0, 'Medicine' ),
		'Hiking'                       => array( 'fitness' ),
		'Home Repairs'                 => array(),
		'Horsemanship'                 => array(),
		'Indian Lore'                  => array(),
		'Insect Study'                 => array(),
		'Inventing'                    => array(),
		'Journalism'                   => array(),
		'Kayaking'                     => array(),
		'Landscape Architecture'       => array( 0, 'Landscape Arch.' ),
		'Law'                          => array(),
		'Leatherwork'                  => array(),
		'Lifesaving'                   => array( 'emergency' ),
		'Mammal Study'                 => array(),
		'Metalwork'                    => array(),
		'Mining in Society'            => array(),
		'Model Design and Building'    => array( 0, 'Model Design & Bldg.' ),
		'Motorboating'                 => array(),
		'Moviemaking'                  => array(),
		'Multisport'                   => array(),
		'Music'                        => array(),
		'Nature'                       => array(),
		'Nuclear Science'              => array(),
		'Oceanography'                 => array(),
		'Orienteering'                 => array(),
		'Painting'                     => array(),
		'Personal Fitness'             => array( 1, 'Pers. Fitness' ),
		'Personal Management'          => array( 1, 'Personal Mgmt.|Pers. Mgmt.' ),
		'Pets'                         => array(),
		'Photography'                  => array(),
		'Pioneering'                   => array(),
		'Plant Science'                => array(),
		'Plumbing'                     => array(),
		'Pottery'                      => array(),
		'Programming'                  => array(),
		'Public Health'                => array(),
		'Public Speaking'              => array(),
		'Pulp and Paper'               => array(),
		'Radio'                        => array(),
		'Railroading'                  => array(),
		'Reading'                      => array(),
		'Reptile and Amphibian Study'  => array(),
		'Rifle Shooting'               => array(),
		'Robotics'                     => array(),
		'Rowing'                       => array(),
		'Safety'                       => array(),
		'Salesmanship'                 => array(),
		'Scholarship'                  => array(),
		'Scouting Heritage'            => array( 0, 'Scout Heritage' ),
		'Scuba Diving'                 => array(),
		'Sculpture'                    => array(),
		'Search and Rescue'            => array(),
		'Shotgun Shooting'             => array(),
		'Signs, Signals, and Codes'    => array( 0, 'Signs Signals Codes' ),
		'Skating'                      => array(),
		'Small-Boat Sailing'           => array(),
		'Snow Sports'                  => array(),
		'Soil and Water Conservation'  => array( 0, 'Soil and Water Con.' ),
		'Space Exploration'            => array(),
		'Sports'                       => array(),
		'Stamp Collecting'             => array(),
		'Surveying'                    => array(),
		'Sustainability'               => array( 'environment' ),
		'Swimming'                     => array( 'fitness' ),
		'Textile'                      => array(),
		'Theater'                      => array(),
		'Traffic Safety'               => array(),
		'Truck Transportation'         => array( 0, 'Truck Trans.' ),
		'Veterinary Medicine'          => array(),
		'Water Sports'                 => array(),
		'Weather'                      => array(),
		'Welding'                      => array(),
		'Whitewater'                   => array(),
		'Wilderness Survival'          => array( 0, 'Wilderness Surv.' ),
		'Wood Carving'                 => array(),
		'Woodwork'                     => array(),
	);
	return apply_filters( 'trp_mbc_seed_list', $list );
}

/** Add the badges that aren't there yet. Badges already there are left as they are. */
function trp_mbc_seed() {
	global $wpdb;
	$t = trp_mbc_table( 'badges' );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
		return;
	}
	$have = array_flip( $wpdb->get_col( "SELECT slug FROM {$t}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$now  = current_time( 'mysql', true );
	foreach ( trp_mbc_seed_list() as $name => $b ) {
		$slug = sanitize_title( $name );
		if ( isset( $have[ $slug ] ) ) {
			continue;
		}
		$eagle = isset( $b[0] ) ? $b[0] : 0;
		$wpdb->insert(
			$t,
			array(
				'name'         => $name,
				'slug'         => $slug,
				'eagle'        => $eagle ? 1 : 0,
				'eagle_group'  => is_string( $eagle ) ? $eagle : null,
				'aliases'      => ! empty( $b[1] ) ? $b[1] : null,
				'discontinued' => ! empty( $b[2] ) ? 1 : 0,
				'created_at'   => $now,
			)
		);
	}
	trp_mbc_badges( true );
}

/**
 * Every badge, by name.
 *
 * @param bool $reset Read again.
 * @return array[] id => row (aliases as an array).
 */
function trp_mbc_badges( $reset = false ) {
	global $wpdb;
	static $cache = null;
	if ( null === $cache || $reset ) {
		$cache = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_mbc_table( 'badges' ) . ' ORDER BY name', ARRAY_A ) as $r ) {
			$r['aliases']             = '' === (string) $r['aliases'] ? array() : array_values( array_filter( array_map( 'trim', explode( '|', $r['aliases'] ) ), 'strlen' ) );
			$cache[ (int) $r['id'] ] = $r;
		}
	}
	return $cache;
}

/**
 * Add a badge.
 *
 * @param string $name Name.
 * @param array  $data Other fields.
 * @return int|WP_Error New ID.
 */
function trp_mbc_add_badge( $name, $data = array() ) {
	global $wpdb;
	$name = trim( preg_replace( '/\s+/', ' ', (string) $name ) );
	if ( '' === $name ) {
		return new WP_Error( 'mbc', __( 'Please give the badge a name.', 'troop_press' ) );
	}
	$slug = sanitize_title( $name );
	$t    = trp_mbc_table( 'badges' );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE slug = %s", $slug ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return new WP_Error( 'mbc', __( 'There is already a badge with that name.', 'troop_press' ) );
	}
	$ok = $wpdb->insert(
		$t,
		array(
			'name'         => mb_substr( $name, 0, 100 ),
			'slug'         => $slug,
			'eagle'        => ! empty( $data['eagle'] ) ? 1 : 0,
			'eagle_group'  => ! empty( $data['eagle_group'] ) ? $data['eagle_group'] : null,
			'aliases'      => ! empty( $data['aliases'] ) ? mb_substr( $data['aliases'], 0, 500 ) : null,
			'discontinued' => ! empty( $data['discontinued'] ) ? 1 : 0,
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	trp_mbc_badges( true );
	return $ok ? (int) $wpdb->insert_id : new WP_Error( 'mbc', __( 'The badge could not be saved.', 'troop_press' ) );
}

/**
 * Add another spelling to a badge (from the import's "this is…" choice).
 *
 * @param int    $badge_id Badge.
 * @param string $alias    Spelling.
 */
function trp_mbc_add_alias( $badge_id, $alias ) {
	global $wpdb;
	$badges = trp_mbc_badges();
	$alias  = trim( str_replace( '|', ' ', (string) $alias ) );
	if ( ! isset( $badges[ $badge_id ] ) || '' === $alias || trp_mbc_match_badge( $alias ) === (int) $badge_id ) {
		return;
	}
	$list   = $badges[ $badge_id ]['aliases'];
	$list[] = $alias;
	$wpdb->update( trp_mbc_table( 'badges' ), array( 'aliases' => mb_substr( implode( '|', $list ), 0, 500 ) ), array( 'id' => (int) $badge_id ) );
	trp_mbc_badges( true );
}

/* ----- Matching names ----- */

/** "Signs, Signals, & Codes" → "signs signals and codes". */
function trp_mbc_key( $s ) {
	$s = strtolower( remove_accents( (string) $s ) );
	$s = str_replace( '&', ' and ', $s );
	return trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
}

/** The words that count: "Cit. in Comm." → [cit, comm]. */
function trp_mbc_words( $s ) {
	return array_values( array_diff( explode( ' ', trp_mbc_key( $s ) ), array( '', 'in', 'the', 'and', 'of', 'a' ) ) );
}

/**
 * Which badge a name from a report means: the name or another spelling, or
 * else each word the start of the badge's word ("Truck Trans." → Truck
 * Transportation) when only one badge fits.
 *
 * @param string $name Name as written.
 * @return int Badge ID, 0 if none.
 */
function trp_mbc_match_badge( $name ) {
	$key = trp_mbc_key( $name );
	if ( '' === $key ) {
		return 0;
	}
	$badges = trp_mbc_badges();
	foreach ( $badges as $id => $b ) {
		if ( trp_mbc_key( $b['name'] ) === $key ) {
			return $id;
		}
		foreach ( $b['aliases'] as $a ) {
			if ( trp_mbc_key( $a ) === $key ) {
				return $id;
			}
		}
	}
	$typed = trp_mbc_words( $name );
	$found = array();
	foreach ( $badges as $id => $b ) {
		$words = trp_mbc_words( $b['name'] );
		if ( count( $words ) !== count( $typed ) ) {
			continue;
		}
		$fits = true;
		foreach ( $typed as $i => $w ) {
			if ( 0 !== strpos( $words[ $i ], $w ) ) {
				$fits = false;
				break;
			}
		}
		if ( $fits ) {
			$found[] = $id;
		}
	}
	return 1 === count( $found ) ? (int) $found[0] : 0;
}

/* ----- Icons ----- */

/**
 * A short label at a given length: "Camping" → Ca, Cam, Camp; "Coin
 * Collecting" → CC, CoC, CoiC.
 *
 * @param string $name  Badge name.
 * @param int    $level 0 = shortest.
 * @return string
 */
function trp_mbc_short_label( $name, $level ) {
	$words = trp_mbc_words( $name );
	if ( ! $words ) {
		return '?';
	}
	if ( 1 === count( $words ) ) {
		return ucfirst( substr( $words[0], 0, 2 + $level ) );
	}
	$rest = '';
	foreach ( array_slice( $words, 1, 2 ) as $w ) {
		$rest .= strtoupper( $w[0] );
	}
	return ucfirst( substr( $words[0], 0, 1 + $level ) ) . $rest;
}

/**
 * Each badge's label, as short as it can be while no two badges share one.
 *
 * @return array badge_id => label
 */
function trp_mbc_short_labels() {
	static $cache = array();
	$badges = trp_mbc_badges();
	$sig    = md5( implode( '|', wp_list_pluck( $badges, 'name' ) ) );
	if ( isset( $cache[ $sig ] ) ) {
		return $cache[ $sig ];
	}
	$out  = array();
	$left = array_keys( $badges );
	for ( $level = 0; $left && $level < 4; $level++ ) {
		$groups = array();
		foreach ( $left as $id ) {
			$groups[ strtolower( trp_mbc_short_label( $badges[ $id ]['name'], $level ) ) ][] = $id;
		}
		$taken = array_map( 'strtolower', $out );
		$left  = array();
		foreach ( $groups as $label => $ids ) {
			if ( ( 1 === count( $ids ) && ! in_array( $label, $taken, true ) ) || 3 === $level ) {
				foreach ( $ids as $id ) {
					$out[ $id ] = trp_mbc_short_label( $badges[ $id ]['name'], $level );
				}
				continue;
			}
			// One-word names that still clash after 3 letters ("Electricity",
			// "Electronics"): the first two letters and the first letter that differs.
			$single = 1 <= $level && 1 === count( trp_mbc_words( $badges[ $ids[0] ]['name'] ) );
			if ( $single ) {
				$words = array();
				foreach ( $ids as $id ) {
					$words[ $id ] = trp_mbc_words( $badges[ $id ]['name'] )[0];
				}
				foreach ( $words as $id => $w ) {
					$label = '';
					for ( $i = 2; $i < strlen( $w ) && '' === $label; $i++ ) {
						$unique = true;
						foreach ( $words as $other => $o ) {
							if ( $other !== $id && isset( $o[ $i ] ) && $o[ $i ] === $w[ $i ] ) {
								$unique = false;
								break;
							}
						}
						if ( $unique ) {
							$label = ucfirst( substr( $w, 0, 2 ) ) . $w[ $i ];
						}
					}
					$out[ $id ] = '' !== $label && ! in_array( strtolower( $label ), array_map( 'strtolower', $out ), true ) ? $label : ucfirst( substr( $w, 0, 4 ) );
				}
				continue;
			}
			$left = array_merge( $left, $ids );
		}
	}
	$cache[ $sig ] = $out;
	return $out;
}

/**
 * A badge's picture: the uploaded one, else a round badge with its initials,
 * a colour of its own, and a silver ring for Eagle-required badges.
 *
 * @param array $badge Badge row.
 * @param int   $size  Pixels.
 * @param array $opts  class (extra), title (hover text, default the name).
 * @return string HTML.
 */
function trp_mbc_icon( $badge, $size = 32, $opts = array() ) {
	$size  = (int) $size;
	$title = isset( $opts['title'] ) ? $opts['title'] : $badge['name'];
	$class = 'trp-mbc-ico' . ( (int) $badge['eagle'] ? ' is-eagle' : '' ) . ( ! empty( $opts['class'] ) ? ' ' . $opts['class'] : '' );
	if ( ! empty( $badge['icon_id'] ) ) {
		$src = wp_get_attachment_image_url( (int) $badge['icon_id'], array( $size * 2, $size * 2 ) );
		if ( $src ) {
			return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" width="' . $size . '" height="' . $size . '" alt="' . esc_attr( $badge['name'] ) . '" title="' . esc_attr( $title ) . '" loading="lazy">';
		}
	}
	$labels   = trp_mbc_short_labels();
	$initials = isset( $labels[ (int) $badge['id'] ] ) ? $labels[ (int) $badge['id'] ] : trp_mbc_short_label( $badge['name'], 0 );
	$colors   = array( '#1f6f8b', '#2e7d32', '#8e44ad', '#c0392b', '#d35400', '#16a085', '#2c3e8f', '#7b5e3b', '#a33b6b', '#3b6e3b', '#5d4c9e', '#b7791f' );
	$color  = $colors[ abs( crc32( (string) $badge['slug'] ) ) % count( $colors ) ];
	$ring   = (int) $badge['eagle'] ? '<circle cx="20" cy="20" r="18" fill="none" stroke="#c0c6cf" stroke-width="3"/><circle cx="20" cy="20" r="15.5" fill="none" stroke="#fff" stroke-width="1"/>' : '<circle cx="20" cy="20" r="18" fill="none" stroke="#fff" stroke-width="1.5" opacity=".6"/>';
	$fs     = array( 0, 15, 14, 12, 10 )[ min( 4, max( 1, strlen( $initials ) ) ) ];
	return '<span class="' . esc_attr( $class ) . '" title="' . esc_attr( $title ) . '" role="img" aria-label="' . esc_attr( $badge['name'] ) . '"><svg viewBox="0 0 40 40" width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false"><circle cx="20" cy="20" r="19.5" fill="' . esc_attr( $color ) . '"/>' . $ring . '<text x="20" y="24.5" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-weight="700" font-size="' . $fs . '" fill="#fff">' . esc_html( $initials ) . '</text></svg></span>';
}

/* ----- Counselors ----- */

/**
 * Every counselor, with roster fields, Safeguarding Youth and badges.
 *
 * @param array $args roster_id (one person).
 * @return array[] roster_id => row + name, status, bsa_id, ypt_expires, links[] (badge_id => link row).
 */
function trp_mbc_counselors( $args = array() ) {
	global $wpdb;
	$c     = trp_mbc_table( 'counselors' );
	$where = ! empty( $args['roster_id'] ) ? $wpdb->prepare( 'WHERE c.roster_id = %d', $args['roster_id'] ) : '';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and a prepared WHERE.
	$rows = $wpdb->get_results(
		"SELECT c.*, r.first_name, r.last_name, r.goes_by, r.suffix, r.status, r.bsa_id, r.member_type, y.ypt_expires
		FROM {$c} c
		JOIN {$wpdb->prefix}trp_roster r ON r.id = c.roster_id
		LEFT JOIN " . trp_ypt_sql() . " y ON y.bsa_id = r.bsa_id
		{$where}
		ORDER BY r.last_name, r.first_name",
		ARRAY_A
	);
	$out = array();
	foreach ( (array) $rows as $r ) {
		$r['name']                   = trp_mbc_person_name( $r );
		$r['links']                  = array();
		$out[ (int) $r['roster_id'] ] = $r;
	}
	if ( $out ) {
		$in = implode( ',', array_map( 'intval', array_keys( $out ) ) );
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_mbc_table( 'links' ) . " WHERE roster_id IN ({$in})", ARRAY_A ) as $l ) {
			$out[ (int) $l['roster_id'] ]['links'][ (int) $l['badge_id'] ] = $l;
		}
	}
	// phpcs:enable
	return $out;
}

/** "Pat Smith Jr." from roster fields (the name they go by first). */
function trp_mbc_person_name( $r ) {
	$first = ! empty( $r['goes_by'] ) ? $r['goes_by'] : $r['first_name'];
	return trim( $first . ' ' . $r['last_name'] . ( ! empty( $r['suffix'] ) ? ' ' . $r['suffix'] : '' ) );
}

/** True when the counselor's Safeguarding Youth is current today. */
function trp_mbc_syt_ok( $c ) {
	return ! empty( $c['ypt_expires'] ) && $c['ypt_expires'] >= current_time( 'Y-m-d' );
}

/** True when a badge link counts: still on the council's list (or added by hand), and not "not counseling". */
function trp_mbc_link_counts( $l ) {
	return ( (int) $l['on_latest'] || 'manual' === $l['source'] ) && '0' !== (string) $l['counseling'];
}

/** True when the counselor shows on the finder: shown, still on the list (or added by hand), active on the roster. */
function trp_mbc_counselor_shows( $c ) {
	// return (int) $c['listed'] && ( (int) $c['on_latest'] || 'manual' === $c['source'] ) && 'active' === $c['status'];
	// 0.4.53: and not if they answered the survey "not actively counseling".
	return (int) $c['listed'] && ( (int) $c['on_latest'] || 'manual' === $c['source'] ) && 'active' === $c['status'] && '0' !== (string) ( isset( $c['active'] ) ? $c['active'] : '' );
}

/**
 * Make someone a counselor (by hand), or leave them as they are.
 *
 * @param int    $roster_id Person.
 * @param string $source    import|manual.
 * @return bool
 */
function trp_mbc_ensure_counselor( $roster_id, $source = 'manual' ) {
	global $wpdb;
	$t = trp_mbc_table( 'counselors' );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT roster_id FROM {$t} WHERE roster_id = %d", $roster_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return true;
	}
	$now = current_time( 'mysql', true );
	return (bool) $wpdb->insert(
		$t,
		array(
			'roster_id'  => (int) $roster_id,
			'source'     => 'import' === $source ? 'import' : 'manual',
			'on_latest'  => 1,
			'last_seen'  => 'import' === $source ? current_time( 'Y-m-d' ) : null,
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
}

/**
 * Add a badge to a counselor, or mark it on the latest import again.
 *
 * @param int    $roster_id Person.
 * @param int    $badge_id  Badge.
 * @param string $source    import|manual.
 * @return string added|same|error
 */
function trp_mbc_link_add( $roster_id, $badge_id, $source = 'manual' ) {
	global $wpdb;
	$t   = trp_mbc_table( 'links' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE roster_id = %d AND badge_id = %d", $roster_id, $badge_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $row ) {
		$set = array();
		if ( 'import' === $source ) {
			if ( ! (int) $row['on_latest'] ) {
				$set['on_latest'] = 1;
			}
			if ( 'import' !== $row['source'] ) {
				$set['source'] = 'import'; // The council has it now.
			}
		}
		if ( $set ) {
			$wpdb->update( $t, $set, array( 'id' => (int) $row['id'] ) );
		}
		return 'same';
	}
	$ok = $wpdb->insert(
		$t,
		array(
			'roster_id' => (int) $roster_id,
			'badge_id'  => (int) $badge_id,
			'source'    => 'import' === $source ? 'import' : 'manual',
			'on_latest' => 1,
			'added_on'  => current_time( 'Y-m-d' ),
		)
	);
	return $ok ? 'added' : 'error';
}

/**
 * Counselors for each badge, counted the way the coverage table counts them.
 *
 * @param array|null $counselors From trp_mbc_counselors().
 * @return array badge_id => { ready, expired, inactive, not_counseling }
 */
function trp_mbc_coverage( $counselors = null ) {
	$counselors = null === $counselors ? trp_mbc_counselors() : $counselors;
	$out        = array();
	foreach ( trp_mbc_badges() as $id => $b ) {
		$out[ $id ] = array(
			'ready'          => array(),
			'expired'        => array(),
			'inactive'       => array(),
			'not_counseling' => array(),
		);
	}
	foreach ( $counselors as $rid => $c ) {
		foreach ( $c['links'] as $bid => $l ) {
			if ( ! isset( $out[ $bid ] ) || ! ( (int) $l['on_latest'] || 'manual' === $l['source'] ) ) {
				continue;
			}
			if ( '0' === (string) $l['counseling'] ) {
				$out[ $bid ]['not_counseling'][] = $rid;
			} elseif ( ! trp_mbc_counselor_shows( $c ) ) {
				$out[ $bid ]['inactive'][] = $rid;
			} elseif ( ! trp_mbc_syt_ok( $c ) ) {
				$out[ $bid ]['expired'][] = $rid;
			} else {
				$out[ $bid ]['ready'][] = $rid;
			}
		}
	}
	return $out;
}

/* ----- Settings ----- */

/** @return array cc (Advancement chair copy), intro (finder text), rate (contacts per scout per day), folder (badge pictures, under uploads). */
function trp_mbc_settings() {
	$s = get_option( 'trp_mbc_settings', array() );
	return wp_parse_args(
		is_array( $s ) ? $s : array(),
		array(
			'folder' => 'merit-badges',
			'cc'    => '',
			'intro' => __( 'Find a troop counselor for the badge you want to work on, then use Contact to send them a message. It goes to the counselor and to your unit email (you and your parents), so everyone can reply to set up a time.', 'troop_press' ),
			'rate'  => 5,
			'ts_site'   => '', // Cloudflare Turnstile keys (0.4.51).
			'ts_secret' => '',
		)
	);
}

/* ----- Cloudflare Turnstile on Contact (0.4.51) ----- */

/**
 * The Turnstile keys to use: ours (Merit Badges > Settings), else those of the
 * "Simple CAPTCHA Alternative with Cloudflare Turnstile" plugin when it is active.
 *
 * @return array|null site, secret, from (settings|plugin); null when there are none.
 */
function trp_mbc_turnstile_keys() {
	$s = trp_mbc_settings();
	if ( '' !== trim( (string) $s['ts_site'] ) && '' !== trim( (string) $s['ts_secret'] ) ) {
		return array( 'site' => trim( $s['ts_site'] ), 'secret' => trim( $s['ts_secret'] ), 'from' => 'settings' );
	}
	if ( function_exists( 'cfturnstile_check' ) ) {
		$site   = trim( (string) get_option( 'cfturnstile_key' ) );
		$secret = trim( (string) get_option( 'cfturnstile_secret' ) );
		if ( '' !== $site && '' !== $secret ) {
			return array( 'site' => $site, 'secret' => $secret, 'from' => 'plugin' );
		}
	}
	return null;
}

/**
 * Ask Cloudflare whether this Turnstile answer is good.
 *
 * @param string $response The widget's cf-turnstile-response.
 * @return string ok, missing (no answer), failed (Cloudflare said no) or error (Cloudflare not reached).
 */
function trp_mbc_turnstile_verify( $response ) {
	$keys = trp_mbc_turnstile_keys();
	if ( ! $keys ) {
		return 'ok';
	}
	$response = trim( (string) $response );
	if ( '' === $response || strlen( $response ) > 2048 ) {
		return 'missing';
	}
	$args = array(
		'secret'   => $keys['secret'],
		'response' => $response,
	);
	if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$args['remoteip'] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	$r = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array( 'timeout' => 10, 'body' => $args ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return 'error';
	}
	$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( ! is_array( $j ) ) {
		return 'error';
	}
	if ( empty( $j['success'] ) ) {
		return 'failed';
	}
	if ( ! empty( $j['action'] ) && 'trp_mbc_contact' !== $j['action'] ) {
		return 'failed'; // An answer made for another form.
	}
	return 'ok';
}

/**
 * Folder under uploads for badge pictures, e.g. "merit-badges".
 *
 * @param string|null $text Typed value to clean (null = the saved setting).
 * @return string
 */
function trp_mbc_icon_folder( $text = null ) {
	$text   = null === $text ? (string) trp_mbc_settings()['folder'] : (string) $text;
	$folder = preg_replace( '#/+#', '/', trim( preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $text ) ), '/' ) );
	return '' === $folder ? 'merit-badges' : $folder;
}

/**
 * Save a badge's picture into uploads/{folder}/, named after the badge
 * ("camping.png"), as a media attachment. The badge's previous picture is
 * deleted when it was one of these (in the folder, used by no other badge).
 *
 * @param int   $badge_id Badge.
 * @param array $file     Entry of $_FILES.
 * @return int|WP_Error Attachment ID.
 */
function trp_mbc_save_icon( $badge_id, $file ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$badges = trp_mbc_badges();
	if ( ! isset( $badges[ $badge_id ] ) ) {
		return new WP_Error( 'mbc', __( 'Badge not found.', 'troop_press' ) );
	}
	$b = $badges[ $badge_id ];
	if ( empty( $file['size'] ) || $file['size'] > 10 * MB_IN_BYTES ) {
		return new WP_Error( 'mbc', __( 'The picture must be smaller than 10 MB.', 'troop_press' ) );
	}
	$mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);
	// A pasted picture has no useful name: go by its content.
	$type = wp_check_filetype_and_ext( $file['tmp_name'], 'x.png', $mimes );
	$real = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $file['tmp_name'] ) : '';
	$exts = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);
	$mime = $real ? $real : ( $type['type'] ? $type['type'] : '' );
	if ( ! isset( $exts[ $mime ] ) ) {
		return new WP_Error( 'mbc', __( 'Please use a JPG, PNG, GIF or WebP picture.', 'troop_press' ) );
	}
	$old = (int) $b['icon_id'];

	$folder       = trp_mbc_icon_folder();
	$file['name'] = $b['slug'] . '.' . $exts[ $mime ];
	$file['type'] = $mime;
	$dir_filter   = function ( $dirs ) use ( $folder ) {
		$dirs['subdir'] = '/' . $folder;
		$dirs['path']   = $dirs['basedir'] . '/' . $folder;
		$dirs['url']    = $dirs['baseurl'] . '/' . $folder;
		return $dirs;
	};
	// Free the name first, so the new file is "camping.png", not "camping-1.png".
	if ( $old && trp_mbc_icon_is_ours( $old, $badge_id ) ) {
		$wpdb->update( trp_mbc_table( 'badges' ), array( 'icon_id' => null ), array( 'id' => (int) $badge_id ) );
		wp_delete_attachment( $old, true );
		$old = 0;
	}
	add_filter( 'upload_dir', $dir_filter );
	$up = wp_handle_upload(
		$file,
		array(
			'test_form' => false,
			'test_type' => false, // Checked above from the content.
			'mimes'     => $mimes,
			'action'    => 'trp_mbc_icon',
		)
	);
	if ( isset( $up['error'] ) ) {
		remove_filter( 'upload_dir', $dir_filter );
		return new WP_Error( 'mbc', $up['error'] );
	}
	$att = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			/* translators: %s: badge name */
			'post_title'     => sprintf( __( '%s merit badge', 'troop_press' ), $b['name'] ),
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $att ) || ! $att ) {
		remove_filter( 'upload_dir', $dir_filter );
		wp_delete_file( $up['file'] );
		return is_wp_error( $att ) ? $att : new WP_Error( 'mbc', __( 'The picture could not be saved.', 'troop_press' ) );
	}
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) ); // Badge pictures are small.
	remove_filter( 'upload_dir', $dir_filter );
	$wpdb->update( trp_mbc_table( 'badges' ), array( 'icon_id' => $att ), array( 'id' => (int) $badge_id ) );
	trp_mbc_badges( true );
	return (int) $att;
}

/**
 * Was this picture saved by trp_mbc_save_icon() (in the badge folder) and used by this badge only?
 *
 * @param int $att      Attachment.
 * @param int $badge_id Badge.
 * @return bool
 */
function trp_mbc_icon_is_ours( $att, $badge_id ) {
	global $wpdb;
	$path = (string) get_post_meta( $att, '_wp_attached_file', true );
	if ( 0 !== strpos( $path, trp_mbc_icon_folder() . '/' ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_mbc_table( 'badges' ) . ' WHERE icon_id = %d AND id <> %d LIMIT 1', $att, $badge_id ) );
}

/* ----- Email ----- */

/**
 * @param array $templates Templates.
 * @return array
 */
function trp_mbc_email_template( $templates ) {
	$templates['mbc_contact'] = array(
		'label'       => __( 'Merit badges: contact a counselor', 'troop_press' ),
		'description' => __( 'Sent when a scout uses Contact on the merit badge counselor page.', 'troop_press' ),
		'to'          => __( 'The counselor and the scout\'s unit email (the scout and their parents). Replies go to both. A copy goes to the address in Merit Badges > Settings, if there is one.', 'troop_press' ),
		'subject'     => __( '{badge} merit badge: {scout_name} would like to work with you', 'troop_press' ),
		'body'        => __( "Hello {counselor_first},\n\n{scout_name} would like to work on the {badge} merit badge with you as their counselor. This email went to you and to {scout_first}'s unit email, which reaches {scout_first} and their parents, so you can reply all to set up a time.\n\n{scout_first}'s message:\n\n{message}\n\nPlease remember Safeguarding Youth: another adult or a parent should be present or copied on every meeting, call and message.\n\nThank you,\n{unit}", 'troop_press' ),
		'tags'        => array(
			'counselor_name'  => __( 'The counselor\'s name', 'troop_press' ),
			'counselor_first' => __( 'The counselor\'s first name', 'troop_press' ),
			'scout_name'      => __( 'The scout\'s name', 'troop_press' ),
			'scout_first'     => __( 'The scout\'s first name', 'troop_press' ),
			'badge'           => __( 'The merit badge', 'troop_press' ),
			'message'         => __( 'What the scout typed', 'troop_press' ),
			'unit'            => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_mbc_email_template' );

/**
 * The counselor's email, from their roster contacts.
 *
 * @param int $roster_id Person.
 * @return string
 */
function trp_mbc_counselor_email( $roster_id ) {
	return function_exists( 'trp_er_email' ) ? trp_er_email( $roster_id ) : '';
}

/**
 * Where a scout's copy goes: their unit email, else every email on their record (theirs and their parents').
 *
 * @param array $scout Roster row.
 * @return string[]
 */
function trp_mbc_scout_emails( $scout ) {
	global $wpdb;
	$unit = function_exists( 'trp_scout_unit_email' ) ? trp_scout_unit_email( $scout ) : '';
	if ( $unit ) {
		return array( $unit );
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array_values( array_unique( array_filter( (array) $wpdb->get_col( $wpdb->prepare( "SELECT value FROM {$wpdb->prefix}trp_contacts WHERE roster_id = %d AND type = 'email'", $scout['id'] ) ), 'is_email' ) ) );
}

/**
 * The active scout with this name: first name (or the name they go by) and last name.
 *
 * @param string $typed Name as typed.
 * @return array|null Roster row, or null when none or more than one.
 */
function trp_mbc_find_scout( $typed ) {
	$found = trp_mbc_find_scouts( $typed );
	return 1 === count( $found ) ? reset( $found ) : null;
}

/**
 * Every active scout with this name (0.4.51: so a failed try can say "none" or "more than one").
 *
 * @param string $typed Name as typed.
 * @return array Roster rows by ID.
 */
function trp_mbc_find_scouts( $typed ) {
	global $wpdb;
	$key = trp_mbc_key( preg_replace( '/\b(jr|sr|ii|iii|iv)\b\.?/i', '', (string) $typed ) );
	if ( '' === $key || false === strpos( $key, ' ' ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows  = $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, suffix FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND status = 'active'", ARRAY_A );
	$found = array();
	foreach ( (array) $rows as $r ) {
		foreach ( array( $r['first_name'], $r['goes_by'] ) as $first ) {
			if ( '' !== (string) $first && trp_mbc_key( $first . ' ' . $r['last_name'] ) === $key ) {
				$found[ (int) $r['id'] ] = $r;
			}
		}
	}
	return $found;
}

/**
 * Log a Contact try that did not send (0.4.51), so leaders can see names that weren't found.
 *
 * @param string $status       no_match, two_match or no_email.
 * @param int    $scout_id     Scout when found, else 0.
 * @param int    $counselor_id Counselor.
 * @param int    $badge_id     Badge.
 * @param string $typed        Name as typed.
 * @param string $message      Their message.
 */
function trp_mbc_log_try( $status, $scout_id, $counselor_id, $badge_id, $typed, $message ) {
	global $wpdb;
	$wpdb->insert(
		trp_mbc_table( 'contacts' ),
		array(
			'scout_id'     => (int) $scout_id,
			'counselor_id' => (int) $counselor_id,
			'badge_id'     => (int) $badge_id,
			'message'      => $message,
			'ok'           => 0,
			'status'       => $status,
			'typed_name'   => mb_substr( (string) $typed, 0, 100 ),
			'sent_at'      => current_time( 'mysql', true ),
		)
	);
}

/* ----- The finder page ----- */

/** A token the page gives its forms, good for a week: proof the page was opened (it may be password-protected). */
function trp_mbc_token( $days_ago = 0 ) {
	$day = (int) floor( time() / DAY_IN_SECONDS ) - (int) $days_ago;
	return substr( hash_hmac( 'sha256', 'trp_mbc_finder|' . $day, wp_salt( 'nonce' ) ), 0, 24 );
}

/** @return bool */
function trp_mbc_token_ok( $token ) {
	for ( $i = 0; $i < 7; $i++ ) {
		if ( hash_equals( trp_mbc_token( $i ), (string) $token ) ) {
			return true;
		}
	}
	return false;
}

/**
 * [trp_mbc_finder]: the merit badge counselor page for scouts.
 *
 * @param array $atts empty: show (default) or hide the list of badges with no troop counselor.
 * @return string
 */
function trp_mbc_finder_shortcode( $atts ) {
	$atts       = shortcode_atts( array( 'empty' => 'show' ), $atts, 'trp_mbc_finder' );
	$badges     = trp_mbc_badges();
	$counselors = trp_mbc_counselors();
	$settings   = trp_mbc_settings();
	$by_badge   = array();
	foreach ( $counselors as $rid => $c ) {
		if ( ! trp_mbc_counselor_shows( $c ) ) {
			continue;
		}
		$ok    = trp_mbc_syt_ok( $c );
		$email = $ok && '' !== trp_mbc_counselor_email( $rid );
		foreach ( $c['links'] as $bid => $l ) {
			if ( isset( $badges[ $bid ] ) && trp_mbc_link_counts( $l ) ) {
				$by_badge[ $bid ][] = array(
					'id'    => $rid,
					'name'  => $c['name'],
					'note'  => (string) $c['public_note'],
					'ok'    => $ok,
					'email' => $email,
				);
			}
		}
	}
	$token = trp_mbc_token();
	$ts    = trp_mbc_turnstile_keys(); // 0.4.51.
	ob_start();
	?>
	<div class="trp-mbcf" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-token="<?php echo esc_attr( $token ); ?>"<?php if ( $ts ) : ?> data-turnstile="<?php echo esc_attr( $ts['site'] ); ?>"<?php endif; ?>>
		<?php if ( '' !== trim( $settings['intro'] ) ) : ?>
			<p class="trp-mbcf-intro"><?php echo esc_html( $settings['intro'] ); ?></p>
		<?php endif; ?>
		<?php /* Before 0.4.53: a plain paragraph with the label, the box and the Eagle checkbox. */ ?>
		<div class="trp-mbcf-search" role="search">
			<label for="trp-mbcf-q" class="trp-mbcf-slabel"><?php esc_html_e( 'Find a badge or counselor', 'troop_press' ); ?></label>
			<div class="trp-mbcf-sbox">
				<svg class="trp-mbcf-sicon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M15.5 15.5 21 21" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
				<input type="search" id="trp-mbcf-q" autocomplete="off" placeholder="<?php esc_attr_e( 'Type a badge or counselor, e.g. Camping', 'troop_press' ); ?>">
			</div>
			<label class="trp-mbcf-eagle"><input type="checkbox" id="trp-mbcf-eagle"> <?php esc_html_e( 'Eagle-required only', 'troop_press' ); ?></label>
		</div>
		<p class="trp-mbcf-none" hidden><?php esc_html_e( 'No badges match your search.', 'troop_press' ); ?></p>
		<div class="trp-mbcf-list">
		<?php foreach ( $badges as $bid => $b ) : ?>
			<?php
			if ( empty( $by_badge[ $bid ] ) ) {
				continue;
			}
			$people = $by_badge[ $bid ];
			usort(
				$people,
				function ( $x, $y ) {
					return ( $y['ok'] <=> $x['ok'] ) ?: strcasecmp( $x['name'], $y['name'] );
				}
			);
			$search = trp_mbc_key( $b['name'] . ' ' . implode( ' ', wp_list_pluck( $people, 'name' ) ) );
			?>
			<section class="trp-mbcf-badge" data-search="<?php echo esc_attr( $search ); ?>" data-eagle="<?php echo (int) $b['eagle']; ?>">
				<h3><?php echo trp_mbc_icon( $b, 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?>
					<span><?php echo esc_html( $b['name'] ); ?><?php if ( (int) $b['eagle'] ) : ?> <small class="trp-mbcf-tag"><?php esc_html_e( 'Eagle-required', 'troop_press' ); ?></small><?php endif; ?></span></h3>
				<ul>
				<?php foreach ( $people as $p ) : ?>
					<li class="<?php echo $p['ok'] ? '' : 'is-off'; ?>">
						<span class="trp-mbcf-name"><?php echo esc_html( $p['name'] ); ?></span>
						<?php if ( '' !== $p['note'] ) : ?>
							<span class="trp-mbcf-note"><?php echo esc_html( $p['note'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! $p['ok'] ) : ?>
							<span class="trp-mbcf-off"><?php esc_html_e( 'Not available right now', 'troop_press' ); ?></span>
						<?php elseif ( $p['email'] ) : ?>
							<button type="button" class="trp-mbcf-contact" data-counselor="<?php echo (int) $p['id']; ?>" data-badge="<?php echo (int) $bid; ?>" data-label="<?php echo esc_attr( $p['name'] . ' · ' . $b['name'] ); ?>"><?php esc_html_e( 'Contact', 'troop_press' ); ?></button>
						<?php else : ?>
							<span class="trp-mbcf-off"><?php esc_html_e( 'Ask a leader to put you in touch', 'troop_press' ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
		</div>
		<?php
		$missing = array();
		foreach ( $badges as $bid => $b ) {
			if ( empty( $by_badge[ $bid ] ) && ! (int) $b['discontinued'] ) {
				$missing[] = $b;
			}
		}
		?>
		<?php if ( $missing && 'hide' !== $atts['empty'] ) : ?>
			<details class="trp-mbcf-missing">
				<summary><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d badge has no troop counselor yet', '%d badges have no troop counselor yet', count( $missing ), 'troop_press' ), count( $missing ) ) ); ?></summary>
				<p><?php esc_html_e( 'Ask the Advancement Chair or your Scoutmaster to help you find a counselor for these.', 'troop_press' ); ?></p>
				<ul>
				<?php foreach ( $missing as $b ) : ?>
					<li data-search="<?php echo esc_attr( trp_mbc_key( $b['name'] ) ); ?>" data-eagle="<?php echo (int) $b['eagle']; ?>"><?php echo esc_html( $b['name'] ); ?></li>
				<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>

		<dialog class="trp-mbcf-dialog" aria-labelledby="trp-mbcf-dtitle">
			<form method="dialog" class="trp-mbcf-form" novalidate>
				<h3 id="trp-mbcf-dtitle"><?php esc_html_e( 'Contact a counselor', 'troop_press' ); ?></h3>
				<p class="trp-mbcf-who"></p>
				<p><label for="trp-mbcf-sname"><?php esc_html_e( 'Your first and last name', 'troop_press' ); ?></label>
					<input type="text" id="trp-mbcf-sname" name="scout" maxlength="100" autocomplete="name" required></p>
				<p><label for="trp-mbcf-msg"><?php esc_html_e( 'Your message', 'troop_press' ); ?></label>
					<textarea id="trp-mbcf-msg" name="message" rows="6" maxlength="2000" required placeholder="<?php esc_attr_e( 'Say hello, which requirements you have done, and when you are free.', 'troop_press' ); ?>"></textarea></p>
				<p class="trp-mbcf-hp" aria-hidden="true"><label><?php esc_html_e( 'Leave this empty', 'troop_press' ); ?> <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
				<?php if ( $ts ) : ?>
					<div class="trp-mbcf-ts"></div>
				<?php endif; ?>
				<p class="trp-mbcf-small"><?php esc_html_e( 'This sends one email to the counselor and to your unit email (you and your parents). Replies go to everyone.', 'troop_press' ); ?></p>
				<p class="trp-mbcf-result" role="status" aria-live="polite"></p>
				<p class="trp-mbcf-buttons">
					<button type="submit" class="trp-mbcf-send" value="send"><?php esc_html_e( 'Send', 'troop_press' ); ?></button>
					<button type="button" class="trp-mbcf-close"><?php esc_html_e( 'Close', 'troop_press' ); ?></button>
				</p>
			</form>
		</dialog>
	</div>
	<?php
	trp_mbc_finder_assets();
	return ob_get_clean();
}
add_shortcode( 'trp_mbc_finder', 'trp_mbc_finder_shortcode' );

/** The finder page's styles and script (once). */
function trp_mbc_finder_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	trp_mbc_finder_assets_html();
}

/** The styles and script themselves. */
function trp_mbc_finder_assets_html() {
	?>
	<style>
	.trp-mbcf{--mbc-line:#dcdfe3;--mbc-muted:#6b7280}
	/* 0.4.53: the search stands out (themes style inputs heavily, so the key bits win). */
	.trp-mbcf-search{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;margin:0 0 16px;padding:16px 18px;background:#eef4fb;border:1px solid #c9d9ee;border-left:5px solid #2c5aa0;border-radius:10px}
	.trp-mbcf-slabel{flex:1 1 100%;margin:0!important;font-weight:700;font-size:1.1em;color:#1d3f73}
	.trp-mbcf-sbox{position:relative;flex:1 1 260px;min-width:0}
	.trp-mbcf-sicon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#2c5aa0;pointer-events:none}
	.trp-mbcf .trp-mbcf-sbox input[type=search]{display:block;width:100%!important;max-width:none!important;box-sizing:border-box!important;height:auto!important;margin:0!important;padding:13px 14px 13px 46px!important;font-size:18px!important;line-height:1.3!important;color:#17202b!important;background:#fff!important;border:2px solid #2c5aa0!important;border-radius:8px!important;box-shadow:0 1px 3px rgba(20,40,80,.12)!important;outline:none}
	.trp-mbcf .trp-mbcf-sbox input[type=search]::placeholder{color:#6b7a8c;opacity:1}
	.trp-mbcf .trp-mbcf-sbox input[type=search]:focus{border-color:#1d3f73!important;box-shadow:0 0 0 4px rgba(44,90,160,.25)!important}
	.trp-mbcf-eagle{white-space:nowrap;font-weight:600;color:#1d3f73;cursor:pointer}
	.trp-mbcf-eagle input{width:18px;height:18px;vertical-align:-3px;margin:0 4px 0 0}
	.trp-mbcf-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(280px,100%),1fr));gap:14px;margin:14px 0}
	.trp-mbcf-badge{border:1px solid var(--mbc-line);border-radius:10px;padding:12px 14px;background:#fff}
	.trp-mbcf-badge h3{display:flex;gap:10px;align-items:center;margin:0 0 8px;font-size:1.05em;line-height:1.25}
	.trp-mbcf-tag{display:inline-block;font-size:.75em;font-weight:600;color:#55606e;background:#eef0f3;border-radius:999px;padding:1px 8px;margin-left:2px}
	/* Themes style lists and buttons heavily: these win over them. */
	.trp-mbcf .trp-mbcf-badge ul{list-style:none!important;margin:0!important;padding:0!important}
	.trp-mbcf .trp-mbcf-badge li{display:grid!important;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:2px 10px;margin:0!important;padding:8px 0!important;border-top:1px solid #eef0f3;list-style:none!important;line-height:1.3}
	.trp-mbcf .trp-mbcf-badge li::before,.trp-mbcf .trp-mbcf-badge li::marker{content:none!important}
	.trp-mbcf-name{font-weight:600;min-width:0;overflow-wrap:anywhere}
	.trp-mbcf-note{grid-column:1/-1;grid-row:2;font-size:.88em;color:var(--mbc-muted)}
	.trp-mbcf-badge li.is-off{opacity:.55}
	.trp-mbcf-badge li.is-off .trp-mbcf-name{font-weight:400}
	.trp-mbcf-off{font-size:.82em;color:var(--mbc-muted);text-align:right;max-width:8.5em;line-height:1.2}
	.trp-mbcf button.trp-mbcf-contact,.trp-mbcf button.trp-mbcf-send,.trp-mbcf button.trp-mbcf-close{cursor:pointer;display:inline-block;width:auto!important;min-width:0!important;min-height:0!important;height:auto!important;margin:0!important;border-radius:6px!important;padding:5px 12px!important;font:600 13px/1.2 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;box-shadow:none!important;border:1px solid #2c5aa0!important;background:#2c5aa0!important;color:#fff!important;white-space:nowrap}
	.trp-mbcf button.trp-mbcf-contact:hover,.trp-mbcf button.trp-mbcf-send:hover{background:#234a85!important;border-color:#234a85!important}
	.trp-mbcf button.trp-mbcf-close{background:#fff!important;color:#2c5aa0!important}
	.trp-mbcf-missing{margin-top:10px}
	.trp-mbcf-missing ul{columns:2 220px;margin:6px 0 0 1.2em}
	.trp-mbc-ico{display:inline-flex;flex:none;line-height:0;border-radius:50%}
	img.trp-mbc-ico{object-fit:cover}
	.trp-mbcf-dialog{border:0;border-radius:12px;padding:0;width:min(520px,94vw);box-shadow:0 10px 40px rgba(0,0,0,.25)}
	.trp-mbcf-dialog::backdrop{background:rgba(0,0,0,.45)}
	.trp-mbcf-form{padding:18px 20px}
	.trp-mbcf-form h3{margin-top:0}
	.trp-mbcf-form label{display:block;font-weight:600;margin-bottom:4px}
	.trp-mbcf-form input[type=text],.trp-mbcf-form textarea{width:100%;box-sizing:border-box;padding:8px;font-size:16px}
	.trp-mbcf-who{font-weight:600}
	.trp-mbcf-small{font-size:.85em;color:var(--mbc-muted)}
	.trp-mbcf-hp{position:absolute!important;left:-9999px!important;height:1px;overflow:hidden}
	.trp-mbcf-result.is-error{color:#b32d2e}.trp-mbcf-result.is-ok{color:#1e7e34;font-weight:600}
	.trp-mbcf-buttons{display:flex;gap:8px}
	.trp-mbcf-ts{margin:6px 0 0;min-height:65px}
	</style>
	<script>
	(function(){
		var root=document.querySelector('.trp-mbcf');if(!root){return;}
		var q=root.querySelector('#trp-mbcf-q'),eg=root.querySelector('#trp-mbcf-eagle'),none=root.querySelector('.trp-mbcf-none');
		function key(s){return (s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/&/g,' and ').replace(/[^a-z0-9]+/g,' ').trim();}
		function filter(){
			var words=key(q.value).split(' ').filter(Boolean),only=eg.checked,shown=0;
			root.querySelectorAll('[data-search]').forEach(function(el){
				var s=' '+el.getAttribute('data-search'),ok=(!only||el.getAttribute('data-eagle')==='1')&&words.every(function(w){return s.indexOf(' '+w)>-1;});
				el.hidden=!ok;if(ok&&el.classList.contains('trp-mbcf-badge')){shown++;}
			});
			none.hidden=shown>0||!(words.length||only);
		}
		q.addEventListener('input',filter);eg.addEventListener('change',filter);
		var dlg=root.querySelector('.trp-mbcf-dialog'),form=dlg.querySelector('form'),res=form.querySelector('.trp-mbcf-result'),send=form.querySelector('.trp-mbcf-send'),cur=null;
		/* Cloudflare Turnstile (0.4.51): loaded the first time Contact opens; each answer works once, so it resets after every try. */
		var tsKey=root.getAttribute('data-turnstile'),tsBox=form.querySelector('.trp-mbcf-ts'),tsId=null,tsLoading=false;
		function tsRender(){if(tsId===null&&window.turnstile&&tsBox){tsId=window.turnstile.render(tsBox,{sitekey:tsKey,action:'trp_mbc_contact'});}}
		function tsStart(){
			if(!tsKey||!tsBox){return;}
			if(window.turnstile){tsRender();return;}
			if(tsLoading){return;}tsLoading=true;
			window.trpMbcTsReady=tsRender;
			var s=document.createElement('script');s.src='https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=trpMbcTsReady';s.async=true;s.defer=true;
			s.onerror=function(){tsLoading=false;res.className='trp-mbcf-result is-error';res.textContent=<?php echo wp_json_encode( __( 'The "verify you are human" check could not load. Please reload the page and try again.', 'troop_press' ) ); ?>;};
			document.head.appendChild(s);
		}
		function tsAnswer(){return tsId!==null&&window.turnstile?(window.turnstile.getResponse(tsId)||''):'';}
		function tsReset(){if(tsId!==null&&window.turnstile){window.turnstile.reset(tsId);}}
		root.addEventListener('click',function(e){
			var b=e.target.closest('.trp-mbcf-contact');if(!b){return;}
			cur=b;form.querySelector('.trp-mbcf-who').textContent=b.getAttribute('data-label');
			res.textContent='';res.className='trp-mbcf-result';send.disabled=false;send.hidden=false;
			form.message.value='';
			if(dlg.showModal){dlg.showModal();}else{dlg.setAttribute('open','');}
			tsStart();
			form.scout.focus();
		});
		form.querySelector('.trp-mbcf-close').addEventListener('click',function(){dlg.close?dlg.close():dlg.removeAttribute('open');});
		form.addEventListener('submit',function(e){
			e.preventDefault();if(!cur||send.disabled){return;}
			if(!form.scout.value.trim()||!form.message.value.trim()){res.className='trp-mbcf-result is-error';res.textContent=<?php echo wp_json_encode( __( 'Please type your name and a message.', 'troop_press' ) ); ?>;return;}
			var fd=new FormData();fd.append('action','trp_mbc_contact');fd.append('token',root.getAttribute('data-token'));
			fd.append('counselor',cur.getAttribute('data-counselor'));fd.append('badge',cur.getAttribute('data-badge'));
			fd.append('scout',form.scout.value);fd.append('message',form.message.value);fd.append('website',form.website.value);
			if(tsKey){var ta=tsAnswer();if(!ta){res.className='trp-mbcf-result is-error';res.textContent=<?php echo wp_json_encode( __( 'Please complete the "verify you are human" check above, then send again.', 'troop_press' ) ); ?>;return;}fd.append('cf-turnstile-response',ta);}
			send.disabled=true;res.className='trp-mbcf-result';res.textContent=<?php echo wp_json_encode( __( 'Sending…', 'troop_press' ) ); ?>;
			fetch(root.getAttribute('data-ajax'),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
				var m=j&&j.data&&j.data.message?j.data.message:'';tsReset();
				if(j&&j.success){res.className='trp-mbcf-result is-ok';res.textContent=m;send.hidden=true;}
				else{res.className='trp-mbcf-result is-error';res.textContent=m||<?php echo wp_json_encode( __( 'Sorry, that didn\'t work. Please try again.', 'troop_press' ) ); ?>;send.disabled=false;}
			}).catch(function(){tsReset();res.className='trp-mbcf-result is-error';res.textContent=<?php echo wp_json_encode( __( 'Sorry, that didn\'t work. Please try again.', 'troop_press' ) ); ?>;send.disabled=false;});
		});
	})();
	</script>
	<?php
}

/**
 * Contact (admin-ajax trp_mbc_contact). No nonce, as the page may be cached;
 * the page's token, a honeypot and a limit per visitor and per scout instead.
 */
function trp_mbc_ajax_contact() {
	global $wpdb;
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$post = function ( $k ) {
		return isset( $_POST[ $k ] ) ? wp_unslash( (string) $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by each use.
	};
	if ( '' !== trim( $post( 'website' ) ) ) {
		wp_send_json_success( array( 'message' => __( 'Sent. Check your unit email for the counselor\'s reply.', 'troop_press' ) ) ); // Honeypot: look the same, send nothing.
	}
	if ( ! trp_mbc_token_ok( sanitize_text_field( $post( 'token' ) ) ) ) {
		wp_send_json_error( array( 'message' => __( 'This page is out of date. Please reload it and try again.', 'troop_press' ) ) );
	}
	$counselor_id = absint( $post( 'counselor' ) );
	$badge_id     = absint( $post( 'badge' ) );
	$typed        = sanitize_text_field( $post( 'scout' ) );
	$message      = trim( sanitize_textarea_field( $post( 'message' ) ) );
	// phpcs:enable
	if ( '' === $typed || '' === $message ) {
		wp_send_json_error( array( 'message' => __( 'Please type your name and a message.', 'troop_press' ) ) );
	}
	$message = mb_substr( $message, 0, 2000 );

	$ip_key = 'trp_mbc_ip_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	$tries  = (int) get_transient( $ip_key );
	if ( $tries >= 10 ) {
		wp_send_json_error( array( 'message' => __( 'Too many messages from here for now. Please try again later.', 'troop_press' ) ) );
	}
	set_transient( $ip_key, $tries + 1, HOUR_IN_SECONDS );

	$ts = trp_mbc_turnstile_verify( $post( 'cf-turnstile-response' ) ); // 0.4.51. phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( 'error' === $ts ) {
		wp_send_json_error( array( 'message' => __( 'We couldn\'t check the "verify you are human" box just now. Please try again in a minute.', 'troop_press' ) ) );
	} elseif ( 'ok' !== $ts ) {
		wp_send_json_error( array( 'message' => __( 'Please complete the "verify you are human" check above, then send again.', 'troop_press' ) ) );
	}

	$all = trp_mbc_counselors( array( 'roster_id' => $counselor_id ) );
	$c   = isset( $all[ $counselor_id ] ) ? $all[ $counselor_id ] : null;
	$b   = trp_mbc_badges();
	$b   = isset( $b[ $badge_id ] ) ? $b[ $badge_id ] : null;
	if ( ! $c || ! $b || ! trp_mbc_counselor_shows( $c ) || empty( $c['links'][ $badge_id ] ) || ! trp_mbc_link_counts( $c['links'][ $badge_id ] ) || ! trp_mbc_syt_ok( $c ) ) {
		wp_send_json_error( array( 'message' => __( 'This counselor can\'t be contacted here right now. Please ask a leader.', 'troop_press' ) ) );
	}
	$to = trp_mbc_counselor_email( $counselor_id );
	if ( '' === $to ) {
		wp_send_json_error( array( 'message' => __( 'This counselor can\'t be contacted here right now. Please ask a leader.', 'troop_press' ) ) );
	}

	$scouts = trp_mbc_find_scouts( $typed );
	$scout  = 1 === count( $scouts ) ? reset( $scouts ) : null;
	if ( ! $scout ) {
		trp_mbc_log_try( $scouts ? 'two_match' : 'no_match', 0, $counselor_id, $badge_id, $typed, $message ); // 0.4.51.
		wp_send_json_error( array( 'message' => __( 'We couldn\'t find that name on the troop roster. Use your first and last name as the troop has them, or ask a leader.', 'troop_press' ) ) );
	}
	$scout_to = trp_mbc_scout_emails( $scout );
	if ( ! $scout_to ) {
		trp_mbc_log_try( 'no_email', $scout['id'], $counselor_id, $badge_id, $typed, $message ); // 0.4.51.
		wp_send_json_error( array( 'message' => __( 'We don\'t have an email address for you yet. Please ask a leader to put you in touch.', 'troop_press' ) ) );
	}
	$settings = trp_mbc_settings();
	$t        = trp_mbc_table( 'contacts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$recent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE scout_id = %d AND status IN ('sent','failed') AND sent_at > %s", $scout['id'], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	if ( $recent >= max( 1, (int) $settings['rate'] ) ) {
		wp_send_json_error( array( 'message' => __( 'You have sent several messages today already. Please wait for replies, or try again tomorrow.', 'troop_press' ) ) );
	}

	$scout_name = trp_mbc_person_name( $scout );
	$c_first    = ! empty( $c['goes_by'] ) ? $c['goes_by'] : $c['first_name'];
	$s_first    = ! empty( $scout['goes_by'] ) ? $scout['goes_by'] : $scout['first_name'];
	$clean      = function ( $s ) {
		return trim( str_replace( array( '"', ',', '<', '>', "\r", "\n" ), ' ', (string) $s ) );
	};
	$reply = array( $clean( $c['name'] ) . ' <' . $to . '>' );
	foreach ( $scout_to as $e ) {
		$reply[] = $clean( $scout_name ) . ' <' . $e . '>';
	}
	$ok = trp_email_send(
		'mbc_contact',
		array_merge( array( $to ), $scout_to ),
		array(
			'counselor_name'  => $c['name'],
			'counselor_first' => $c_first,
			'scout_name'      => $scout_name,
			'scout_first'     => $s_first,
			'badge'           => $b['name'],
			'message'         => $message,
			'unit'            => trp_unit_name(),
		),
		(int) $scout['id'],
		null,
		array(
			'reply_to' => implode( ', ', $reply ),
			'cc'       => is_email( $settings['cc'] ) ? array( $settings['cc'] ) : array(),
		)
	);
	$wpdb->insert(
		$t,
		array(
			'scout_id'     => (int) $scout['id'],
			'counselor_id' => $counselor_id,
			'badge_id'     => $badge_id,
			'message'      => $message,
			'ok'           => $ok ? 1 : 0,
			'status'       => $ok ? 'sent' : 'failed',
			'typed_name'   => mb_substr( $typed, 0, 100 ),
			'sent_at'      => current_time( 'mysql', true ),
		)
	);
	if ( ! $ok ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, the email could not be sent. Please try again later, or ask a leader.', 'troop_press' ) ) );
	}
	/* translators: %s: counselor's name */
	wp_send_json_success( array( 'message' => sprintf( __( 'Sent. %s and your unit email have it, so watch for a reply.', 'troop_press' ), $c['name'] ) ) );
}
add_action( 'wp_ajax_trp_mbc_contact', 'trp_mbc_ajax_contact' );
add_action( 'wp_ajax_nopriv_trp_mbc_contact', 'trp_mbc_ajax_contact' );

/* ----- Roster merge ----- */

/**
 * Two roster records become one: keep the counselor record of $keep (else $drop's), and every badge.
 *
 * @param int      $keep Kept roster ID.
 * @param int      $drop Removed roster ID.
 * @param callable $run  Records the query result.
 */
function trp_mbc_merge( $keep, $drop, $run ) {
	global $wpdb;
	$c = trp_mbc_table( 'counselors' );
	$l = trp_mbc_table( 'links' );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $c ) ) ) {
		return;
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT roster_id FROM {$c} WHERE roster_id = %d", $keep ) ) ) {
		$run( $wpdb->delete( $c, array( 'roster_id' => $drop ) ) );
	} else {
		$run( $wpdb->update( $c, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	}
	$run( $wpdb->query( $wpdb->prepare( "DELETE d FROM {$l} d JOIN {$l} k ON k.badge_id = d.badge_id AND k.roster_id = %d WHERE d.roster_id = %d", $keep, $drop ) ) );
	// phpcs:enable
	$run( $wpdb->update( $l, array( 'roster_id' => $keep ), array( 'roster_id' => $drop ) ) );
	$t = trp_mbc_table( 'contacts' );
	$run( $wpdb->update( $t, array( 'scout_id' => $keep ), array( 'scout_id' => $drop ) ) );
	$run( $wpdb->update( $t, array( 'counselor_id' => $keep ), array( 'counselor_id' => $drop ) ) );
}
