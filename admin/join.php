<?php
/**
 * TroopPress > Join Page: the wording of [trp_join], and the plans families
 * emailed themselves. Viewing needs the "Join page" permission at View;
 * saving and deleting need Edit (includes/permissions.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_JOIN_PAGE = 'trp-join';

function trp_join_menu() {
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Join Page', 'troop_press' ), __( 'Join Page', 'troop_press' ), trp_cap( 'join' ), TRP_JOIN_PAGE, 'trp_join_render_page' );
}
add_action( 'admin_menu', 'trp_join_menu', 25 );

/**
 * View-only users get the page with its controls switched off (admin/admin.php).
 *
 * @param array $pages page => area.
 * @return array
 */
function trp_join_page_area( $pages ) {
	$pages[ TRP_JOIN_PAGE ] = 'join';
	return $pages;
}
add_filter( 'trp_admin_page_areas', 'trp_join_page_area' );

/**
 * The fields on the Content tab, by section.
 * Types: text, textarea, lines (one per line), pairs ("Title | text" per line), url, email, date, number, check, types.
 *
 * @return array[] section title => array( key => array( label, type, help ) )
 */
function trp_join_fields() {
	$pairs = __( 'One per line: Title | text', 'troop_press' );
	return array(
		__( 'Top of the page', 'troop_press' )     => array(
			'hide_title' => array( __( 'Hide the page title', 'troop_press' ), 'check', __( 'Hides the theme\'s title band (the page name) so the page starts with the headline below. The site header and menu stay.', 'troop_press' ) ),
			'eyebrow'    => array( __( 'Small heading', 'troop_press' ), 'text', __( 'Blank: "Scouts BSA · Troop 55 · Houston" from the Unit settings.', 'troop_press' ) ),
			'hero_title' => array( __( 'Headline', 'troop_press' ), 'text', '' ),
			'hero_text'  => array( __( 'Intro', 'troop_press' ), 'textarea', '' ),
			'hero_chips' => array( __( 'Highlights', 'troop_press' ), 'lines', __( 'One per line.', 'troop_press' ) ),
			// 'hero_card'  => array( __( 'Dates box title', 'troop_press' ), 'text', __( 'The box shows the next four events (see Dates below).', 'troop_press' ) ),
			'hero_card'  => array( __( 'Dates box title', 'troop_press' ), 'text', __( 'The box lists the upcoming events (see Dates below), scrolling on computers; phones show the next four.', 'troop_press' ) ),
		),
		/*
		Before 0.4.19, one About section:
		__( 'About', 'troop_press' )               => array(
			'about_label' => array( __( 'Small heading', 'troop_press' ), 'text', '' ),
			'about_title' => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'about_text'  => array( __( 'What Scouting is', 'troop_press' ), 'textarea', '' ),
			'about_side'  => array( __( 'About your troop', 'troop_press' ), 'textarea', '' ),
			'about_cards' => array( __( 'Cards', 'troop_press' ), 'pairs', $pairs ),
			'check_text'  => array( __( 'Above the birthday check', 'troop_press' ), 'textarea', '' ),
		),
		*/
		__( 'About Scouting', 'troop_press' )      => array(
			'scouting_label'     => array( __( 'Small heading', 'troop_press' ), 'text', '' ),
			'scouting_title'     => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'scouting_text'      => array( __( 'Text', 'troop_press' ), 'textarea', '' ),
			'scouting_photos'    => array( __( 'Photos', 'troop_press' ), 'photos', __( 'Shown as a filmstrip under the text. Drag to reorder. A photo\'s caption (Media Library) shows under it.', 'troop_press' ) ),
			'scouting_faq_title' => array( __( 'Questions heading', 'troop_press' ), 'text', '' ),
			'scouting_faqs'      => array( __( 'Questions', 'troop_press' ), 'pairs', __( 'One per line: Question | answer', 'troop_press' ) ),
		),
		__( 'About the troop', 'troop_press' )     => array(
			'troop_label'     => array( __( 'Small heading', 'troop_press' ), 'text', '' ),
			'troop_title'     => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'troop_text'      => array( __( 'Text', 'troop_press' ), 'textarea', '' ),
			'troop_photos'    => array( __( 'Photos', 'troop_press' ), 'photos', __( 'Shown as a filmstrip under the text. Drag to reorder.', 'troop_press' ) ),
			'troop_faq_title' => array( __( 'Questions heading', 'troop_press' ), 'text', '' ),
			'troop_faqs'      => array( __( 'Questions', 'troop_press' ), 'pairs', __( 'One per line: Question | answer', 'troop_press' ) ),
			'about_cards'     => array( __( 'Cards', 'troop_press' ), 'pairs', $pairs . ' ' . __( '(under the photos)', 'troop_press' ) ),
		),
		__( 'Find your path', 'troop_press' )      => array(
			'check_text' => array( __( 'Above the birthday check', 'troop_press' ), 'textarea', '' ),
		),
		__( 'Meetings', 'troop_press' )            => array(
			'meeting_title' => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'meeting_times' => array( __( 'Times', 'troop_press' ), 'pairs', __( 'One per line: time | what', 'troop_press' ) ),
			'meeting_place' => array( __( 'Place', 'troop_press' ), 'text', '' ),
			'meeting_room'  => array( __( 'Room or building', 'troop_press' ), 'text', '' ),
			'meeting_note'  => array( __( 'Note', 'troop_press' ), 'text', '' ),
			'meeting_when'  => array( __( 'Plan: when to visit', 'troop_press' ), 'text', __( 'First step of every plan, e.g. Any Tuesday.', 'troop_press' ) ),
			'meeting_step'  => array( __( 'Plan: visit details', 'troop_press' ), 'text', '' ),
		),
		__( 'Dates and the plan', 'troop_press' )  => array(
			'events_title'   => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'events_types'   => array( __( 'Show these event types', 'troop_press' ), 'types', __( 'Upcoming events of these types, from TroopPress Events. An event\'s Activities show under its title. Weekly troop meetings are usually left out.', 'troop_press' ) ),
			'events_months'  => array( __( 'How far ahead (months)', 'troop_press' ), 'number', '' ),
			'gcal_url'       => array( __( 'Google Calendar', 'troop_press' ), 'url', __( 'The calendar\'s "Public address in iCal format" (Google Calendar > Settings > the calendar > Integrate calendar). Its events are read every hour; pick the ones for new scouts on the Calendar tab. Events with the highlight or crossover word in the title show on their own. A Google event on the same day as a TroopPress event is left out (campouts come from TroopPress).', 'troop_press' ) ),
			'gcal_strip'     => array( __( 'Take off Google titles', 'troop_press' ), 'text', __( 'e.g. T55 (so "T55 AOL Crossover" shows as "AOL Crossover").', 'troop_press' ) ),
			'events_hot'     => array( __( 'Highlight events with this word', 'troop_press' ), 'text', __( 'e.g. orientation. The first one is also a step in every plan.', 'troop_press' ) ),
			'crossover_word' => array( __( 'Crossover events have this word', 'troop_press' ), 'text', __( 'The first one is a step in the Crossing over plan.', 'troop_press' ) ),
			'cross_step'     => array( __( 'Crossover step: extra text', 'troop_press' ), 'text', '' ),
			'fct_step'       => array( __( 'Last step: First Class Trail', 'troop_press' ), 'text', '' ),
			// 'school_end'     => array( __( 'Last day of 5th grade', 'troop_press' ), 'date', __( 'This school year. 5th graders can join at 10 once 5th grade is over. When the day has passed it is used again a year later. Blank: May 31.', 'troop_press' ) ),
			'school_end'     => array( __( 'Last day of 5th grade', 'troop_press' ), 'date', __( 'This school year. Used to tell 4th graders whether they can join next year. When the day has passed it is used again a year later. Blank: May 31.', 'troop_press' ) ),
			'fifth_join'     => array( __( '5th graders can join from', 'troop_press' ), 'date', __( 'Every 5th grader can join from this day, whatever their age (earlier if they turn 11, or 10 with the Arrow of Light). Only the month and day are used, every year. Blank: March 1.', 'troop_press' ) ),
		),
		__( 'Other answers', 'troop_press' )       => array(
			'girls_name' => array( __( 'Girls\' troop', 'troop_press' ), 'text', __( 'Shown when the birthday check says Girl.', 'troop_press' ) ),
			'girls_text' => array( __( 'About the girls\' troop', 'troop_press' ), 'textarea', '' ),
			'girls_url'  => array( __( 'Girls\' troop join page', 'troop_press' ), 'url', '' ),
			'young_text' => array( __( 'Too young this year', 'troop_press' ), 'textarea', '' ),
			'adult_text' => array( __( '18 or older', 'troop_press' ), 'textarea', '' ),
		),
		__( 'Parents and registering', 'troop_press' ) => array(
			'parents_title'  => array( __( 'Parents heading', 'troop_press' ), 'text', '' ),
			'parents_cards'  => array( __( 'Parents cards', 'troop_press' ), 'pairs', $pairs ),
			'register_title' => array( __( 'Register heading', 'troop_press' ), 'text', '' ),
			'youth_url'      => array( __( 'Youth registration link', 'troop_press' ), 'url', '' ),
			'adult_url'      => array( __( 'Adult registration link', 'troop_press' ), 'url', '' ),
			'contact_name'   => array( __( 'Questions: name', 'troop_press' ), 'text', '' ),
			'contact_email'  => array( __( 'Questions: email', 'troop_press' ), 'email', __( 'Shown on the page, and replies to emailed plans go here (unless Settings > Emails has a reply-to address).', 'troop_press' ) ),
			'email_on'       => array( __( 'Email me this plan', 'troop_press' ), 'check', __( 'Families can email their plan to themselves. Their address, path, grade and join date are kept on the Emailed plans tab (never the birthday).', 'troop_press' ) ),
		),
	);
}

