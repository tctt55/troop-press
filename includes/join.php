<?php
/**
 * Join page (1.26.0): a landing page for families thinking about joining,
 * shown with [trp_join] (modules/join/join.php).
 *
 * - Wording is stored in the trp_join option and edited on TroopPress >
 *   Join Page (admin/join.php), by positions with the "Join page" permission.
 * - Dates come from TroopPress Events: upcoming events of the chosen types.
 * - The birthday check works out a plan here, on the server, so the page and
 *   the "Email me this plan" email always agree. Nothing typed in the
 *   birthday check is stored; an emailed plan stores the parent's email, the
 *   path, the join date and the grade (never the birthday) in trp_join_plans.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_join_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_join_plans';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_join_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_join_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL,
  path varchar(20) NOT NULL DEFAULT '',
  kind varchar(10) NOT NULL DEFAULT 'plan',
  grade tinyint(3) unsigned DEFAULT NULL,
  join_date date DEFAULT NULL,
  ok tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY email (email)
) {$charset};"
	);
}

function trp_join_register_area() {
	trp_register_access_area( 'join', __( 'Join page', 'troop_press' ), __( 'Join page wording and the plans families emailed themselves', 'troop_press' ), 80 );
}
add_action( 'init', 'trp_join_register_area', 1 );

/* ----- Content ----- */

/**
 * The four ways in.
 *
 * @return string[] key => label
 */
function trp_join_path_keys() {
	return array(
		'cross'    => __( 'Crossing over', 'troop_press' ),
		'new'      => __( 'New to Scouting', 'troop_press' ),
		'soon'     => __( 'Almost old enough', 'troop_press' ),
		'transfer' => __( 'Transferring', 'troop_press' ),
	);
}

/**
 * Default wording. {unit} is replaced with the unit name.
 *
 * @return array
 */
