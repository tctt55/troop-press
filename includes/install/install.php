<?php
/**
 * Database installer: creates and upgrades the plugin's custom tables.
 *
 * Tables (each prefixed with the WordPress prefix, e.g. wp_trp_roster):
 *   trp_roster       Youth, adult leaders, parents.
 *   trp_positions    Managed list of positions (youth/adult).
 *   trp_assignments  Who held which position in which term.
 *                    Terms are identified by their start date (see includes/terms.php).
 *   trp_patrols      Patrols (name, section, logo).
 *   trp_patrol_members  Which patrol each scout is in, per POR term.
 *   trp_ranks        The ranks, numbered 0 (No Rank) to 7 (Eagle).
 *   trp_scout_ranks  Ranks each scout has earned (BSA ID + rank, with date).
 *   trp_events       Meetings and outings; trp_attendance: who came (includes/events.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Bump this whenever the table definitions below change.
// define( 'TRP_DB_VERSION', '1.12.0' ); // 1.12.0: patrol email addresses; PASM position.
// define( 'TRP_DB_VERSION', '1.13.0' ); // 1.13.0: roster registration/YPT fields; trp_contacts.
// define( 'TRP_DB_VERSION', '1.14.0' ); // 1.14.0: event photo.
// define( 'TRP_DB_VERSION', '1.15.0' ); // 1.15.0: locations; events.location_id.
// define( 'TRP_DB_VERSION', '1.16.0' ); // 1.16.0: event roles and check-in links.
// define( 'TRP_DB_VERSION', '1.17.0' ); // 1.17.0: coordinates on locations and events (weather).
// define( 'TRP_DB_VERSION', '1.18.0' ); // 1.18.0: trp_eagles (Eagle Tracker and Eagles' Nest).
// define( 'TRP_DB_VERSION', '1.19.0' ); // 1.19.0: trp_new_scouts (New Scouts dashboard).
// define( 'TRP_DB_VERSION', '1.20.0' ); // 1.20.0: events.description, events.hidden_roles.
// define( 'TRP_DB_VERSION', '1.21.0' ); // 1.21.0: trp_email_log (notification emails).
// define( 'TRP_DB_VERSION', '1.22.0' ); // 1.22.0: trp_expenses (expense reviews).
// define( 'TRP_DB_VERSION', '1.23.0' ); // 1.23.0: Eagle "done, no date" flags; every Eagle linked to the roster.
// define( 'TRP_DB_VERSION', '1.24.0' ); // 1.24.0: permissions by position (trp_position_access, positions.hide_personal, trp_invites).
// define( 'TRP_DB_VERSION', '1.25.0' ); // 1.25.0: positions.ongoing (not limited to terms); adult assignments become runs.
// define( 'TRP_DB_VERSION', '1.26.0' ); // 1.26.0: trp_join_plans (Join page: emailed plans).
// define( 'TRP_DB_VERSION', '1.27.0' ); // 1.27.0: roster date_left, left_reason, left_note.
// define( 'TRP_DB_VERSION', '1.28.0' ); // 1.28.0: sub-positions have their own permissions.
// define( 'TRP_DB_VERSION', '1.29.0' ); // 1.29.0: troop meeting planner (trp_mtg_* tables).
// define( 'TRP_DB_VERSION', '1.30.0' ); // 1.30.0: trp_eagles.nest_private (Eagle privacy on the Eagles' Nest).
// define( 'TRP_DB_VERSION', '1.31.0' ); // 1.31.0: trp_history_people (troop history items linked to roster people).
// define( 'TRP_DB_VERSION', '1.32.0' ); // 1.32.0: trp_pick_rounds, trp_pick_scouts (online patrol selection).
// define( 'TRP_DB_VERSION', '1.33.0' ); // 1.33.0: trp_patrol_terms (patrols active by term).
// define( 'TRP_DB_VERSION', '1.34.0' ); // 1.34.0: trp_applications.assigned_position_id (Assigned to another position).
// define( 'TRP_DB_VERSION', '1.35.0' ); // 1.35.0: trp_reg_events, trp_reg_options (event registration settings).
// define( 'TRP_DB_VERSION', '1.36.0' ); // 1.36.0: trp_reg_people (registrations); trp_roster.family_id (families).
// define( 'TRP_DB_VERSION', '1.37.0' ); // 1.37.0: trp_reg_options.description; trp_reg_events.full_refund_by, grub.
// define( 'TRP_DB_VERSION', '1.38.0' ); // 1.38.0: trp_reg_options.description is text (longer descriptions).
// define( 'TRP_DB_VERSION', '1.39.0' ); // 1.39.0: weekend patrols (trp_attendance.patrol_id, trp_event_patrols).
// define( 'TRP_DB_VERSION', '1.40.0' ); // 1.40.0: training (trp_training_courses, trp_training); YPT moves there.
// define( 'TRP_DB_VERSION', '1.41.0' ); // 1.41.0: trp_roster.remote (remote scouts: left out of family links).
// define( 'TRP_DB_VERSION', '1.42.0' ); // 1.42.0: awards (trp_awards, trp_award_reqs, trp_award_scouts, trp_award_done); Texas Award.
// define( 'TRP_DB_VERSION', '1.43.0' ); // 1.43.0: merit badges and counselors (trp_merit_badges, trp_mbc, trp_mbc_badges, trp_mbc_contacts).
// define( 'TRP_DB_VERSION', '1.44.0' ); // 1.44.0: trp_mbc_contacts.status, typed_name (Contact tries whose name wasn't found).
// define( 'TRP_DB_VERSION', '1.45.0' ); // 1.45.0: merit badge counselor survey (trp_mbc.active, survey_sent_at, survey_opened_at; trp_mbc_badges.status, taught, shadow, class_size, class_count, class_length).
// define( 'TRP_DB_VERSION', '1.46.0' ); // 1.46.0: troop dues (trp_dues, trp_dues_overrides).
// define( 'TRP_DB_VERSION', '1.47.0' ); // 1.47.0: trp_pick_scouts.draft_patrol (placement board draft).
// define( 'TRP_DB_VERSION', '1.48.0' ); // 1.48.0: trp_schools; roster elementary/middle/high_school_id; trp_dues.school_done.
// define( 'TRP_DB_VERSION', '1.49.0' ); // 1.49.0: trp_patrols.hide_public (Hide from Patrols page).
// define( 'TRP_DB_VERSION', '1.50.0' ); // 1.50.0: positions page fields (qualifications, expectations, resources, reports_to_id, mentor_ids).
// define( 'TRP_DB_VERSION', '1.51.0' ); // 1.51.0: trp_join_stats (Join page visit counts).
define( 'TRP_DB_VERSION', '1.52.0' ); // 1.52.0: trp_scout_badges (merit badges earned, from Scoutbook).

/**
 * Runs once when the plugin is activated (called from trp_activate()).
 */