/**
 * Path fields.
 *
 * @return array key => array( label, type, help )
 */
function trp_join_path_fields() {
	return array(
		'title'     => array( __( 'Name', 'troop_press' ), 'text', '' ),
		'who'       => array( __( 'Who it is for', 'troop_press' ), 'text', '' ),
		'head'      => array( __( 'Heading', 'troop_press' ), 'text', '' ),
		'blurb'     => array( __( 'Text', 'troop_press' ), 'textarea', '' ),
		'video'     => array( __( 'Video link', 'troop_press' ), 'url', __( 'YouTube or Vimeo link. Blank: no video.', 'troop_press' ) ),
		'faq_title' => array( __( 'Questions heading', 'troop_press' ), 'text', '' ),
		'faqs'      => array( __( 'Questions', 'troop_press' ), 'pairs', __( 'One per line: Question | answer', 'troop_press' ) ),
	);
}

/**
 * @param string $type  Field type.
 * @param mixed  $value Submitted value.
 * @return mixed
 */
function trp_join_clean( $type, $value ) {
	switch ( $type ) {
		case 'textarea':
		case 'lines':
		case 'pairs':
			return mb_substr( str_replace( "\r\n", "\n", sanitize_textarea_field( (string) $value ) ), 0, 20000 );
		case 'url':
			return esc_url_raw( trim( (string) $value ) );
		case 'email':
			return sanitize_email( (string) $value );
		case 'date':
			$value = trim( (string) $value );
			$date  = DateTime::createFromFormat( '!Y-m-d', $value );
			return $date && $date->format( 'Y-m-d' ) === $value ? $value : '';
		case 'number':
			return max( 1, min( 24, absint( $value ) ) );
		case 'check':
			return empty( $value ) ? 0 : 1;
		case 'types':
			return array_values( array_intersect( array_keys( trp_event_types() ), (array) $value ) );
		case 'photos':
			return implode( ',', trp_join_photo_ids( (string) $value ) );
		default:
			return mb_substr( sanitize_text_field( (string) $value ), 0, 500 );
	}
}

