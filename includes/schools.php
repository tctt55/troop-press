<?php
/**
 * Schools (0.4.58).
 *
 *   trp_schools  One row per school: name, abbreviation, city and state
 *                (blank = the unit's, Settings > Unit), which levels it
 *                teaches (elementary, middle, high), other spellings (to
 *                match what families type), and a logo.
 *
 * Each scout has an elementary, middle and high school
 * (trp_roster.elementary_school_id, middle_school_id, high_school_id), read
 * from here by join. The old typed School (trp_roster.school) stays as a
 * fallback until a scout is linked.
 *
 * Renewals: each renewal matched to a scout (includes/dues.php) fills in the
 * school it names, in the slot its grade says (6th–8th middle, 9th–12th high).
 * Each renewal is used once, oldest first, so a newer renewal wins and a
 * change made by hand stays until the next renewal. A school name that
 * matches no school waits on the Schools page to be added or matched.
 *
 * WS Form: a select field with the CSS class trp-school (Advanced > Wrapper
 * classes) is filled with the schools; trp-school-elementary, -middle or
 * -high limits it to one level, and trp-school-other adds an "Other" choice
 * last.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TRP_SCHOOL_OTHER' ) ) {
	define( 'TRP_SCHOOL_OTHER', 'Other' );
}

function trp_schools_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_schools';
}

/**
 * Table (DB 1.48.0).
 *
 * @param string $charset Charset clause.
 */
function trp_create_school_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_schools_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(150) NOT NULL,
  abbreviation varchar(30) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  state varchar(50) DEFAULT NULL,
  is_elementary tinyint(1) NOT NULL DEFAULT 0,
  is_middle tinyint(1) NOT NULL DEFAULT 0,
  is_high tinyint(1) NOT NULL DEFAULT 0,
  aliases text DEFAULT NULL,
  logo_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY name (name)
) {$charset};"
	);
}

/** @return array level => label */
function trp_school_levels() {
	return array(
		'elementary' => __( 'Elementary', 'troop_press' ),
		'middle'     => __( 'Middle', 'troop_press' ),
		'high'       => __( 'High', 'troop_press' ),
	);
}

/**
 * Roster column for a level.
 *
 * @param string $level elementary|middle|high.
 * @return string
 */
function trp_school_column( $level ) {
	return $level . '_school_id';
}

/**
 * All schools, by ID, sorted by name.
 *
 * @param bool $reset Read again.
 * @return array[]
 */
function trp_schools( $reset = false ) {
	global $wpdb;
	if ( $reset || ! isset( $GLOBALS['trp_schools_cache'] ) ) {
		$GLOBALS['trp_schools_cache'] = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_schools_table() . ' ORDER BY name', ARRAY_A ) as $s ) {
			$GLOBALS['trp_schools_cache'][ (int) $s['id'] ] = $s;
		}
	}
	return $GLOBALS['trp_schools_cache'];
}

/**
 * @param int $id School.
 * @return array|null
 */
function trp_school( $id ) {
	$all = trp_schools();
	return $id && isset( $all[ (int) $id ] ) ? $all[ (int) $id ] : null;
}

/**
 * Choices for a roster field: schools that teach a level (and the one saved,
 * if it no longer does).
 *
 * @param string $level elementary|middle|high.
 * @return array id => name
 */
function trp_school_options( $level ) {
	$out = array();
	foreach ( trp_schools() as $id => $s ) {
		if ( ! empty( $s[ 'is_' . $level ] ) ) {
			$out[ $id ] = $s['name'];
		}
	}
	return $out;
}
function trp_school_options_elementary() {
	return trp_school_options( 'elementary' );
}
function trp_school_options_middle() {
	return trp_school_options( 'middle' );
}
function trp_school_options_high() {
	return trp_school_options( 'high' );
}
/** Every school, by ID. */
function trp_school_options_all() {
	return wp_list_pluck( trp_schools(), 'name', 'id' );
}

/**
 * "Houston, TX": the school's city and state, or the unit's when blank.
 *
 * @param array $s School.
 * @return string
 */
function trp_school_place( $s ) {
	$city  = '' !== trim( (string) $s['city'] ) ? $s['city'] : trp_get_setting( 'city' );
	$state = '' !== trim( (string) $s['state'] ) ? $s['state'] : trp_get_setting( 'state' );
	return trim( $city . ( '' !== (string) $state ? ', ' . $state : '' ), ', ' );
}

/**
 * The name shown in tight spots: the abbreviation, else the name.
 *
 * @param array $s School.
 * @return string
 */