function trp_install() {
	trp_create_tables();
	if ( trp_seed_positions() ) {
		trp_position_application_defaults();
		trp_add_pasm_position();
		trp_ongoing_upgrade(); // Adult positions are not limited to terms (includes/ongoing.php).
	}
	trp_tr_upgrade(); // Suggested campout courses (includes/training.php).
	trp_aw_seed(); // The Texas Award (includes/awards.php).
	trp_mbc_seed(); // The merit badges (includes/merit-badges.php).
	update_option( 'trp_db_version', TRP_DB_VERSION );
}

/**
 * Create or update the tables. dbDelta() adds missing tables and columns
 * and leaves existing data alone, so it is safe to run repeatedly.
 *
 * dbDelta is picky: two spaces after PRIMARY KEY, one column per line,
 * "KEY" not "INDEX", and no foreign keys.
 */
function trp_create_tables() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset     = $wpdb->get_charset_collate();
	$roster      = $wpdb->prefix . 'trp_roster';
	$positions   = $wpdb->prefix . 'trp_positions';
	$assignments = $wpdb->prefix . 'trp_assignments';
	$patrols     = $wpdb->prefix . 'trp_patrols';

	$patrol_members = $wpdb->prefix . 'trp_patrol_members';
	$applications   = $wpdb->prefix . 'trp_applications';

	$sql_roster = "CREATE TABLE {$roster} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  member_type varchar(20) NOT NULL DEFAULT 'youth',
  status varchar(20) NOT NULL DEFAULT 'active',
  bsa_id int(11) DEFAULT NULL,
  first_name varchar(100) NOT NULL,
  middle_name varchar(100) DEFAULT NULL,
  last_name varchar(100) NOT NULL,
  suffix varchar(15) DEFAULT NULL,
  goes_by varchar(45) DEFAULT NULL,
  dob date DEFAULT NULL,
  school varchar(150) DEFAULT NULL,
  elementary_school_id bigint(20) unsigned DEFAULT NULL,
  middle_school_id bigint(20) unsigned DEFAULT NULL,
  high_school_id bigint(20) unsigned DEFAULT NULL,
  grad_year smallint(5) unsigned DEFAULT NULL,
  date_joined date DEFAULT NULL,
  date_left date DEFAULT NULL,
  left_reason varchar(20) DEFAULT NULL,
  left_note varchar(150) DEFAULT NULL,
  wp_user_id bigint(20) unsigned DEFAULT NULL,
  reg_expires date DEFAULT NULL,
  reg_status varchar(40) DEFAULT NULL,
  ypt_status varchar(20) DEFAULT NULL,
  ypt_expires date DEFAULT NULL,
  renew_opt_out tinyint(1) DEFAULT NULL,
  renew_opt_out_reason varchar(100) DEFAULT NULL,
  bsa_synced_at datetime DEFAULT NULL,
  family_id bigint(20) unsigned DEFAULT NULL,
  remote tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY bsa_id (bsa_id),
  KEY last_name (last_name),
  KEY family_id (family_id),
  KEY member_type_status (member_type,status)
) {$charset};";

	$sql_positions = "CREATE TABLE {$positions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  parent_id bigint(20) unsigned DEFAULT NULL,
  title varchar(150) NOT NULL,
  abbreviation varchar(20) DEFAULT NULL,
  category varchar(20) NOT NULL DEFAULT 'youth',
  sort_order int(11) NOT NULL DEFAULT 0,
  allows_multiple tinyint(1) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  selection_method varchar(20) NOT NULL DEFAULT 'coordinator',
  accepts_applications tinyint(1) NOT NULL DEFAULT 1,
  description text DEFAULT NULL,
  image_id bigint(20) unsigned DEFAULT NULL,
  min_rank tinyint(3) unsigned DEFAULT NULL,
  prior_required varchar(255) DEFAULT NULL,
  prior_preferred varchar(255) DEFAULT NULL,
  training_required varchar(255) DEFAULT NULL,
  training_preferred varchar(255) DEFAULT NULL,
  questions longtext DEFAULT NULL,
  hide_personal tinyint(1) NOT NULL DEFAULT 0,
  ongoing tinyint(1) NOT NULL DEFAULT 0,
  qualifications text DEFAULT NULL,
  expectations text DEFAULT NULL,
  resources text DEFAULT NULL,
  reports_to_id bigint(20) unsigned DEFAULT NULL,
  mentor_ids varchar(255) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY category_sort (category,sort_order),
  KEY parent_id (parent_id)
) {$charset};";

	$sql_assignments = "CREATE TABLE {$assignments} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  term_start date NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  position_id bigint(20) unsigned NOT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  note varchar(150) DEFAULT NULL,
  start_date date DEFAULT NULL,
  end_date date DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY term_start (term_start),
  KEY roster_id (roster_id),
  KEY position_id (position_id)
) {$charset};";

	$sql_patrols = "CREATE TABLE {$patrols} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  section varchar(50) DEFAULT NULL,
  logo_id bigint(20) unsigned DEFAULT NULL,
  email varchar(150) DEFAULT NULL,
  email_pl varchar(150) DEFAULT NULL,
  email_scouts varchar(150) DEFAULT NULL,
  email_pasms varchar(150) DEFAULT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  hide_public tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY is_active (is_active)
) {$charset};";

	dbDelta( $sql_roster );
	dbDelta( $sql_positions );
	dbDelta( $sql_assignments );
	// One row per scout per term: a scout is in at most one patrol each term.
	$sql_patrol_members = "CREATE TABLE {$patrol_members} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  term_start date NOT NULL,
  patrol_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY term_person (term_start,roster_id),
  KEY patrol_start (patrol_id,term_start)
) {$charset};";

	// POR applications. prior_positions and training are comma lists (position
	// IDs / training codes); answers is JSON with each question's label saved
	// alongside the answer, so editing a question later does not change it.
	$sql_applications = "CREATE TABLE {$applications} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  term_start date NOT NULL,
  position_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned DEFAULT NULL,
  name_entered varchar(150) NOT NULL,
  scout_email varchar(100) NOT NULL,
  parent_email varchar(100) DEFAULT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  scout_rank tinyint(3) unsigned DEFAULT NULL,
  rank_date date DEFAULT NULL,
  prior_positions varchar(255) DEFAULT NULL,
  training varchar(100) DEFAULT NULL,
  answers longtext DEFAULT NULL,
  why text DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'submitted',
  assigned_position_id bigint(20) unsigned DEFAULT NULL,
  reviewer_notes text DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY term_position (term_start,position_id),
  KEY roster_id (roster_id),
  KEY status (status)
) {$charset};";

	// Contact details, several per person (1.13.0). type: email | phone.
	// source: where it came from ('bsa' = the my.scouting roster report,
	// replaced on each import; anything else is entered here and kept).
	$contacts     = $wpdb->prefix . 'trp_contacts';
	$sql_contacts = "CREATE TABLE {$contacts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned NOT NULL,
  type varchar(10) NOT NULL,
  value varchar(150) NOT NULL,
  label varchar(30) DEFAULT NULL,
  source varchar(20) DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY roster_id (roster_id),
  KEY type_value (type,value)
) {$charset};";

	dbDelta( $sql_patrols );
	dbDelta( $sql_patrol_members );
	dbDelta( $sql_applications );
	dbDelta( $sql_contacts );

	trp_create_election_tables( $charset );
	trp_create_rank_tables( $charset );
	trp_create_event_tables( $charset ); // includes/events.php (1.9.0).
	trp_create_training_tables( $charset ); // includes/training.php (1.40.0).
	trp_create_award_tables( $charset ); // includes/awards.php (1.42.0).
	trp_create_mbc_tables( $charset ); // includes/merit-badges.php (1.43.0).
	trp_create_location_tables( $charset ); // includes/locations.php (1.15.0).
	trp_create_event_role_tables( $charset ); // includes/event-roles.php (1.16.0).
	trp_seed_event_roles(); // Only when the roles table is empty.
	trp_create_eagle_tables( $charset ); // includes/eagles.php (1.18.0).
	trp_create_new_scout_tables( $charset ); // includes/new-scouts.php (1.19.0).
	trp_create_dues_tables( $charset ); // includes/dues.php (1.46.0).
	trp_create_school_tables( $charset ); // includes/schools.php (1.48.0).
	trp_create_email_tables( $charset ); // includes/emails.php (1.21.0).
	trp_create_expense_tables( $charset ); // includes/expenses.php (1.22.0).
	trp_create_access_tables( $charset ); // includes/permissions.php (1.24.0).
	trp_create_join_tables( $charset ); // includes/join.php (1.26.0).
	trp_create_join_stats_table( $charset ); // includes/join-stats.php (1.51.0).
	trp_create_scout_badges_table( $charset ); // includes/scout-badges.php (1.52.0).
	trp_create_planner_tables( $charset ); // includes/planner.php (1.29.0).
	trp_create_history_tables( $charset ); // includes/history.php (1.31.0).
	trp_create_pick_tables( $charset ); // includes/patrol-picks.php (1.32.0).
	trp_create_patrol_term_tables( $charset ); // includes/patrol-terms.php (1.33.0).
	trp_create_reg_tables( $charset ); // includes/registration.php (1.35.0).
}