/** Save the Content tab (admin-post: trp_join_save). */
function trp_join_handle_save() {
	if ( ! trp_can( 'join', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_join_save' );
	$in  = isset( $_POST['trp_join'] ) && is_array( $_POST['trp_join'] ) ? wp_unslash( $_POST['trp_join'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned per field below.
	$out = array();
	foreach ( trp_join_fields() as $fields ) {
		foreach ( $fields as $key => $f ) {
			$out[ $key ] = trp_join_clean( $f[1], isset( $in[ $key ] ) ? $in[ $key ] : ( 'types' === $f[1] ? array() : '' ) );
		}
	}
	$out['paths'] = array();
	foreach ( array_keys( trp_join_path_keys() ) as $path ) {
		foreach ( trp_join_path_fields() as $key => $f ) {
			$out['paths'][ $path ][ $key ] = trp_join_clean( $f[1], isset( $in['paths'][ $path ][ $key ] ) ? $in['paths'][ $path ][ $key ] : '' );
		}
	}
	$old = trp_join_settings()['gcal_url'];
	update_option( 'trp_join', $out, false );
	if ( $old !== $out['gcal_url'] ) {
		trp_ical_forget( $old );
		trp_ical_forget( $out['gcal_url'] );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&saved=1' ) );
	exit;
}
add_action( 'admin_post_trp_join_save', 'trp_join_handle_save' );

/** Calendar tab: save which Google events are for new scouts (admin-post: trp_join_gcal_save). */
function trp_join_handle_gcal_save() {
	if ( ! trp_can( 'join', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_join_gcal_save' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs cleaned below.
	$shown = isset( $_POST['shown'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['shown'] ) ) : array();
	$on    = isset( $_POST['flag'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['flag'] ) ) : array();
	// phpcs:enable
	$flags = trp_join_gcal_flags();
	foreach ( $shown as $uid ) {
		unset( $flags[ $uid ] ); // Only the events listed on the screen change.
	}
	foreach ( $on as $uid ) {
		if ( in_array( $uid, $shown, true ) ) {
			$flags[ $uid ] = true;
		}
	}
	update_option( 'trp_join_gcal', $flags, false );
	wp_safe_redirect( admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&tab=calendar&saved=1' ) );
	exit;
}
add_action( 'admin_post_trp_join_gcal_save', 'trp_join_handle_gcal_save' );

/** Calendar tab: read the Google Calendar again now (admin-post: trp_join_gcal_refresh). */
function trp_join_handle_gcal_refresh() {
	if ( ! trp_can( 'join', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_join_gcal_refresh' );
	trp_ical_feed( trp_join_settings()['gcal_url'], true );
	wp_safe_redirect( admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&tab=calendar&refreshed=1' ) );
	exit;
}
add_action( 'admin_post_trp_join_gcal_refresh', 'trp_join_handle_gcal_refresh' );

/** Delete one emailed plan (admin-post: trp_join_delete). */
function trp_join_handle_delete() {
	if ( ! trp_can( 'join', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	check_admin_referer( 'trp_join_delete_' . $id );
	global $wpdb;
	$wpdb->delete( trp_join_table(), array( 'id' => $id ) );
	wp_safe_redirect( admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&tab=plans&deleted=1' ) );
	exit;
}
add_action( 'admin_post_trp_join_delete', 'trp_join_handle_delete' );

/**
 * One field's input.
 *
 * @param string $name  Input name.
 * @param string $id    Input id.
 * @param array  $f     array( label, type, help ).
 * @param mixed  $value Current value.
 */
function trp_join_render_input( $name, $id, $f, $value ) {
	switch ( $f[1] ) {
		case 'textarea':
			printf( '<textarea class="large-text" rows="3" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
			break;
		case 'lines':
		case 'pairs':
			$rows = max( 3, min( 14, substr_count( (string) $value, "\n" ) + 2 ) );
			printf( '<textarea class="large-text trp-join-lines" rows="%d" id="%s" name="%s">%s</textarea>', (int) $rows, esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
			break;
		case 'url':
		case 'email':
		case 'date':
			printf( '<input type="%s" class="regular-text" id="%s" name="%s" value="%s">', esc_attr( $f[1] ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
			break;
		case 'number':
			printf( '<input type="number" min="1" max="24" class="small-text" id="%s" name="%s" value="%d">', esc_attr( $id ), esc_attr( $name ), (int) $value );
			break;
		case 'check':
			printf( '<label><input type="checkbox" id="%s" name="%s" value="1"%s> %s</label>', esc_attr( $id ), esc_attr( $name ), checked( ! empty( $value ), true, false ), esc_html__( 'On', 'troop_press' ) );
			break;
		case 'types':
			echo '<fieldset id="' . esc_attr( $id ) . '">';
			foreach ( trp_event_types() as $type => $label ) {
				printf( '<label style="display:inline-block;min-width:13em;margin:0 8px 6px 0"><input type="checkbox" name="%s[]" value="%s"%s> %s</label>', esc_attr( $name ), esc_attr( $type ), checked( in_array( $type, (array) $value, true ), true, false ), esc_html( $label ) );
			}
			echo '</fieldset>';
			break;
		case 'photos':
			// Picked from the Media Library (trp_join_photos_script()); saved as "12,34".
			echo '<div class="trp-join-photos" data-for="' . esc_attr( $id ) . '">';
			echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			echo '<ul class="trp-join-thumbs">';
			foreach ( trp_join_photo_ids( $value ) as $pid ) {
				echo '<li data-id="' . (int) $pid . '">' . wp_get_attachment_image( $pid, 'thumbnail' ) . '<button type="button" class="trp-join-thumb-x" aria-label="' . esc_attr__( 'Remove', 'troop_press' ) . '">×</button></li>';
			}
			echo '</ul>';
			echo '<button type="button" class="button trp-join-add-photos">' . esc_html__( 'Add photos', 'troop_press' ) . '</button>';
			echo '</div>';
			break;
		default:
			printf( '<input type="text" class="large-text" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
	}
	if ( '' !== $f[2] ) {
		echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
	}
	// How to break lines (modules/join/join.php: trp_join_paras(), trp_join_br()).
	if ( 'textarea' === $f[1] ) {
		echo '<p class="description">' . esc_html__( 'Press Enter for a new line; leave a blank line to start a new paragraph.', 'troop_press' ) . '</p>';
	} elseif ( 'pairs' === $f[1] ) {
		echo '<p class="description">' . esc_html__( 'Each line is a new one. For a line break inside one, type \n (e.g. A tent.\nA sleeping bag.).', 'troop_press' ) . '</p>';
	}
}

function trp_join_render_page() {
	if ( ! trp_can( 'join', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	// $tab = isset( $_GET['tab'] ) && 'plans' === $_GET['tab'] ? 'plans' : 'content';
	// $tab = isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'plans', 'calendar' ), true ) ? sanitize_key( $_GET['tab'] ) : 'content';
	$tab = isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'plans', 'calendar', 'visits' ), true ) ? sanitize_key( $_GET['tab'] ) : 'content';
	$url = admin_url( 'admin.php?page=' . TRP_JOIN_PAGE );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Join Page', 'troop_press' ); ?></h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'troop_press' ); ?></p></div>
		<?php elseif ( isset( $_GET['deleted'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deleted.', 'troop_press' ); ?></p></div>
		<?php elseif ( isset( $_GET['refreshed'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The calendar was read again.', 'troop_press' ); ?></p></div>
		<?php endif; ?>
		<?php // phpcs:enable ?>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo 'content' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Content', 'troop_press' ); ?></a>
			<a href="<?php echo esc_url( $url . '&tab=calendar' ); ?>" class="nav-tab<?php echo 'calendar' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Calendar', 'troop_press' ); ?></a>
			<a href="<?php echo esc_url( $url . '&tab=plans' ); ?>" class="nav-tab<?php echo 'plans' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Emailed plans', 'troop_press' ); ?></a>
			<a href="<?php echo esc_url( $url . '&tab=visits' ); ?>" class="nav-tab<?php echo 'visits' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Visits', 'troop_press' ); ?></a>
		</nav>
		<?php
		if ( 'visits' === $tab ) {
			trp_join_render_visits(); // admin/join-visits.php (0.4.61).
		} elseif ( 'plans' === $tab ) {
			trp_join_render_plans();
		} elseif ( 'calendar' === $tab ) {
			trp_join_render_calendar();
		} else {
			trp_join_render_content();
		}
		?>
	</div>
	<?php
}

function trp_join_render_content() {
	$s = trp_join_settings();
	?>
	<p style="max-width:860px">
		<?php
		printf(
			/* translators: 1: shortcode, 2: unit tag */
			esc_html__( 'Put %1$s on a page, using a full-width page template so the coloured sections reach the edges. %2$s in any text becomes your unit name. Dates come from TroopPress Events. The wording of the emailed plan is in Settings > Emails.', 'troop_press' ),
			'<code>[trp_join]</code>',
			'<code>{unit}</code>'
		);
		?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_join_save">
		<?php wp_nonce_field( 'trp_join_save' ); ?>
		<?php foreach ( trp_join_fields() as $section => $fields ) : ?>
			<h2><?php echo esc_html( $section ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $f ) : ?>
					<tr>
						<th scope="row"><label for="trp-join-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
						<td><?php trp_join_render_input( 'trp_join[' . $key . ']', 'trp-join-' . $key, $f, $s[ $key ] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endforeach; ?>

		<h2><?php esc_html_e( 'The four ways in', 'troop_press' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The birthday check picks one; families can also click a card. Each has its own text, video and questions.', 'troop_press' ); ?></p>
		<?php foreach ( trp_join_path_keys() as $path => $label ) : ?>
			<details class="trp-join-path"<?php echo 'cross' === $path ? ' open' : ''; ?>>
				<summary><?php echo esc_html( trp_join_text( $s['paths'][ $path ]['title'] ) ); ?></summary>
				<table class="form-table" role="presentation">
					<?php foreach ( trp_join_path_fields() as $key => $f ) : ?>
						<tr>
							<th scope="row"><label for="trp-join-<?php echo esc_attr( $path . '-' . $key ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
							<td><?php trp_join_render_input( 'trp_join[paths][' . $path . '][' . $key . ']', 'trp-join-' . $path . '-' . $key, $f, $s['paths'][ $path ][ $key ] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			</details>
		<?php endforeach; ?>
		<?php submit_button(); ?>
	</form>
	<style>
		.trp-join-path{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:0 16px;margin:0 0 12px;max-width:1100px}
		.trp-join-path summary{cursor:pointer;font-weight:600;font-size:14px;padding:12px 0}
		.trp-join-lines{font-family:inherit}
		.trp-join-thumbs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 8px;padding:0;list-style:none}
		.trp-join-thumbs li{position:relative;margin:0;cursor:move}
		.trp-join-thumbs img{display:block;width:96px;height:96px;object-fit:cover;border-radius:4px}
		.trp-join-thumb-x{position:absolute;top:2px;right:2px;width:22px;height:22px;border:0;border-radius:50%;background:rgba(0,0,0,.65);color:#fff;cursor:pointer;line-height:20px;padding:0}
	</style>
	<?php
	trp_join_photos_script();
}

/** The Media Library picker for "Photos" fields (drag to reorder with jQuery UI Sortable). */
function trp_join_photos_script() {
	?>
	<script>
	jQuery( function ( $ ) {
		function save( box ) {
			var ids = box.find( '.trp-join-thumbs li' ).map( function () { return $( this ).data( 'id' ); } ).get();
			$( '#' + box.data( 'for' ) ).val( ids.join( ',' ) );
		}
		$( '.trp-join-photos' ).each( function () {
			var box = $( this ), list = box.find( '.trp-join-thumbs' ), frame;
			if ( $.fn.sortable ) {
				list.sortable( { update: function () { save( box ); } } );
			}
			list.on( 'click', '.trp-join-thumb-x', function () {
				$( this ).closest( 'li' ).remove();
				save( box );
			} );
			box.find( '.trp-join-add-photos' ).on( 'click', function () {
				if ( ! window.wp || ! wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = wp.media( { title: <?php echo wp_json_encode( __( 'Choose photos', 'troop_press' ) ); ?>, button: { text: <?php echo wp_json_encode( __( 'Add', 'troop_press' ) ); ?> }, library: { type: 'image' }, multiple: 'add' } );
					frame.on( 'select', function () {
						frame.state().get( 'selection' ).each( function ( a ) {
							var id = a.get( 'id' ), s = a.get( 'sizes' ) || {}, url = ( s.thumbnail || s.medium || s.full || { url: a.get( 'url' ) } ).url;
							if ( list.find( 'li[data-id="' + id + '"]' ).length ) {
								return;
							}
							var li = $( '<li>' ).attr( 'data-id', id ).data( 'id', id );
							li.append( $( '<img>' ).attr( { src: url, alt: '' } ) );
							li.append( $( '<button type="button" class="trp-join-thumb-x">×</button>' ).attr( 'aria-label', <?php echo wp_json_encode( __( 'Remove', 'troop_press' ) ); ?> ) );
							list.append( li );
						} );
						save( box );
					} );
				}
				frame.open();
			} );
		} );
	} );
	</script>
	<?php
}

/**
 * Media Library scripts on the Join Page's Content tab (for the photo pickers).
 *
 * @param string $hook Admin page hook.
 */
function trp_join_admin_assets( $hook ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( false === strpos( (string) $hook, TRP_JOIN_PAGE ) || ( isset( $_GET['tab'] ) && 'content' !== $_GET['tab'] ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'jquery-ui-sortable' );
}
add_action( 'admin_enqueue_scripts', 'trp_join_admin_assets' );

/**
 * Calendar tab (0.4.19): one-off events with a tick each, then each
 * repeating event with its dates listed, so single dates can be ticked
 * (e.g. one troop meeting), or "Every date" for all of them, later ones too.
 */
function trp_join_render_calendar() {
	$s = trp_join_settings();
	if ( '' === trim( $s['gcal_url'] ) ) {
		echo '<p>' . esc_html__( 'Add your Google Calendar\'s iCal address on the Content tab (Dates and the plan) first.', 'troop_press' ) . '</p>';
		return;
	}
	$feed   = trp_ical_feed( $s['gcal_url'] );
	$today  = current_time( 'Y-m-d' );
	$until  = gmdate( 'Y-m-d', strtotime( $today . ' +' . max( 1, min( 24, (int) $s['events_months'] ) ) . ' months UTC' ) );
	$events = trp_join_gcal_events( $today, $until );
	$hot    = strtolower( trim( (string) $s['events_hot'] ) );
	$cross  = strtolower( trim( (string) $s['crossover_word'] ) );
	$edit   = trp_can( 'join', 'edit' );
	$flags  = trp_join_gcal_flags();

	$single = array();
	$series = array(); // uid => dates.
	foreach ( $events as $e ) {
		if ( $e['repeats'] ) {
			$series[ $e['uid'] ][] = $e;
		} elseif ( ! isset( $single[ $e['uid'] ] ) ) {
			$single[ $e['uid'] ] = $e;
		}
	}
	$auto = function ( $title ) use ( $hot, $cross ) {
		$lower = strtolower( $title );
		return ( '' !== $hot && false !== strpos( $lower, $hot ) ) || ( '' !== $cross && false !== strpos( $lower, $cross ) );
	};
	$when = function ( $e ) {
		return trp_join_when( $e['start'], $e['end'] ) . ( '' !== $e['time'] ? ', ' . $e['time'] : '' );
	};
	?>
	<p style="max-width:860px">
		<?php
		if ( $feed['fetched'] ) {
			/* translators: 1: date and time, 2: number of events, 3: number of repeating events */
			echo esc_html( sprintf( __( 'Read from Google on %1$s: %2$d events and %3$d repeating events in the next few months.', 'troop_press' ), get_date_from_gmt( $feed['fetched'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ), count( $single ), count( $series ) ) ) . ' ';
		}
		esc_html_e( 'Tick the events that belong on the Join page. For a repeating event, tick single dates, or "Every date" to include all of them (later ones too). Typing #newscouts in an event\'s description in Google includes it as well.', 'troop_press' );
		?>
	</p>
	<?php if ( '' !== $feed['error'] ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( __( 'The calendar could not be read just now:', 'troop_press' ) . ' ' . $feed['error'] . ( $feed['fetched'] ? ' ' . __( 'The last copy read is used until it can.', 'troop_press' ) : '' ) ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 12px">
		<input type="hidden" name="action" value="trp_join_gcal_refresh">
		<?php wp_nonce_field( 'trp_join_gcal_refresh' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Read the calendar again now', 'troop_press' ); ?></button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-join-cal">
		<input type="hidden" name="action" value="trp_join_gcal_save">
		<?php wp_nonce_field( 'trp_join_gcal_save' ); ?>

		<h2><?php esc_html_e( 'Events', 'troop_press' ); ?></h2>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr>
				<th style="width:7em"><?php esc_html_e( 'New scouts', 'troop_press' ); ?></th>
				<th style="width:16em"><?php esc_html_e( 'Date', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Event', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Where', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $single ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No one-off events coming up.', 'troop_press' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $single as $uid => $e ) : ?>
				<?php $tick = isset( $flags[ $uid ] ); ?>
				<tr>
					<td>
						<input type="hidden" name="shown[]" value="<?php echo esc_attr( $uid ); ?>">
						<label><input type="checkbox" name="flag[]" value="<?php echo esc_attr( $uid ); ?>"<?php checked( $tick || $e['tagged'] ); ?><?php disabled( ! $edit || ( $e['tagged'] && ! $tick ) ); ?>><span class="screen-reader-text"><?php echo esc_html( $e['title'] ); ?></span></label>
						<?php if ( $e['tagged'] && ! $tick ) : ?><br><span class="description">#newscouts</span><?php elseif ( $auto( $e['title'] ) ) : ?><br><span class="description"><?php esc_html_e( 'shown (title)', 'troop_press' ); ?></span><?php endif; ?>
					</td>
					<td><?php echo esc_html( $when( $e ) ); ?></td>
					<td><?php echo esc_html( $e['title'] ); ?></td>
					<td><?php echo esc_html( $e['place'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Repeating events', 'troop_press' ); ?></h2>
		<?php if ( ! $series ) : ?>
			<p><?php esc_html_e( 'No repeating events coming up.', 'troop_press' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $series as $uid => $dates ) : ?>
			<?php
			$first  = $dates[0];
			$all    = isset( $flags[ $uid ] );
			$picked = 0;
			foreach ( $dates as $d ) {
				$picked += isset( $flags[ $d['key'] ] ) ? 1 : 0;
			}
			$tagged = $first['tagged'];
			?>
			<details class="trp-join-series"<?php echo $picked && ! $all ? ' open' : ''; ?>>
				<summary>
					<strong><?php echo esc_html( $first['title'] ); ?></strong>
					<span class="description">
						<?php
						/* translators: %d: number of dates */
						echo esc_html( sprintf( _n( '%d date', '%d dates', count( $dates ), 'troop_press' ), count( $dates ) ) );
						echo ' · ';
						if ( $all || $tagged ) {
							esc_html_e( 'every date shown', 'troop_press' );
						} elseif ( $picked ) {
							/* translators: %d: number of dates ticked */
							echo esc_html( sprintf( _n( '%d ticked', '%d ticked', $picked, 'troop_press' ), $picked ) );
						} elseif ( $auto( $first['title'] ) ) {
							esc_html_e( 'shown (title)', 'troop_press' );
						} else {
							esc_html_e( 'not shown', 'troop_press' );
						}
						echo '' !== $first['place'] ? ' · ' . esc_html( $first['place'] ) : '';
						?>
					</span>
				</summary>
				<p>
					<input type="hidden" name="shown[]" value="<?php echo esc_attr( $uid ); ?>">
					<label><input type="checkbox" class="trp-join-all" name="flag[]" value="<?php echo esc_attr( $uid ); ?>"<?php checked( $all || $tagged ); ?><?php disabled( ! $edit || ( $tagged && ! $all ) ); ?>> <?php esc_html_e( 'Every date (later ones too)', 'troop_press' ); ?></label>
					<?php if ( $tagged && ! $all ) : ?><span class="description">(#newscouts)</span><?php endif; ?>
				</p>
				<ul class="trp-join-dates">
					<?php foreach ( $dates as $d ) : ?>
						<li>
							<input type="hidden" name="shown[]" value="<?php echo esc_attr( $d['key'] ); ?>">
							<label><input type="checkbox" class="trp-join-one" name="flag[]" value="<?php echo esc_attr( $d['key'] ); ?>"<?php checked( $all || $tagged || isset( $flags[ $d['key'] ] ) ); ?><?php disabled( ! $edit || $all || $tagged ); ?>> <?php echo esc_html( $when( $d ) ); ?><?php echo $d['title'] !== $first['title'] ? ' · ' . esc_html( $d['title'] ) : ''; ?></label>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endforeach; ?>

		<?php if ( $edit && ( $single || $series ) ) : ?>
			<?php submit_button( __( 'Save', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	<style>
		.trp-join-series{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:0 16px;margin:0 0 8px;max-width:1100px}
		.trp-join-series summary{cursor:pointer;padding:10px 0}
		.trp-join-series summary .description{margin-left:8px}
		.trp-join-dates{columns:3 16em;margin:0 0 12px}
		.trp-join-dates li{break-inside:avoid;margin:0 0 4px}
	</style>
	<script>
	// "Every date" ticks and locks the single dates.
	document.querySelectorAll( '.trp-join-series .trp-join-all' ).forEach( function ( all ) {
		all.addEventListener( 'change', function () {
			all.closest( 'details' ).querySelectorAll( '.trp-join-one' ).forEach( function ( one ) {
				one.disabled = all.checked;
				one.checked = all.checked; // Unticking "Every date" starts the single dates empty.
			} );
		} );
	} );
	</script>
	<?php
}

/**
 * Not used since 0.4.19 (kept for reference): the Calendar tab with one row
 * per event, a repeating event once, ticked as a whole.
 */
function trp_join_render_calendar_before_0419() {
	$s = trp_join_settings();
	if ( '' === trim( $s['gcal_url'] ) ) {
		echo '<p>' . esc_html__( 'Add your Google Calendar\'s iCal address on the Content tab (Dates and the plan) first.', 'troop_press' ) . '</p>';
		return;
	}
	$feed   = trp_ical_feed( $s['gcal_url'] );
	$today  = current_time( 'Y-m-d' );
	$until  = gmdate( 'Y-m-d', strtotime( $today . ' +' . max( 1, min( 24, (int) $s['events_months'] ) ) . ' months UTC' ) );
	$events = trp_join_gcal_events( $today, $until );
	$hot    = strtolower( trim( (string) $s['events_hot'] ) );
	$cross  = strtolower( trim( (string) $s['crossover_word'] ) );
	$edit   = trp_can( 'join', 'edit' );

	// One row per event; a repeating event once, with how many dates it has.
	$rows = array();
	foreach ( $events as $e ) {
		if ( isset( $rows[ $e['uid'] ] ) ) {
			$rows[ $e['uid'] ]['count']++;
			continue;
		}
		$rows[ $e['uid'] ] = $e + array( 'count' => 1 );
	}
	?>
	<p style="max-width:860px">
		<?php
		if ( $feed['fetched'] ) {
			/* translators: 1: date and time, 2: number of events */
			echo esc_html( sprintf( __( 'Read from Google on %1$s. %2$d events in the next few months.', 'troop_press' ), get_date_from_gmt( $feed['fetched'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ), count( $rows ) ) ) . ' ';
		}
		esc_html_e( 'Tick the events that belong on the Join page. Ticking a repeating event ticks all its dates. Typing #newscouts in an event\'s description in Google does the same.', 'troop_press' );
		?>
	</p>
	<?php if ( '' !== $feed['error'] ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( __( 'The calendar could not be read just now:', 'troop_press' ) . ' ' . $feed['error'] . ( $feed['fetched'] ? ' ' . __( 'The last copy read is used until it can.', 'troop_press' ) : '' ) ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 12px">
		<input type="hidden" name="action" value="trp_join_gcal_refresh">
		<?php wp_nonce_field( 'trp_join_gcal_refresh' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Read the calendar again now', 'troop_press' ); ?></button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_join_gcal_save">
		<?php wp_nonce_field( 'trp_join_gcal_save' ); ?>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr>
				<th style="width:7em"><?php esc_html_e( 'New scouts', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Date', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Event', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Where', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No events coming up.', 'troop_press' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $uid => $e ) : ?>
				<?php
				$lower = strtolower( $e['title'] );
				$auto  = ( '' !== $hot && false !== strpos( $lower, $hot ) ) || ( '' !== $cross && false !== strpos( $lower, $cross ) );
				$tick  = isset( trp_join_gcal_flags()[ $uid ] );
				?>
				<tr>
					<td>
						<input type="hidden" name="shown[]" value="<?php echo esc_attr( $uid ); ?>">
						<label><input type="checkbox" name="flag[]" value="<?php echo esc_attr( $uid ); ?>"<?php checked( $tick || ( $e['flagged'] && ! $tick ) ); ?><?php disabled( ! $edit || ( $e['flagged'] && ! $tick ) ); ?>><span class="screen-reader-text"><?php echo esc_html( $e['title'] ); ?></span></label>
						<?php if ( $e['flagged'] && ! $tick ) : ?><br><span class="description">#newscouts</span><?php elseif ( $auto ) : ?><br><span class="description"><?php esc_html_e( 'shown (title)', 'troop_press' ); ?></span><?php endif; ?>
					</td>
					<td><?php echo esc_html( trp_join_when( $e['start'], $e['end'] ) . ( '' !== $e['time'] ? ', ' . $e['time'] : '' ) ); ?></td>
					<td>
						<?php echo esc_html( $e['title'] ); ?>
						<?php if ( $e['repeats'] ) : ?>
							<?php /* translators: %d: number of dates */ ?>
							<br><span class="description"><?php echo esc_html( sprintf( _n( 'Repeats: %d date in this time', 'Repeats: %d dates in this time', $e['count'], 'troop_press' ), $e['count'] ) ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $e['place'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $edit && $rows ) : ?>
			<?php submit_button( __( 'Save', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	<?php
}

function trp_join_render_plans() {
	global $wpdb;
	$table = trp_join_table();
	$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$paths = trp_join_path_keys();
	$s     = trp_join_settings();
	$edit  = trp_can( 'join', 'edit' );
	?>
	<p style="max-width:860px"><?php esc_html_e( 'Families who emailed themselves a plan from the Join page, newest first. The birthday is never stored, only the date the scout can join.', 'troop_press' ); ?></p>
	<table class="widefat striped" style="max-width:1100px">
		<thead><tr>
			<th><?php esc_html_e( 'Sent', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Email', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Path', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Grade', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Can join', 'troop_press' ); ?></th>
			<?php if ( $edit ) : ?><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'troop_press' ); ?></span></th><?php endif; ?>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="<?php echo $edit ? 6 : 5; ?>"><?php esc_html_e( 'None yet.', 'troop_press' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $rows as $r ) : ?>
			<tr>
				<td><?php echo esc_html( get_date_from_gmt( $r['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?><?php echo $r['ok'] ? '' : ' <span style="color:#b32d2e">(' . esc_html__( 'not sent', 'troop_press' ) . ')</span>'; ?></td>
				<td><?php echo trp_personal( esc_html( $r['email'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<td><?php echo esc_html( isset( $s['paths'][ $r['path'] ] ) ? trp_join_text( $s['paths'][ $r['path'] ]['title'] ) : ( isset( $paths[ $r['path'] ] ) ? $paths[ $r['path'] ] : $r['path'] ) ); ?></td>
				<td><?php echo $r['grade'] ? esc_html( $r['grade'] >= 9 ? __( '9th+', 'troop_press' ) : ( $r['grade'] <= 4 ? __( '4th or younger', 'troop_press' ) : $r['grade'] . 'th' ) ) : ''; ?></td>
				<td><?php echo $r['join_date'] ? esc_html( mysql2date( get_option( 'date_format' ), $r['join_date'] ) ) : ''; ?></td>
				<?php if ( $edit ) : ?>
					<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=trp_join_delete&id=' . (int) $r['id'] ), 'trp_join_delete_' . (int) $r['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this row?', 'troop_press' ) ); ?>');" style="color:#b32d2e"><?php esc_html_e( 'Delete', 'troop_press' ); ?></a></td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

require_once __DIR__ . '/join-visits.php'; // Visits tab (0.4.61).