function trp_school_short( $s ) {
	return '' !== trim( (string) $s['abbreviation'] ) ? $s['abbreviation'] : $s['name'];
}

/**
 * Logo HTML, or ''.
 *
 * @param array $s    School.
 * @param int   $size Pixels.
 * @return string
 */
function trp_school_logo( $s, $size = 24 ) {
	if ( empty( $s['logo_id'] ) ) {
		return '';
	}
	$url = wp_get_attachment_image_url( (int) $s['logo_id'], 'thumbnail' );
	return $url ? '<img class="trp-school-logo" src="' . esc_url( $url ) . '" alt="" width="' . (int) $size . '" height="' . (int) $size . '" loading="lazy">' : '';
}

/* ----- Logos ----- */

/** @return string Folder under uploads for school logos. */
function trp_school_logo_folder() {
	$folder = preg_replace( '#[^a-z0-9/_-]#', '', strtolower( (string) apply_filters( 'trp_school_logo_folder', 'school-logos' ) ) );
	return '' === trim( $folder, '/' ) ? 'school-logos' : trim( $folder, '/' );
}

/**
 * Save a school's logo into uploads/school-logos/, named after the school
 * ("lanier-middle-school.png"), as a media attachment. The old logo is
 * deleted when it was one of these (in the folder, used by no other school).
 *
 * @param int   $id   School.
 * @param array $file Entry of $_FILES.
 * @return int|WP_Error Attachment ID.
 */
function trp_school_save_logo( $id, $file ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$s = trp_school( $id );
	if ( ! $s ) {
		return new WP_Error( 'school', __( 'School not found.', 'troop_press' ) );
	}
	if ( empty( $file['size'] ) || $file['size'] > 10 * MB_IN_BYTES ) {
		return new WP_Error( 'school', __( 'The logo must be smaller than 10 MB.', 'troop_press' ) );
	}
	$exts = array(
		'image/jpeg'    => 'jpg',
		'image/png'     => 'png',
		'image/gif'     => 'gif',
		'image/webp'    => 'webp',
	);
	$mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);
	// A pasted picture has no useful name: go by its content.
	$real = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $file['tmp_name'] ) : '';
	$type = wp_check_filetype_and_ext( $file['tmp_name'], 'x.png', $mimes );
	$mime = $real ? $real : ( $type['type'] ? $type['type'] : '' );
	if ( ! isset( $exts[ $mime ] ) ) {
		return new WP_Error( 'school', __( 'Please use a JPG, PNG, GIF or WebP picture.', 'troop_press' ) );
	}
	$folder       = trp_school_logo_folder();
	$file['name'] = sanitize_title( $s['name'] ) . '.' . $exts[ $mime ];
	$file['type'] = $mime;
	$dir_filter   = function ( $dirs ) use ( $folder ) {
		$dirs['subdir'] = '/' . $folder;
		$dirs['path']   = $dirs['basedir'] . '/' . $folder;
		$dirs['url']    = $dirs['baseurl'] . '/' . $folder;
		return $dirs;
	};
	// Free the name first, so the new file keeps the school's name, not "-1".
	$old = (int) $s['logo_id'];
	if ( $old && trp_school_logo_is_ours( $old, $id ) ) {
		$wpdb->update( trp_schools_table(), array( 'logo_id' => null ), array( 'id' => (int) $id ) );
		wp_delete_attachment( $old, true );
	}
	add_filter( 'upload_dir', $dir_filter );
	$up = wp_handle_upload(
		$file,
		array(
			'test_form' => false,
			'test_type' => false, // Checked above from the content.
			'mimes'     => $mimes,
			'action'    => 'trp_school_logo',
		)
	);
	if ( isset( $up['error'] ) ) {
		remove_filter( 'upload_dir', $dir_filter );
		return new WP_Error( 'school', $up['error'] );
	}
	$att = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			/* translators: %s: school */
			'post_title'     => sprintf( __( '%s logo', 'troop_press' ), $s['name'] ),
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $att ) || ! $att ) {
		remove_filter( 'upload_dir', $dir_filter );
		wp_delete_file( $up['file'] );
		return is_wp_error( $att ) ? $att : new WP_Error( 'school', __( 'The logo could not be saved.', 'troop_press' ) );
	}
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
	remove_filter( 'upload_dir', $dir_filter );
	$wpdb->update(
		trp_schools_table(),
		array(
			'logo_id'    => $att,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $id )
	);
	trp_schools( true );
	return (int) $att;
}