/**
 * Rank tables (1.8.0).
 *   trp_ranks        The ranks, numbered in order (0 = No Rank). Positions'
 *                    minimum rank and applications' rank store this number.
 *   trp_scout_ranks  One row per rank a scout has earned, keyed by BSA ID:
 *                    a scout's current rank is their highest rank_level.
 *
 * rank_level -> trp_ranks.rank_value is a real foreign key where the
 * database supports it (see trp_add_rank_foreign_key()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_rank_tables( $charset ) {
	global $wpdb;

	$ranks       = $wpdb->prefix . 'trp_ranks';
	$scout_ranks = $wpdb->prefix . 'trp_scout_ranks';

	dbDelta(
		"CREATE TABLE {$ranks} (
  rank_value tinyint(3) unsigned NOT NULL,
  rank_name varchar(45) NOT NULL,
  rank_name_short varchar(45) DEFAULT NULL,
  campouts_in_rank tinyint(3) unsigned NOT NULL DEFAULT 0,
  campouts_for_rank tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (rank_value)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$scout_ranks} (
  bsa_id int(11) NOT NULL,
  rank_level tinyint(3) unsigned NOT NULL,
  rank_date date NOT NULL,
  PRIMARY KEY  (bsa_id,rank_level),
  KEY rank_level (rank_level)
) {$charset};"
	);

	trp_seed_ranks();
	trp_add_rank_foreign_key();
}

/**
 * Fill trp_ranks with the standard ranks if it is empty.
 */