function trp_join_defaults() {
	$cub_faq = implode(
		"\n",
		array(
			'What’s different about the troop compared to Cub Scouts? | Joining {unit} is the next step in your Scouting adventure! While Cub Scouts is largely guided by parents and adult leaders, Scouts BSA is designed to be scout-led. That means scouts take on more responsibility, make decisions, plan activities, and learn by doing. You’ll have opportunities to develop independence, confidence, teamwork, and leadership skills while having a lot of fun along the way.',
			'Will I have opportunities to become a leader, even as a younger scout? | Absolutely! Leadership isn’t something you have to wait years to experience. Our troop gives younger scouts the chance to take an active role in their patrols, help organize activities, and make a difference. As scouts grow, new positions of responsibility open up: a scout might become a Den Chief and support Pack 55, and later be elected by fellow scouts to be a Patrol Leader (around 8th or 9th grade).',
			'What kinds of camping trips and adventures will we go on? | {unit} has monthly weekend campouts throughout the school year at state parks, private ranches, or Camp Strake. Our summer trips range from high adventure for older, more experienced scouts to age-appropriate adventures for younger scouts who are building their skills.',
			'Will I learn new skills and start earning ranks right away? | Yes! Advancement begins as soon as you join. Our First Class Trail (FCT) focuses on the fundamentals of Scouting: camping, cooking, outdoor skills, first aid, teamwork, and personal responsibility.',
			'What if I’m interested in learning about lots of different things? | Scouts offers merit badges covering everything from science, technology, engineering, and business to outdoor adventure, sports, arts, and personal development, and {unit} offers a wide range of merit badge opportunities.',
			'Will I get to meet scouts outside of my school and make new friends? | Definitely! Our troop brings together scouts from many schools throughout the Houston area. You’ll make friendships through shared experiences and become part of a community that encourages everyone to contribute and succeed.',
		)
	);
	$new_faq = implode(
		"\n",
		array(
			'Do I have to be a Cub Scout to join {unit}? | Not at all! Many scouts discover Scouting for the first time in 5th, 6th, or even later grades. You don’t need camping experience or outdoor skills. We’ll teach you everything you need to know from your very first meeting.',
			'What if I’ve never been camping or don’t know much about the outdoors? | That’s perfectly fine! You’ll learn how to set up a tent, build a campfire, cook outdoors, navigate with a map and compass, and take care of yourself outdoors. Our more experienced scouts help younger scouts learn, and you’ll gain confidence with every campout.',
			'Will I fit in if I don’t already know anyone in the troop? | Absolutely! {unit} brings together scouts from many different schools. Our patrol system gives you a smaller group of scouts to work with, learn from, and build friendships with. You don’t need to arrive with a group of friends. You’ll make them along the way.',
			'Is Scouting just about camping, or will I get to do other things? | There’s a lot more to Scouting than camping! Scouts also explore science, technology, engineering, business, sports, arts, first aid, and many other subjects through merit badges and troop activities.',
			'Will I be behind other scouts who have been in Scouting longer? | Not at all! Every scout starts somewhere. Our First Class Trail (FCT) helps new scouts build their skills and work toward their early ranks, and experienced scouts help teach newer members. Your progress is based on your own effort, not on when you joined.',
			'What will I get out of Scouting that I won’t get at school? | Scouting gives you the chance to do things rather than just learn about them. You’ll make decisions, solve problems, lead your peers, overcome challenges, and take responsibility for your own success, as part of a team where your contributions matter.',
		)
	);

	return array(
		'hide_title'     => 1, // Hide the theme's page title band, so the page starts with the hero.
		'eyebrow'        => '', // Blank: "SCOUTS BSA · TROOP 55 · HOUSTON" from the Unit settings.
		'hero_title'     => 'Find your scout’s path to {unit}.',
		'hero_text'      => 'Crossing over from Cub Scouts, brand new to Scouting, or still a little young? See what {unit} is about, then build a plan for your scout with real dates.',
		'hero_chips'     => "No Cub Scout experience needed\nMonthly campouts\n200+ scouts",
		'hero_card'      => 'Coming up',

		'about_label'    => 'What is Scouting?',
		'about_title'    => 'Scouts lead. Adults coach.',
		'about_text'     => 'Scouts BSA is designed to be scout-led: scouts take on responsibility, make decisions, plan activities and learn by doing. It is built on four methods (ideals, patrols, the outdoors and advancement) and aims at character, citizenship and fitness.',
		'about_side'     => '{unit} has over 200 scouts, camps every month and sees 20–30 scouts earn Eagle each year. Being large means more leadership chances and more to do, from merit badge camps to high adventure trips across the US and abroad.',
		'about_cards'    => implode(
			"\n",
			array(
				'Scout-led meetings | The Senior Patrol Leader, elected by the scouts, runs our weekly meetings. Adults supervise and mentor.',
				'A patrol from day one | New scouts start in a New Scout Patrol with scouts their own age, led by an older scout and coached by an adult.',
				'The First Class Trail | Our own FCT program takes new scouts to First Class in about 12–18 months, every Tuesday at 6:15.',
				'Camping every month | Backpacking, shooting sports, canoeing & kayaking and climbing, with troop-owned canoes, kayaks and climbing gear.',
			)
		),

		// Two sections, each with photos and questions (0.4.19). The about_* texts above are
		// used for them until the Join Page is saved again (trp_join_settings()).
		'scouting_label'     => 'What is Scouting?',
		'scouting_title'     => 'Scouts lead. Adults coach.',
		'scouting_text'      => 'Scouts BSA is designed to be scout-led: scouts take on responsibility, make decisions, plan activities and learn by doing. It is built on four methods (ideals, patrols, the outdoors and advancement) and aims at character, citizenship and fitness.',
		'scouting_photos'    => '',
		'scouting_faq_title' => 'About Scouting',
		'scouting_faqs'      => implode(
			"\n",
			array(
				'What is Scouts BSA? | Scouts BSA is Scouting America’s program for youth up to 17. Scouts join a troop at 11, or at 10 with the Arrow of Light, and {unit} welcomes every 5th grader from March 1. Scouts learn outdoor skills, leadership and citizenship by doing, in small groups called patrols.',
				'How is it different from Cub Scouts? | Cub Scouts is run by adults and families, den by den. In a troop, the scouts plan and run things themselves, and adults coach and keep everyone safe.',
				'How do scouts advance? | Through the ranks of Scout, Tenderfoot, Second Class, First Class, Star, Life and Eagle, and by earning merit badges in subjects from camping to robotics.',
				'How are scouts kept safe? | Every registered adult completes Scouting America’s Youth Protection training, and at least two registered adults are present at every activity.',
				'What is an Eagle Scout? | Eagle is Scouting’s highest rank. Scouts earn it before 18 by holding leadership positions, earning at least 21 merit badges and leading a service project.',
			)
		),
		'troop_label'        => 'About {unit}',
		'troop_title'        => 'A big troop with room to lead.',
		'troop_text'         => '{unit} has over 200 scouts, camps every month and sees 20–30 scouts earn Eagle each year. Being large means more leadership chances and more to do, from merit badge camps to high adventure trips across the US and abroad.',
		'troop_photos'       => '',
		'troop_faq_title'    => 'About {unit}',
		'troop_faqs'         => implode(
			"\n",
			array(
				'When does {unit} meet? | Every Tuesday: the First Class Trail at 6:15 pm and the troop meeting at 7:00 pm. The place is under “Every Tuesday” below.',
				'How often do you camp? | About once a month through the school year, plus summer camp, and high adventure trips for older scouts.',
				'How are new scouts looked after? | New scouts start in a New Scout Patrol with scouts their own age, led by an older scout and coached by an adult.',
				'Do Troops 54 and 55 do things together? | Yes. They meet together every Tuesday, camp on the same weekends and share the First Class Trail.',
			)
		),

		'check_text'     => 'There are four ways in. Tell us about your scout and we’ll pick one, or choose your own.',

		'paths'          => array(
			'cross'    => array(
				'title'     => 'Crossing over',
				'who'       => 'Arrow of Light Cub Scouts, from Pack 55 or any pack.',
				'head'      => 'Your Cub Scout’s next adventure',
				'blurb'     => 'New scouts slot right in for the spring semester, starting with a campout built just for them.',
				'video'     => '',
				'faq_title' => 'For current Cub Scouts',
				'faqs'      => $cub_faq,
			),
			'new'      => array(
				'title'     => 'New to Scouting',
				'who'       => '11 or older, or any 5th grader from March 1. No Cub Scout experience needed.',
				'head'      => 'Never been a Cub Scout? Perfect.',
				'blurb'     => 'Many scouts start in 5th, 6th or even later grades. Visit a Tuesday meeting, come to orientation, and we’ll teach your scout everything from the first night.',
				'video'     => '',
				'faq_title' => 'For scouts new to Scouting',
				'faqs'      => $new_faq,
			),
			'soon'     => array(
				'title'     => 'Almost old enough',
				'who'       => '5th graders before March 1 who haven’t turned 11 or earned the Arrow of Light yet.',
				'head'      => 'Come visit now, join soon',
				'blurb'     => 'Every 5th grader can join from March 1, or sooner at 11 (10 with the Arrow of Light). Visit meetings and orientation now so they’re ready on day one. The birthday check gives the exact date.',
				'video'     => '',
				'faq_title' => 'For scouts new to Scouting',
				'faqs'      => $new_faq,
			),
			'transfer' => array(
				'title'     => 'Transferring',
				'who'       => 'Already a Scouts BSA member in another troop.',
				'head'      => 'Moving to {unit}',
				'blurb'     => 'Come visit a Tuesday meeting and meet the Scoutmaster. Your scout’s membership and advancement records come with them.',
				'video'     => '',
				'faq_title' => 'Good to know',
				'faqs'      => '',
			),
		),

		'meeting_title'  => 'Every Tuesday',
		'meeting_times'  => "6:15 pm | First Class Trail\n7:00 pm | Main troop meeting",
		'meeting_place'  => 'St. Luke’s Methodist',
		'meeting_room'   => 'Student Ministry Building',
		'meeting_note'   => 'Troops 54 & 55 meet together.',
		'meeting_when'   => 'Any Tuesday',
		'meeting_step'   => '6:15 pm First Class Trail · 7:00 pm main meeting at St. Luke’s Methodist.',

		'events_title'   => 'Coming up',
		'events_types'   => array( 'campout', 'summer_camp', 'court_of_honor', 'fct_activity', 'outdoor_activity', 'service_project', 'other' ),
		'events_months'  => 6,
		'gcal_url'       => '', // Google Calendar "address in iCal format" (includes/ical.php).
		'gcal_strip'     => '', // Taken off the start of Google titles, e.g. "T55 ".
		'events_hot'     => 'orientation', // Events with this word in the title are highlighted (and are the orientation step).
		'crossover_word' => 'crossover',
		'cross_step'     => 'From another pack? Cross over with your pack, then come see us.',
		'fct_step'       => 'Rank advancement starts right away, every Tuesday at 6:15.',
		'school_end'     => '', // Y-m-d: last day of 5th grade this school year.
		'fifth_join'     => '', // Y-m-d (only month and day are used): every 5th grader can join from then. Blank: March 1.

		'girls_name'     => 'Troop 54',
		'girls_text'     => 'Troop 54 is our girls’ troop. Troops 54 and 55 meet together every Tuesday, camp on the same weekends and share the same First Class Trail, so everything on this page applies.',
		'girls_url'      => '',
		'young_text'     => 'Scouts can join a troop from March 1 of 5th grade, or at 11 (10 with the Arrow of Light). Until then, Cub Scouts with Pack 55 is the place to start, and you’re welcome to visit a Tuesday meeting any time.',
		'adult_text'     => 'Scouts BSA youth membership ends at 18, but we always need adult leaders.',

		'parents_title'  => 'For parents',
		'parents_cards'  => implode(
			"\n",
			array(
				'No outdoor experience needed | Scouts learn by doing, and so can you. Older scouts teach the younger ones.',
				'We always need volunteers | Parents drive, camp, teach merit badges and serve on the troop committee.',
				'Coming on a campout? | Adults attending campouts must be registered with Scouting America.',
			)
		),

		'register_title' => 'Ready? Register online.',
		'youth_url'      => '',
		'adult_url'      => '',
		'contact_name'   => '',
		'contact_email'  => '',
		'email_on'       => 1,
	);
}