/**
 * Was this logo saved by trp_school_save_logo() and used by this school only?
 *
 * @param int $att Attachment.
 * @param int $id  School.
 * @return bool
 */
function trp_school_logo_is_ours( $att, $id ) {
	global $wpdb;
	$path = (string) get_post_meta( $att, '_wp_attached_file', true );
	if ( 0 !== strpos( $path, trp_school_logo_folder() . '/' ) ) {
		return false;
	}
	return ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_schools_table() . ' WHERE logo_id = %d AND id <> %d LIMIT 1', $att, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/* ----- Matching what families type ----- */

/**
 * Letters and digits only, for comparing names.
 *
 * @param string $s Text.
 * @return string
 */
function trp_school_key( $s ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) );
}

/**
 * The school a typed or chosen name means: its ID, name, abbreviation or
 * one of its other spellings.
 *
 * @param string $text What was typed or chosen.
 * @return int School ID, or 0.
 */
function trp_school_find( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return 0;
	}
	if ( ctype_digit( $text ) && trp_school( (int) $text ) ) {
		return (int) $text;
	}
	$key = trp_school_key( $text );
	if ( '' === $key ) {
		return 0;
	}
	$hits = array();
	foreach ( trp_schools() as $id => $s ) {
		$names = array_merge( array( $s['name'], $s['abbreviation'] ), preg_split( '/\r\n|\r|\n/', (string) $s['aliases'] ) );
		foreach ( $names as $n ) {
			if ( '' !== trim( (string) $n ) && trp_school_key( $n ) === $key ) {
				$hits[ $id ] = true;
			}
		}
	}
	return 1 === count( $hits ) ? (int) key( $hits ) : 0;
}

/**
 * Remember another spelling for a school, so it matches next time.
 *
 * @param int    $id   School.
 * @param string $text Spelling.
 */
function trp_school_add_alias( $id, $text ) {
	global $wpdb;
	$s    = trp_school( $id );
	$text = trim( sanitize_text_field( $text ) );
	if ( ! $s || '' === $text || trp_school_find( $text ) === (int) $id ) {
		return;
	}
	$list   = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['aliases'] ) ) );
	$list[] = mb_substr( $text, 0, 150 );
	$wpdb->update(
		trp_schools_table(),
		array(
			'aliases'    => implode( "\n", array_unique( $list ) ),
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $id )
	);
	trp_schools( true );
}

/**
 * Which level a school is for a scout: by grade when the school teaches more
 * than one (e.g. 6–12), else the one it teaches.
 *
 * @param array    $s     School.
 * @param int|null $grade Grade (0–12), if known.
 * @return string elementary|middle|high, or ''.
 */
function trp_school_level_for( $s, $grade ) {
	$has = array();
	foreach ( array_keys( trp_school_levels() ) as $l ) {
		if ( ! empty( $s[ 'is_' . $l ] ) ) {
			$has[] = $l;
		}
	}
	if ( null !== $grade ) {
		$by = $grade >= 9 ? 'high' : ( $grade >= 6 ? 'middle' : 'elementary' );
		if ( ! $has || in_array( $by, $has, true ) ) {
			return $by;
		}
	}
	return 1 === count( $has ) ? $has[0] : '';
}

/**
 * Grade now from a graduation year (null if unknown or out of school).
 *
 * @param int|null $grad_year Year.
 * @param string   $date      Y-m-d ('' = today).
 * @return int|null
 */
function trp_school_grade_from_grad_year( $grad_year, $date = '' ) {
	if ( ! $grad_year || ! function_exists( 'trp_grad_year_from_grade' ) ) {
		return null;
	}
	$senior = trp_grad_year_from_grade( 12, '' !== $date ? $date : current_time( 'Y-m-d' ) );
	$grade  = null === $senior ? null : 12 - ( (int) $grad_year - $senior );
	return null !== $grade && $grade >= 0 && $grade <= 12 ? $grade : null;
}

/**
 * Put a school in a scout's slot for it.
 *
 * @param int      $rid       Roster ID.
 * @param int      $school_id School.
 * @param int|null $grade     Grade, if known.
 * @return string The level filled, or ''.
 */
function trp_school_assign( $rid, $school_id, $grade = null ) {
	global $wpdb;
	$s = trp_school( $school_id );
	if ( ! $s || ! $rid ) {
		return '';
	}
	if ( null === $grade ) {
		$grade = trp_school_grade_from_grad_year( $wpdb->get_var( $wpdb->prepare( "SELECT grad_year FROM {$wpdb->prefix}trp_roster WHERE id = %d", $rid ) ) );
	}
	$level = trp_school_level_for( $s, $grade );
	if ( '' === $level ) {
		return '';
	}
	$wpdb->update( $wpdb->prefix . 'trp_roster', array( trp_school_column( $level ) => (int) $school_id ), array( 'id' => (int) $rid ) );
	return $level;
}