function trp_seed_ranks() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_ranks';
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return;
	}
	foreach ( trp_rank_defaults() as $value => $rank ) {
		$wpdb->insert(
			$table,
			array(
				'rank_value'        => $value,
				'rank_name'         => $rank[0],
				'rank_name_short'   => $rank[1],
				'campouts_in_rank'  => $rank[2],
				'campouts_for_rank' => $rank[3],
			),
			array( '%d', '%s', '%s', '%d', '%d' )
		);
	}
}

/**
 * trp_scout_ranks.rank_level must be a rank in trp_ranks. dbDelta cannot
 * create foreign keys, so add it here, once, when both tables are InnoDB
 * (MyISAM ignores foreign keys; the index on rank_level is there either way).
 */
function trp_add_rank_foreign_key() {
	global $wpdb;
	$ranks       = $wpdb->prefix . 'trp_ranks';
	$scout_ranks = $wpdb->prefix . 'trp_scout_ranks';
	$name        = $wpdb->prefix . 'trp_scout_ranks_rank';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s', $scout_ranks, $name ) );
	if ( (int) $exists ) {
		return;
	}
	$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)', $ranks, $scout_ranks ) );
	if ( 2 !== count( $engines ) || array_diff( array_map( 'strtolower', $engines ), array( 'innodb' ) ) ) {
		return;
	}
	$suppress = $wpdb->suppress_errors( true );
	$wpdb->query( "ALTER TABLE {$scout_ranks} ADD CONSTRAINT `{$name}` FOREIGN KEY (rank_level) REFERENCES {$ranks} (rank_value) ON UPDATE CASCADE" );
	$wpdb->suppress_errors( $suppress );
	// phpcs:enable
}

