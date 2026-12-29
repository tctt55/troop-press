<?php
/**
 * Settings > Shortcodes: what each TroopPress shortcode does, its options,
 * and which pages use it. Other parts of TroopPress can add to the list with
 * the trp_shortcodes filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shortcodes.
 *
 * @return array[] tag => title, what, who, options (attribute => meaning), examples, note
 */
function trp_shortcode_list() {
	$list = array(
		'trp_join'            => array(
			'title'   => __( 'Join page', 'troop_press' ),
			'what'    => __( 'The page for families thinking about joining: a birthday check that works out when their scout can join, the four ways in, a plan with dates, "Email me this plan", what\'s coming up, and the About sections with photos and questions.', 'troop_press' ),
			'who'     => __( 'Everyone', 'troop_press' ),
			'options' => array(),
			'note'    => __( 'Wording and photos: TroopPress > Join Page. Use a full-width page template.', 'troop_press' ),
		),
		'trp_meeting_planner' => array(
			'title'   => __( 'Troop meeting planner', 'troop_press' ),
			'what'    => __( 'Plan each troop meeting from modules (Opening, Game, Closing, ...) with times, details and who runs each part. Meetings come from the troop Google Calendar. Print a plan sheet.', 'troop_press' ),
			'who'     => __( 'Anyone signed in can view. Planning: the Meeting planner permission at Edit, or an SPL/ASPL planner link (no sign-in). Leaders send planner links from this page.', 'troop_press' ),
			'options' => array(),
			'note'    => __( 'Planner links point to the page that has this shortcode. Use a full-width page template.', 'troop_press' ),
		),
		'trp_campouts'        => array(
			'title'    => __( 'Campouts', 'troop_press' ),
			'what'     => __( 'Events ticked "Show on the campouts page", grouped by school year, with a Register button while registration is open.', 'troop_press' ),
			'who'      => __( 'Everyone', 'troop_press' ),
			'options'  => array(
				'event_page' => __( 'The page with [trp_event]. Adds a Details button to each event (through the sign-in page for visitors who aren\'t signed in).', 'troop_press' ),
			),
			'examples' => array( '[trp_campouts event_page="/restricted/campout/"]' ),
			'note'     => __( '[troop_campouts] does the same thing (the old name).', 'troop_press' ),
		),
		'trp_event'           => array(
			'title'    => __( 'Event details', 'troop_press' ),
			'what'     => __( 'One event: details, photo, directions, event roles, and who is registered or attended. Leaders also see notes and links to the attendance and check-in sheets.', 'troop_press' ),
			'who'      => __( 'Signed in only', 'troop_press' ),
			'options'  => array(
				'campouts' => __( 'The campouts page, for the "Back to campouts" link.', 'troop_press' ),
			),
			'examples' => array( '[trp_event campouts="/camping/"]' ),
			'note'     => __( 'Opened from the campouts page (the address ends in ?event=…).', 'troop_press' ),
		),
		'trp_patrols'         => array(
			'title'    => __( 'Patrols', 'troop_press' ),
			'what'     => __( 'A card for each active patrol: logo, name, section and how many scouts. No names.', 'troop_press' ),
			'who'      => __( 'Everyone', 'troop_press' ),
			'options'  => array(
				'roster' => __( 'The page with [trp_patrol_roster]; each card links to it.', 'troop_press' ),
				'term'   => __( 'current (default) or next.', 'troop_press' ),
			),
			'examples' => array( '[trp_patrols roster="/patrols/roster/"]' ),
		),
		'trp_patrol_roster'   => array(
			'title'    => __( 'Patrol roster', 'troop_press' ),
			'what'     => __( 'Each patrol\'s PASMs and scouts with rank, position and unit email, plus email buttons for the patrol\'s group addresses.', 'troop_press' ),
			'who'      => __( 'Signed in only', 'troop_press' ),
			'options'  => array(
				'term' => __( 'current (default) or next.', 'troop_press' ),
			),
			'examples' => array( '[trp_patrol_roster]', '[trp_patrol_roster term="next"]' ),
			'note'     => __( 'Group addresses: Patrols > Edit, or the patterns in Settings > Patrol roster.', 'troop_press' ),
		),
		'trp_por_roster'      => array(
			'title'    => __( 'Positions of responsibility', 'troop_press' ),
			'what'     => __( 'Who holds each position, term by term, from Assignments.', 'troop_press' ),
			'who'      => __( 'Everyone', 'troop_press' ),
			'options'  => array(
				'term'       => __( 'One term: current, next, previous, or its start date (2026-07-01). Default: every term, newest first.', 'troop_press' ),
				'limit'      => __( 'Only this many of the newest terms.', 'troop_press' ),
				'show_empty' => __( 'yes: also list positions nobody holds.', 'troop_press' ),
				'names'      => __( 'initial: "Daniel S." instead of full last names.', 'troop_press' ),
				'adults'     => __( 'yes: also list adult positions (e.g. PASM).', 'troop_press' ),
			),
			'examples' => array( '[trp_por_roster term="current" names="initial"]', '[trp_por_roster limit="2"]' ),
		),
		'trp_por_application' => array(
			'title'   => __( 'POR application form', 'troop_press' ),
			'what'    => __( 'Scouts apply for positions of responsibility. They pick themselves from the roster, choose positions, and answer each position\'s questions.', 'troop_press' ),
			'who'     => __( 'Signed in only', 'troop_press' ),
			'options' => array(),
			'note'    => __( 'Which positions take applications, and when: Settings > POR Applications. Applications: TroopPress > Applications.', 'troop_press' ),
		),
		'trp_eagles'          => array(
			'title'    => __( 'Eagles\' Nest', 'troop_press' ),
			// 'what'     => __( 'Every Eagle Scout on record, by year, with photos. Only names, Eagle date, unit and photo are shown.', 'troop_press' ),
			'what'     => __( 'Every Eagle Scout on record, by year, with photos and a search box. Only names, Eagle date, unit and photo are shown. Eagles with Eagle privacy on show as first name and last initial, with no photo.', 'troop_press' ),
			'who'      => __( 'Everyone', 'troop_press' ),
			'options'  => array(
				'order'  => __( 'desc (newest first, default) or asc.', 'troop_press' ),
				'photos' => __( 'yes (default) or no for a plain list.', 'troop_press' ),
			),
			'examples' => array( '[trp_eagles order="asc" photos="no"]' ),
		),
		'trp_history'         => array(
			'title'    => __( 'Troop history', 'troop_press' ),
			'what'     => __( 'Articles, photos, obituaries and other history items (TroopPress > History), by year, with search and type / decade filters. Click a picture to see it larger. Add ?person=ID to the page address to show one person\'s items; the Eagles\' Nest and profiles link there.', 'troop_press' ),
			'who'      => __( 'Anyone signed in, or everyone (Settings > Troop history). Leaders only items: Troop history View or Edit.', 'troop_press' ),
			'options'  => array(),
			'examples' => array(),
		),
		'trp_mbc_finder'      => array(
			'title'    => __( 'Merit badge counselors', 'troop_press' ),
			'what'     => __( 'Every merit badge with troop counselors, with a search box. Scouts use Contact to send a message to the counselor and their own unit email. Counselors whose Safeguarding Youth has expired show greyed out with no Contact button. Email addresses are never shown.', 'troop_press' ),
			'who'      => __( 'Everyone who can open the page: password-protect it (Page > Visibility) to keep it to the troop.', 'troop_press' ),
			'options'  => array(
				'empty' => __( 'show (default) lists the badges with no troop counselor at the bottom; hide leaves them out.', 'troop_press' ),
			),
			'examples' => array( '[trp_mbc_finder empty="hide"]' ),
			'note'     => __( 'Counselors: TroopPress > Merit Badges. Email wording: Settings > Emails.', 'troop_press' ),
		),
		'trp_sign_in'         => array(
			'title'    => __( 'Sign in link', 'troop_press' ),
			'what'     => __( 'Sign in, or once signed in: Go to TroopPress (for people who have TroopPress) and Sign out.', 'troop_press' ),
			'who'      => __( 'Everyone', 'troop_press' ),
			'options'  => array(
				'label' => __( 'Text of the sign-in link (default: Sign in).', 'troop_press' ),
				'go'    => __( 'Text of the TroopPress link (default: Go to TroopPress).', 'troop_press' ),
				'out'   => __( 'Text of the sign-out link (default: Sign out); out="" leaves it out.', 'troop_press' ),
			),
			'examples' => array( '[trp_sign_in label="Members" out=""]' ),
			'note'     => __( 'In a menu: add a Custom Link with the URL #trp-sign-in.', 'troop_press' ),
		),
	);
	return apply_filters( 'trp_shortcodes', $list );
}