/**
 * Saved wording, with defaults for anything not saved.
 *
 * @return array
 */
function trp_join_settings() {
	$saved = get_option( 'trp_join', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$out   = array_merge( trp_join_defaults(), $saved );
	$paths = trp_join_defaults()['paths'];
	foreach ( $paths as $key => $default ) {
		$out['paths'][ $key ] = array_merge( $default, isset( $saved['paths'][ $key ] ) && is_array( $saved['paths'][ $key ] ) ? $saved['paths'][ $key ] : array() );
	}
	// Saved before the Scouting / troop sections (0.4.19): keep what was typed in About.
	if ( ! isset( $saved['scouting_text'] ) ) {
		$map = array(
			'about_label' => 'scouting_label',
			'about_title' => 'scouting_title',
			'about_text'  => 'scouting_text',
			'about_side'  => 'troop_text',
		);
		foreach ( $map as $old => $new ) {
			if ( isset( $saved[ $old ] ) ) {
				$out[ $new ] = $saved[ $old ];
			}
		}
	}
	return $out;
}

/**
 * Text with {unit} filled in.
 *
 * @param string $text Text.
 * @return string
 */
function trp_join_text( $text ) {
	return str_replace( '{unit}', trp_unit_name(), (string) $text );
}

/**
 * "Title | text" lines as pairs. A line without | is a title only.
 *
 * @param string $text Lines.
 * @return array[] Each array( title, text ).
 */
function trp_join_pairs( $text ) {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		$out[] = array( trp_join_text( $parts[0] ), isset( $parts[1] ) ? trp_join_text( $parts[1] ) : '' );
	}
	return $out;
}