/**
 * The standard ranks.
 *
 * @return array rank_value => array( name, short name, campouts required in rank, campouts required for rank )
 */
function trp_rank_defaults() {
	return array(
		0 => array( 'No Rank', 'None', 0, 0 ),
		1 => array( 'Scout', 'Scout', 0, 0 ),
		2 => array( 'Tenderfoot', 'TF', 0, 0 ),
		3 => array( 'Second Class', '2nd', 0, 0 ),
		4 => array( 'First Class', '1st', 2, 0 ),
		5 => array( 'Star', 'Star', 3, 2 ),
		6 => array( 'Life', 'Life', 3, 3 ),
		7 => array( 'Eagle', 'Eagle', 0, 3 ),
	);
}

/**
 * 1.8.0: positions.min_rank and applications.scout_rank change from rank
 * codes ('star') to rank numbers (5). Convert the values while the columns
 * are still text, so dbDelta can then change the column type cleanly.
 */
function trp_upgrade_rank_codes_to_numbers() {
	global $wpdb;
	$codes = array( 'scout', 'tenderfoot', 'second_class', 'first_class', 'star', 'life', 'eagle' );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( array( 'trp_positions' => 'min_rank', 'trp_applications' => 'scout_rank' ) as $name => $column ) {
		$table = $wpdb->prefix . $name;
		$type  = $wpdb->get_var( $wpdb->prepare( 'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', $table, $column ) );
		if ( ! $type || false === strpos( strtolower( $type ), 'char' ) ) {
			continue;
		}
		foreach ( $codes as $i => $code ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$column} = %s WHERE {$column} = %s", (string) ( $i + 1 ), $code ) );
		}
		// Anything else (blank or unknown) has no rank.
		$wpdb->query( "UPDATE {$table} SET {$column} = NULL WHERE {$column} NOT IN ('1','2','3','4','5','6','7')" );
	}
	// phpcs:enable
}

