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
}
add_action( 'admin_init', 'trp_settings_register' );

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
	// Eagle portraits folder, under uploads: letters, digits, - and _ only, / for subfolders.
	$folder = trim( preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $text( 'eagle_photo_folder', 80 ) ) ), '/' );
	$folder = preg_replace( '#/+#', '/', $folder );
	$clean['eagle_photo_folder'] = '' === $folder ? 'eagles' : $folder;

	// New Scouts: WS Form form IDs and the first day to bring in.
	$clean['ns_form_register'] = isset( $input['ns_form_register'] ) ? absint( $input['ns_form_register'] ) : 0;
	$clean['ns_form_transfer'] = isset( $input['ns_form_transfer'] ) ? absint( $input['ns_form_transfer'] ) : 0;
	$since                     = $text( 'ns_since', 10 );
	$since_date                = '' !== $since ? DateTime::createFromFormat( '!Y-m-d', $since ) : false;
	$clean['ns_since']         = $since_date && $since_date->format( 'Y-m-d' ) === $since ? $since : '';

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
				'new-scouts'   => __( 'New Scouts', 'troop_press' ),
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
						<p class="description"><?php esc_html_e( 'Optional. Each scout\'s unit email address, shown on the roster. {first} and {last} are their first and last name in lower case, letters, digits and hyphens only.', 'troop_press' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="trp-patrols-note"><?php esc_html_e( 'Note under the email buttons', 'troop_press' ); ?></label></th>
					<td>
						<input type="text" id="trp-patrols-note" name="trp_settings[patrols_note]" value="<?php echo esc_attr( $s['patrols_note'] ); ?>" class="large-text" maxlength="250" placeholder="<?php esc_attr_e( 'e.g. Parents are copied whenever a scout is emailed.', 'troop_press' ); ?>">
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
			</table>
			</div>

			<?php submit_button(); ?>
		</form>
	</div>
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