/**
 * Lines as a list.
 *
 * @param string $text Lines.
 * @return string[]
 */
function trp_join_lines( $text ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', trp_join_text( $text ) ) ), 'strlen' ) );
}

/**
 * Photo IDs saved as "12,34,56": images in the Media Library, in order.
 *
 * @param string $text Saved IDs.
 * @return int[]
 */
function trp_join_photo_ids( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', (string) $text ) as $id ) {
		$id = absint( $id );
		if ( $id && ! in_array( $id, $out, true ) && wp_attachment_is_image( $id ) ) {
			$out[] = $id;
		}
	}
	return array_slice( $out, 0, 30 );
}

/**
 * "SCOUTS BSA · TROOP 55 · HOUSTON" unless one is typed.
 *
 * @param array $s Join settings.
 * @return string
 */
function trp_join_eyebrow( $s ) {
	if ( '' !== trim( $s['eyebrow'] ) ) {
		return trp_join_text( $s['eyebrow'] );
	}
	return implode( ' · ', array_filter( array( 'Scouts BSA', trp_unit_name(), trp_get_setting( 'city' ) ) ) );
}

/**
 * Last day of 5th grade, on or after today: the saved date, moved on a
 * year at a time once it has passed. Blank: May 31.
 *
 * @param string $today Y-m-d.
 * @return string Y-m-d
 */
function trp_join_school_end( $today ) {
	$saved = (string) trp_join_settings()['school_end'];
	$date  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $saved ) ? $saved : substr( $today, 0, 4 ) . '-05-31';
	$guard = 0;
	while ( $date < $today && $guard++ < 50 ) {
		$date = trp_join_add_years( $date, 1 );
	}
	return $date;
}

/**
 * The day 5th graders can join, in the same school year as $end_5th:
 * the month and day saved on the Join Page ("5th graders can join from"),
 * blank: March 1.
 *
 * @param string $end_5th Last day of 5th grade (trp_join_school_end()).
 * @return string Y-m-d
 */
function trp_join_fifth_date( $end_5th ) {
	$saved = (string) trp_join_settings()['fifth_join'];
	$md    = preg_match( '/^\d{4}-(\d{2}-\d{2})$/', $saved, $m ) ? $m[1] : '03-01';
	$year  = (int) substr( $end_5th, 0, 4 );
	$date  = $year . '-' . $md;
	if ( $date > $end_5th ) {
		$date = ( $year - 1 ) . '-' . $md; // A date after the end of school is the autumn before.
	}
	return $date;
}

/**
 * @param string $date Y-m-d.
 * @param int    $n    Years.
 * @return string Y-m-d (Feb 29 becomes Feb 28 in other years).
 */
function trp_join_add_years( $date, $n ) {
	list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
	$y += $n;
	if ( 2 === $m && 29 === $d && ! checkdate( 2, 29, $y ) ) {
		$d = 28;
	}
	return sprintf( '%04d-%02d-%02d', $y, $m, $d );
}

/* ----- Events ----- */

/**
 * Upcoming events for the page, oldest first.
 *
 * @param string|null $today Y-m-d (default: today).
 * @return array[] Each: start, end, title, place, sub, when (e.g. "Sat, Jan 9" or "Jan 15–17"), hot, camp, new_scout, crossover.
 */
function trp_join_events( $today = null ) {
	global $wpdb;
	$s     = trp_join_settings();
	$today = $today ? $today : current_time( 'Y-m-d' );
	$types = array_values( array_intersect( (array) $s['events_types'], array_keys( trp_event_types() ) ) );
	// if ( ! $types ) {
	// 	return array();
	// }
	$months = max( 1, min( 24, (int) $s['events_months'] ) );
	$until  = gmdate( 'Y-m-d', strtotime( $today . ' +' . $months . ' months UTC' ) );
	$in     = $types ? "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'" : "''"; // None ticked: only Google events.
	$events = trp_ev_table( 'events' );
	$locs   = function_exists( 'trp_locations_table' ) ? trp_locations_table() : '';
	$join   = $locs ? "LEFT JOIN {$locs} l ON l.id = e.location_id" : '';
	$place  = $locs ? "COALESCE(NULLIF(l.name, ''), e.location)" : 'e.location';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and escaped type keys.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.type, e.title, e.start_date, e.end_date, e.activities, e.description, {$place} AS place FROM {$events} e {$join} WHERE e.type IN ({$in}) AND COALESCE(e.end_date, e.start_date) >= %s AND e.start_date <= %s ORDER BY e.start_date, e.id", $today, $until ), ARRAY_A );

	$hot   = strtolower( trim( (string) $s['events_hot'] ) );
	$cross = strtolower( trim( (string) $s['crossover_word'] ) );
	$out   = array();
	$days  = array(); // Start dates of TroopPress events (a Google event that day is the same one).
	foreach ( (array) $rows as $r ) {
		$days[ $r['start_date'] ] = true;
		$title = (string) $r['title'];
		$lower = strtolower( $title );
		$text  = strtolower( $title . ' ' . $r['activities'] . ' ' . $r['description'] );
		$out[] = array(
			'start'     => $r['start_date'],
			'end'       => $r['end_date'] && $r['end_date'] > $r['start_date'] ? $r['end_date'] : $r['start_date'],
			'title'     => $title,
			'place'     => (string) $r['place'],
			'sub'       => (string) $r['activities'],
			'when'      => trp_join_when( $r['start_date'], $r['end_date'] ),
			'hot'       => '' !== $hot && false !== strpos( $lower, $hot ),
			'crossover' => '' !== $cross && false !== strpos( $lower, $cross ),
			'camp'      => in_array( $r['type'], array( 'campout', 'summer_camp', 'indoor_overnight' ), true ),
			'new_scout' => false !== strpos( $text, 'new scout' ) || false !== strpos( $text, 'new-scout' ),
		);
	}

	// Google Calendar: events ticked for new scouts on Join Page > Calendar,
	// "#newscouts" in the description, or the highlight / crossover word in the title.
	foreach ( trp_join_gcal_events( $today, $until ) as $g ) {
		$lower = strtolower( $g['title'] );
		$show  = $g['flagged'] || ( '' !== $hot && false !== strpos( $lower, $hot ) ) || ( '' !== $cross && false !== strpos( $lower, $cross ) );
		if ( ! $show || isset( $days[ $g['start'] ] ) ) {
			continue;
		}
		$out[] = array(
			'start'     => $g['start'],
			'end'       => $g['end'],
			'title'     => $g['title'],
			'place'     => $g['place'],
			'sub'       => $g['time'],
			'when'      => trp_join_when( $g['start'], $g['end'] ),
			'hot'       => '' !== $hot && false !== strpos( $lower, $hot ),
			'crossover' => '' !== $cross && false !== strpos( $lower, $cross ),
			'camp'      => false, // Campouts come from TroopPress Events.
			'new_scout' => false,
			'sort'      => $g['start'] . ' ' . $g['sort_time'],
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			$x = isset( $a['sort'] ) ? $a['sort'] : $a['start'] . ' 00:00';
			$y = isset( $b['sort'] ) ? $b['sort'] : $b['start'] . ' 00:00';
			return strcmp( $x, $y );
		}
	);
	return $out;
}