/**
 * Election tables (1.7.0).
 *   trp_elections            One election: term, methods (copied from Settings, editable), status.
 *   trp_election_candidates  Who is on the ballot for SPL / PL (patrol_id for per-patrol PL races).
 *   trp_election_voters      Who gets a ballot, and which sections it has.
 *   trp_election_ballots     One row per paper ballot. spl / pl are comma lists in rank
 *                            order of candidate IDs ("osp" = Move to OS Patrol);
 *                            NULL = section not on that ballot.
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_election_tables( $charset ) {
	global $wpdb;

	$elections  = $wpdb->prefix . 'trp_elections';
	$candidates = $wpdb->prefix . 'trp_election_candidates';
	$voters     = $wpdb->prefix . 'trp_election_voters';
	$ballots    = $wpdb->prefix . 'trp_election_ballots';

	dbDelta(
		"CREATE TABLE {$elections} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(150) NOT NULL,
  term_start date NOT NULL,
  election_date date DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'setup',
  mode varchar(20) NOT NULL DEFAULT 'offline',
  anonymous tinyint(1) NOT NULL DEFAULT 0,
  spl_method varchar(30) NOT NULL DEFAULT 'troop_ranked',
  pl_method varchar(30) NOT NULL DEFAULT 'patrol',
  pl_seats tinyint(3) unsigned NOT NULL DEFAULT 4,
  max_ranks tinyint(3) unsigned NOT NULL DEFAULT 4,
  pl_patrols varchar(255) DEFAULT NULL,
  tiebreaks text DEFAULT NULL,
  applied text DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY term_start (term_start)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$candidates} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  election_id bigint(20) unsigned NOT NULL,
  race varchar(10) NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY election_race (election_id,race)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$voters} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  election_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  votes_spl tinyint(1) NOT NULL DEFAULT 1,
  votes_pl tinyint(1) NOT NULL DEFAULT 0,
  osp_option tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY election_person (election_id,roster_id)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$ballots} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  election_id bigint(20) unsigned NOT NULL,
  voter_id bigint(20) unsigned DEFAULT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  spl varchar(255) DEFAULT NULL,
  pl varchar(255) DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY election_id (election_id),
  KEY voter_id (voter_id)
) {$charset};"
	);
}

/**
 * Fill the positions table from the default list, but only if it is empty,
 * so reactivating never creates duplicates or overwrites your edits.
 *
 * @return bool True if positions were added.
 */
function trp_seed_positions() {
	global $wpdb;

	$table = $wpdb->prefix . 'trp_positions';

	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false;
	}
	if ( ! function_exists( 'trp_por_default_positions' ) ) {
		return false;
	}

	$details = trp_default_position_details();

	foreach ( array_values( trp_por_default_positions() ) as $i => $title ) {
		$extra = isset( $details[ $title ] ) ? $details[ $title ] : array( null, 0 );
		$wpdb->insert(
			$table,
			array(
				'title'           => $title,
				'abbreviation'    => $extra[0],
				'category'        => 'youth',
				'sort_order'      => $i,
				'allows_multiple' => $extra[1],
				'is_active'       => 1,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d' )
		);
	}
	return true;
}

/**
 * How positions are filled, for newly seeded or newly upgraded positions:
 * SPL and Patrol Leader are elected, ASPLs are chosen by the SPL, everything
 * else by the adult POR coordinator. Sub-positions (e.g. ASPL – Camping) are
 * assigned after selection, so scouts do not apply for them directly.
 */
function trp_position_application_defaults() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "UPDATE {$table} SET selection_method = 'elected' WHERE abbreviation IN ('SPL','PL') OR title IN ('Senior Patrol Leader','Patrol Leader')" );
	$aspl = $wpdb->get_col( "SELECT id FROM {$table} WHERE parent_id IS NULL AND ( abbreviation = 'ASPL' OR title = 'Assistant Senior Patrol Leader' )" );
	foreach ( $aspl as $id ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET selection_method = 'spl' WHERE id = %d OR parent_id = %d", $id, $id ) );
	}
	$wpdb->query( "UPDATE {$table} SET accepts_applications = 0 WHERE parent_id IS NOT NULL" );
	// phpcs:enable
}

