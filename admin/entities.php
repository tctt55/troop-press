<?php
/**
 * Definitions of the custom tables for the admin screens.
 *
 * Each entity describes one table: its fields (used by the edit form and when
 * saving) and its list screen (columns, sorting, search, filters). The generic
 * code in admin.php and class-trp-records-table.php reads these definitions,
 * so a new column usually needs only a new entry here.
 *
 * Field types: text (optional 'suggest_cb' for typing suggestions), int,
 * date, checkbox, select (fixed 'options'), rel (options from an
 * 'options_cb' callback, stored as an ID), image (Media Library attachment ID).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Moved to includes/settings.php so the front end (applications form) can use it.
 *
 * function trp_admin_capability() {
 *     return apply_filters( 'trp_admin_capability', 'manage_options' );
 * }
 */

/**
 * @return array[] Entity definitions keyed by entity key (also used in page slugs).
 */
function trp_admin_entities() {
	global $wpdb;

	$roster      = $wpdb->prefix . 'trp_roster';
	$positions   = $wpdb->prefix . 'trp_positions';
	$assignments = $wpdb->prefix . 'trp_assignments';
	$patrols     = $wpdb->prefix . 'trp_patrols';
	$members     = $wpdb->prefix . 'trp_patrol_members';
	$applications = $wpdb->prefix . 'trp_applications';
	$current     = trp_term_current();

	$entities = array(
		'roster'      => array(
			'table'      => $roster,
			'menu'       => __( 'Roster', 'troop_press' ),
			'plural'     => __( 'Roster', 'troop_press' ),
			'singular'   => __( 'Person', 'troop_press' ),
			'timestamps' => true,
			'view_cb'    => 'trp_profile_render', // Profile page (admin/profile.php); names link here.
			'on_delete'  => 'trp_roster_on_delete',
			// 'form_rows'  => 'trp_unit_email_form_row', // Unit email (includes/unit-email.php), kept in trp_contacts.
			// 'after_save' => 'trp_unit_email_after_save',
			'form_rows'  => 'trp_roster_form_rows', // Unit email, then Emails and phones (includes/contacts.php), kept in trp_contacts.
			'after_save' => 'trp_roster_after_save',
			'in_use'     => array(
				array(
					'table'  => $assignments,
					'column' => 'roster_id',
				),
				array(
					'table'  => $wpdb->prefix . 'trp_patrol_members',
					'column' => 'roster_id',
				),
				array(
					'table'  => $applications,
					'column' => 'roster_id',
				),
			),
			'fields'     => array(
				'first_name'  => array(
					'label'    => __( 'First name', 'troop_press' ),
					'type'     => 'text',
					'max'      => 100,
					'required' => true,
				),
				'middle_name' => array(
					'label' => __( 'Middle name', 'troop_press' ),
					'type'  => 'text',
					'max'   => 100,
				),
				'last_name'   => array(
					'label'    => __( 'Last name', 'troop_press' ),
					'type'     => 'text',
					'max'      => 100,
					'required' => true,
				),
				'suffix'      => array(
					'label' => __( 'Suffix', 'troop_press' ),
					'type'  => 'text',
					'max'   => 15,
				),
				'goes_by'     => array(
					'label'       => __( 'Goes by', 'troop_press' ),
					'type'        => 'text',
					'max'         => 45,
					'description' => __( 'Nickname or preferred first name.', 'troop_press' ),
				),
				'member_type' => array(
					'label'    => __( 'Member type', 'troop_press' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'youth',
					'options'  => array(
						'youth'  => __( 'Youth', 'troop_press' ),
						'adult'  => __( 'Adult Leader', 'troop_press' ),
						'parent' => __( 'Parent', 'troop_press' ),
					),
				),
				'status'      => array(
					'label'    => __( 'Status', 'troop_press' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'active',
					'options'  => array(
						'active'   => __( 'Active', 'troop_press' ),
						'inactive' => __( 'Inactive', 'troop_press' ),
						'alumni'   => __( 'Alumni', 'troop_press' ),
					),
				),
				'remote'      => array(
					'label'       => __( 'Remote scout', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 0,
					'description' => __( 'Registered with the troop but doesn\'t take part locally (e.g. lives away). Left out of family registration links.', 'troop_press' ),
				),
				'bsa_id'      => array(
					'label'  => __( 'BSA ID', 'troop_press' ),
					'type'   => 'int',
					'class'  => 'regular-text',
					'min'    => 1,
					'max'    => 2147483647,
					'unique' => true,
				),
				'dob'         => array(
					'label'    => __( 'Date of birth', 'troop_press' ),
					'type'     => 'date',
					'personal' => true, // Hidden (and left as saved) for positions that hide personal details.
				),
				// Schools from TroopPress > Schools (0.4.58); filled from renewals.
				'elementary_school_id' => array(
					'label'      => __( 'Elementary school', 'troop_press' ),
					'type'       => 'rel',
					'options_cb' => 'trp_school_options_elementary',
				),
				'middle_school_id'     => array(
					'label'      => __( 'Middle school', 'troop_press' ),
					'type'       => 'rel',
					'options_cb' => 'trp_school_options_middle',
				),
				'high_school_id'       => array(
					'label'      => __( 'High school', 'troop_press' ),
					'type'       => 'rel',
					'options_cb' => 'trp_school_options_high',
				),
				'school'      => array(
					// 'label' => __( 'School', 'troop_press' ),
					'label'       => __( 'School (typed)', 'troop_press' ),
					'type'        => 'text',
					'max'         => 150,
					'description' => __( 'The old free-text school, used until a school is chosen above. Names typed here can be turned into schools on TroopPress > Schools.', 'troop_press' ),
				),
				'grad_year'   => array(
					'label'  => __( 'Graduation year', 'troop_press' ),
					'type'   => 'int',
					'widget' => 'grad_year', // Year dropdown + grade calculator (admin/grad-year.php).
					'min'    => 1900,
					'max'    => 2100,
				),
				'date_joined' => array(
					'label' => __( 'Date joined', 'troop_press' ),
					'type'  => 'date',
				),
				'date_left'   => array(
					'label'       => __( 'Date left', 'troop_press' ),
					'type'        => 'date',
					'description' => __( 'For someone no longer Active: their last day. Ranks, patrols and positions on their timeline stop here. Kept, but not used, if they become Active again.', 'troop_press' ),
				),
				'left_reason' => array(
					'label'      => __( 'Reason left', 'troop_press' ),
					'type'       => 'select',
					'options_cb' => 'trp_left_reasons',
				),
				'left_note'   => array(
					'label'       => __( 'Note', 'troop_press' ),
					'type'        => 'text',
					'max'         => 150,
					'description' => __( 'e.g. which troop they transferred to.', 'troop_press' ),
				),
				'wp_user_id'  => array(
					'label'       => __( 'Website user', 'troop_press' ),
					'type'        => 'rel',
					'options_cb'  => 'trp_admin_user_options',
					'description' => __( 'Optional: link this person to their login on this site.', 'troop_press' ),
				),
			),
			'list'       => array(
				'bulk_actions' => array( 'merge' => __( 'Merge (select 2)', 'troop_press' ) ), // admin/roster-merge.php.
				// Patrol is the scout's patrol in the current term (Patrol Assignments page).
				// 'select'   => 'r.*, cp.name AS patrol',
				// is_eagle: turning an Eagle "inactive" asks whether they are alumni instead.
				// 'select'   => 'r.*, cp.name AS patrol, ' . trp_roster_eagle_sql( 'r' ) . ' AS is_eagle',
				// eagle_id: their Eagle Tracker record, for the row link (0.4.45).
				'select'   => 'r.*, cp.name AS patrol, ' . trp_roster_eagle_sql( 'r' ) . " AS is_eagle, ( SELECT eg.id FROM {$wpdb->prefix}trp_eagles eg WHERE eg.roster_id = r.id ) AS eagle_id",
				'row_actions_cb' => 'trp_admin_roster_row_actions',
				'from'     => "{$roster} r
					LEFT JOIN {$members} cm ON cm.roster_id = r.id AND cm.term_start = '" . esc_sql( $current['start'] ) . "'
					LEFT JOIN {$patrols} cp ON cp.id = cm.patrol_id",
				'bulk'     => false,
				'primary'  => 'first_name',
				'link_columns' => array( 'last_name' ),
				'mobile_with'  => array( 'last_name' ), // Phones show "First Last" in the one visible column.
				'columns'  => array(
					'active'      => __( 'Active', 'troop_press' ),
					'first_name'  => __( 'First Name', 'troop_press' ),
					'last_name'   => __( 'Last Name', 'troop_press' ),
					'patrol'      => __( 'Patrol', 'troop_press' ),
					'member_type' => __( 'Type', 'troop_press' ),
					'status'      => __( 'Status', 'troop_press' ),
					'bsa_id'      => __( 'BSA ID', 'troop_press' ),
					'grad_year'   => __( 'Grad year', 'troop_press' ),
					'school'      => __( 'School', 'troop_press' ),
				// "2026-27 dues" when a renewal form is set (admin/dues.php, 0.4.54).
				) + ( function_exists( 'trp_dues_forms' ) && trp_dues_forms() ? array( 'dues' => trp_dues_column_label() ) : array() ),
				'sortable' => array(
					'first_name'  => array( 'r.first_name', 'r.last_name' ),
					'last_name'   => array( 'r.last_name', 'r.first_name' ),
					'patrol'      => array( 'cp.name IS NULL', 'cp.name', 'r.last_name' ),
					'member_type' => array( 'r.member_type' ),
					'status'      => array( 'r.status' ),
					'bsa_id'      => array( 'r.bsa_id' ),
					'grad_year'   => array( 'r.grad_year' ),
				),
				'default'  => array( 'last_name', 'asc' ),
				'tiebreak' => 'r.id ASC',
				'search'   => array( 'r.first_name', 'r.last_name', 'r.goes_by', 'r.bsa_id', 'cp.name' ),
				// Replaced by the Youth | Adult | Alumni | Inactive tabs below.
				// 'filters'  => array(
				// 	'member_type' => 'r.member_type',
				// 	'status'      => 'r.status',
				// ),
				// What the list shows when first opened (Settings > Roster).
				// 'filter_defaults' => array(
				// 	'member_type' => trp_get_setting( 'roster_default_type' ),
				// 	'status'      => trp_get_setting( 'roster_default_status' ),
				// ),
				// Tabs: active youth, active adults (leaders and parents), alumni, inactive.
				'views_column' => "CASE WHEN r.status = 'inactive' THEN 'inactive' WHEN r.status = 'alumni' THEN 'alumni' WHEN r.member_type = 'youth' THEN 'youth' ELSE 'adult' END",
				'views'        => array(
					'youth'    => array( __( 'Youth', 'troop_press' ), array( 'youth' ) ),
					'adult'    => array( __( 'Adult', 'troop_press' ), array( 'adult' ) ),
					'alumni'   => array( __( 'Alumni', 'troop_press' ), array( 'alumni' ) ),
					'inactive' => array( __( 'Inactive', 'troop_press' ), array( 'inactive' ) ),
					'all'      => array( __( 'All', 'troop_press' ), array() ),
				),
				'row_class' => 'trp_admin_roster_row_class',
				'render'   => array(
					'active'     => 'trp_admin_render_active_toggle',
					'first_name' => 'trp_admin_render_first_name',
					'last_name'  => 'trp_admin_render_last_name',
					'dues'       => 'trp_dues_render_cell', // admin/dues.php (0.4.54).
					'school'     => 'trp_school_render_cell', // Current school (0.4.58).
				),
			),
		),

		'patrols'     => array(
			'table'    => $patrols,
			'menu'     => __( 'Patrols', 'troop_press' ),
			'plural'   => __( 'Patrols', 'troop_press' ),
			'singular' => __( 'Patrol', 'troop_press' ),
			'in_use'   => array(
				array(
					'table'  => $assignments,
					'column' => 'patrol_id',
				),
				array(
					'table'  => $wpdb->prefix . 'trp_patrol_members',
					'column' => 'patrol_id',
				),
				array(
					'table'  => $applications,
					'column' => 'patrol_id',
				),
			),
			'fields'   => array(
				'name'      => array(
					'label'    => __( 'Patrol name', 'troop_press' ),
					'type'     => 'text',
					'max'      => 100,
					'required' => true,
				),
				'section'   => array(
					'label'       => __( 'Section', 'troop_press' ),
					'type'        => 'text',
					'max'         => 50,
					'suggest_cb'  => 'trp_admin_patrol_sections',
					// 'description' => __( 'Optional grouping, e.g. New Scout or Venture. Sections you have used before are suggested as you type.', 'troop_press' ),
					'description' => __( 'The section\'s acronym, e.g. RSP or OSP. Sections you have used before are suggested as you type; give them names and an order in Settings > Patrol roster.', 'troop_press' ),
				),
				'logo_id'   => array(
					'label' => __( 'Logo', 'troop_press' ),
					'type'  => 'image',
				),
				'is_active' => array(
					'label'       => __( 'Active', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 1,
					// 'description' => __( 'Untick for a patrol that no longer meets. Its history is kept.', 'troop_press' ),
					'description' => __( 'The default for terms. To turn a patrol on or off for one term only, use "Use this term" / "Not this term" on Patrol Assignments. Its history is kept either way.', 'troop_press' ),
				),
				// 0.4.59.
				'hide_public'  => array(
					'label'       => __( 'Hide from Patrols page', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 0,
					'description' => __( 'For a patrol used only for organizing. It is left off the Patrols page ([trp_patrols]) and the patrol roster\'s list; everything else (assignments, selection, reports) still uses it.', 'troop_press' ),
				),
				'email'        => array(
					'section'     => __( 'Group email addresses', 'troop_press' ),
					'label'       => __( 'Whole patrol', 'troop_press' ),
					'type'        => 'text',
					'max'         => 150,
					'description' => __( 'Optional. Shown as email buttons on the patrol roster ([trp_patrol_roster]). Leave blank to use the pattern in Settings, if there is one.', 'troop_press' ),
				),
				'email_pl'     => array(
					'label' => __( 'Patrol Leader', 'troop_press' ),
					'type'  => 'text',
					'max'   => 150,
				),
				'email_scouts' => array(
					'label' => __( 'Scouts', 'troop_press' ),
					'type'  => 'text',
					'max'   => 150,
				),
				'email_pasms'  => array(
					'label' => __( 'PASMs', 'troop_press' ),
					'type'  => 'text',
					'max'   => 150,
				),
			),
			'list'     => array(
				'select'   => 'pt.*',
				'from'     => "{$patrols} pt",
				'primary'  => 'name',
				'columns'  => array(
					'logo_id'   => __( 'Logo', 'troop_press' ),
					'name'      => __( 'Patrol Name', 'troop_press' ),
					'section'   => __( 'Section', 'troop_press' ),
					'is_active' => __( 'Active', 'troop_press' ),
				),
				'sortable' => array(
					'name'      => array( 'pt.name' ),
					'section'   => array( 'pt.section' ),
					'is_active' => array( 'pt.is_active' ),
				),
				'default'  => array( 'name', 'asc' ),
				'tiebreak' => 'pt.id ASC',
				'search'   => array( 'pt.name', 'pt.section' ),
			),
		),

		'positions'   => array(
			'table'    => $positions,
			'menu'     => __( 'Positions', 'troop_press' ),
			'plural'   => __( 'Positions', 'troop_press' ),
			'singular' => __( 'Position', 'troop_press' ),
			'validate' => 'trp_admin_validate_position',
			'after_save' => 'trp_ongoing_after_position_save', // Joins/splits assignments when "Not limited to terms" changes (includes/ongoing.php).
			'in_use'   => array(
				array(
					'table'  => $assignments,
					'column' => 'position_id',
				),
				array(
					'table'  => $positions,
					'column' => 'parent_id',
				),
				array(
					'table'  => $applications,
					'column' => 'position_id',
				),
			),
			'fields'   => array(
				'title'           => array(
					'label'       => __( 'Title', 'troop_press' ),
					'type'        => 'text',
					'max'         => 150,
					'required'    => true,
					'description' => __( 'For a sub-position, just the role, e.g. "Camping" under ASPL.', 'troop_press' ),
				),
				'abbreviation'    => array(
					'label'       => __( 'Abbreviation', 'troop_press' ),
					'type'        => 'text',
					'max'         => 20,
					'description' => __( 'e.g. SPL, ASPL, QM.', 'troop_press' ),
				),
				'parent_id'       => array(
					'label'       => __( 'Parent position', 'troop_press' ),
					'type'        => 'rel',
					'options_cb'  => 'trp_admin_parent_position_options',
					'description' => __( 'Leave blank for a main position. Choose one (e.g. ASPL) to make this a specific role within it.', 'troop_press' ),
				),
				'category'   => array(
					'label'    => __( 'Category', 'troop_press' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'youth',
					'options'  => array(
						'youth' => __( 'Youth', 'troop_press' ),
						'adult' => __( 'Adult', 'troop_press' ),
					),
				),
				'sort_order' => array(
					'label'       => __( 'Sort order', 'troop_press' ),
					'type'        => 'int',
					'default'     => 0,
					'description' => __( 'Lower numbers are listed first. Sub-positions are ordered within their parent.', 'troop_press' ),
				),
				'allows_multiple' => array(
					'label'       => __( 'Allows multiple', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 0,
					'description' => __( 'Tick if more than one person can hold this position at the same time (e.g. Patrol Leader).', 'troop_press' ),
				),
				'is_active'  => array(
					'label'       => __( 'Active', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 1,
					'description' => __( 'Untick to retire a position without losing past assignments.', 'troop_press' ),
				),
				'ongoing'    => array(
					'label'       => __( 'Not limited to terms', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 0,
					'description' => __( 'Tick for positions held until someone steps down (most adult positions). An assignment then carries on from term to term until it is given an end date. Changing this joins or splits the existing assignments.', 'troop_press' ),
				),

				// Positions page ([trp_positions], 0.4.61).
				'qualifications'       => array(
					'section'     => __( 'Positions page', 'troop_press' ),
					'label'       => __( 'Qualifications', 'troop_press' ),
					'type'        => 'textarea',
					'html'        => true,
					'description' => __( 'Anything beyond the rank, prior position and training set under Applications (those are listed too), e.g. "Elected by the troop". One per line, or basic HTML.', 'troop_press' ),
				),
				'expectations'         => array(
					'label'       => __( 'Expectations', 'troop_press' ),
					'type'        => 'textarea',
					'html'        => true,
					'description' => __( 'What the scout is expected to do in this position. One per line, or basic HTML.', 'troop_press' ),
				),
				'reports_to_id'        => array(
					'label'       => __( 'Reports to', 'troop_press' ),
					'type'        => 'rel',
					'options_cb'  => 'trp_por_page_youth_options',
					'description' => __( 'The youth leader this position reports to.', 'troop_press' ),
				),
				'mentor_ids'           => array(
					'label'       => __( 'Adult mentors', 'troop_press' ),
					'type'        => 'multi',
					'options_cb'  => 'trp_por_page_adult_options',
					'description' => __( 'Adult positions that mentor this one. The page shows whoever holds them now.', 'troop_press' ),
				),
				'resources'            => array(
					'label'       => __( 'Resources', 'troop_press' ),
					'type'        => 'textarea',
					'html'        => true,
					'description' => __( 'Training, handbooks and other links. Basic HTML (links, lists) is allowed; a line with just a web address becomes a link.', 'troop_press' ),
				),

				// Applications (form: [trp_por_application]).
				'selection_method'     => array(
					'section'  => __( 'Applications', 'troop_press' ),
					'label'    => __( 'How it is filled', 'troop_press' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'coordinator',
					'options'  => trp_selection_methods(),
				),
				'accepts_applications' => array(
					'label'       => __( 'Takes applications', 'troop_press' ),
					'type'        => 'checkbox',
					'default'     => 1,
					'description' => __( 'List this position on the application form.', 'troop_press' ),
				),
				'description'          => array(
					// 'label'       => __( 'Description', 'troop_press' ),
					'label'       => __( 'Job description', 'troop_press' ),
					'type'        => 'textarea',
					'html'        => true,
					// 'description' => __( 'Shown on the form when this position is chosen. Basic HTML (links, bold, lists) is allowed.', 'troop_press' ),
					'description' => __( 'Shown on the Positions page and on the application form when this position is chosen. Basic HTML (links, bold, lists) is allowed.', 'troop_press' ),
				),
				'image_id'             => array(
					'label'       => __( 'Image', 'troop_press' ),
					'type'        => 'image',
					'description' => __( 'Optional, shown with the description (e.g. the position patch).', 'troop_press' ),
				),
				'min_rank'             => array(
					'label'       => __( 'Minimum rank', 'troop_press' ),
					'type'        => 'select',
					'options_cb'  => 'trp_ranks',
					'description' => __( 'Requirements are shown on the form. Applicants who do not meet them can still apply; the review screen flags what is missing.', 'troop_press' ),
				),
				'prior_required'       => array(
					'label'       => __( 'Required prior position', 'troop_press' ),
					'type'        => 'multi',
					'options_cb'  => 'trp_app_prior_position_options',
					'description' => __( 'If you tick more than one, any one of them is enough.', 'troop_press' ),
				),
				'prior_preferred'      => array(
					'label'      => __( 'Preferred prior position', 'troop_press' ),
					'type'       => 'multi',
					'options_cb' => 'trp_app_prior_position_options',
				),
				'training_required'    => array(
					'label'      => __( 'Required training', 'troop_press' ),
					'type'       => 'multi',
					'options_cb' => 'trp_trainings',
				),
				'training_preferred'   => array(
					'label'      => __( 'Preferred training', 'troop_press' ),
					'type'       => 'multi',
					'options_cb' => 'trp_trainings',
				),
				'questions'            => array(
					'label'       => __( 'Extra questions', 'troop_press' ),
					'type'        => 'questions',
					'description' => __( 'Asked only of scouts applying for this position (e.g. "What instrument do you play?" for Bugler). Drag rows to reorder.', 'troop_press' ),
				),
			),
			'list'     => array(
				'select'   => 'pos.*, par.title AS parent_title',
				'from'     => "{$positions} pos LEFT JOIN {$positions} par ON par.id = pos.parent_id",
				'primary'  => 'title',
				'columns'  => array(
					'title'                => __( 'Title', 'troop_press' ),
					'abbreviation'         => __( 'Abbreviation', 'troop_press' ),
					'category'             => __( 'Category', 'troop_press' ),
					'sort_order'           => __( 'Sort order', 'troop_press' ),
					'allows_multiple'      => __( 'Multiple', 'troop_press' ),
					'selection_method'     => __( 'Filled by', 'troop_press' ),
					'accepts_applications' => __( 'Applications', 'troop_press' ),
					'ongoing'              => __( 'Not limited to terms', 'troop_press' ),
					'is_active'            => __( 'Active', 'troop_press' ),
				),
				'sortable' => array(
					'title'            => array( 'pos.title' ),
					'abbreviation'     => array( 'pos.abbreviation' ),
					'category'         => array( 'COALESCE(par.category, pos.category)' ),
					'selection_method' => array( 'pos.selection_method' ),
					'is_active'        => array( 'pos.is_active' ),
				),
				'default'  => array( 'category', 'desc' ),
				// Keep sub-positions directly under their parent.
				'tiebreak' => 'COALESCE(par.sort_order, pos.sort_order) ASC, COALESCE(par.id, pos.id) ASC, pos.parent_id IS NOT NULL ASC, pos.sort_order ASC, pos.title ASC',
				'search'   => array( 'pos.title', 'pos.abbreviation', 'par.title' ),
				'filters'  => array(
					'category' => 'pos.category',
				),
				'render'   => array(
					'title' => 'trp_admin_render_position_title',
				),
			),
		),

		'assignments' => array(
			'table'    => $assignments,
			'menu'     => __( 'Assignments', 'troop_press' ),
			'plural'   => __( 'Assignments', 'troop_press' ),
			'singular' => __( 'Assignment', 'troop_press' ),
			'validate' => 'trp_admin_validate_assignment',
			'can_delete' => 'trp_admin_assignment_deletable',
			'fields'   => array(
				'term_start'  => array(
					'label'       => __( 'Term', 'troop_press' ),
					'type'        => 'select',
					'required'    => true,
					'options_cb'  => 'trp_term_options',
					'default'     => trp_term_current()['start'],
					'description' => __( 'Term dates are set in TroopPress > Settings. For a position not limited to terms: the term it started; it carries on until the end date.', 'troop_press' ),
				),
				'position_id' => array(
					'label'      => __( 'Position', 'troop_press' ),
					'type'       => 'rel',
					'required'   => true,
					'options_cb' => 'trp_admin_position_options',
				),
				'roster_id'   => array(
					'label'      => __( 'Person', 'troop_press' ),
					'type'       => 'rel',
					'required'   => true,
					'options_cb' => 'trp_admin_roster_options',
				),
				'patrol_id'   => array(
					'label'      => __( 'Patrol', 'troop_press' ),
					'type'       => 'rel',
					'options_cb' => 'trp_admin_patrol_options',
				),
				'note'        => array(
					'label'       => __( 'Note', 'troop_press' ),
					'type'        => 'text',
					'max'         => 150,
					'description' => __( 'e.g. "Meetings ASPL".', 'troop_press' ),
				),
				'start_date'  => array(
					'label'       => __( 'Start date', 'troop_press' ),
					'type'        => 'date',
					'description' => __( 'Leave blank if the person served the whole term.', 'troop_press' ),
				),
				'end_date'    => array(
					'label' => __( 'End date', 'troop_press' ),
					'type'  => 'date',
				),
				'sort_order'  => array(
					'label'       => __( 'Sort order', 'troop_press' ),
					'type'        => 'int',
					'default'     => 0,
					'description' => __( 'Orders people who hold the same position in a term.', 'troop_press' ),
				),
			),
			'list'     => array(
				'select'   => "a.*, CONCAT(r.last_name, ', ', r.first_name) AS person_name, pos.title AS position_title, pp.title AS position_parent_title, pp.abbreviation AS position_parent_abbr",
				'from'     => "{$assignments} a
					LEFT JOIN {$roster} r ON r.id = a.roster_id
					LEFT JOIN {$positions} pos ON pos.id = a.position_id
					LEFT JOIN {$positions} pp ON pp.id = pos.parent_id",
				'primary'  => 'position',
				'columns'  => array(
					'position' => __( 'Position', 'troop_press' ),
					'person'   => __( 'Person', 'troop_press' ),
					'term'     => __( 'Term', 'troop_press' ),
					'dates'    => __( 'Dates', 'troop_press' ),
					'note'     => __( 'Note', 'troop_press' ),
				),
				'sortable' => array(
					'position' => array( 'COALESCE(pp.sort_order, pos.sort_order)', 'pos.sort_order', 'pos.title' ),
					'person'   => array( 'r.last_name', 'r.first_name' ),
					'term'     => array( 'a.term_start' ),
					'dates'    => array( 'a.start_date' ),
				),
				'default'  => array( 'term', 'desc' ),
				'tiebreak' => 'COALESCE(pp.sort_order, pos.sort_order) ASC, COALESCE(pp.id, pos.id) ASC, pos.parent_id IS NOT NULL ASC, pos.sort_order ASC, a.sort_order ASC, a.id ASC',
				'search'   => array( 'r.first_name', 'r.last_name', 'r.goes_by', 'pos.title', 'pos.abbreviation', 'pp.title', 'pp.abbreviation', 'a.note' ),
				'filters'  => array(
					// 'term_start'  => 'a.term_start',
					// Held in the term (ongoing positions: runs that cover it), includes/ongoing.php.
					'term_start'  => function ( $term ) {
						return trp_assignment_in_term_sql( $term, 'a' );
					},
					'position_id' => 'a.position_id',
				),
				'render'   => array(
					'position' => 'trp_admin_render_assignment_position',
					'person'   => 'trp_admin_render_assignment_person',
					'term'     => 'trp_admin_render_assignment_term',
					'dates'    => 'trp_admin_render_assignment_dates',
				),
			),
		),

		// Submitted from the public form; leaders review, they do not add.
		// Only the review fields below are editable (see admin/applications.php).
		'applications' => array(
			'table'         => $applications,
			'menu'          => __( 'Applications', 'troop_press' ),
			'plural'        => __( 'POR Applications', 'troop_press' ),
			'singular'      => __( 'Application', 'troop_press' ),
			'can_add'       => false,
			'edit_cb'       => 'trp_app_render_review',
			'edit_label'    => __( 'Review', 'troop_press' ),
			'timestamps'    => true,
			'after_save'    => 'trp_app_after_save', // Accepting makes the POR assignment.
			'validate'      => 'trp_app_validate_review', // The status must fit how the position is filled.
			'redirect_cb'   => 'trp_app_after_save_redirect', // Back to the tab it was opened from.
			'fields'        => array(
				'status'         => array(
					'label'    => __( 'Status', 'troop_press' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'submitted',
					'options'  => trp_app_statuses(),
				),
				// With status Assigned (0.4.31): the position they were given instead.
				'assigned_position_id' => array(
					'label'       => __( 'Assigned position', 'troop_press' ),
					'type'        => 'rel',
					'options_cb'  => 'trp_app_assign_position_options',
					'description' => __( 'Saving gives the scout this position for the term (Bulk Assign).', 'troop_press' ),
				),
				'roster_id'      => array(
					'label'       => __( 'Roster match', 'troop_press' ),
					'type'        => 'rel',
					'options_cb'  => 'trp_admin_roster_options',
					'description' => __( 'The person on the roster who applied. Set this if the scout was not matched automatically.', 'troop_press' ),
				),
				'reviewer_notes' => array(
					'label'       => __( 'Notes', 'troop_press' ),
					'type'        => 'textarea',
					'description' => __( 'Only leaders see these.', 'troop_press' ),
				),
			),
			// Filters on columns that are not editable.
			'filter_fields' => array(
				'term_start'  => array(
					'label'      => __( 'Term', 'troop_press' ),
					'type'       => 'select',
					'options_cb' => 'trp_term_options',
				),
				'position_id' => array(
					'label'      => __( 'Position', 'troop_press' ),
					'type'       => 'rel',
					'options_cb' => 'trp_admin_position_options',
				),
			),
			'list'          => array(
				'select'   => 'ap.*, pos.title AS position_title, pp.title AS position_parent_title, pp.abbreviation AS position_parent_abbr, r.first_name, r.last_name, r.goes_by, pt.name AS patrol_name',
				'from'     => "{$applications} ap
					LEFT JOIN {$roster} r ON r.id = ap.roster_id
					LEFT JOIN {$positions} pos ON pos.id = ap.position_id
					LEFT JOIN {$positions} pp ON pp.id = pos.parent_id
					LEFT JOIN {$patrols} pt ON pt.id = ap.patrol_id",
				'primary'  => 'name',
				'columns'  => array(
					'name'       => __( 'Name', 'troop_press' ),
					'position'   => __( 'Position', 'troop_press' ),
					'patrol'     => __( 'Patrol', 'troop_press' ),
					'check'      => __( 'Requirements', 'troop_press' ),
					'status'     => __( 'Status', 'troop_press' ),
					'term'       => __( 'Term', 'troop_press' ),
					'created_at' => __( 'Submitted', 'troop_press' ),
				),
				'sortable' => array(
					'name'       => array( 'COALESCE(r.last_name, ap.name_entered)', 'r.first_name' ),
					'position'   => array( 'COALESCE(pp.sort_order, pos.sort_order)', 'pos.parent_id IS NOT NULL', 'pos.sort_order' ),
					'patrol'     => array( 'pt.name' ),
					// Review order (as listed in trp_app_statuses()), not alphabetical; then by name.
					'status'     => array( "FIELD(ap.status, '" . implode( "', '", array_map( 'esc_sql', array_keys( trp_app_statuses() ) ) ) . "')", 'COALESCE(r.last_name, ap.name_entered)', 'r.first_name' ),
					'term'       => array( 'ap.term_start' ),
					'created_at' => array( 'ap.created_at' ),
				),
				'default'  => array( 'created_at', 'desc' ),
				'tiebreak' => 'ap.id DESC',
				'search'   => array( 'ap.name_entered', 'r.first_name', 'r.last_name', 'r.goes_by', 'ap.scout_email', 'ap.parent_email', 'pos.title', 'pos.abbreviation' ),
				'filters'  => array(
					'term_start'  => 'ap.term_start',
					'position_id' => 'ap.position_id',
					// 'status'      => 'ap.status', // Replaced by the status tabs below.
				),
				// Opens on the term applications are being taken for.
				'filter_defaults' => array(
					'term_start' => trp_app_term()['start'],
				),
				// Status tabs: label, statuses (none = all).
				'views_column' => 'ap.status',
				'views'        => array(
					'submitted' => array( __( 'Submitted', 'troop_press' ), array( 'submitted' ) ),
					'review'    => array( __( 'In Review', 'troop_press' ), array( 'follow_up', 'tentative', 'pending_election' ) ),
					'approved'  => array( __( 'Approved', 'troop_press' ), array( 'ballot', 'pick_list', 'accepted', 'assigned' ) ),
					'closed'    => array( __( 'Closed', 'troop_press' ), array( 'declined', 'withdrawn' ) ),
					'all'       => array( __( 'All', 'troop_press' ), array() ),
				),
				'render'   => array(
					'name'       => 'trp_app_render_name_cell',
					'position'   => 'trp_admin_render_assignment_position',
					'patrol'     => 'trp_app_render_patrol_cell',
					'status'     => 'trp_app_render_status_cell',
					'check'      => 'trp_app_render_check_cell',
					'term'       => 'trp_admin_render_assignment_term',
					'created_at' => 'trp_app_render_submitted_cell',
				),
			),
		),
	);

	return apply_filters( 'trp_admin_entities', $entities );
}

/**
 * Options for a select or rel field, as value => label.
 *
 * @param array $field Field definition.
 * @return array
 */
function trp_admin_field_options( $field ) {
	static $cache = array();

	if ( isset( $field['options'] ) ) {
		return $field['options'];
	}
	if ( empty( $field['options_cb'] ) || ! is_callable( $field['options_cb'] ) ) {
		return array();
	}
	$cb = $field['options_cb'];
	if ( ! isset( $cache[ $cb ] ) ) {
		$cache[ $cb ] = (array) call_user_func( $cb );
	}
	return $cache[ $cb ];
}

/* ----- Option lists for rel fields ----- */

/*
 * Retired: terms used to be trp_por_term posts. They now come from
 * TroopPress > Settings (see trp_term_options() in includes/terms.php).
 *
 * function trp_admin_term_options() {
 *     $posts = get_posts( array( 'post_type' => 'trp_por_term', ... ) );
 *     ...
 * }
 */

function trp_admin_roster_options() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_roster';
	$rows  = $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, status FROM {$table} ORDER BY last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$options = array();
	foreach ( (array) $rows as $row ) {
		$options[ $row['id'] ] = trp_admin_person_label( $row ) . ( 'active' !== $row['status'] ? ' (' . $row['status'] . ')' : '' );
	}
	return $options;
}

/**
 * Add / Edit assignment: the Person list shows only people of the chosen
 * position's age group (youth positions: youth; adult positions: adult
 * leaders). "Show everyone" lists the rest too (e.g. a scout who turned 18),
 * and whoever is already chosen always stays. Saving does not check this.
 */
function trp_admin_assignment_person_filter() {
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'assignments' !== trp_admin_current_key() || ! in_array( $action, array( 'new', 'edit' ), true ) ) {
		return;
	}
	global $wpdb;
	$P    = $wpdb->prefix;
	$data = array(
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		'pos'    => array_map( 'strval', wp_list_pluck( (array) $wpdb->get_results( "SELECT id, category FROM {$P}trp_positions", OBJECT_K ), 'category' ) ),
		'people' => array_map( 'strval', wp_list_pluck( (array) $wpdb->get_results( "SELECT id, member_type FROM {$P}trp_roster", OBJECT_K ), 'member_type' ) ),
		// phpcs:enable
		'all'    => __( 'Show everyone', 'troop_press' ),
		'youth'  => __( 'Showing youth, for a youth position.', 'troop_press' ),
		'adult'  => __( 'Showing adult leaders, for an adult position.', 'troop_press' ),
	);
	wp_register_script( 'trp-assignment-person', false, array(), TRP_VERSION, true );
	wp_enqueue_script( 'trp-assignment-person' );
	wp_add_inline_script(
		'trp-assignment-person',
		'(function () {
	var D = ' . wp_json_encode( $data ) . ';
	function start() {
		var pos = document.getElementById("trp-position_id"), who = document.getElementById("trp-roster_id");
		if (!pos || !who) { return; }
		var all = Array.prototype.slice.call(who.options).map(function (o) { return { value: o.value, text: o.text }; });
		var note = document.createElement("p");
		note.className = "description trp-person-filter";
		note.innerHTML = "<span></span> <label><input type=\"checkbox\"> " + D.all.replace(/</g, "&lt;") + "</label>";
		who.parentNode.insertBefore(note, who.nextSibling);
		var msg = note.querySelector("span"), box = note.querySelector("input");
		function apply() {
			var cat = D.pos[pos.value] || "", keep = who.value, want = cat === "adult" ? "adult" : "youth";
			var show = !cat || box.checked;
			who.innerHTML = "";
			all.forEach(function (o) {
				if (show || o.value === "" || o.value === keep || D.people[o.value] === want) {
					var opt = new Option(o.text, o.value);
					who.add(opt);
				}
			});
			who.value = keep;
			msg.textContent = cat && !box.checked ? D[want] : "";
		}
		pos.addEventListener("change", apply);
		box.addEventListener("change", apply);
		apply();
	}
	if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", start); } else { start(); }
}());'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_admin_assignment_person_filter' );

function trp_admin_position_options() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		"SELECT pos.id, pos.title, pos.is_active, par.title AS parent_title, par.abbreviation AS parent_abbr
		FROM {$table} pos LEFT JOIN {$table} par ON par.id = pos.parent_id
		ORDER BY COALESCE(par.category, pos.category) DESC, COALESCE(par.sort_order, pos.sort_order), COALESCE(par.id, pos.id), pos.parent_id IS NOT NULL, pos.sort_order, pos.title",
		ARRAY_A
	);

	$options = array();
	foreach ( (array) $rows as $row ) {
		$label = $row['title'];
		if ( null !== $row['parent_title'] ) {
			$label = ( $row['parent_abbr'] ? $row['parent_abbr'] : $row['parent_title'] ) . ' – ' . $label;
		}
		if ( ! (int) $row['is_active'] ) {
			$label .= ' ' . __( '(inactive)', 'troop_press' );
		}
		$options[ $row['id'] ] = $label;
	}
	return $options;
}

/**
 * Main (top-level) positions, for the "Parent position" dropdown.
 */
function trp_admin_parent_position_options() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	$rows  = $wpdb->get_results( "SELECT id, title, abbreviation FROM {$table} WHERE parent_id IS NULL ORDER BY category DESC, sort_order, title", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$options = array();
	foreach ( (array) $rows as $row ) {
		$options[ $row['id'] ] = $row['title'] . ( $row['abbreviation'] ? ' (' . $row['abbreviation'] . ')' : '' );
	}
	return $options;
}

function trp_admin_patrol_options() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_patrols';
	$rows  = $wpdb->get_results( "SELECT id, name, is_active FROM {$table} ORDER BY is_active DESC, name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$options = array();
	foreach ( (array) $rows as $row ) {
		$options[ $row['id'] ] = $row['name'] . ( (int) $row['is_active'] ? '' : ' ' . __( '(inactive)', 'troop_press' ) );
	}
	return $options;
}

/**
 * Sections already used, offered as suggestions on the patrol form.
 *
 * @return string[]
 */
function trp_admin_patrol_sections() {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_patrols';
	return $wpdb->get_col( "SELECT DISTINCT section FROM {$table} WHERE section IS NOT NULL AND section <> '' ORDER BY section" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function trp_admin_user_options() {
	$users = get_users(
		array(
			'fields'  => array( 'ID', 'display_name', 'user_login' ),
			'orderby' => 'display_name',
		)
	);

	$options = array();
	foreach ( $users as $user ) {
		$options[ $user->ID ] = $user->display_name . ' (' . $user->user_login . ')';
	}
	return $options;
}

/* ----- List cell renderers (return escaped HTML) ----- */

/**
 * "Last, First" plus the "goes by" name when it differs.
 *
 * @param array $row Roster row.
 * @return string Plain text (not escaped).
 */
function trp_admin_person_label( $row ) {
	$label = $row['last_name'] . ', ' . $row['first_name'];
	if ( ! empty( $row['goes_by'] ) && $row['goes_by'] !== $row['first_name'] ) {
		$label .= ' "' . $row['goes_by'] . '"';
	}
	return $label;
}

/** First name, plus the "goes by" name when it differs. */
function trp_admin_render_first_name( $item ) {
	$label = $item['first_name'];
	if ( ! empty( $item['goes_by'] ) && $item['goes_by'] !== $item['first_name'] ) {
		$label .= ' "' . $item['goes_by'] . '"';
	}
	return esc_html( $label );
}

/** Last name, plus suffix. */
function trp_admin_render_last_name( $item ) {
	return esc_html( $item['last_name'] . ( ! empty( $item['suffix'] ) ? ' ' . $item['suffix'] : '' ) );
}

/**
 * Roster row links: add their Eagle Tracker page when they have one (0.4.45).
 *
 * @param array $actions Links.
 * @param array $item    Row (with eagle_id).
 * @return array
 */
function trp_admin_roster_row_actions( $actions, $item ) {
	if ( ! empty( $item['eagle_id'] ) && current_user_can( TRP_EAGLE_CAP ) && function_exists( 'trp_eagle_url' ) ) {
		$link = array( 'eagle' => '<a href="' . esc_url( trp_eagle_url( array( 'action' => 'edit', 'id' => (int) $item['eagle_id'] ) ) ) . '">' . esc_html__( 'Eagle Tracker', 'troop_press' ) . '</a>' );
		$at   = array_search( 'edit', array_keys( $actions ), true );
		$actions = false === $at ? $actions + $link : array_slice( $actions, 0, $at + 1, true ) + $link + array_slice( $actions, $at + 1, null, true );
	}
	return $actions;
}

/** Switch that turns the person active or inactive (saved by AJAX). */
/**
 * SQL that is 1 when a roster person has earned Eagle: an Eagle Tracker
 * record with a board date or year, or Eagle (rank 7+) in their ranks.
 *
 * @param string $alias Roster table alias.
 * @return string
 */
function trp_roster_eagle_sql( $alias = 'r' ) {
	global $wpdb;
	return "( EXISTS ( SELECT 1 FROM {$wpdb->prefix}trp_eagles eg WHERE eg.roster_id = {$alias}.id AND ( eg.eagle_bor IS NOT NULL OR eg.eagle_year IS NOT NULL ) )
		OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}trp_scout_ranks sr WHERE sr.bsa_id = {$alias}.bsa_id AND sr.rank_level >= 7 ) )";
}

function trp_admin_render_active_toggle( $item ) {
	return sprintf(
		// '<label class="trp-switch"><input type="checkbox" role="switch" class="trp-active-toggle" data-id="%d"%s aria-label="%s"><span class="trp-switch-track" aria-hidden="true"></span></label>',
		// '<label class="trp-switch"><input type="checkbox" role="switch" class="trp-active-toggle" data-id="%d"%s' . ( ! empty( $item['is_eagle'] ) ? ' data-eagle="1" data-name="' . esc_attr( trim( ( $item['goes_by'] ? $item['goes_by'] : $item['first_name'] ) . ' ' . $item['last_name'] ) ) . '"' : '' ) . ' aria-label="%s"><span class="trp-switch-track" aria-hidden="true"></span></label>',
		// Everyone has data-name now: switching anyone off asks when and why they left (1.27.0).
		'<label class="trp-switch"><input type="checkbox" role="switch" class="trp-active-toggle" data-id="%d"%s' . ( ! empty( $item['is_eagle'] ) ? ' data-eagle="1"' : '' ) . ' data-name="' . str_replace( '%', '%%', esc_attr( trim( ( $item['goes_by'] ? $item['goes_by'] : $item['first_name'] ) . ' ' . $item['last_name'] ) ) ) . '" aria-label="%s"><span class="trp-switch-track" aria-hidden="true"></span></label>',
		(int) $item['id'],
		checked( 'active', $item['status'], false ),
		/* translators: %s: person's name */
		esc_attr( sprintf( __( 'Active: %s', 'troop_press' ), $item['first_name'] . ' ' . $item['last_name'] ) )
	);
}

/** Roster rows for people who are not active are greyed out. */
function trp_admin_roster_row_class( $item ) {
	return 'active' === $item['status'] ? '' : 'trp-row-inactive';
}

function trp_admin_render_assignment_position( $item ) {
	if ( null === $item['position_title'] ) {
		/* translators: %d: position ID */
		return esc_html( sprintf( __( '(missing position #%d)', 'troop_press' ), $item['position_id'] ) );
	}
	$label = $item['position_title'];
	if ( ! empty( $item['position_parent_title'] ) ) {
		$parent = ! empty( $item['position_parent_abbr'] ) ? $item['position_parent_abbr'] : $item['position_parent_title'];
		$label  = $parent . ' – ' . $label;
	}
	return esc_html( $label );
}

/**
 * Positions list: sub-positions are indented under their parent.
 *
 * @param array $item Position row (with parent_title).
 * @return string
 */
function trp_admin_render_position_title( $item ) {
	if ( empty( $item['parent_id'] ) ) {
		return esc_html( $item['title'] );
	}
	return '— ' . esc_html( $item['title'] ) . ' <span class="description">(' . esc_html( (string) $item['parent_title'] ) . ')</span>';
}

function trp_admin_render_assignment_person( $item ) {
	if ( null === $item['person_name'] ) {
		/* translators: %d: roster ID */
		return esc_html( sprintf( __( '(missing person #%d)', 'troop_press' ), $item['roster_id'] ) );
	}
	return esc_html( $item['person_name'] );
}

function trp_admin_render_assignment_term( $item ) {
	if ( trp_position_is_ongoing( $item['position_id'] ) ) {
		$end = $item['end_date'] ? trp_term_label( trp_term_for_date( $item['end_date'] )['start'] ) : __( 'now', 'troop_press' );
		$from = trp_term_label( $item['term_start'] );
		return esc_html( $from === $end ? $from : $from . ' – ' . $end );
	}
	return esc_html( trp_term_label( $item['term_start'] ) );
}

function trp_admin_render_assignment_dates( $item ) {
	$format = get_option( 'date_format' );
	if ( trp_position_is_ongoing( $item['position_id'] ) ) {
		$start = mysql2date( $format, $item['start_date'] ? $item['start_date'] : $item['term_start'] );
		/* translators: %s: date */
		return esc_html( $item['end_date'] ? $start . ' – ' . mysql2date( $format, $item['end_date'] ) : sprintf( __( 'Since %s', 'troop_press' ), $start ) );
	}
	$start  = $item['start_date'] ? mysql2date( $format, $item['start_date'] ) : '';
	$end    = $item['end_date'] ? mysql2date( $format, $item['end_date'] ) : '';

	if ( '' === $start && '' === $end ) {
		return esc_html__( 'Full term', 'troop_press' );
	}
	return esc_html( ( '' !== $start ? $start : '…' ) . ' – ' . ( '' !== $end ? $end : '…' ) );
}

/* ----- Extra validation ----- */

/**
 * Sub-positions are one level deep: a position cannot be its own parent,
 * and a position that has sub-positions cannot itself be moved under another.
 *
 * @param array $data Sanitized position values.
 * @param int   $id   Position being edited, 0 for new.
 * @return string[] Error messages.
 */
function trp_admin_validate_position( $data, $id = 0 ) {
	global $wpdb;

	if ( empty( $data['parent_id'] ) ) {
		return array();
	}
	if ( $id && (int) $data['parent_id'] === (int) $id ) {
		return array( __( 'A position cannot be its own parent.', 'troop_press' ) );
	}
	if ( $id ) {
		$table    = $wpdb->prefix . 'trp_positions';
		$children = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE parent_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $children ) {
			return array( __( 'This position has its own sub-positions, so it cannot be placed under another position.', 'troop_press' ) );
		}
	}
	return array();
}

/**
 * Dates must be in order, and a position that does not allow multiple
 * people cannot have two overlapping assignments in the same term.
 *
 * @param array $data Sanitized assignment values.
 * @param int   $id   Assignment being edited, 0 for new.
 * @return string[] Error messages.
 */
/**
 * Checks for a run of a position not limited to terms: the start falls in
 * the starting term, the end is after the start, and (one-person positions)
 * no other run overlaps it. Term locks do not apply: a run that began in a
 * locked term can still be ended.
 *
 * @param array $data Sanitized assignment values.
 * @param int   $id   Assignment being edited, 0 for new.
 * @return string[] Error messages.
 */
function trp_admin_validate_ongoing_assignment( $data, $id = 0 ) {
	global $wpdb;
	$term  = trp_term_for_date( $data['term_start'] );
	$start = $data['start_date'] ? $data['start_date'] : $data['term_start'];
	if ( $data['start_date'] && ( $data['start_date'] < $data['term_start'] || $data['start_date'] > $term['end'] ) ) {
		return array(
			sprintf(
				/* translators: 1: term label, 2: first day, 3: last day */
				__( 'The start date must fall within the %1$s term (%2$s – %3$s), the term it started. Leave it blank if they started at the beginning of the term.', 'troop_press' ),
				$term['label'],
				mysql2date( get_option( 'date_format' ), $data['term_start'] ),
				mysql2date( get_option( 'date_format' ), $term['end'] )
			),
		);
	}
	if ( $data['end_date'] && $data['end_date'] < $start ) {
		return array( __( 'End date cannot be before the start.', 'troop_press' ) );
	}
	$P        = $wpdb->prefix;
	$position = $wpdb->get_row( $wpdb->prepare( "SELECT title, allows_multiple FROM {$P}trp_positions WHERE id = %d", $data['position_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// The same person twice at once, or (one-person positions) anyone else.
	$sql  = "SELECT CONCAT(r.first_name, ' ', r.last_name) AS name, a.roster_id
		FROM {$P}trp_assignments a LEFT JOIN {$P}trp_roster r ON r.id = a.roster_id
		WHERE a.position_id = %d AND a.id <> %d
		AND ( a.end_date IS NULL OR a.end_date >= %s )";
	$args = array( $data['position_id'], $id, $start );
	if ( $data['end_date'] ) {
		$sql   .= ' AND COALESCE( a.start_date, a.term_start ) <= %s';
		$args[] = $data['end_date'];
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) as $other ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( isset( $data['roster_id'] ) && (int) $other['roster_id'] === (int) $data['roster_id'] ) {
			return array( __( 'This person already holds this position for some of those dates. Edit that assignment instead (or give it an end date).', 'troop_press' ) );
		}
		if ( $position && ! (int) $position['allows_multiple'] ) {
			return array(
				sprintf(
					/* translators: 1: position title, 2: person's name */
					__( '%1$s allows only one person at a time, and %2$s holds it for some of those dates. Give that assignment an end date first, or tick "Allows multiple" on the position.', 'troop_press' ),
					$position['title'],
					$other['name']
				),
			);
		}
	}
	return array();
}

/**
 * Assignments in a locked term cannot be deleted.
 *
 * @param int $id Assignment ID.
 * @return bool
 */
function trp_admin_assignment_deletable( $id ) {
	global $wpdb;
	$term = $wpdb->get_var( $wpdb->prepare( "SELECT term_start FROM {$wpdb->prefix}trp_assignments WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return ! ( $term && trp_term_is_locked( $term ) );
}

function trp_admin_validate_assignment( $data, $id = 0 ) {
	global $wpdb;

	// Positions not limited to terms: one run from a start to an end date (includes/ongoing.php).
	if ( ! empty( $data['position_id'] ) && trp_position_is_ongoing( $data['position_id'] ) ) {
		return trp_admin_validate_ongoing_assignment( $data, $id );
	}

	// Locked terms: no changes into, or out of, them.
	if ( trp_term_is_locked( $data['term_start'] ) ) {
		return array( trp_term_locked_message( $data['term_start'] ) );
	}
	if ( $id ) {
		$old_term = $wpdb->get_var( $wpdb->prepare( "SELECT term_start FROM {$wpdb->prefix}trp_assignments WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $old_term && trp_term_is_locked( $old_term ) ) {
			return array( trp_term_locked_message( $old_term ) );
		}
	}

	if ( $data['start_date'] && $data['end_date'] && $data['end_date'] < $data['start_date'] ) {
		return array( __( 'End date cannot be before the start date.', 'troop_press' ) );
	}

	// Mid-term start/end dates must fall inside the term.
	$term = trp_term_for_date( $data['term_start'] );
	foreach ( array( 'start_date', 'end_date' ) as $field ) {
		if ( $data[ $field ] && ( $data[ $field ] < $data['term_start'] || $data[ $field ] > $term['end'] ) ) {
			return array(
				sprintf(
					/* translators: 1: term label, 2: first day, 3: last day */
					__( 'Start and end dates must fall within the %1$s term (%2$s – %3$s). Leave them blank if the person served the whole term.', 'troop_press' ),
					$term['label'],
					mysql2date( get_option( 'date_format' ), $data['term_start'] ),
					mysql2date( get_option( 'date_format' ), $term['end'] )
				),
			);
		}
	}

	$positions   = $wpdb->prefix . 'trp_positions';
	$assignments = $wpdb->prefix . 'trp_assignments';
	$roster      = $wpdb->prefix . 'trp_roster';

	$position = $wpdb->get_row( $wpdb->prepare( "SELECT title, allows_multiple FROM {$positions} WHERE id = %d", $data['position_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $position || (int) $position['allows_multiple'] ) {
		return array();
	}

	// Blank dates mean the whole term. Two assignments overlap unless one
	// ends before the other starts.
	$sql  = "SELECT CONCAT(r.first_name, ' ', r.last_name)
		FROM {$assignments} a LEFT JOIN {$roster} r ON r.id = a.roster_id
		WHERE a.term_start = %s AND a.position_id = %d AND a.id <> %d";
	$args = array( $data['term_start'], $data['position_id'], $id );
	if ( $data['end_date'] ) {
		$sql   .= ' AND ( a.start_date IS NULL OR a.start_date <= %s )';
		$args[] = $data['end_date'];
	}
	if ( $data['start_date'] ) {
		$sql   .= ' AND ( a.end_date IS NULL OR a.end_date >= %s )';
		$args[] = $data['start_date'];
	}
	$holder = $wpdb->get_var( $wpdb->prepare( $sql . ' LIMIT 1', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	if ( null !== $holder ) {
		return array(
			sprintf(
				/* translators: 1: position title, 2: person's name */
				__( '%1$s allows only one person at a time, and %2$s already holds it in this term. Set start/end dates if one replaced the other, or tick "Allows multiple" on the position.', 'troop_press' ),
				$position['title'],
				$holder
			),
		);
	}
	return array();
}