/**
 * Google events ticked for new scouts (Join Page > Calendar). Keys are an
 * event ID (a one-off event, or every date of a repeating one) or one date
 * of a repeating event ("uid|Y-m-d", the occurrence key from includes/ical.php).
 *
 * @return array key => true
 */
function trp_join_gcal_flags() {
	$flags = get_option( 'trp_join_gcal', array() );
	return is_array( $flags ) ? $flags : array();
}

/**
 * Google Calendar events between two dates, ready for the Join page.
 *
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return array[] Each: uid, key, title (prefix taken off), full_title, place, time ("6:15 pm", "6:15–8:00 pm", '' all day),
 *                 start, end, repeats, flagged, sort_time.
 */
function trp_join_gcal_events( $from, $to ) {
	$s = trp_join_settings();
	if ( '' === trim( (string) $s['gcal_url'] ) || ! function_exists( 'trp_ical_occurrences' ) ) {
		return array();
	}
	$strip = (string) $s['gcal_strip'];
	$flags = trp_join_gcal_flags();
	$out   = array();
	foreach ( trp_ical_occurrences( $s['gcal_url'], $from, $to ) as $o ) {
		$title = trim( $o['summary'] );
		if ( '' !== trim( $strip ) && 0 === stripos( $title, trim( $strip ) ) ) {
			$title = trim( substr( $title, strlen( trim( $strip ) ) ) );
		}
		$time = '';
		if ( ! $o['all_day'] && '' !== $o['start_time'] ) {
			$time = trp_join_time( $o['start_time'] );
			if ( '' !== $o['end_time'] && $o['end_time'] !== $o['start_time'] && $o['end_date'] === $o['start_date'] ) {
				$end  = trp_join_time( $o['end_time'] );
				$same = substr( $time, -2 ) === substr( $end, -2 );
				$time = ( $same ? trim( substr( $time, 0, -2 ) ) : $time ) . '–' . $end;
			}
		}
		$place = trim( explode( ',', (string) $o['location'] )[0] );
		$out[] = array(
			'uid'        => $o['uid'],
			'key'        => $o['key'],
			'title'      => $title,
			'full_title' => $o['summary'],
			'place'      => $place,
			'time'       => $time,
			'start'      => $o['start_date'],
			'end'        => $o['end_date'],
			'repeats'    => $o['repeats'],
			// 'flagged'    => isset( $flags[ $o['uid'] ] ) || false !== stripos( $o['description'], '#newscout' ),
			'flagged'    => isset( $flags[ $o['uid'] ] ) || isset( $flags[ $o['key'] ] ) || false !== stripos( $o['description'], '#newscout' ),
			'all_dates'  => isset( $flags[ $o['uid'] ] ), // Ticked as a whole (every date, later ones too).
			'tagged'     => false !== stripos( $o['description'], '#newscout' ),
			'sort_time'  => '' !== $o['start_time'] ? $o['start_time'] : '00:00',
		);
	}
	return $out;
}

/**
 * "18:15" as "6:15 pm", "18:00" as "6 pm".
 *
 * @param string $hm H:i.
 * @return string
 */
function trp_join_time( $hm ) {
	$ts = strtotime( '2001-01-01 ' . $hm . ':00 UTC' );
	return 0 === (int) gmdate( 'i', $ts ) ? gmdate( 'g a', $ts ) : gmdate( 'g:i a', $ts );
}