/**
 * Abbreviation and "allows multiple" for the standard positions, keyed by title.
 *
 * @return array title => array( abbreviation|null, allows_multiple )
 */
function trp_default_position_details() {
	return apply_filters(
		'trp_default_position_details',
		array(
			'Senior Patrol Leader'              => array( 'SPL', 0 ),
			'Assistant Senior Patrol Leader'    => array( 'ASPL', 1 ),
			'Troop Guide'                       => array( 'TG', 1 ),
			'Patrol Leader'                     => array( 'PL', 1 ),
			'Instructor'                        => array( null, 1 ),
			'Quartermaster'                     => array( 'QM', 0 ),
			'Den Chief'                         => array( 'DC', 1 ),
			'Order of the Arrow Representative' => array( 'OA Rep', 0 ),
			'Outdoor Ethics Guide'              => array( 'OEG', 0 ),
			'Junior Assistant Scoutmaster'      => array( 'JASM', 1 ),
		)
	);
}

/**
 * The activation hook does not run when a plugin is updated by replacing
 * its files, so compare the stored version on each load and upgrade if needed.
 */
function trp_maybe_upgrade() {
	$installed = get_option( 'trp_db_version' );
	if ( $installed === TRP_DB_VERSION ) {
		return;
	}

	// 1.5.0: terms come from Settings instead of term posts. Must run before
	// dbDelta, which cannot drop the old column or its indexes.
	if ( $installed && version_compare( $installed, '1.5.0', '<' ) ) {
		trp_upgrade_terms_to_dates();
	}

	// 1.8.0: rank codes become rank numbers. Also before dbDelta, which changes the column types.
	if ( $installed && version_compare( $installed, '1.8.0', '<' ) ) {
		trp_upgrade_rank_codes_to_numbers();
	}

	trp_create_tables();

	// 1.1.0 added abbreviation / allows_multiple: fill them in for the standard
	// positions that were seeded before, without touching anything renamed.
	if ( $installed && version_compare( $installed, '1.1.0', '<' ) ) {
		global $wpdb;
		$table = $wpdb->prefix . 'trp_positions';
		foreach ( trp_default_position_details() as $title => $extra ) {
			$data = array( 'allows_multiple' => $extra[1] );
			if ( null !== $extra[0] ) {
				$data['abbreviation'] = $extra[0];
			}
			$wpdb->update( $table, $data, array( 'title' => $title ) );
		}
	}

	// 1.2.0 replaced positions.sub_title with sub-positions (parent_id).
	// dbDelta never drops columns, so remove it here.
	if ( $installed && version_compare( $installed, '1.2.0', '<' ) ) {
		global $wpdb;
		$table = $wpdb->prefix . 'trp_positions';
		if ( $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'sub_title'" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} DROP COLUMN sub_title" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	// 1.6.0 added how each position is filled and whether it takes applications.
	if ( $installed && version_compare( $installed, '1.6.0', '<' ) ) {
		trp_position_application_defaults();
	}

	// 1.7.1: applications matched to the roster stored the name as typed
	// (often only part of it); store the roster name instead.
	if ( $installed && version_compare( $installed, '1.7.1', '<' ) ) {
		global $wpdb;
		$apps   = $wpdb->prefix . 'trp_applications';
		$roster = $wpdb->prefix . 'trp_roster';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$apps} ap JOIN {$roster} r ON r.id = ap.roster_id SET ap.name_entered = LEFT(TRIM(CONCAT(COALESCE(NULLIF(r.goes_by, ''), r.first_name), ' ', r.last_name, IF(r.suffix IS NULL OR r.suffix = '', '', CONCAT(' ', r.suffix)))), 150)" );
	}

	// 1.7.2: "Add to Ballot" is its own status; it used to be "accepted" on an elected position.
	if ( $installed && version_compare( $installed, '1.7.2', '<' ) ) {
		global $wpdb;
		$apps      = $wpdb->prefix . 'trp_applications';
		$positions = $wpdb->prefix . 'trp_positions';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$apps} ap JOIN {$positions} pos ON pos.id = ap.position_id SET ap.status = 'ballot' WHERE ap.status = 'accepted' AND pos.selection_method = 'elected'" );
	}

	// 1.12.0: Patrol Assistant Scoutmaster (adult, assigned to a patrol).
	if ( $installed && version_compare( $installed, '1.12.0', '<' ) ) {
		trp_add_pasm_position();
	}

	// 1.23.0: every Eagle row is linked to a roster person (older Eagles are
	// added as alumni); names, school and board dates are read from the roster.
	if ( $installed && version_compare( $installed, '1.23.0', '<' ) && function_exists( 'trp_eagle_upgrade_roster_link' ) ) {
		trp_eagle_upgrade_roster_link();
	}

	// 1.25.0: adult positions are not limited to terms; their per-term
	// assignments are joined into runs (includes/ongoing.php).
	if ( $installed && version_compare( $installed, '1.25.0', '<' ) ) {
		trp_ongoing_upgrade();
	}

	// 1.28.0: sub-positions stop sharing their parent's access; each starts
	// with a copy of its parent's levels (includes/permissions.php).
	if ( $installed && version_compare( $installed, '1.28.0', '<' ) && function_exists( 'trp_access_upgrade_subs' ) ) {
		trp_access_upgrade_subs();
	}

	// 1.40.0: training tables; YPT dates on the roster become Y01 training rows.
	if ( ! $installed || version_compare( $installed, '1.40.0', '<' ) ) {
		trp_tr_upgrade();
	}

	// 1.42.0: award tables; the Texas Award is added (includes/awards.php).
	if ( ! $installed || version_compare( $installed, '1.42.0', '<' ) ) {
		trp_aw_seed();
	}

	// 1.43.0: merit badge and counselor tables; the merit badges are added (includes/merit-badges.php).
	if ( ! $installed || version_compare( $installed, '1.43.0', '<' ) ) {
		trp_mbc_seed();
	}

	update_option( 'trp_db_version', TRP_DB_VERSION );
}
add_action( 'plugins_loaded', 'trp_maybe_upgrade' );