/**
 * Pages, posts and templates that use a shortcode.
 *
 * @param string $tag Shortcode.
 * @return WP_Post[]
 */
function trp_shortcode_used_on( $tag ) {
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ( 'publish', 'private', 'draft', 'pending', 'future' ) AND post_type NOT IN ( 'revision', 'nav_menu_item' ) AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_title LIMIT 20",
			'%' . $wpdb->esc_like( '[' . $tag . ']' ) . '%',
			'%' . $wpdb->esc_like( '[' . $tag . ' ' ) . '%'
		)
	);
	return array_map( 'get_post', $ids );
}

/** The Shortcodes tab. */
function trp_shortcodes_panel() {
	?>
	<p><?php esc_html_e( 'Put these on any page or post: add a Shortcode block (or type them into a paragraph). Options go inside the brackets, e.g. [trp_eagles order="asc"].', 'troop_press' ); ?></p>
	<div class="trp-sc-list">
	<?php foreach ( trp_shortcode_list() as $tag => $sc ) : ?>
		<?php
		$sc   = wp_parse_args(
			$sc,
			array(
				'title'    => $tag,
				'what'     => '',
				'who'      => '',
				'options'  => array(),
				'examples' => array(),
				'note'     => '',
			)
		);
		$used = trp_shortcode_used_on( $tag );
		?>
		<div class="trp-sc" id="trp-sc-<?php echo esc_attr( $tag ); ?>">
			<h3><?php echo esc_html( $sc['title'] ); ?></h3>
			<p class="trp-sc-code"><code>[<?php echo esc_html( $tag ); ?>]</code>
				<button type="button" class="button-link trp-sc-copy" data-copy="<?php echo esc_attr( '[' . $tag . ']' ); ?>"><?php esc_html_e( 'Copy', 'troop_press' ); ?></button></p>
			<p><?php echo esc_html( $sc['what'] ); ?></p>
			<p><strong><?php esc_html_e( 'Who sees it:', 'troop_press' ); ?></strong> <?php echo esc_html( $sc['who'] ); ?></p>
			<?php if ( $sc['options'] ) : ?>
				<p><strong><?php esc_html_e( 'Options:', 'troop_press' ); ?></strong></p>
				<ul class="trp-sc-opts">
				<?php foreach ( $sc['options'] as $att => $meaning ) : ?>
					<li><code><?php echo esc_html( $att ); ?>="…"</code> <?php echo esc_html( $meaning ); ?></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $sc['examples'] ) : ?>
				<p><strong><?php esc_html_e( 'For example:', 'troop_press' ); ?></strong>
				<?php foreach ( $sc['examples'] as $ex ) : ?>
					<code><?php echo esc_html( $ex ); ?></code> <button type="button" class="button-link trp-sc-copy" data-copy="<?php echo esc_attr( $ex ); ?>"><?php esc_html_e( 'Copy', 'troop_press' ); ?></button>
				<?php endforeach; ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $sc['note'] ) : ?>
				<p class="description"><?php echo esc_html( $sc['note'] ); ?></p>
			<?php endif; ?>
			<p class="trp-sc-used"><strong><?php esc_html_e( 'Used on:', 'troop_press' ); ?></strong>
			<?php if ( ! $used ) : ?>
				<span class="trp-sc-none"><?php esc_html_e( 'not on any page yet', 'troop_press' ); ?></span>
			<?php else : ?>
				<?php
				$links = array();
				foreach ( $used as $p ) {
					$title = '' !== trim( $p->post_title ) ? $p->post_title : __( '(no title)', 'troop_press' );
					$state = 'publish' === $p->post_status ? '' : ' (' . get_post_status_object( $p->post_status )->label . ')';
					$view  = 'publish' === $p->post_status ? get_permalink( $p ) : '';
					$edit  = get_edit_post_link( $p->ID );
					$links[] = ( $view ? '<a href="' . esc_url( $view ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . esc_html( $state ) . ( $edit ? ' <a class="trp-sc-edit" href="' . esc_url( $edit ) . '">' . esc_html__( 'edit', 'troop_press' ) . '</a>' : '' );
				}
				echo wp_kses_post( implode( ' · ', $links ) );
				?>
			<?php endif; ?>
			</p>
		</div>
	<?php endforeach; ?>
	</div>
	<style>
		.trp-sc-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(420px,1fr));gap:16px;max-width:1300px}
		.trp-sc{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:4px 16px 8px}
		.trp-sc h3{margin:12px 0 4px}
		.trp-sc-code code{font-size:14px}
		.trp-sc-opts{margin:0 0 8px 1em}
		.trp-sc-none{color:#646970}
		.trp-sc-edit{font-size:12px}
		@media (max-width:600px){.trp-sc-list{grid-template-columns:1fr}}
	</style>
	<script>
	document.querySelectorAll( '.trp-sc-copy' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var text = b.dataset.copy, done = function () { var was = b.textContent; b.textContent = <?php echo wp_json_encode( __( 'Copied', 'troop_press' ) ); ?>; setTimeout( function () { b.textContent = was; }, 1500 ); };
			if ( navigator.clipboard ) { navigator.clipboard.writeText( text ).then( done ); } else { window.prompt( '', text ); }
		} );
	} );
	</script>
	<?php
}