/**
 * Short dates: "Sat, Jan 9", "Jan 15–17", "Jan 30 – Feb 1".
 *
 * @param string      $start Y-m-d.
 * @param string|null $end   Y-m-d.
 * @return string
 */
function trp_join_when( $start, $end = null ) {
	$s = strtotime( $start . ' 12:00 UTC' );
	if ( ! $end || $end <= $start ) {
		return date_i18n( 'D, M j', $s );
	}
	$e = strtotime( $end . ' 12:00 UTC' );
	return gmdate( 'm', $s ) === gmdate( 'm', $e ) ? date_i18n( 'M j', $s ) . '–' . date_i18n( 'j', $e ) : date_i18n( 'M j', $s ) . ' – ' . date_i18n( 'M j', $e );
}

/* ----- The plan ----- */

/**
 * Work out a scout's plan from the birthday check.
 *
 * Who can join: 11 or older; or 10 with the Arrow of Light; or any 5th grader
 * from March 1 of 5th grade (the Join Page's "5th graders can join from"),
 * whatever their age, whichever comes first. 18 and up: adult.
 *
 * @param array       $in    dob (Y-m-d), grade (4-9), aol (yes|no|none), gender (boy|girl), path (optional choice).
 * @param string|null $today Y-m-d (default: today).
 * @return array|null null if something is missing; else kind (plan|girl|adult|young), and for a plan:
 *                    path, now, join_date, head, tag, steps (when, title, sub).
 */
function trp_join_plan( $in, $today = null ) {
	$today  = $today ? $today : current_time( 'Y-m-d' );
	$dob    = isset( $in['dob'] ) ? (string) $in['dob'] : '';
	$grade  = isset( $in['grade'] ) ? (int) $in['grade'] : 0;
	$gender = isset( $in['gender'] ) ? (string) $in['gender'] : '';
	$aol    = isset( $in['aol'] ) && 'yes' === $in['aol'];
	$chosen = isset( $in['path'] ) ? (string) $in['path'] : '';

	$date = DateTime::createFromFormat( '!Y-m-d', $dob );
	if ( ! $date || $date->format( 'Y-m-d' ) !== $dob || $dob >= $today || $grade < 1 || ! in_array( $gender, array( 'boy', 'girl' ), true ) ) {
		return null;
	}
	if ( 'girl' === $gender ) {
		return array( 'kind' => 'girl' );
	}
	if ( trp_join_add_years( $dob, 18 ) <= $today ) {
		return array( 'kind' => 'adult' );
	}

	$s       = trp_join_settings();
	$b10     = trp_join_add_years( $dob, 10 );
	$b11     = trp_join_add_years( $dob, 11 );
	$end_5th = trp_join_school_end( $today );

	// A birthday that can't belong to that grade (e.g. a 1-year-old "5th grader",
	// usually a mistyped year): ask them to check it rather than give a date.
	// Children start a grade at about grade + 5 years old; allow two years younger.
	// "4th grade or younger" is left alone (any age is possible there).
	$year_start = ( (int) substr( $end_5th, 0, 4 ) - 1 ) . '-09-01';
	if ( $grade >= 5 && trp_join_add_years( $dob, $grade + 3 ) > $year_start ) {
		return array( 'kind' => 'check' );
	}
	if ( $grade >= 6 || $aol ) {
		$elig = $b10;
		$why  = $aol ? __( 'their 10th birthday, with the Arrow of Light', 'troop_press' ) : __( 'their 10th birthday', 'troop_press' );
	} elseif ( 5 === $grade ) {
		// $elig = min( $b11, max( $b10, $end_5th ) );
		// $why  = __( 'their 11th birthday or the end of 5th grade, whichever comes first', 'troop_press' );
		$elig = $b11; // Or the 5th-grade date, below.
		$why  = __( 'their 11th birthday', 'troop_press' );
	} else {
		$elig = $b11;
		$why  = __( 'their 11th birthday', 'troop_press' );
	}
	// Any 5th grader can join from March 1 of 5th grade (Join Page setting), whatever their age.
	$fifth = trp_join_fifth_date( $end_5th );
	if ( 5 === $grade && $fifth < $elig ) {
		$elig = $fifth;
		/* translators: %s: e.g. March 1 */
		$why = sprintf( __( 'every 5th grader can join from %s', 'troop_press' ), date_i18n( 'F j', strtotime( $fifth . ' 12:00 UTC' ) ) );
	}
	if ( $grade <= 4 && $elig > $end_5th ) {
		return array( 'kind' => 'young' );
	}

	$now  = $elig <= $today;
	$path = 'transfer' === $chosen ? 'transfer' : ( $aol ? 'cross' : ( $now ? 'new' : 'soon' ) );
	$up   = function ( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text ) : strtoupper( $text );
	};

	$events = trp_join_events( $today );
	$steps  = array(
		array(
			'when'  => $up( trp_join_text( $s['meeting_when'] ) ),
			'title' => __( 'Visit a troop meeting', 'troop_press' ),
			'sub'   => trp_join_text( $s['meeting_step'] ),
		),
	);
	foreach ( $events as $e ) {
		if ( 'cross' === $path && $e['crossover'] ) {
			$steps[] = array(
				'when'  => $up( $e['when'] ),
				'title' => __( 'Cross over', 'troop_press' ),
				'sub'   => trim( $e['title'] . '. ' . trp_join_text( $s['cross_step'] ) ),
			);
			break;
		}
	}
	foreach ( $events as $e ) {
		if ( $e['hot'] ) {
			$steps[] = array(
				'when'  => $up( $e['when'] ),
				'title' => $e['title'],
				'sub'   => '' !== $e['sub'] ? $e['sub'] : __( 'For scouts and parents.', 'troop_press' ),
			);
			break;
		}
	}
	$steps[] = $now
		? array(
			'when'  => __( 'NOW', 'troop_press' ),
			'title' => __( 'Register your scout', 'troop_press' ),
			'sub'   => __( 'Youth registration is online.', 'troop_press' ),
		)
		: array(
			'when'  => $up( trp_join_when( $elig ) . ', ' . substr( $elig, 0, 4 ) ),
			'title' => __( 'Register your scout', 'troop_press' ),
			/* translators: %s: e.g. "their 11th birthday" */
			'sub'   => sprintf( __( 'That’s when your scout can join: %s.', 'troop_press' ), $why ),
		);
	$from = max( $elig, $today );
	$camp = null;
	foreach ( $events as $e ) {
		if ( $e['camp'] && $e['start'] >= $from ) {
			$camp = $e;
			break;
		}
	}
	$steps[] = $camp
		? array(
			'when'  => $up( $camp['when'] ),
			'title' => sprintf( /* translators: %s: event */ __( 'First campout: %s', 'troop_press' ), $camp['title'] . ( '' !== $camp['place'] && false === stripos( $camp['title'], $camp['place'] ) ? ' · ' . $camp['place'] : '' ) ),
			'sub'   => $camp['new_scout'] ? __( 'Activities built just for new scouts.', 'troop_press' ) : ( '' !== $camp['sub'] ? $camp['sub'] : __( 'A great first trip.', 'troop_press' ) ),
		)
		: array(
			'when'  => __( 'NEXT SEMESTER', 'troop_press' ),
			'title' => __( 'First campout', 'troop_press' ),
			'sub'   => __( 'Campout dates are posted once the calendar is set.', 'troop_press' ),
		);
	$steps[] = array(
		'when'  => __( 'FROM DAY ONE', 'troop_press' ),
		'title' => __( 'Start the First Class Trail', 'troop_press' ),
		'sub'   => trp_join_text( $s['fct_step'] ),
	);

	return array(
		'kind'      => 'plan',
		'path'      => $path,
		'now'       => $now,
		'join_date' => $elig,
		/* translators: %s: date */
		'head'      => $now ? __( 'Your scout can join now.', 'troop_press' ) : sprintf( __( 'Your scout can join on %s.', 'troop_press' ), date_i18n( 'l, F j, Y', strtotime( $elig . ' 12:00 UTC' ) ) ),
		'tag'       => $up( __( 'Your plan', 'troop_press' ) . ' · ' . trp_join_text( $s['paths'][ $path ]['title'] ) ),
		'steps'     => $steps,
	);
}