/**
 * Add the Patrol Assistant Scoutmaster position (adult, assigned with the
 * patrol they help) unless a PASM position already exists.
 */
function trp_add_pasm_position() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $wpdb->get_var( "SELECT id FROM {$table} WHERE abbreviation = 'PASM' OR title = 'Patrol Assistant Scoutmaster'" ) ) {
		return;
	}
	$wpdb->insert(
		$table,
		array(
			'title'                => 'Patrol Assistant Scoutmaster',
			'abbreviation'         => 'PASM',
			'category'             => 'adult',
			'sort_order'           => 100,
			'allows_multiple'      => 1,
			'is_active'            => 1,
			'selection_method'     => 'coordinator',
			'accepts_applications' => 0,
		),
		array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d' )
	);
}

/**
 * Replace por_term_id (a term post ID) with term_start (the term's start date)
 * in assignments and patrol memberships. Each row gets the start date of the
 * term its old term post's start date falls in; rows whose term post had no
 * start date cannot be placed and are removed.
 */
function trp_upgrade_terms_to_dates() {
	global $wpdb;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	foreach ( array( 'trp_assignments', 'trp_patrol_members' ) as $name ) {
		$table = $wpdb->prefix . $name;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) || ! $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'por_term_id'" ) ) {
			continue;
		}

		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'term_start'" ) ) {
			$wpdb->query( "ALTER TABLE {$table} ADD term_start date NULL" );
		}

		// Old term post start date -> the term it falls in.
		$rows = $wpdb->get_results(
			"SELECT DISTINCT x.por_term_id, m.meta_value AS start
			FROM {$table} x JOIN {$wpdb->postmeta} m ON m.post_id = x.por_term_id AND m.meta_key = '_trp_por_start'",
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['start'] ) ) {
				$wpdb->update( $table, array( 'term_start' => trp_term_for_date( $row['start'] )['start'] ), array( 'por_term_id' => $row['por_term_id'] ) );
			}
		}
		$wpdb->query( "DELETE FROM {$table} WHERE term_start IS NULL" );

		foreach ( array_unique( $wpdb->get_col( "SHOW INDEX FROM {$table} WHERE Column_name = 'por_term_id'", 2 ) ) as $index ) {
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX `{$index}`" );
		}
		$wpdb->query( "ALTER TABLE {$table} DROP COLUMN por_term_id" );
	}
	// phpcs:enable
}