/**
 * A scout's schools.
 *
 * @param array $person Roster row.
 * @return array level => school (only filled levels)
 */
function trp_school_for_person( $person ) {
	$out = array();
	foreach ( array_keys( trp_school_levels() ) as $l ) {
		$s = trp_school( (int) ( $person[ trp_school_column( $l ) ] ?? 0 ) );
		if ( $s ) {
			$out[ $l ] = $s;
		}
	}
	return $out;
}

/**
 * The school a scout is at now: the slot for their grade, else the highest
 * one filled.
 *
 * @param array $person Roster row.
 * @return array|null School.
 */
function trp_school_current( $person ) {
	$mine = trp_school_for_person( $person );
	if ( ! $mine ) {
		return null;
	}
	$grade = trp_school_grade_from_grad_year( $person['grad_year'] ?? null );
	if ( null !== $grade ) {
		$by = $grade >= 9 ? 'high' : ( $grade >= 6 ? 'middle' : 'elementary' );
		if ( isset( $mine[ $by ] ) ) {
			return $mine[ $by ];
		}
	}
	return end( $mine );
}

/**
 * Current school as text: short or full name, else the typed School.
 *
 * @param array $person Roster row.
 * @param bool  $short  Abbreviation.
 * @return string
 */
function trp_school_text( $person, $short = false ) {
	$s = trp_school_current( $person );
	if ( $s ) {
		return $short ? trp_school_short( $s ) : $s['name'];
	}
	return (string) ( $person['school'] ?? '' );
}

/* ----- Renewals ----- */

/**
 * Fill scouts' schools from renewals not used yet (oldest first). Each
 * renewal is marked: applied, none (no school named), unmatched (waiting on
 * the Schools page) or ignored.
 *
 * @return int Schools filled in.
 */
function trp_school_sync_renewals() {
	global $wpdb;
	if ( ! function_exists( 'trp_dues_table' ) || ! trp_dues_wsf_available() ) {
		return 0;
	}
	$t    = trp_dues_table();
	$rows = $wpdb->get_results( "SELECT id, wsf_submit_id, roster_id FROM {$t} WHERE roster_id IS NOT NULL AND school_done = '' ORDER BY wsf_submit_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $rows ) {
		return 0;
	}
	$vals = trp_dues_values( wp_list_pluck( $rows, 'wsf_submit_id' ) );
	$n    = 0;
	foreach ( $rows as $r ) {
		$v    = $vals[ (int) $r['wsf_submit_id'] ] ?? array();
		$text = trp_school_renewal_text( $v );
		$done = 'none';
		if ( '' !== $text ) {
			$sid  = trp_school_find( $text );
			$done = 'unmatched';
			if ( $sid && '' !== trp_school_assign( (int) $r['roster_id'], $sid, $v['grade'] ?? null ) ) {
				$done = 'applied';
				++$n;
			}
		}
		$wpdb->update( $t, array( 'school_done' => $done ), array( 'id' => (int) $r['id'] ) );
	}
	return $n;
}

/**
 * The school a renewal names: the Other School box when Other was chosen
 * (or nothing was), else the choice.
 *
 * @param array $v From trp_dues_values().
 * @return string
 */
function trp_school_renewal_text( $v ) {
	$pick  = trim( (string) ( $v['school'] ?? '' ) );
	$other = trim( (string) ( $v['school_other'] ?? '' ) );
	if ( '' === $pick || 0 === strcasecmp( $pick, TRP_SCHOOL_OTHER ) || false !== stripos( $pick, 'other' ) && '' !== $other ) {
		return $other;
	}
	return $pick;
}

/**
 * Renewals naming a school that matched nothing, by what they said.
 *
 * @return array[] key => { text, rows: [ dues id, roster id, grade, date, name ] }
 */