/**
 * The birthday check from a request.
 *
 * @return array
 */
function trp_join_request_input() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form; see trp_join_ajax_email().
	$in = array();
	foreach ( array( 'dob', 'grade', 'aol', 'gender', 'path' ) as $key ) {
		$in[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}
	// phpcs:enable
	return $in;
}

/** Birthday check: the plan as JSON (admin-ajax: trp_join_plan). */
function trp_join_ajax_plan() {
	wp_send_json_success( array( 'plan' => trp_join_plan( trp_join_request_input() ) ) );
}
add_action( 'wp_ajax_trp_join_plan', 'trp_join_ajax_plan' );
add_action( 'wp_ajax_nopriv_trp_join_plan', 'trp_join_ajax_plan' );

/* ----- Email me this plan ----- */

/**
 * The plan as plain text, for the email.
 *
 * @param array $plan From trp_join_plan().
 * @return string
 */
function trp_join_plan_text( $plan ) {
	$lines = array( $plan['head'], '' );
	foreach ( $plan['steps'] as $step ) {
		$lines[] = $step['when'];
		$lines[] = '  ' . $step['title'];
		if ( '' !== $step['sub'] ) {
			$lines[] = '  ' . $step['sub'];
		}
		$lines[] = '';
	}
	return rtrim( implode( "\n", $lines ) );
}

/**
 * The plan email, editable in Settings > Emails.
 *
 * @param array $templates Templates.
 * @return array
 */
