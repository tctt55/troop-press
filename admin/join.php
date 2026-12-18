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
			'eyebrow'    => array( __( 'Small heading', 'troop_press' ), 'text', __( 'Blank: "Scouts BSA · Troop 55 · Houston" from the Unit settings.', 'troop_press' ) ),
			'hero_title' => array( __( 'Headline', 'troop_press' ), 'text', '' ),
			'hero_text'  => array( __( 'Intro', 'troop_press' ), 'textarea', '' ),
			'hero_chips' => array( __( 'Highlights', 'troop_press' ), 'lines', __( 'One per line.', 'troop_press' ) ),
			'hero_card'  => array( __( 'Dates box title', 'troop_press' ), 'text', __( 'The box shows the next four events (see Dates below).', 'troop_press' ) ),
		),
		__( 'About', 'troop_press' )               => array(
			'about_label' => array( __( 'Small heading', 'troop_press' ), 'text', '' ),
			'about_title' => array( __( 'Heading', 'troop_press' ), 'text', '' ),
			'about_text'  => array( __( 'What Scouting is', 'troop_press' ), 'textarea', '' ),
			'about_side'  => array( __( 'About your troop', 'troop_press' ), 'textarea', '' ),
			'about_cards' => array( __( 'Cards', 'troop_press' ), 'pairs', $pairs ),
			'check_text'  => array( __( 'Above the birthday check', 'troop_press' ), 'textarea', '' ),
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
			'events_hot'     => array( __( 'Highlight events with this word', 'troop_press' ), 'text', __( 'e.g. orientation. The first one is also a step in every plan.', 'troop_press' ) ),
			'crossover_word' => array( __( 'Crossover events have this word', 'troop_press' ), 'text', __( 'The first one is a step in the Crossing over plan.', 'troop_press' ) ),
			'cross_step'     => array( __( 'Crossover step: extra text', 'troop_press' ), 'text', '' ),
			'fct_step'       => array( __( 'Last step: First Class Trail', 'troop_press' ), 'text', '' ),
			'school_end'     => array( __( 'Last day of 5th grade', 'troop_press' ), 'date', __( 'This school year. 5th graders can join at 10 once 5th grade is over. When the day has passed it is used again a year later. Blank: May 31.', 'troop_press' ) ),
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
	update_option( 'trp_join', $out, false );
	wp_safe_redirect( admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&saved=1' ) );
	exit;
}
add_action( 'admin_post_trp_join_save', 'trp_join_handle_save' );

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
		default:
			printf( '<input type="text" class="large-text" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
	}
	if ( '' !== $f[2] ) {
		echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
	}
}

function trp_join_render_page() {
	if ( ! trp_can( 'join', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$tab = isset( $_GET['tab'] ) && 'plans' === $_GET['tab'] ? 'plans' : 'content';
	$url = admin_url( 'admin.php?page=' . TRP_JOIN_PAGE );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Join Page', 'troop_press' ); ?></h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'troop_press' ); ?></p></div>
		<?php elseif ( isset( $_GET['deleted'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deleted.', 'troop_press' ); ?></p></div>
		<?php endif; ?>
		<?php // phpcs:enable ?>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo 'content' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Content', 'troop_press' ); ?></a>
			<a href="<?php echo esc_url( $url . '&tab=plans' ); ?>" class="nav-tab<?php echo 'plans' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Emailed plans', 'troop_press' ); ?></a>
		</nav>
		<?php
		if ( 'plans' === $tab ) {
			trp_join_render_plans();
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
	</style>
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