function trp_school_unmatched() {
	global $wpdb;
	if ( ! function_exists( 'trp_dues_table' ) ) {
		return array();
	}
	$rows = $wpdb->get_results( 'SELECT d.id, d.wsf_submit_id, d.roster_id, r.first_name, r.last_name, r.goes_by FROM ' . trp_dues_table() . " d JOIN {$wpdb->prefix}trp_roster r ON r.id = d.roster_id WHERE d.school_done = 'unmatched' ORDER BY d.wsf_submit_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$vals = $rows ? trp_dues_values( wp_list_pluck( $rows, 'wsf_submit_id' ) ) : array();
	$out  = array();
	foreach ( $rows as $r ) {
		$v    = $vals[ (int) $r['wsf_submit_id'] ] ?? array();
		$text = trp_school_renewal_text( $v );
		$key  = trp_school_key( $text );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'text' => $text,
				'rows' => array(),
			);
		}
		$out[ $key ]['rows'][] = array(
			'id'    => (int) $r['id'],
			'rid'   => (int) $r['roster_id'],
			'name'  => trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ),
			'grade' => $v['grade'] ?? null,
			'date'  => $v['date'] ?? '',
		);
	}
	return $out;
}

/**
 * Typed roster School values not linked to a school yet (youth with no
 * school slot filled), by what was typed.
 *
 * @return array[] key => { text, ids: roster IDs }
 */
function trp_school_roster_unlinked() {
	global $wpdb;
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( "SELECT id, school FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND school IS NOT NULL AND school <> '' AND elementary_school_id IS NULL AND middle_school_id IS NULL AND high_school_id IS NULL ORDER BY school", ARRAY_A ) as $r ) {
		$key = trp_school_key( $r['school'] );
		if ( '' === $key ) {
			continue;
		}
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'text' => trim( $r['school'] ),
				'ids'  => array(),
			);
		}
		$out[ $key ]['ids'][] = (int) $r['id'];
	}
	return $out;
}

/**
 * Link every unlinked scout whose typed School matches a school now (after
 * a school is added or given another spelling).
 *
 * @return int Scouts linked.
 */
function trp_school_link_roster() {
	$n = 0;
	foreach ( trp_school_roster_unlinked() as $g ) {
		$sid = trp_school_find( $g['text'] );
		if ( $sid ) {
			foreach ( $g['ids'] as $rid ) {
				$n += '' !== trp_school_assign( $rid, $sid ) ? 1 : 0;
			}
		}
	}
	return $n;
}

/**
 * Try the waiting renewals again (after a school is added or matched).
 *
 * @return int
 */
function trp_school_retry_unmatched() {
	global $wpdb;
	if ( ! function_exists( 'trp_dues_table' ) ) {
		return 0;
	}
	$wpdb->query( 'UPDATE ' . trp_dues_table() . " SET school_done = '' WHERE school_done = 'unmatched'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return trp_school_sync_renewals();
}

/* ----- WS Form ----- */

/**
 * Fill select fields marked trp-school with the schools (any form).
 *
 * @param object $form Form object.
 * @return object
 */
function trp_school_form_pre_render( $form ) {
	if ( ! is_object( $form ) || empty( $form->groups ) ) {
		return $form;
	}
	foreach ( (array) $form->groups as $group ) {
		foreach ( (array) ( $group->sections ?? array() ) as $section ) {
			foreach ( (array) ( $section->fields ?? array() ) as $field ) {
				$cls = isset( $field->meta ) ? (string) ( ( (object) $field->meta )->class_field_wrapper ?? '' ) : '';
				if ( ! preg_match( '/(?:^|\s)trp-school(?:-(elementary|middle|high))?(?:\s|$)/', $cls, $m ) ) {
					continue;
				}
				$level = $m[1] ?? '';
				$rows  = array();
				foreach ( trp_schools() as $s ) {
					if ( '' === $level || ! empty( $s[ 'is_' . $level ] ) ) {
						$rows[] = array( $s['name'] );
					}
				}
				if ( preg_match( '/(?:^|\s)trp-school-other(?:\s|$)/', $cls ) ) {
					$rows[] = array( TRP_SCHOOL_OTHER );
				}
				$grid = isset( $field->meta->data_grid_select ) ? 'data_grid_select' : ( isset( $field->meta->data_grid_datalist ) ? 'data_grid_datalist' : '' );
				if ( '' !== $grid && isset( $field->meta->{$grid}->groups[0] ) ) {
					// The schools fill the list themselves, not a taxonomy or other source.
					$field->meta->data_source_id = '';
					$out                         = array();
					foreach ( $rows as $i => $data ) {
						$out[] = (object) array(
							'id'       => $i + 1,
							'default'  => '',
							'required' => '',
							'disabled' => '',
							'hidden'   => '',
							'data'     => $data,
						);
					}
					$field->meta->{$grid}->groups[0]->rows = $out;
				}
			}
		}
	}
	return $form;
}
add_filter( 'wsf_pre_render', 'trp_school_form_pre_render', 20, 1 );