function trp_join_email_template( $templates ) {
	$templates['join_plan'] = array(
		'label'       => __( 'Join page: a family\'s plan', 'troop_press' ),
		'description' => __( 'Sent when a family uses "Email me this plan" on the Join page ([trp_join]).', 'troop_press' ),
		'to'          => __( 'The email address they typed.', 'troop_press' ),
		'subject'     => __( 'Your scout\'s plan for joining {unit}', 'troop_press' ),
		'body'        => __( "Hello,\n\nThanks for your interest in {unit}! Here is the plan from our Join page:\n\n{plan}\n\n{meeting}\n\nRegister online: {register_url}\nSee the Join page again: {page_url}\n\nQuestions? Just reply to this email.\n\n{unit}", 'troop_press' ),
		'tags'        => array(
			'plan'         => __( 'The plan: join date and each step with its date', 'troop_press' ),
			'path'         => __( 'Their path, e.g. Crossing over', 'troop_press' ),
			'meeting'      => __( 'When and where you meet (from the Join Page settings)', 'troop_press' ),
			'register_url' => __( 'Youth registration link', 'troop_press' ),
			'page_url'     => __( 'The Join page', 'troop_press' ),
			'unit'         => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_join_email_template' );

/**
 * Meeting time and place as text.
 *
 * @param array $s Join settings.
 * @return string
 */
function trp_join_meeting_text( $s ) {
	$lines = array( trp_join_text( $s['meeting_title'] ) );
	foreach ( trp_join_pairs( $s['meeting_times'] ) as $pair ) {
		$lines[] = trim( $pair[0] . '  ' . $pair[1] );
	}
	$place = trim( trp_join_text( $s['meeting_place'] ) . ( '' !== trim( $s['meeting_room'] ) ? ', ' . trp_join_text( $s['meeting_room'] ) : '' ), ', ' );
	if ( '' !== $place ) {
		$lines[] = $place;
	}
	return implode( "\n", $lines );
}

/**
 * Has this visitor or address asked too often? Counts are kept for an hour
 * (visitor) and a day (address). The IP address is only kept as a hash.
 *
 * @param string $email Address.
 * @return bool
 */
function trp_join_too_many( $email ) {
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$keys  = array(
		array( 'trp_join_ip_' . md5( wp_salt() . $ip ), 5, HOUR_IN_SECONDS ),
		array( 'trp_join_em_' . md5( wp_salt() . strtolower( $email ) ), 3, DAY_IN_SECONDS ),
	);
	$block = false;
	foreach ( $keys as $k ) {
		$count = (int) get_transient( $k[0] );
		if ( $count >= $k[1] ) {
			$block = true;
		}
		set_transient( $k[0], $count + 1, $k[2] );
	}
	return $block;
}

/**
 * "Email me this plan" (admin-ajax: trp_join_email). The plan is worked out
 * again here from the birthday check, so only our own wording is ever sent.
 * No nonce: the page may be cached for longer than a nonce lasts. There is a
 * hidden honeypot field and a limit per visitor and per address instead.
 */
function trp_join_ajax_email() {
	$s = trp_join_settings();
	if ( empty( $s['email_on'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Emailing plans is turned off.', 'troop_press' ) ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	if ( ! empty( $_POST['website'] ) ) {
		wp_send_json_success( array( 'sent' => true ) ); // Honeypot: look the same, send nothing.
	}
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	// phpcs:enable
	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Please check the email address.', 'troop_press' ) ) );
	}
	$in   = trp_join_request_input();
	$plan = trp_join_plan( $in );
	if ( ! $plan || 'plan' !== $plan['kind'] ) {
		wp_send_json_error( array( 'message' => __( 'Fill in the birthday check first.', 'troop_press' ) ) );
	}
	if ( trp_join_too_many( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'That plan has been sent a few times already. Please check your inbox (and spam folder), or try again later.', 'troop_press' ) ) );
	}

	$page    = wp_get_referer();
	$page    = $page && wp_validate_redirect( $page, '' ) ? strtok( $page, '#' ) : home_url( '/' );
	$contact = trim( (string) $s['contact_email'] );
	$reply   = function ( $headers ) use ( $contact, $s ) {
		if ( is_email( $contact ) && '' === trim( (string) trp_get_setting( 'email_reply_to' ) ) ) {
			$headers   = array_filter(
				$headers,
				function ( $h ) {
					return 0 !== stripos( $h, 'Reply-To:' );
				}
			);
			$name      = str_replace( array( '"', ',', '<', '>' ), '', (string) $s['contact_name'] );
			$headers[] = 'Reply-To: ' . ( '' !== trim( $name ) ? trim( $name ) . ' <' . $contact . '>' : $contact );
		}
		return $headers;
	};
	add_filter( 'trp_email_headers', $reply );
	$ok = trp_email_send(
		'join_plan',
		array( $email ),
		array(
			'plan'         => trp_join_plan_text( $plan ),
			'path'         => trp_join_text( $s['paths'][ $plan['path'] ]['title'] ),
			'meeting'      => trp_join_meeting_text( $s ),
			'register_url' => '' !== $s['youth_url'] ? $s['youth_url'] : $page,
			'page_url'     => $page,
			'sender'       => trp_unit_name(),
		)
	);
	remove_filter( 'trp_email_headers', $reply );

	global $wpdb;
	$wpdb->insert(
		trp_join_table(),
		array(
			'email'      => mb_substr( $email, 0, 190 ),
			'path'       => $plan['path'],
			'kind'       => $plan['kind'],
			'grade'      => min( 12, max( 1, (int) $in['grade'] ) ),
			'join_date'  => $plan['join_date'],
			'ok'         => $ok ? 1 : 0,
			'created_at' => current_time( 'mysql', true ),
		)
	);
	if ( $ok ) {
		trp_join_stats_emailed(); // Visit counts (0.4.61).
	}
	if ( ! $ok ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, the email could not be sent. Please try again later.', 'troop_press' ) ) );
	}
	wp_send_json_success( array( 'sent' => true ) );
}
add_action( 'wp_ajax_trp_join_email', 'trp_join_ajax_email' );
add_action( 'wp_ajax_nopriv_trp_join_email', 'trp_join_ajax_email' );

require_once __DIR__ . '/join-stats.php'; // Visit counts (0.4.61).
