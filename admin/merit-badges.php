<?php
/**
 * Merit Badges page (0.4.47): counselors with their badges, which badges have
 * counselors, the badge list, the Contact log and settings. Also the import of
 * the my.scouting counselor report and the profile card.
 *
 * Data and the finder page: includes/merit-badges.php.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

define( 'TRP_MBC_PAGE', 'trp-merit-badges' );

function trp_mbc_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_MBC_PAGE ) );
}

function trp_mbc_import_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-import-mbc' ) );
}

/** Under the TroopPress menu, after Awards. */
function trp_mbc_menu() {
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Merit Badges', 'troop_press' ), __( 'Merit Badges', 'troop_press' ), trp_cap( 'merit' ), TRP_MBC_PAGE, 'trp_mbc_render_page' );
	$hook = add_submenu_page( '', __( 'Import Merit Badge Counselors', 'troop_press' ), __( 'Import Merit Badge Counselors', 'troop_press' ), trp_cap( 'merit', 'edit' ), 'trp-import-mbc', 'trp_mbci_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Merit Badge Counselors', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_mbc_menu', 22 );

function trp_mbc_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-import-mbc' === $plugin_page ) {
		$submenu_file = TRP_MBC_PAGE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_mbc_parent_file', 30 );

add_filter(
	'trp_importers',
	function ( $list ) {
		$list['mbc'] = array(
			'title'  => __( 'Merit badge counselors', 'troop_press' ),
			'source' => __( 'my.scouting: Member Manager > Reports > Merit Badge Counselors, exported as CSV ("RosterReport_MultiUnit_Merit_Badge_Counselors").', 'troop_press' ),
			'what'   => __( 'Who counsels which merit badges, and their Safeguarding Youth. Counselors and badges left out of a newer file are marked, not deleted.', 'troop_press' ),
			'url'    => trp_mbc_import_url(),
		);
		return $list;
	}
);

function trp_mbc_require( $level = 'edit' ) {
	if ( ! trp_can( 'merit', $level ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
}

/**
 * Safeguarding Youth as a coloured label.
 *
 * @param string|null $expires Y-m-d.
 * @return string HTML.
 */
function trp_mbc_syt_pill( $expires ) {
	$status = trp_ypt_status( $expires );
	if ( ! $expires ) {
		return '<span class="trp-mbc-pill is-bad">' . esc_html__( 'No SYT on record', 'troop_press' ) . '</span>';
	}
	$class = __( 'Expired', 'troop_press' ) === $status ? 'is-bad' : ( __( 'Expires soon', 'troop_press' ) === $status ? 'is-warn' : 'is-ok' );
	/* translators: 1: Current / Expired…, 2: date */
	return '<span class="trp-mbc-pill ' . $class . '">' . esc_html( sprintf( __( 'SYT %1$s · %2$s', 'troop_press' ), strtolower( $status ), mysql2date( 'n/j/Y', $expires ) ) ) . '</span>';
}

/* ----- The page ----- */

function trp_mbc_render_page() {
	trp_mbc_require( 'view' );
	$tabs = array(
		'counselors' => __( 'Counselors', 'troop_press' ),
		'coverage'   => __( 'Coverage', 'troop_press' ),
		'survey'     => __( 'Survey', 'troop_press' ), // 0.4.53 (admin/mbc-survey.php).
		'badges'     => __( 'Badges', 'troop_press' ),
		'contacts'   => __( 'Contacts', 'troop_press' ),
		'settings'   => __( 'Settings', 'troop_press' ),
	);
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'counselors'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab = isset( $tabs[ $tab ] ) ? $tab : 'counselors';
	echo '<div class="wrap trp-mbc">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Merit Badges', 'troop_press' ) . '</h1>';
	if ( trp_can( 'merit', 'edit' ) ) {
		echo ' <a class="page-title-action" href="' . esc_url( trp_mbc_import_url() ) . '">' . esc_html__( 'Import counselors', 'troop_press' ) . '</a>';
	}
	echo '<hr class="wp-header-end">';
	trp_admin_render_notices();
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $tabs as $k => $label ) {
		echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( trp_mbc_url( array( 'tab' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</nav>';
	call_user_func( 'trp_mbc_tab_' . $tab );
	echo '</div>';
	trp_mbc_admin_styles();
}

/* Counselors */

function trp_mbc_tab_counselors() {
	global $wpdb;
	$counselors = trp_mbc_counselors();
	$badges     = trp_mbc_badges();
	$edit       = trp_can( 'merit', 'edit' );
	$editing    = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $edit && $editing && isset( $counselors[ $editing ] ) ) {
		trp_mbc_render_edit( $counselors[ $editing ], $badges );
	}
	trp_mbc_render_add_form();
	$shown = 0;
	$ready = 0;
	foreach ( $counselors as $c ) {
		if ( trp_mbc_counselor_shows( $c ) ) {
			++$shown;
			$ready += trp_mbc_syt_ok( $c ) ? 1 : 0;
		}
	}
	?>
	<p class="trp-mbc-sum">
		<?php
		/* translators: 1: counselors, 2: shown on finder, 3: with current SYT */
		echo esc_html( sprintf( __( '%1$d counselors · %2$d on the finder page · %3$d with current Safeguarding Youth', 'troop_press' ), count( $counselors ), $shown, $ready ) );
		?>
	</p>
	<div class="trp-mbc-tools">
		<input type="search" id="trp-mbc-q" placeholder="<?php esc_attr_e( 'Search names or badges', 'troop_press' ); ?>">
		<select id="trp-mbc-f">
			<option value=""><?php esc_html_e( 'Everyone', 'troop_press' ); ?></option>
			<option value="ok"><?php esc_html_e( 'Ready (on finder, SYT current)', 'troop_press' ); ?></option>
			<option value="syt"><?php esc_html_e( 'SYT expired or missing', 'troop_press' ); ?></option>
			<option value="soon"><?php esc_html_e( 'SYT expires within 90 days', 'troop_press' ); ?></option>
			<option value="off"><?php esc_html_e( 'Not on the finder page', 'troop_press' ); ?></option>
		</select>
		<span id="trp-mbc-n" class="trp-mbc-muted"></span>
	</div>
	<?php if ( ! $counselors ) : ?>
		<p><?php esc_html_e( 'No counselors yet. Import the Merit Badge Counselors report from my.scouting to get started.', 'troop_press' ); ?></p>
	<?php endif; ?>
	<div class="trp-mbc-cards">
	<?php foreach ( $counselors as $rid => $c ) : ?>
		<?php
		$shows  = trp_mbc_counselor_shows( $c );
		$ok     = trp_mbc_syt_ok( $c );
		$soon   = $ok && __( 'Expires soon', 'troop_press' ) === trp_ypt_status( $c['ypt_expires'] );
		$flags  = array();
		$names  = array();
		$icons  = array();
		$linked = $c['links'];
		uasort(
			$linked,
			function ( $a, $b ) use ( $badges ) {
				return strcasecmp( isset( $badges[ $a['badge_id'] ] ) ? $badges[ $a['badge_id'] ]['name'] : '', isset( $badges[ $b['badge_id'] ] ) ? $badges[ $b['badge_id'] ]['name'] : '' );
			}
		);
		foreach ( $linked as $bid => $l ) {
			if ( ! isset( $badges[ $bid ] ) ) {
				continue;
			}
			$counts  = trp_mbc_link_counts( $l );
			$title   = $badges[ $bid ]['name'] . ( $counts ? '' : ( '0' === (string) $l['counseling'] ? ' ' . __( '(not counseling)', 'troop_press' ) : ' ' . __( '(not on the latest list)', 'troop_press' ) ) ) . ( 'manual' === $l['source'] ? ' ' . __( '(added by hand)', 'troop_press' ) : '' );
			$icons[] = trp_mbc_icon( $badges[ $bid ], 34, array( 'title' => $title, 'class' => $counts ? '' : 'is-off' ) );
			$names[] = $badges[ $bid ]['name'];
		}
		if ( 'active' !== $c['status'] ) {
			/* translators: %s: roster status */
			$flags[] = sprintf( __( 'Roster: %s', 'troop_press' ), $c['status'] );
		}
		if ( ! (int) $c['on_latest'] && 'manual' !== $c['source'] ) {
			$flags[] = __( 'Not on the latest list', 'troop_press' );
		}
		if ( ! (int) $c['listed'] ) {
			$flags[] = __( 'Hidden from the finder', 'troop_press' );
		}
		if ( 'manual' === $c['source'] ) {
			$flags[] = __( 'Added by hand', 'troop_press' );
		}
		$state = ( $shows && $ok ? 'ok ' : '' ) . ( ! $ok ? 'syt ' : '' ) . ( $soon ? 'soon ' : '' ) . ( ! $shows ? 'off' : '' );
		?>
		<div class="trp-mbc-card<?php echo $shows && $ok ? '' : ' is-dim'; ?>" data-state="<?php echo esc_attr( trim( $state ) ); ?>" data-search="<?php echo esc_attr( trp_mbc_key( $c['name'] . ' ' . implode( ' ', $names ) ) ); ?>">
			<div class="trp-mbc-card-head">
				<a class="trp-mbc-card-name" href="<?php echo esc_url( trp_profile_url( $rid ) ); ?>"><?php echo esc_html( $c['name'] ); ?></a>
				<?php if ( $edit ) : ?>
					<a class="trp-mbc-card-edit" href="<?php echo esc_url( trp_mbc_url( array( 'edit' => $rid ) ) ); ?>"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="trp-mbc-card-meta">
				<?php echo trp_mbc_syt_pill( $c['ypt_expires'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?>
				<?php foreach ( $flags as $f ) : ?>
					<span class="trp-mbc-pill"><?php echo esc_html( $f ); ?></span>
				<?php endforeach; ?>
			</div>
			<div class="trp-mbc-icons">
				<?php
				echo $icons ? implode( '', $icons ) : '<span class="trp-mbc-muted">' . esc_html__( 'No badges', 'troop_press' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
				?>
			</div>
			<?php if ( '' !== (string) $c['public_note'] ) : ?>
				<p class="trp-mbc-note"><?php echo esc_html( $c['public_note'] ); ?></p>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
	</div>
	<script>
	(function(){
		var q=document.getElementById('trp-mbc-q'),f=document.getElementById('trp-mbc-f'),n=document.getElementById('trp-mbc-n');
		function key(s){return (s||'').toLowerCase().replace(/&/g,' and ').replace(/[^a-z0-9]+/g,' ').trim();}
		function run(){
			var w=key(q.value).split(' ').filter(Boolean),st=f.value,c=0,all=0;
			document.querySelectorAll('.trp-mbc-card').forEach(function(el){
				all++;var s=' '+el.getAttribute('data-search'),states=' '+el.getAttribute('data-state')+' ';
				var ok=w.every(function(x){return s.indexOf(' '+x)>-1;})&&(!st||states.indexOf(' '+st+' ')>-1);
				el.hidden=!ok;if(ok){c++;}
			});
			n.textContent=(w.length||st)?c+' / '+all:'';
		}
		q.addEventListener('input',run);f.addEventListener('change',run);
	})();
	</script>
	<?php
}

/** Add a counselor by hand: an adult on the active roster who isn't one yet. */
function trp_mbc_render_add_form() {
	global $wpdb;
	$edit = trp_can( 'merit', 'edit' );
	?>
	<?php if ( $edit ) : ?>
		<?php
		// Adults on the active roster who aren't counselors yet.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$adults = $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by, r.suffix FROM {$wpdb->prefix}trp_roster r LEFT JOIN " . trp_mbc_table( 'counselors' ) . " c ON c.roster_id = r.id WHERE r.member_type <> 'youth' AND r.status = 'active' AND c.roster_id IS NULL ORDER BY r.last_name, r.first_name", ARRAY_A );
		?>
		<?php if ( $adults ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-mbc-add">
				<input type="hidden" name="action" value="trp_mbc_add_counselor">
				<?php wp_nonce_field( 'trp_mbc_add_counselor' ); ?>
				<label for="trp-mbc-add"><strong><?php esc_html_e( 'Add a counselor by hand', 'troop_press' ); ?></strong></label>
				<select id="trp-mbc-add" name="roster_id" required>
					<option value=""><?php esc_html_e( 'Choose an adult…', 'troop_press' ); ?></option>
					<?php foreach ( $adults as $a ) : ?>
						<option value="<?php echo (int) $a['id']; ?>"><?php echo esc_html( $a['last_name'] . ', ' . ( $a['goes_by'] ? $a['goes_by'] : $a['first_name'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
				<span class="trp-mbc-muted"><?php esc_html_e( 'For someone the council has approved who isn\'t on the report yet. Imports never remove them. They must be on the roster first (Roster > Add New).', 'troop_press' ); ?></span>
			</form>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}

/**
 * Edit one counselor: on the finder or not, note for scouts, badges.
 *
 * @param array $c      Counselor.
 * @param array $badges All badges.
 */
function trp_mbc_render_edit( $c, $badges ) {
	$rid = (int) $c['roster_id'];
	?>
	<div class="trp-mbc-edit">
		<h2>
			<?php
			/* translators: %s: name */
			echo esc_html( sprintf( __( 'Edit %s', 'troop_press' ), $c['name'] ) );
			?>
		</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="trp_mbc_save_counselor">
			<input type="hidden" name="roster_id" value="<?php echo (int) $rid; ?>">
			<?php wp_nonce_field( 'trp_mbc_counselor_' . $rid ); ?>
			<p><label><input type="checkbox" name="listed" value="1" <?php checked( (int) $c['listed'] ); ?>> <?php esc_html_e( 'Show on the finder page', 'troop_press' ); ?></label></p>
			<p><label for="trp-mbc-active"><strong><?php esc_html_e( 'Actively counseling?', 'troop_press' ); ?></strong></label>
				<select id="trp-mbc-active" name="active">
					<option value="" <?php selected( null === $c['active'] ); ?>><?php esc_html_e( 'Not asked yet', 'troop_press' ); ?></option>
					<option value="1" <?php selected( '1' === (string) $c['active'] ); ?>><?php esc_html_e( 'Yes', 'troop_press' ); ?></option>
					<option value="0" <?php selected( '0' === (string) $c['active'] ); ?>><?php esc_html_e( 'No, not right now (hidden from the finder)', 'troop_press' ); ?></option>
				</select>
				<span class="description"><?php echo $c['surveyed_at'] ? esc_html( sprintf( /* translators: %s: date */ __( 'From the survey, %s.', 'troop_press' ), mysql2date( 'M j, Y', get_date_from_gmt( $c['surveyed_at'] ) ) ) ) : esc_html__( 'The survey asks this.', 'troop_press' ); ?></span></p>
			<?php if ( '' !== (string) $c['survey_note'] ) : ?>
				<p><strong><?php esc_html_e( 'Survey note:', 'troop_press' ); ?></strong> <?php echo nl2br( esc_html( (string) $c['survey_note'] ) ); ?></p>
			<?php endif; ?>
			<p><label for="trp-mbc-note"><strong><?php esc_html_e( 'Note for scouts', 'troop_press' ); ?></strong></label><br>
				<input type="text" id="trp-mbc-note" name="public_note" class="large-text" maxlength="255" value="<?php echo esc_attr( (string) $c['public_note'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Weeknights only; prefers groups of 3–6', 'troop_press' ); ?>">
				<span class="description"><?php esc_html_e( 'Shows under their name on the finder page.', 'troop_press' ); ?></span></p>
			<?php if ( $c['links'] ) : ?>
				<table class="widefat striped trp-mbc-edit-badges">
					<thead><tr>
						<th><?php esc_html_e( 'Badge', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'From', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Survey answers', 'troop_press' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $c['links'] as $bid => $l ) : ?>
						<?php
						if ( ! isset( $badges[ $bid ] ) ) {
							continue;
						}
						?>
						<tr>
							<td><?php echo trp_mbc_icon( $badges[ $bid ], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $badges[ $bid ]['name'] ); ?></td>
							<td>
								<?php
								if ( 'manual' === $l['source'] ) {
									esc_html_e( 'Added by hand', 'troop_press' );
								} elseif ( (int) $l['on_latest'] ) {
									esc_html_e( 'Latest import', 'troop_press' );
								} else {
									echo '<span class="trp-mbc-warn">' . esc_html__( 'Not on the latest list', 'troop_press' ) . '</span>';
								}
								?>
							</td>
							<td>
								<?php /* Before 0.4.53: Yes (not asked) / Yes / No, not right now. Now the survey's statuses. */ ?>
								<?php $lst = trp_mbc_link_status( $l ); ?>
								<select name="counseling[<?php echo (int) $bid; ?>]">
									<option value="" <?php selected( $lst, '' ); ?>><?php esc_html_e( 'Not asked yet (listed)', 'troop_press' ); ?></option>
									<?php foreach ( trp_mbc_status_labels() as $sk => $slab ) : ?>
										<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $lst, $sk ); ?>><?php echo esc_html( $slab ); ?></option>
									<?php endforeach; ?>
									<?php if ( 'manual' === $l['source'] || ! (int) $l['on_latest'] ) : ?>
										<option value="remove"><?php esc_html_e( 'Remove this badge', 'troop_press' ); ?></option>
									<?php endif; ?>
								</select>
							</td>
							<td class="trp-mbc-muted"><?php echo $c['surveyed_at'] ? esc_html( trp_mbc_link_summary( $l ) ) : ''; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p><label for="trp-mbc-addb"><strong><?php esc_html_e( 'Add a badge by hand', 'troop_press' ); ?></strong></label><br>
				<select id="trp-mbc-addb" name="add_badge">
					<option value=""><?php esc_html_e( '—', 'troop_press' ); ?></option>
					<?php foreach ( $badges as $bid => $b ) : ?>
						<?php
						if ( isset( $c['links'][ $bid ] ) ) {
							continue;
						}
						?>
						<option value="<?php echo (int) $bid; ?>"><?php echo esc_html( $b['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="description"><?php esc_html_e( 'Only for badges the council has approved but the report doesn\'t show yet.', 'troop_press' ); ?></span></p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'troop_press' ); ?></button>
				<a class="button" href="<?php echo esc_url( trp_mbc_url() ); ?>"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></a>
			</p>
		</form>
		<?php if ( 'manual' === $c['source'] || ! (int) $c['on_latest'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this person as a counselor, with their badges?', 'troop_press' ) ) ); ?>);">
				<input type="hidden" name="action" value="trp_mbc_remove_counselor">
				<input type="hidden" name="roster_id" value="<?php echo (int) $rid; ?>">
				<?php wp_nonce_field( 'trp_mbc_remove_' . $rid ); ?>
				<button type="submit" class="button-link trp-mbc-danger"><?php esc_html_e( 'Remove as a counselor', 'troop_press' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/* Coverage */

function trp_mbc_tab_coverage() {
	$badges   = trp_mbc_badges();
	$cov      = trp_mbc_coverage();
	$people   = trp_mbc_counselors();
	$groups   = trp_mbc_eagle_groups();
	$zero     = 0;
	$one      = 0;
	$eagle0   = array();
	$names    = function ( $ids ) use ( $people ) {
		return implode(
			', ',
			array_map(
				function ( $id ) use ( $people ) {
					return $people[ $id ]['name'];
				},
				$ids
			)
		);
	};
	foreach ( $badges as $id => $b ) {
		if ( (int) $b['discontinued'] ) {
			continue;
		}
		$n = count( $cov[ $id ]['ready'] );
		$zero += 0 === $n ? 1 : 0;
		$one  += 1 === $n ? 1 : 0;
		if ( 0 === $n && (int) $b['eagle'] ) {
			$eagle0[] = $b['name'];
		}
	}
	?>
	<p class="trp-mbc-sum">
		<?php
		/* translators: 1: badges with none, 2: badges with one */
		echo esc_html( sprintf( __( '%1$d badges have no ready counselor; %2$d have only one. "Ready" means on the finder page with current Safeguarding Youth.', 'troop_press' ), $zero, $one ) );
		?>
	</p>
	<?php if ( $eagle0 ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s: badge names */
			echo esc_html( sprintf( __( 'Eagle-required with no ready counselor: %s.', 'troop_press' ), implode( ', ', $eagle0 ) ) );
			?>
		</p></div>
	<?php endif; ?>
	<div class="trp-mbc-tools">
		<a class="button button-primary" href="<?php echo esc_url( trp_mbc_pdf_url() ); ?>"><?php esc_html_e( 'Download PDF', 'troop_press' ); ?></a>
		<label><input type="checkbox" id="trp-mbc-gap"> <?php esc_html_e( 'Only badges with fewer than 2', 'troop_press' ); ?></label>
		<label><input type="checkbox" id="trp-mbc-eag"> <?php esc_html_e( 'Only Eagle-required', 'troop_press' ); ?></label>
	</div>
	<table class="widefat striped trp-mbc-cov">
		<thead><tr>
			<th><?php esc_html_e( 'Badge', 'troop_press' ); ?></th>
			<th class="num"><?php esc_html_e( 'Ready', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Counselors', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Not counted', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( array( 0, 1 ) as $disc ) : ?>
			<?php if ( $disc ) : ?>
				<tr class="trp-mbc-cov-sep"><th colspan="4"><?php esc_html_e( 'Discontinued', 'troop_press' ); ?></th></tr>
			<?php endif; ?>
			<?php foreach ( $badges as $id => $b ) : ?>
				<?php
				if ( (int) $b['discontinued'] !== $disc ) {
					continue;
				}
				$c     = $cov[ $id ];
				$n     = count( $c['ready'] );
				$other = array();
				if ( $c['expired'] ) {
					/* translators: %s: names */
					$other[] = sprintf( __( 'SYT expired: %s', 'troop_press' ), $names( $c['expired'] ) );
				}
				if ( $c['inactive'] ) {
					/* translators: %s: names */
					$other[] = sprintf( __( 'Not on finder: %s', 'troop_press' ), $names( $c['inactive'] ) );
				}
				if ( $c['not_counseling'] ) {
					/* translators: %s: names */
					$other[] = sprintf( __( 'Do Not List: %s', 'troop_press' ), $names( $c['not_counseling'] ) );
				}
				?>
				<tr class="<?php echo 0 === $n ? 'is-zero' : ( 1 === $n ? 'is-one' : '' ); ?>" data-n="<?php echo (int) $n; ?>" data-eagle="<?php echo (int) $b['eagle']; ?>">
					<td class="trp-mbc-cov-name"><?php echo trp_mbc_icon( $b, 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $b['name'] ); ?>
						<?php if ( (int) $b['eagle'] ) : ?>
							<small class="trp-mbc-pill" title="<?php echo esc_attr( $b['eagle_group'] && isset( $groups[ $b['eagle_group'] ] ) ? $groups[ $b['eagle_group'] ] : '' ); ?>"><?php echo esc_html( $b['eagle_group'] ? __( 'Eagle (either/or)', 'troop_press' ) : __( 'Eagle', 'troop_press' ) ); ?></small>
						<?php endif; ?></span>
					</td>
					<td class="num"><strong><?php echo (int) $n; ?></strong></td>
					<td><?php echo esc_html( $names( $c['ready'] ) ); ?></td>
					<td class="trp-mbc-muted"><?php echo esc_html( implode( ' · ', $other ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endforeach; ?>
		</tbody>
	</table>
	<script>
	(function(){
		var g=document.getElementById('trp-mbc-gap'),e=document.getElementById('trp-mbc-eag');
		function run(){document.querySelectorAll('.trp-mbc-cov tbody tr[data-n]').forEach(function(tr){tr.hidden=(g.checked&&+tr.getAttribute('data-n')>=2)||(e.checked&&tr.getAttribute('data-eagle')!=='1');});}
		g.addEventListener('change',run);e.addEventListener('change',run);
	})();
	</script>
	<?php
}

/* Badges */

function trp_mbc_tab_badges() {
	$badges  = trp_mbc_badges();
	$groups  = trp_mbc_eagle_groups();
	$edit    = trp_can( 'merit', 'edit' );
	$editing = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cov     = trp_mbc_coverage();
	if ( $edit && $editing && isset( $badges[ $editing ] ) ) {
		trp_mbc_render_badge_form( $badges[ $editing ], $groups );
	}
	?>
	<p class="trp-mbc-muted"><?php esc_html_e( '"Other spellings" are how a report may write the name (my.scouting shortens many, e.g. "Cit. in Comm."). The import uses them to match.', 'troop_press' ); ?></p>
	<?php if ( $edit ) : ?>
		<p class="trp-mbc-pichelp"><strong><?php esc_html_e( 'Pictures:', 'troop_press' ); ?></strong>
			<?php
			/* translators: %s: folder */
			echo esc_html( sprintf( __( 'drop an image on a badge\'s row, click its picture to choose a file, or click the row and paste (Ctrl+V). Saved in uploads/%s, named after the badge.', 'troop_press' ), trp_mbc_icon_folder() ) );
			?>
		</p>
	<?php endif; ?>
	<table class="widefat striped trp-mbc-badges<?php echo $edit ? ' is-droppable' : ''; ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( $edit ? wp_create_nonce( 'trp_mbc_icon' ) : '' ); ?>">
		<thead><tr>
			<th><?php esc_html_e( 'Badge', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Eagle', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Other spellings', 'troop_press' ); ?></th>
			<th class="num"><?php esc_html_e( 'Counselors', 'troop_press' ); ?></th>
			<?php if ( $edit ) : ?><th></th><?php endif; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $badges as $id => $b ) : ?>
			<tr<?php echo (int) $b['discontinued'] ? ' class="trp-mbc-disc"' : ''; ?> data-badge="<?php echo (int) $id; ?>">
				<td class="trp-mbc-cov-name">
					<?php if ( $edit ) : ?>
						<button type="button" class="trp-mbc-pic" title="<?php esc_attr_e( 'Choose a picture', 'troop_press' ); ?>"><?php echo trp_mbc_icon( $b, 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<?php else : ?>
						<?php echo trp_mbc_icon( $b, 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					<span><?php echo esc_html( $b['name'] ); ?><?php echo (int) $b['discontinued'] ? ' <small class="trp-mbc-pill">' . esc_html__( 'Discontinued', 'troop_press' ) . '</small>' : ''; ?></span></td>
				<td><?php echo (int) $b['eagle'] ? esc_html( $b['eagle_group'] && isset( $groups[ $b['eagle_group'] ] ) ? $groups[ $b['eagle_group'] ] : __( 'Required', 'troop_press' ) ) : ''; ?></td>
				<td class="trp-mbc-muted"><?php echo esc_html( implode( ' · ', $b['aliases'] ) ); ?></td>
				<td class="num"><?php echo count( $cov[ $id ]['ready'] ) + count( $cov[ $id ]['expired'] ) + count( $cov[ $id ]['inactive'] ) + count( $cov[ $id ]['not_counseling'] ); ?></td>
				<?php if ( $edit ) : ?><td><a href="<?php echo esc_url( trp_mbc_url( array( 'tab' => 'badges', 'edit' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'troop_press' ); ?></a></td><?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $edit ) : ?>
		<input type="file" id="trp-mbc-picfile" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
		<?php trp_mbc_picture_script(); ?>
		<h2><?php esc_html_e( 'Add a badge', 'troop_press' ); ?></h2>
		<?php trp_mbc_render_badge_form( null, $groups ); ?>
	<?php endif; ?>
	<?php
}

/** Drop, paste or choose a picture on the Badges list. */
function trp_mbc_picture_script() {
	?>
	<script>
	(function(){
		var table=document.querySelector('.trp-mbc-badges.is-droppable');if(!table){return;}
		var input=document.getElementById('trp-mbc-picfile'),cur=null,target=null;
		var msg={busy:<?php echo wp_json_encode( __( 'Saving…', 'troop_press' ) ); ?>,fail:<?php echo wp_json_encode( __( 'Could not save the picture.', 'troop_press' ) ); ?>,notimg:<?php echo wp_json_encode( __( 'That is not a picture.', 'troop_press' ) ); ?>};
		function status(tr,text,cls){var s=tr.querySelector('.trp-mbc-picmsg');if(!s){s=document.createElement('small');s.className='trp-mbc-picmsg';tr.querySelector('.trp-mbc-cov-name').appendChild(s);}s.textContent=text;s.className='trp-mbc-picmsg '+(cls||'');}
		function select(tr){if(cur){cur.classList.remove('is-cur');}cur=tr;if(tr){tr.classList.add('is-cur');}}
		function send(tr,file){
			if(!file||!/^image\/(png|jpe?g|gif|webp)$/.test(file.type)){status(tr,msg.notimg,'is-err');return;}
			var fd=new FormData();fd.append('action','trp_mbc_icon');fd.append('_ajax_nonce',table.getAttribute('data-nonce'));fd.append('badge',tr.getAttribute('data-badge'));fd.append('file',file,file.name||'pasted.png');
			status(tr,msg.busy);tr.classList.add('is-busy');
			fetch(table.getAttribute('data-ajax'),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
				tr.classList.remove('is-busy');
				if(j&&j.success){tr.querySelector('.trp-mbc-pic').innerHTML=j.data.html;status(tr,j.data.file,'is-ok');}
				else{status(tr,(j&&j.data&&j.data.message)||msg.fail,'is-err');}
			}).catch(function(){tr.classList.remove('is-busy');status(tr,msg.fail,'is-err');});
		}
		table.addEventListener('click',function(e){
			var tr=e.target.closest('tr[data-badge]');if(!tr){return;}
			select(tr);
			if(e.target.closest('.trp-mbc-pic')){target=tr;input.value='';input.click();}
		});
		input.addEventListener('change',function(){if(target&&input.files[0]){send(target,input.files[0]);}});
		table.addEventListener('dragover',function(e){var tr=e.target.closest('tr[data-badge]');if(!tr){return;}e.preventDefault();e.dataTransfer.dropEffect='copy';table.querySelectorAll('tr.is-over').forEach(function(x){if(x!==tr){x.classList.remove('is-over');}});tr.classList.add('is-over');});
		table.addEventListener('dragleave',function(e){var tr=e.target.closest('tr[data-badge]');if(tr&&!tr.contains(e.relatedTarget)){tr.classList.remove('is-over');}});
		table.addEventListener('drop',function(e){var tr=e.target.closest('tr[data-badge]');if(!tr){return;}e.preventDefault();tr.classList.remove('is-over');select(tr);var f=e.dataTransfer.files&&e.dataTransfer.files[0];if(f){send(tr,f);}});
		// Dropping outside a row should not open the image in the browser.
		window.addEventListener('dragover',function(e){if(e.dataTransfer&&Array.prototype.indexOf.call(e.dataTransfer.types,'Files')>-1){e.preventDefault();}});
		window.addEventListener('drop',function(e){if(!e.target.closest||!e.target.closest('.trp-mbc-badges')){e.preventDefault();}});
		document.addEventListener('paste',function(e){
			if(!cur){return;}
			var t=e.target;if(t&&(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.isContentEditable)){return;}
			var items=(e.clipboardData&&e.clipboardData.items)||[];
			for(var i=0;i<items.length;i++){if(items[i].kind==='file'&&/^image\//.test(items[i].type)){e.preventDefault();send(cur,items[i].getAsFile());return;}}
		});
	})();
	</script>
	<?php
}

/**
 * @param array|null $b      Badge (null to add).
 * @param array      $groups Eagle groups.
 */
function trp_mbc_render_badge_form( $b, $groups ) {
	$id = $b ? (int) $b['id'] : 0;
	if ( $id ) {
		wp_enqueue_media();
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-mbc-edit">
		<?php if ( $id ) : ?>
			<h2><?php echo trp_mbc_icon( $b, 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $b['name'] ); ?></h2>
		<?php endif; ?>
		<input type="hidden" name="action" value="trp_mbc_save_badge">
		<input type="hidden" name="badge_id" value="<?php echo (int) $id; ?>">
		<?php wp_nonce_field( 'trp_mbc_badge_' . $id ); ?>
		<table class="form-table" role="presentation">
			<tr><th><label for="trp-mbcb-name"><?php esc_html_e( 'Name', 'troop_press' ); ?></label></th>
				<td><input type="text" id="trp-mbcb-name" name="name" class="regular-text" maxlength="100" required value="<?php echo esc_attr( $b ? $b['name'] : '' ); ?>"></td></tr>
			<tr><th><label for="trp-mbcb-eagle"><?php esc_html_e( 'Eagle', 'troop_press' ); ?></label></th>
				<td><select id="trp-mbcb-eagle" name="eagle">
					<option value=""><?php esc_html_e( 'Not required', 'troop_press' ); ?></option>
					<option value="1" <?php selected( $b && (int) $b['eagle'] && ! $b['eagle_group'] ); ?>><?php esc_html_e( 'Required', 'troop_press' ); ?></option>
					<?php foreach ( $groups as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $b && $k === $b['eagle_group'] ); ?>><?php echo esc_html( sprintf( /* translators: %s: group */ __( 'Either/or: %s', 'troop_press' ), $label ) ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th><label for="trp-mbcb-al"><?php esc_html_e( 'Other spellings', 'troop_press' ); ?></label></th>
				<td><input type="text" id="trp-mbcb-al" name="aliases" class="large-text" maxlength="500" value="<?php echo esc_attr( $b ? implode( ' | ', $b['aliases'] ) : '' ); ?>">
					<p class="description"><?php esc_html_e( 'Separate them with |.', 'troop_press' ); ?></p></td></tr>
			<?php if ( $id ) : ?>
				<tr><th><?php esc_html_e( 'Picture', 'troop_press' ); ?></th>
					<td><input type="hidden" name="icon_id" id="trp-mbcb-icon" value="<?php echo (int) $b['icon_id']; ?>"><input type="hidden" name="icon_was" value="<?php echo (int) $b['icon_id']; ?>">
						<button type="button" class="button" id="trp-mbcb-pick"><?php esc_html_e( 'Choose picture', 'troop_press' ); ?></button>
						<button type="button" class="button-link" id="trp-mbcb-clear" <?php echo $b['icon_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Use the initials badge', 'troop_press' ); ?></button>
						<p class="description"><?php esc_html_e( 'Optional. Without one, the badge shows its initials.', 'troop_press' ); ?></p></td></tr>
			<?php endif; ?>
			<tr><th><?php esc_html_e( 'Discontinued', 'troop_press' ); ?></th>
				<td><label><input type="checkbox" name="discontinued" value="1" <?php checked( $b && (int) $b['discontinued'] ); ?>> <?php esc_html_e( 'Scouts can no longer start it (left off the finder page)', 'troop_press' ); ?></label></td></tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php echo $id ? esc_html__( 'Save badge', 'troop_press' ) : esc_html__( 'Add badge', 'troop_press' ); ?></button>
			<?php if ( $id ) : ?><a class="button" href="<?php echo esc_url( trp_mbc_url( array( 'tab' => 'badges' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></a><?php endif; ?></p>
	</form>
	<?php if ( $id ) : ?>
		<script>
		(function(){
			var pick=document.getElementById('trp-mbcb-pick'),clear=document.getElementById('trp-mbcb-clear'),input=document.getElementById('trp-mbcb-icon'),frame;
			pick.addEventListener('click',function(){
				if(!window.wp||!wp.media){return;}
				frame=frame||wp.media({title:pick.textContent,library:{type:'image'},multiple:false});
				frame.off('select').on('select',function(){input.value=frame.state().get('selection').first().id;clear.hidden=false;pick.textContent=<?php echo wp_json_encode( __( 'Picture chosen: save to keep it', 'troop_press' ) ); ?>;});
				frame.open();
			});
			clear.addEventListener('click',function(){input.value='';clear.hidden=true;});
		})();
		</script>
	<?php endif; ?>
	<?php
}

/* Contacts */

function trp_mbc_tab_contacts() {
	global $wpdb;
	$t = trp_mbc_table( 'contacts' );
	$only_bad = ! empty( $_GET['notsent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a view filter.
	$where    = $only_bad ? "WHERE k.status <> 'sent'" : '';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows   = $wpdb->get_results( "SELECT k.*, s.first_name AS s_first, s.last_name AS s_last, s.goes_by AS s_goes, c.first_name AS c_first, c.last_name AS c_last, c.goes_by AS c_goes FROM {$t} k LEFT JOIN {$wpdb->prefix}trp_roster s ON s.id = k.scout_id AND k.scout_id > 0 LEFT JOIN {$wpdb->prefix}trp_roster c ON c.id = k.counselor_id {$where} ORDER BY k.sent_at DESC LIMIT 300", ARRAY_A );
	$bad    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status <> 'sent'" );
	// phpcs:enable
	$badges = trp_mbc_badges();
	$why    = array(
		'no_match'  => __( 'Name not found', 'troop_press' ),
		'two_match' => __( 'More than one scout with this name', 'troop_press' ),
		'no_email'  => __( 'No email for this scout', 'troop_press' ),
		'failed'    => __( 'Email could not be sent', 'troop_press' ),
	);
	?>
	<p class="trp-mbc-muted"><?php esc_html_e( 'Each Contact message from the finder page, newest first (the last 300), including the ones that were not sent: a name that wasn\'t found, or a scout with no email. A scout who isn\'t found by the name they use may need a "goes by" name on their roster record.', 'troop_press' ); ?></p>
	<p class="subsubsub" style="float:none;margin:0 0 8px">
		<a href="<?php echo esc_url( trp_mbc_url( array( 'tab' => 'contacts' ) ) ); ?>"<?php echo $only_bad ? '' : ' class="current"'; ?>><?php esc_html_e( 'All', 'troop_press' ); ?></a> |
		<a href="<?php echo esc_url( trp_mbc_url( array( 'tab' => 'contacts', 'notsent' => 1 ) ) ); ?>"<?php echo $only_bad ? ' class="current"' : ''; ?>><?php esc_html_e( 'Not sent', 'troop_press' ); ?> <span class="count">(<?php echo (int) $bad; ?>)</span></a>
	</p>
	<?php if ( ! $rows ) : ?>
		<p><?php echo $only_bad ? esc_html__( 'Nothing failed.', 'troop_press' ) : esc_html__( 'No messages yet.', 'troop_press' ); ?></p>
		<?php
		return;
	endif;
	?>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Sent', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Badge', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Counselor', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Message', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $rows as $r ) : ?>
				<?php
				$status = (string) $r['status'];
				if ( 'sent' === $status && ! (int) $r['ok'] ) {
					$status = 'failed'; // Logged before 0.4.51.
				}
				$typed  = trim( (string) $r['typed_name'] );
				$s_name = (int) $r['scout_id'] && null !== $r['s_last'] ? trim( ( $r['s_goes'] ? $r['s_goes'] : $r['s_first'] ) . ' ' . $r['s_last'] ) : '';
				?>
				<tr>
				<td><?php echo esc_html( get_date_from_gmt( $r['sent_at'], 'n/j/Y g:i a' ) ); ?><?php echo isset( $why[ $status ] ) ? '<br><span class="trp-mbc-warn">' . esc_html__( 'Not sent:', 'troop_press' ) . ' ' . esc_html( $why[ $status ] ) . '</span>' : ''; ?></td>
				<td>
					<?php if ( '' !== $s_name ) : ?>
						<a href="<?php echo esc_url( trp_profile_url( $r['scout_id'] ) ); ?>"><?php echo esc_html( $s_name ); ?></a>
						<?php if ( '' !== $typed && trp_mbc_key( $typed ) !== trp_mbc_key( $s_name ) ) : ?>
							<br><span class="trp-mbc-muted"><?php /* translators: %s: name as typed */ echo esc_html( sprintf( __( 'typed "%s"', 'troop_press' ), $typed ) ); ?></span>
						<?php endif; ?>
					<?php else : ?>
						<em>&ldquo;<?php echo esc_html( $typed ); ?>&rdquo;</em>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( isset( $badges[ $r['badge_id'] ] ) ? $badges[ $r['badge_id'] ]['name'] : '' ); ?></td>
				<td><a href="<?php echo esc_url( trp_profile_url( $r['counselor_id'] ) ); ?>"><?php echo esc_html( trim( ( $r['c_goes'] ? $r['c_goes'] : $r['c_first'] ) . ' ' . $r['c_last'] ) ); ?></a></td>
				<td><details><summary><?php echo esc_html( wp_trim_words( (string) $r['message'], 8 ) ); ?></summary><div class="trp-mbc-msg"><?php echo nl2br( esc_html( (string) $r['message'] ) ); ?></div></details></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/* Settings */

function trp_mbc_tab_settings() {
	$s    = trp_mbc_settings();
	$edit = trp_can( 'merit', 'edit' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_mbc_save_settings">
		<?php wp_nonce_field( 'trp_mbc_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th><label for="trp-mbcs-folder"><?php esc_html_e( 'Badge pictures folder', 'troop_press' ); ?></label></th>
				<td><code><?php echo esc_html( trailingslashit( wp_upload_dir( null, false )['basedir'] ) ); ?></code><input type="text" id="trp-mbcs-folder" name="folder" class="regular-text" maxlength="80" value="<?php echo esc_attr( trp_mbc_icon_folder() ); ?>" <?php disabled( ! $edit ); ?>>
					<p class="description"><?php esc_html_e( 'Pictures dropped or pasted on the Badges list are saved here, named after the badge (e.g. camping.png), not in the monthly media folders.', 'troop_press' ); ?></p></td></tr>
			<tr><th><label for="trp-mbcs-cc"><?php esc_html_e( 'Copy Contact emails to', 'troop_press' ); ?></label></th>
				<td><input type="email" id="trp-mbcs-cc" name="cc" class="regular-text" value="<?php echo esc_attr( $s['cc'] ); ?>" <?php disabled( ! $edit ); ?>>
					<p class="description"><?php esc_html_e( 'Optional, e.g. the Advancement Chair. Leave blank for no copy.', 'troop_press' ); ?></p></td></tr>
			<tr><th><label for="trp-mbcs-intro"><?php esc_html_e( 'Finder page introduction', 'troop_press' ); ?></label></th>
				<td><textarea id="trp-mbcs-intro" name="intro" rows="3" class="large-text" <?php disabled( ! $edit ); ?>><?php echo esc_textarea( $s['intro'] ); ?></textarea></td></tr>
			<tr><th><label for="trp-mbcs-rate"><?php esc_html_e( 'Messages per scout per day', 'troop_press' ); ?></label></th>
				<td><input type="number" id="trp-mbcs-rate" name="rate" min="1" max="50" value="<?php echo (int) $s['rate']; ?>" <?php disabled( ! $edit ); ?>></td></tr>
			<?php $tsk = trp_mbc_turnstile_keys(); // 0.4.51. ?>
			<tr><th><label for="trp-mbcs-tssite"><?php esc_html_e( 'Cloudflare Turnstile', 'troop_press' ); ?></label></th>
				<td>
					<p><strong>
					<?php
					if ( ! $tsk ) {
						esc_html_e( 'Off: Contact uses its hidden spam trap and hourly limits only.', 'troop_press' );
					} elseif ( 'plugin' === $tsk['from'] ) {
						esc_html_e( 'On, with the keys from the Cloudflare Turnstile plugin. Keys entered here are used instead.', 'troop_press' );
					} else {
						esc_html_e( 'On: scouts tick "verify you are human" before Contact sends.', 'troop_press' );
					}
					?>
					</strong></p>
					<p><label for="trp-mbcs-tssite"><?php esc_html_e( 'Site key', 'troop_press' ); ?></label><br>
						<input type="text" id="trp-mbcs-tssite" name="ts_site" class="regular-text code" maxlength="200" autocomplete="off" value="<?php echo esc_attr( $s['ts_site'] ); ?>" <?php disabled( ! $edit ); ?>></p>
					<p><label for="trp-mbcs-tssecret"><?php esc_html_e( 'Secret key', 'troop_press' ); ?></label><br>
						<input type="password" id="trp-mbcs-tssecret" name="ts_secret" class="regular-text code" maxlength="200" autocomplete="new-password" value="" placeholder="<?php echo '' !== (string) $s['ts_secret'] ? esc_attr__( 'Saved (leave blank to keep it)', 'troop_press' ) : ''; ?>" <?php disabled( ! $edit ); ?>></p>
					<?php if ( '' !== (string) $s['ts_site'] ) : ?>
						<p><label><input type="checkbox" name="ts_clear" value="1" <?php disabled( ! $edit ); ?>> <?php esc_html_e( 'Remove these keys', 'troop_press' ); ?></label></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'From the Cloudflare dashboard: Turnstile > Add widget, with this site\'s domain. Adds a "verify you are human" check to the Contact form on the finder page.', 'troop_press' ); ?></p>
				</td></tr>
		</table>
		<p class="description">
			<?php
			printf(
				/* translators: 1: shortcode, 2: link to Settings > Emails */
				esc_html__( 'The finder page: put %1$s on a page (you can password-protect it). The email wording: %2$s.', 'troop_press' ),
				'<code>[trp_mbc_finder]</code>',
				'<a href="' . esc_url( admin_url( 'admin.php?page=trp-settings#emails' ) ) . '">' . esc_html__( 'Settings > Emails', 'troop_press' ) . '</a>'
			);
			?>
		</p>
		<?php if ( $edit ) : ?>
			<?php submit_button( __( 'Save settings', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	<?php
}

function trp_mbc_admin_styles() {
	?>
	<style>
	.trp-mbc .nav-tab-wrapper{margin-bottom:14px}
	.trp-mbc-sum{font-size:14px}
	.trp-mbc-muted{color:#646970}
	.trp-mbc-warn{color:#b32d2e}
	.trp-mbc-tools{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin:10px 0}
	.trp-mbc-tools input[type=search]{min-width:240px}
	.trp-mbc-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
	.trp-mbc-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 14px}
	.trp-mbc-card.is-dim{background:#f6f7f7}
	.trp-mbc-card.is-dim .trp-mbc-icons{opacity:.55}
	.trp-mbc-card-head{display:flex;justify-content:space-between;gap:8px;align-items:baseline}
	.trp-mbc-card-name{font-weight:600;font-size:15px;text-decoration:none}
	.trp-mbc-card-meta{display:flex;flex-wrap:wrap;gap:4px;margin:6px 0 8px}
	.trp-mbc-pill{display:inline-block;font-size:11px;line-height:18px;padding:0 7px;border-radius:9px;background:#f0f0f1;color:#50575e;font-weight:500}
	.trp-mbc-pill.is-ok{background:#e6f4ea;color:#1e6b34}.trp-mbc-pill.is-warn{background:#fcf0d8;color:#8a5a00}.trp-mbc-pill.is-bad{background:#fbe5e5;color:#a12626}
	.trp-mbc-icons{display:flex;flex-wrap:wrap;gap:5px}
	.trp-mbc-ico{display:inline-flex;flex:none;line-height:0;border-radius:50%}
	.trp-mbc-ico.is-off{opacity:.3;filter:grayscale(1)}
	.trp-mbc-note{margin:8px 0 0;color:#50575e;font-size:12px}
	.trp-mbc-add{margin:4px 0 12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
	.trp-mbc-edit{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:4px 16px 12px;margin:0 0 18px;max-width:900px}
	.trp-mbc-edit h2{display:flex;gap:10px;align-items:center}
	.trp-mbc-edit-badges{max-width:760px;margin:10px 0}
	.trp-mbc-danger{color:#b32d2e!important}
	.trp-mbc-cov,.trp-mbc-badges{max-width:1100px}
	.trp-mbc-pic{border:0;background:none;padding:0;margin:0;cursor:pointer;line-height:0;border-radius:50%;outline-offset:2px}
	.trp-mbc-pic:hover .trp-mbc-ico,.trp-mbc-pic:focus .trp-mbc-ico{box-shadow:0 0 0 2px #2271b1}
	.trp-mbc-badges.is-droppable tbody tr{cursor:default}
	.trp-mbc-badges tr.is-cur td{background:#eef4fb!important}
	.trp-mbc-badges tr.is-over td{background:#dcebf9!important;outline:2px dashed #2271b1;outline-offset:-2px}
	.trp-mbc-badges tr.is-busy{opacity:.6}
	.trp-mbc-picmsg{margin-left:6px;color:#646970}.trp-mbc-picmsg.is-ok{color:#1e6b34}.trp-mbc-picmsg.is-err{color:#b32d2e}
	.trp-mbc-pichelp{background:#fff;border:1px solid #dcdcde;border-left:4px solid #72aee6;padding:8px 12px;max-width:1074px}
	.trp-mbc-cov .num,.trp-mbc-badges .num{text-align:center;width:80px}
	.trp-mbc-cov-name{display:flex;gap:8px;align-items:center}
	.trp-mbc-cov tr.is-zero td.num{background:#fbe5e5;color:#a12626}
	.trp-mbc-cov tr.is-one td.num{background:#fcf0d8;color:#8a5a00}
	.trp-mbc-cov-sep th{background:#f0f0f1;font-weight:600}
	.trp-mbc-disc td{color:#8c8f94}
	.trp-mbc-msg{white-space:normal;max-width:520px;margin-top:6px}
	</style>
	<?php
}

/* ----- Handlers ----- */

function trp_mbc_back( $args, $notice = null ) {
	if ( $notice ) {
		trp_admin_flash( array( $notice ) );
	}
	wp_safe_redirect( trp_mbc_url( $args ) );
	exit;
}

function trp_mbc_handle_save_counselor() {
	global $wpdb;
	trp_mbc_require();
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	check_admin_referer( 'trp_mbc_counselor_' . $rid );
	$all = trp_mbc_counselors( array( 'roster_id' => $rid ) );
	if ( ! isset( $all[ $rid ] ) ) {
		trp_mbc_back( array(), array( 'type' => 'error', 'html' => esc_html__( 'That counselor was not found.', 'troop_press' ) ) );
	}
	$c = $all[ $rid ];
	$wpdb->update(
		trp_mbc_table( 'counselors' ),
		array(
			'listed'      => empty( $_POST['listed'] ) ? 0 : 1,
			'active'      => isset( $_POST['active'] ) && in_array( $_POST['active'], array( '0', '1' ), true ) ? (int) $_POST['active'] : null, // 0.4.53.
			'public_note' => mb_substr( isset( $_POST['public_note'] ) ? sanitize_text_field( wp_unslash( $_POST['public_note'] ) ) : '', 0, 255 ),
			'updated_at'  => current_time( 'mysql', true ),
		),
		array( 'roster_id' => $rid )
	);
	$lt = trp_mbc_table( 'links' );
	foreach ( (array) ( isset( $_POST['counseling'] ) ? wp_unslash( $_POST['counseling'] ) : array() ) as $bid => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value checked below.
		$bid = absint( $bid );
		if ( ! isset( $c['links'][ $bid ] ) ) {
			continue;
		}
		$l = $c['links'][ $bid ];
		$v = (string) $v;
		if ( 'remove' === $v ) {
			if ( 'manual' === $l['source'] || ! (int) $l['on_latest'] ) {
				$wpdb->delete( $lt, array( 'id' => (int) $l['id'] ) );
			}
			continue;
		}
		/*
		Before 0.4.53 (Yes / No / not asked):
		$val = '' === $v ? null : ( '0' === $v ? 0 : 1 );
		if ( (string) $l['counseling'] !== (string) $val ) {
			$wpdb->query( null === $val ? $wpdb->prepare( "UPDATE {$lt} SET counseling = NULL WHERE id = %d", $l['id'] ) : $wpdb->prepare( "UPDATE {$lt} SET counseling = %d WHERE id = %d", $val, $l['id'] ) );
		}
		*/
		if ( '1' === $v ) {
			$v = 'open'; // An old form.
		} elseif ( '0' === $v ) {
			$v = 'hide';
		}
		if ( ( '' === $v || isset( trp_mbc_status_labels()[ $v ] ) ) && trp_mbc_link_status( $l ) !== $v ) {
			trp_mbc_set_link_status( (int) $l['id'], $v );
		}
	}
	$add = isset( $_POST['add_badge'] ) ? absint( $_POST['add_badge'] ) : 0;
	if ( $add && isset( trp_mbc_badges()[ $add ] ) ) {
		trp_mbc_link_add( $rid, $add, 'manual' );
	}
	trp_mbc_back( array( 'edit' => $rid ), array( 'type' => 'success', 'html' => esc_html__( 'Saved.', 'troop_press' ) ) );
}
add_action( 'admin_post_trp_mbc_save_counselor', 'trp_mbc_handle_save_counselor' );

function trp_mbc_handle_add_counselor() {
	global $wpdb;
	trp_mbc_require();
	check_admin_referer( 'trp_mbc_add_counselor' );
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $rid || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d AND member_type <> 'youth'", $rid ) ) ) {
		trp_mbc_back( array(), array( 'type' => 'error', 'html' => esc_html__( 'Please choose an adult on the roster.', 'troop_press' ) ) );
	}
	trp_mbc_ensure_counselor( $rid, 'manual' );
	trp_mbc_back( array( 'edit' => $rid ), array( 'type' => 'success', 'html' => esc_html__( 'Counselor added. Now add their badges.', 'troop_press' ) ) );
}
add_action( 'admin_post_trp_mbc_add_counselor', 'trp_mbc_handle_add_counselor' );

function trp_mbc_handle_remove_counselor() {
	global $wpdb;
	trp_mbc_require();
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	check_admin_referer( 'trp_mbc_remove_' . $rid );
	$wpdb->delete( trp_mbc_table( 'links' ), array( 'roster_id' => $rid ) );
	$wpdb->delete( trp_mbc_table( 'counselors' ), array( 'roster_id' => $rid ) );
	trp_mbc_back( array(), array( 'type' => 'success', 'html' => esc_html__( 'Removed as a counselor.', 'troop_press' ) ) );
}
add_action( 'admin_post_trp_mbc_remove_counselor', 'trp_mbc_handle_remove_counselor' );

function trp_mbc_handle_save_badge() {
	global $wpdb;
	trp_mbc_require();
	$id = isset( $_POST['badge_id'] ) ? absint( $_POST['badge_id'] ) : 0;
	check_admin_referer( 'trp_mbc_badge_' . $id );
	$name    = isset( $_POST['name'] ) ? trim( preg_replace( '/\s+/', ' ', sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) ) : '';
	$eagle   = isset( $_POST['eagle'] ) ? sanitize_key( wp_unslash( $_POST['eagle'] ) ) : '';
	$groups  = trp_mbc_eagle_groups();
	$aliases = isset( $_POST['aliases'] ) ? sanitize_text_field( wp_unslash( $_POST['aliases'] ) ) : '';
	$aliases = implode( '|', array_values( array_filter( array_map( 'trim', explode( '|', $aliases ) ), 'strlen' ) ) );
	$data    = array(
		'eagle'        => '' === $eagle ? 0 : 1,
		'eagle_group'  => isset( $groups[ $eagle ] ) ? $eagle : null,
		'aliases'      => '' === $aliases ? null : mb_substr( $aliases, 0, 500 ),
		'discontinued' => empty( $_POST['discontinued'] ) ? 0 : 1,
	);
	if ( ! $id ) {
		$new = trp_mbc_add_badge( $name, $data );
		if ( is_wp_error( $new ) ) {
			trp_mbc_back( array( 'tab' => 'badges' ), array( 'type' => 'error', 'html' => esc_html( $new->get_error_message() ) ) );
		}
		trp_mbc_back( array( 'tab' => 'badges' ), array( 'type' => 'success', 'html' => esc_html__( 'Badge added.', 'troop_press' ) ) );
	}
	if ( '' === $name ) {
		trp_mbc_back( array( 'tab' => 'badges', 'edit' => $id ), array( 'type' => 'error', 'html' => esc_html__( 'Please give the badge a name.', 'troop_press' ) ) );
	}
	$t    = trp_mbc_table( 'badges' );
	$slug = sanitize_title( $name );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE slug = %s AND id <> %d", $slug, $id ) ) ) {
		trp_mbc_back( array( 'tab' => 'badges', 'edit' => $id ), array( 'type' => 'error', 'html' => esc_html__( 'There is already a badge with that name.', 'troop_press' ) ) );
	}
	$icon = isset( $_POST['icon_id'] ) ? absint( $_POST['icon_id'] ) : 0;
	$was  = isset( $_POST['icon_was'] ) ? absint( $_POST['icon_was'] ) : -1;
	$set  = array(
		'name' => mb_substr( $name, 0, 100 ),
		'slug' => $slug,
	);
	// Only when changed in this form: a picture dropped on the list meanwhile stays.
	if ( $icon !== $was ) {
		$set['icon_id'] = $icon && wp_attachment_is_image( $icon ) ? $icon : null;
	}
	$wpdb->update( $t, $data + $set, array( 'id' => $id ) );
	trp_mbc_badges( true );
	trp_mbc_back( array( 'tab' => 'badges' ), array( 'type' => 'success', 'html' => esc_html__( 'Badge saved.', 'troop_press' ) ) );
}
add_action( 'admin_post_trp_mbc_save_badge', 'trp_mbc_handle_save_badge' );

/** Picture dropped, pasted or chosen on the Badges list (admin-ajax trp_mbc_icon). */
function trp_mbc_ajax_icon() {
	check_ajax_referer( 'trp_mbc_icon' );
	if ( ! trp_can( 'merit', 'edit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'troop_press' ) ), 403 );
	}
	$id = isset( $_POST['badge'] ) ? absint( $_POST['badge'] ) : 0;
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by trp_mbc_save_icon() and wp_handle_upload().
	$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
	if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		wp_send_json_error( array( 'message' => __( 'The picture did not arrive. Please try again.', 'troop_press' ) ) );
	}
	$att = trp_mbc_save_icon( $id, $file );
	if ( is_wp_error( $att ) ) {
		wp_send_json_error( array( 'message' => $att->get_error_message() ) );
	}
	$b = trp_mbc_badges()[ $id ];
	wp_send_json_success(
		array(
			'html' => trp_mbc_icon( $b, 26 ),
			'file' => wp_basename( (string) get_attached_file( $att ) ),
		)
	);
}
add_action( 'wp_ajax_trp_mbc_icon', 'trp_mbc_ajax_icon' );

function trp_mbc_handle_save_settings() {
	trp_mbc_require();
	check_admin_referer( 'trp_mbc_settings' );
	$cc = isset( $_POST['cc'] ) ? sanitize_email( wp_unslash( $_POST['cc'] ) ) : '';
	// Turnstile keys (0.4.51): a blank secret keeps the saved one; "remove" clears both.
	$old       = trp_mbc_settings();
	$key_text  = function ( $k ) {
		return isset( $_POST[ $k ] ) ? preg_replace( '/[^A-Za-z0-9_.\-]/', '', sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	};
	$ts_site   = $key_text( 'ts_site' );
	$ts_secret = $key_text( 'ts_secret' );
	if ( '' === $ts_secret && '' !== $ts_site ) {
		$ts_secret = (string) $old['ts_secret'];
	}
	if ( ! empty( $_POST['ts_clear'] ) || '' === $ts_site ) {
		$ts_site   = '';
		$ts_secret = '';
	}
	update_option(
		'trp_mbc_settings',
		array(
			'folder' => trp_mbc_icon_folder( isset( $_POST['folder'] ) ? sanitize_text_field( wp_unslash( $_POST['folder'] ) ) : '' ),
			'cc'    => is_email( $cc ) ? $cc : '',
			'intro' => isset( $_POST['intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['intro'] ) ) : '',
			'rate'  => isset( $_POST['rate'] ) ? min( 50, max( 1, absint( $_POST['rate'] ) ) ) : 5,
			'ts_site'   => $ts_site,
			'ts_secret' => $ts_secret,
		),
		false
	);
	trp_mbc_back( array( 'tab' => 'settings' ), array( 'type' => 'success', 'html' => esc_html__( 'Settings saved.', 'troop_press' ) ) );
}
add_action( 'admin_post_trp_mbc_save_settings', 'trp_mbc_handle_save_settings' );

/* ----- Profile card ----- */

/**
 * Merit Badge Counselor card on an adult's profile.
 *
 * @param array $person Roster row.
 */
function trp_profile_mbc_card( $person ) {
	if ( ! trp_can( 'merit' ) ) {
		return;
	}
	$id  = (int) $person['id'];
	$all = trp_mbc_counselors( array( 'roster_id' => $id ) );
	if ( ! isset( $all[ $id ] ) ) {
		return;
	}
	$c      = $all[ $id ];
	$badges = trp_mbc_badges();
	$on     = array();
	$off    = array();
	foreach ( $c['links'] as $bid => $l ) {
		if ( isset( $badges[ $bid ] ) ) {
			if ( trp_mbc_link_counts( $l ) ) {
				$on[ $badges[ $bid ]['name'] ] = $badges[ $bid ];
			} else {
				$off[ $badges[ $bid ]['name'] ] = $badges[ $bid ];
			}
		}
	}
	ksort( $on );
	ksort( $off );
	?>
	<section class="trp-profile-card trp-profile-mbc">
		<h2><?php esc_html_e( 'Merit Badge Counselor', 'troop_press' ); ?></h2>
		<p>
			<?php echo trp_mbc_syt_pill( $c['ypt_expires'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( ! trp_mbc_counselor_shows( $c ) ) : ?>
				<span class="trp-mbc-pill"><?php esc_html_e( 'Not on the finder page', 'troop_press' ); ?></span>
			<?php endif; ?>
			<a class="trp-profile-noprint" href="<?php echo esc_url( trp_can( 'merit', 'edit' ) ? trp_mbc_url( array( 'edit' => $id ) ) : trp_mbc_url() ); ?>"><?php esc_html_e( 'Merit Badges', 'troop_press' ); ?></a>
		</p>
		<?php if ( ! $on && ! $off ) : ?>
			<p class="trp-profile-empty"><?php esc_html_e( 'No badges.', 'troop_press' ); ?></p>
		<?php endif; ?>
		<ul class="trp-mbc-chips">
			<?php foreach ( $on as $b ) : ?>
				<li><?php echo trp_mbc_icon( $b, 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $b['name'] ); ?></li>
			<?php endforeach; ?>
			<?php foreach ( $off as $b ) : ?>
				<li class="is-off"><?php echo trp_mbc_icon( $b, 28, array( 'class' => 'is-off' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $b['name'] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( '' !== (string) $c['public_note'] ) : ?>
			<p class="trp-mbc-muted"><?php echo esc_html( $c['public_note'] ); ?></p>
		<?php endif; ?>
	</section>
	<style>
	.trp-mbc-chips{display:flex;flex-wrap:wrap;gap:6px 14px;margin:8px 0 0;padding:0;list-style:none}
	.trp-mbc-chips li{display:flex;align-items:center;gap:6px;margin:0}
	.trp-mbc-chips li.is-off{color:#8c8f94;text-decoration:line-through}
	.trp-profile-mbc .trp-mbc-ico{display:inline-flex;line-height:0;border-radius:50%}
	.trp-profile-mbc .trp-mbc-ico.is-off{opacity:.35;filter:grayscale(1)}
	.trp-profile-mbc .trp-mbc-pill{display:inline-block;font-size:11px;line-height:18px;padding:0 7px;border-radius:9px;background:#f0f0f1;color:#50575e}
	.trp-profile-mbc .trp-mbc-pill.is-ok{background:#e6f4ea;color:#1e6b34}.trp-profile-mbc .trp-mbc-pill.is-warn{background:#fcf0d8;color:#8a5a00}.trp-profile-mbc .trp-mbc-pill.is-bad{background:#fbe5e5;color:#a12626}
	</style>
	<?php
}

/* ================= Import ================= */

function trp_mbci_transient() {
	return 'trp_mbci_' . get_current_user_id();
}

/**
 * Read the report. Every adult in the unit is on it; those with merit badges are counselors.
 *
 * @param string $path File path.
 * @return array|WP_Error { people: bsa => { name, email, items, badges[] }, courses, warnings }
 */
function trp_mbci_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_mbci', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$col      = null;
	$people   = array();
	$courses  = array();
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
		if ( null === $col ) {
			$found = array();
			foreach ( $cells as $i => $head ) {
				$k   = trp_trn_key( $head );
				$map = array(
					'bsanumber'      => 'bsa',
					'bsaid'          => 'bsa',
					'memberid'       => 'bsa',
					'firstname'      => 'first',
					'lastname'       => 'last',
					'suffix'         => 'suffix',
					'email'          => 'email',
					'training'       => 'training',
					'expirationdate' => 'expires',
					'meritbadges'    => 'badges',
				);
				if ( isset( $map[ $k ] ) && ! isset( $found[ $map[ $k ] ] ) ) {
					$found[ $map[ $k ] ] = $i;
				}
			}
			if ( isset( $found['bsa'], $found['badges'] ) ) {
				$col = $found;
			}
			continue;
		}
		$get  = function ( $k ) use ( $col, $cells ) {
			return isset( $col[ $k ], $cells[ $col[ $k ] ] ) ? $cells[ $col[ $k ] ] : '';
		};
		$name = trim( $get( 'first' ) . ' ' . $get( 'last' ) . ( '' !== $get( 'suffix' ) ? ' ' . $get( 'suffix' ) : '' ) );
		$bsa  = preg_replace( '/\D/', '', $get( 'bsa' ) );
		if ( '' === $bsa || (int) $bsa < 1 || (int) $bsa > 2147483647 ) {
			/* translators: 1: line number, 2: name */
			$warnings[] = sprintf( __( 'Line %1$d (%2$s): skipped, no BSA Number.', 'troop_press' ), $line, $name );
			continue;
		}
		$items = array();
		$names = '' === $get( 'training' ) ? array() : array_map( 'trim', explode( '|', $get( 'training' ) ) );
		$dates = '' === $get( 'expires' ) ? array() : array_map( 'trim', explode( '|', $get( 'expires' ) ) );
		foreach ( $names as $n => $item ) {
			if ( ! preg_match( '/^([A-Za-z0-9_\-]+)\s*(.*)$/u', $item, $m ) ) {
				continue;
			}
			$exp = trp_trn_date( isset( $dates[ $n ] ) ? $dates[ $n ] : '' );
			if ( false === $exp || ( null === $exp && count( $names ) !== count( $dates ) ) ) {
				continue; // A date we can't read, or can't match to the course.
			}
			$code                         = trp_tr_clean_code( $m[1] );
			$items[ $code . '|' . $exp ] = array( $code, $exp );
			if ( ! isset( $courses[ $code ] ) ) {
				$courses[ $code ] = array( trim( $m[2] ), false );
			}
			if ( $exp ) {
				$courses[ $code ][1] = true;
			}
		}
		$badges = array();
		foreach ( explode( '|', $get( 'badges' ) ) as $b ) {
			$b = trim( preg_replace( '/\s+/', ' ', $b ) );
			if ( '' !== $b ) {
				$badges[ $b ] = $b;
			}
		}
		$email = sanitize_email( $get( 'email' ) );
		if ( isset( $people[ (int) $bsa ] ) ) {
			$people[ (int) $bsa ]['items']  += $items;
			$people[ (int) $bsa ]['badges'] += $badges;
		} else {
			$people[ (int) $bsa ] = array(
				'name'   => $name,
				'email'  => is_email( $email ) ? $email : '',
				'items'  => $items,
				'badges' => $badges,
			);
		}
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( null === $col ) {
		return new WP_Error( 'trp_mbci', __( 'This doesn\'t look like the Merit Badge Counselors report: no "BSA Number" and "Merit Badges" columns were found.', 'troop_press' ) );
	}
	foreach ( $people as &$p ) {
		$p['items']  = array_values( $p['items'] );
		$p['badges'] = array_values( $p['badges'] );
	}
	unset( $p );
	return array(
		'people'   => $people,
		'courses'  => $courses,
		'warnings' => $warnings,
	);
}

/**
 * What the import would do.
 *
 * @param array $parsed From trp_mbci_parse_csv().
 * @param array $map    Unknown name => 'new' | 'skip' | badge ID (chosen in the preview).
 * @return array
 */
function trp_mbci_plan( $parsed, $map = array() ) {
	global $wpdb;
	$roster = array();
	$ids    = array_map( 'intval', array_keys( $parsed['people'] ) );
	if ( $ids ) {
		$in = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		foreach ( $wpdb->get_results( "SELECT id, bsa_id, first_name, last_name, goes_by, suffix, status FROM {$wpdb->prefix}trp_roster WHERE bsa_id IN ({$in})", ARRAY_A ) as $r ) {
			$roster[ (int) $r['bsa_id'] ] = $r;
		}
	}
	$current  = trp_mbc_counselors();
	$unknown  = array();
	$resolved = array();
	foreach ( $parsed['people'] as $p ) {
		foreach ( $p['badges'] as $name ) {
			if ( isset( $resolved[ $name ] ) || isset( $unknown[ $name ] ) ) {
				continue;
			}
			$id = trp_mbc_match_badge( $name );
			if ( $id ) {
				$resolved[ $name ] = $id;
			} else {
				$unknown[ $name ] = isset( $map[ $name ] ) ? $map[ $name ] : '';
			}
		}
	}
	$out = array(
		'new'       => array(), // roster_id => { name, badges[] }.
		'changed'   => array(), // roster_id => { name, add[], drop[] }.
		'same'      => 0,
		'gone'      => array(), // roster_id => name.
		'unmatched' => array(), // bsa => { name, badges }.
		'unknown'   => $unknown,
		'resolved'  => $resolved,
		'counselors'=> array(), // roster_id => [ badge IDs (known now) ].
		'email'     => array(), // roster_id => email to add (none on file).
	);
	foreach ( $parsed['people'] as $bsa => $p ) {
		if ( ! $p['badges'] ) {
			continue; // Not a counselor.
		}
		if ( ! isset( $roster[ $bsa ] ) ) {
			$out['unmatched'][ $bsa ] = array(
				'name'   => $p['name'],
				'badges' => count( $p['badges'] ),
			);
			continue;
		}
		$rid   = (int) $roster[ $bsa ]['id'];
		$names = array();
		$bids  = array();
		foreach ( $p['badges'] as $name ) {
			if ( isset( $resolved[ $name ] ) ) {
				$bids[ $resolved[ $name ] ] = true;
				$names[]                    = $name;
			} elseif ( isset( $map[ $name ] ) && ctype_digit( (string) $map[ $name ] ) ) {
				$bids[ (int) $map[ $name ] ] = true;
			} elseif ( isset( $map[ $name ] ) && 'new' === $map[ $name ] ) {
				$bids[ 'new:' . $name ] = true;
			}
		}
		$out['counselors'][ $rid ] = array_keys( $bids );
		$label                     = trp_mbc_person_name( $roster[ $bsa ] );
		if ( ! isset( $current[ $rid ] ) ) {
			$out['new'][ $rid ] = array(
				'name'   => $label,
				'badges' => count( $p['badges'] ),
				'status' => $roster[ $bsa ]['status'],
			);
		} else {
			$c    = $current[ $rid ];
			$add  = array();
			$drop = array();
			foreach ( array_keys( $bids ) as $b ) {
				if ( ! is_int( $b ) || ! isset( $c['links'][ $b ] ) || ( ! (int) $c['links'][ $b ]['on_latest'] && 'import' === $c['links'][ $b ]['source'] ) ) {
					$add[] = $b;
				}
			}
			foreach ( $c['links'] as $b => $l ) {
				if ( 'import' === $l['source'] && (int) $l['on_latest'] && ! isset( $bids[ $b ] ) ) {
					$drop[] = $b;
				}
			}
			if ( $add || $drop || ( ! (int) $c['on_latest'] && 'import' === $c['source'] ) ) {
				$out['changed'][ $rid ] = array(
					'name' => $label,
					'add'  => $add,
					'drop' => $drop,
					'back' => ! (int) $c['on_latest'] && 'import' === $c['source'],
				);
			} else {
				++$out['same'];
			}
		}
		if ( '' !== $p['email'] && '' === trp_mbc_counselor_email( $rid ) ) {
			$out['email'][ $rid ] = $p['email'];
		}
	}
	foreach ( $current as $rid => $c ) {
		if ( 'import' === $c['source'] && (int) $c['on_latest'] && ! isset( $out['counselors'][ $rid ] ) ) {
			$out['gone'][ $rid ] = $c['name'];
		}
	}
	return $out;
}

/**
 * Save it.
 *
 * @param array $parsed From trp_mbci_parse_csv().
 * @param array $map    Unknown name choices.
 * @param array $keep   Removals unticked in the preview: links => [ roster_id => [ badge IDs ] ], counselors => [ roster IDs ].
 *                      They become "added by hand", so this and later imports leave them alone.
 * @return array counts and errors.
 */
function trp_mbci_apply( $parsed, $map, $keep = array() ) {
	global $wpdb;
	$kept = 0;
	foreach ( isset( $keep['links'] ) ? (array) $keep['links'] : array() as $rid => $bids ) {
		foreach ( (array) $bids as $bid ) {
			$kept += (int) $wpdb->update( trp_mbc_table( 'links' ), array( 'source' => 'manual', 'on_latest' => 1 ), array( 'roster_id' => (int) $rid, 'badge_id' => (int) $bid, 'source' => 'import' ) );
		}
	}
	foreach ( isset( $keep['counselors'] ) ? (array) $keep['counselors'] : array() as $rid ) {
		$kept += (int) $wpdb->update( trp_mbc_table( 'counselors' ), array( 'source' => 'manual', 'on_latest' => 1 ), array( 'roster_id' => (int) $rid, 'source' => 'import' ) );
		$wpdb->update( trp_mbc_table( 'links' ), array( 'source' => 'manual' ), array( 'roster_id' => (int) $rid, 'source' => 'import', 'on_latest' => 1 ) );
	}
	// Unknown names first, so the plan below sees the new badges and spellings.
	$badges_new = 0;
	foreach ( $map as $name => $choice ) {
		if ( 'new' === $choice && ! trp_mbc_match_badge( $name ) ) {
			$r           = trp_mbc_add_badge( $name );
			$badges_new += is_wp_error( $r ) ? 0 : 1;
		} elseif ( ctype_digit( (string) $choice ) ) {
			trp_mbc_add_alias( (int) $choice, $name );
		}
	}
	$plan   = trp_mbci_plan( $parsed, $map );
	$lt     = trp_mbc_table( 'links' );
	$ct     = trp_mbc_table( 'counselors' );
	$today  = current_time( 'Y-m-d' );
	$now    = current_time( 'mysql', true );
	$result = array(
		'new'       => 0,
		'added'     => 0,
		'dropped'   => 0,
		'gone'      => 0,
		'emails'    => 0,
		'training'  => 0,
		'badges'    => $badges_new,
		'unmatched' => count( $plan['unmatched'] ),
		'kept'      => $kept,
	);
	foreach ( $plan['counselors'] as $rid => $bids ) {
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT roster_id FROM {$ct} WHERE roster_id = %d", $rid ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			trp_mbc_ensure_counselor( $rid, 'import' );
			++$result['new'];
		}
		$wpdb->update(
			$ct,
			array(
				'source'     => 'import',
				'on_latest'  => 1,
				'last_seen'  => $today,
				'updated_at' => $now,
			),
			array( 'roster_id' => $rid )
		);
		$keep = array();
		foreach ( $bids as $b ) {
			$b = is_int( $b ) ? $b : 0;
			if ( $b && isset( trp_mbc_badges()[ $b ] ) ) {
				$keep[] = $b;
				$res    = trp_mbc_link_add( $rid, $b, 'import' );
				$result['added'] += 'added' === $res ? 1 : 0;
			}
		}
		// Imported badges no longer on the list.
		$not = $keep ? ' AND badge_id NOT IN (' . implode( ',', array_map( 'intval', $keep ) ) . ')' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		$result['dropped'] += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$lt} SET on_latest = 0 WHERE roster_id = %d AND source = 'import' AND on_latest = 1{$not}", $rid ) );
	}
	// 'new:Name' entries: badges added above, matched now by name.
	foreach ( $plan['counselors'] as $rid => $bids ) {
		foreach ( $bids as $b ) {
			if ( is_string( $b ) && 0 === strpos( $b, 'new:' ) ) {
				$id = trp_mbc_match_badge( substr( $b, 4 ) );
				if ( $id ) {
					$result['added'] += 'added' === trp_mbc_link_add( $rid, $id, 'import' ) ? 1 : 0;
				}
			}
		}
	}
	foreach ( array_keys( $plan['gone'] ) as $rid ) {
		$wpdb->update( $ct, array( 'on_latest' => 0, 'updated_at' => $now ), array( 'roster_id' => (int) $rid ) );
		$wpdb->update( $lt, array( 'on_latest' => 0 ), array( 'roster_id' => (int) $rid, 'source' => 'import' ) );
		++$result['gone'];
	}
	foreach ( $plan['email'] as $rid => $email ) {
		$ok = $wpdb->insert(
			$wpdb->prefix . 'trp_contacts',
			array(
				'roster_id'  => (int) $rid,
				'type'       => 'email',
				'value'      => $email,
				'source'     => 'mbc',
				'created_at' => current_time( 'mysql' ),
			)
		);
		$result['emails'] += $ok ? 1 : 0;
	}
	// Safeguarding Youth (and any other training on the report), as the training import does.
	foreach ( $parsed['courses'] as $code => $c ) {
		trp_tr_save_course( $code, $c[0], $c[1] );
	}
	foreach ( $parsed['people'] as $bsa => $p ) {
		foreach ( $p['items'] as $it ) {
			$result['training'] += 'added' === trp_tr_add( (int) $bsa, $it[0], $it[1], null, 'mbc' ) ? 1 : 0;
		}
	}
	return $result;
}

/* Handlers */

function trp_mbci_fail( $message ) {
	set_transient( 'trp_mbci_msg_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_mbc_import_url() );
	exit;
}

function trp_mbci_handle_upload() {
	trp_mbc_require();
	check_admin_referer( 'trp_mbci_upload' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- file array values are checked below.
	$file = isset( $_FILES['mbc_csv'] ) ? $_FILES['mbc_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_mbci_fail( __( 'Please choose a CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_mbci_fail( __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 5 * MB_IN_BYTES ) {
		trp_mbci_fail( __( 'The file is too large (5 MB maximum).', 'troop_press' ) );
	}
	// phpcs:enable
	$parsed = trp_mbci_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_mbci_fail( $parsed->get_error_message() );
	}
	$name   = sanitize_file_name( $file['name'] );
	$report = preg_match( '/(20\d\d)(\d\d)(\d\d)/', $name, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
	set_transient(
		trp_mbci_transient(),
		$parsed + array(
			'token'  => wp_generate_password( 20, false ),
			'file'   => $name,
			'report' => $report,
		),
		HOUR_IN_SECONDS
	);
	wp_safe_redirect( trp_mbc_import_url( array( 'step' => 'preview' ) ) );
	exit;
}
add_action( 'admin_post_trp_mbci_upload', 'trp_mbci_handle_upload' );

/** The choices for unknown badge names, from the preview form. */
function trp_mbci_posted_map( $pending ) {
	$plan = trp_mbci_plan( $pending );
	$map  = array();
	$in   = isset( $_POST['map'] ) ? (array) wp_unslash( $_POST['map'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; values checked below.
	foreach ( array_keys( $plan['unknown'] ) as $name ) {
		$v = isset( $in[ md5( $name ) ] ) ? sanitize_text_field( (string) $in[ md5( $name ) ] ) : '';
		if ( 'new' === $v || 'skip' === $v || ( ctype_digit( $v ) && isset( trp_mbc_badges()[ (int) $v ] ) ) ) {
			$map[ $name ] = $v;
		}
	}
	return array( $map, $plan );
}

/**
 * Removals the preview showed but that were unticked.
 *
 * @param array $plan Plan the preview showed.
 * @return array links => [ roster_id => [ badge IDs ] ], counselors => [ roster IDs ].
 */
function trp_mbci_posted_keep( $plan ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; integers only.
	$drop = isset( $_POST['drop'] ) ? (array) wp_unslash( $_POST['drop'] ) : array();
	$gone = isset( $_POST['gone'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['gone'] ) ) : array();
	// phpcs:enable
	$keep = array(
		'links'      => array(),
		'counselors' => array(),
	);
	foreach ( $plan['changed'] as $rid => $r ) {
		$ticked = isset( $drop[ $rid ] ) ? array_map( 'absint', (array) $drop[ $rid ] ) : array();
		$left   = array_values( array_diff( $r['drop'], $ticked ) );
		if ( $left ) {
			$keep['links'][ $rid ] = $left;
		}
	}
	foreach ( array_keys( $plan['gone'] ) as $rid ) {
		if ( ! in_array( (int) $rid, $gone, true ) ) {
			$keep['counselors'][] = (int) $rid;
		}
	}
	return $keep;
}

function trp_mbci_handle_run() {
	trp_mbc_require();
	check_admin_referer( 'trp_mbci_run' );
	$pending = get_transient( trp_mbci_transient() );
	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( $pending['token'], $token ) ) {
		trp_mbci_fail( __( 'That import has expired or was replaced by a newer upload. Please upload the file again.', 'troop_press' ) );
	}
	list( $map, $plan ) = trp_mbci_posted_map( $pending );
	if ( count( $map ) < count( $plan['unknown'] ) ) {
		set_transient( 'trp_mbci_msg_' . get_current_user_id(), __( 'Please choose what each badge name not recognized is.', 'troop_press' ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( trp_mbc_import_url( array( 'step' => 'preview' ) ) );
		exit;
	}
	$result         = trp_mbci_apply( $pending, $map, trp_mbci_posted_keep( $plan ) );
	$result['file'] = $pending['file'];
	trp_import_log( 'mbc', $pending['file'], $pending['report'] ? mysql2date( get_option( 'date_format' ), $pending['report'] ) : '' );
	delete_transient( trp_mbci_transient() );
	set_transient( 'trp_mbci_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( trp_mbc_import_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_mbci_run', 'trp_mbci_handle_run' );

/* Screens */

function trp_mbci_render_page() {
	trp_mbc_require();
	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap trp-trn">';
	echo '<p><a href="' . esc_url( trp_mbc_url() ) . '">' . esc_html__( '← Merit Badges', 'troop_press' ) . '</a> · <a href="' . esc_url( trp_imports_url() ) . '">' . esc_html__( 'Import', 'troop_press' ) . '</a></p>';
	echo '<h1>' . esc_html__( 'Import Merit Badge Counselors (my.scouting)', 'troop_press' ) . '</h1>';
	$message = get_transient( 'trp_mbci_msg_' . get_current_user_id() );
	if ( $message ) {
		delete_transient( 'trp_mbci_msg_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	if ( 'preview' === $step && is_array( get_transient( trp_mbci_transient() ) ) ) {
		trp_mbci_render_preview();
	} elseif ( 'done' !== $step || ! trp_mbci_render_done() ) {
		trp_mbci_render_upload();
	}
	echo '</div>';
	echo '<style>.trp-trn h2{margin-top:1.6em}.trp-trn .widefat{max-width:1000px}.trp-trn-sum{max-width:520px!important;margin-bottom:1em}.trp-trn-muted{color:#646970}.trp-mbci-rm{display:inline-block;margin:0 14px 4px 0;white-space:nowrap}</style>';
}

function trp_mbci_render_upload() {
	$pending = get_transient( trp_mbci_transient() );
	?>
	<p><?php esc_html_e( 'In my.scouting, open Member Manager > Reports, run the Merit Badge Counselors report, export it as CSV and upload it here. Nothing is saved until you have reviewed the changes.', 'troop_press' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'The report lists every adult in the unit. Those with merit badges are the counselors. They are matched to the roster by BSA Number.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'A counselor or badge that a newer file leaves out is marked "not on the latest list" and drops off the finder page. Nothing is deleted.', 'troop_press' ); ?></li>
		<li><?php esc_html_e( 'Safeguarding Youth dates on the report are added to training, as the training import does.', 'troop_press' ); ?></li>
	</ul>
	<?php if ( is_array( $pending ) ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: file name */
			printf( esc_html__( 'You have an upload waiting for review: %s.', 'troop_press' ), '<strong>' . esc_html( $pending['file'] ) . '</strong>' );
			?>
			<a href="<?php echo esc_url( trp_mbc_import_url( array( 'step' => 'preview' ) ) ); ?>"><?php esc_html_e( 'Continue reviewing', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="trp_mbci_upload">
		<?php wp_nonce_field( 'trp_mbci_upload' ); ?>
		<p><label for="trp-mbci-csv" class="screen-reader-text"><?php esc_html_e( 'Merit Badge Counselors report CSV', 'troop_press' ); ?></label>
			<input type="file" id="trp-mbci-csv" name="mbc_csv" accept=".csv,text/csv" required></p>
		<?php submit_button( __( 'Upload and Preview', 'troop_press' ) ); ?>
	</form>
	<?php
}

function trp_mbci_render_preview() {
	$pending = get_transient( trp_mbci_transient() );
	$plan    = trp_mbci_plan( $pending );
	$badges  = trp_mbc_badges();
	$bname   = function ( $b ) use ( $badges ) {
		return is_int( $b ) && isset( $badges[ $b ] ) ? $badges[ $b ]['name'] : '';
	};
	$with = 0;
	foreach ( $pending['people'] as $p ) {
		$with += $p['badges'] ? 1 : 0;
	}
	?>
	<p>
		<?php
		/* translators: 1: file, 2: adults, 3: counselors */
		echo esc_html( sprintf( __( '%1$s: %2$d adults, %3$d of them counselors. Nothing has been saved yet.', 'troop_press' ), $pending['file'], count( $pending['people'] ), $with ) );
		?>
	</p>
	<table class="widefat striped trp-trn-sum"><tbody>
		<tr><td><?php esc_html_e( 'New counselors', 'troop_press' ); ?></td><td><strong><?php echo count( $plan['new'] ); ?></strong></td></tr>
		<tr><td><?php esc_html_e( 'Counselors with changed badges', 'troop_press' ); ?></td><td><?php echo count( $plan['changed'] ); ?></td></tr>
		<tr><td><?php esc_html_e( 'Counselors with no changes', 'troop_press' ); ?></td><td><?php echo (int) $plan['same']; ?></td></tr>
		<tr><td><?php esc_html_e( 'No longer on the list (will be marked)', 'troop_press' ); ?></td><td><?php echo count( $plan['gone'] ); ?></td></tr>
		<tr><td><?php esc_html_e( 'Not on the roster (skipped)', 'troop_press' ); ?></td><td><?php echo count( $plan['unmatched'] ); ?></td></tr>
		<tr><td><?php esc_html_e( 'Email addresses to add (counselors with none on the roster)', 'troop_press' ); ?></td><td><?php echo count( $plan['email'] ); ?></td></tr>
	</tbody></table>
	<?php if ( $pending['warnings'] ) : ?>
		<div class="notice notice-warning inline"><ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( $pending['warnings'] as $w ) : ?>
				<li><?php echo esc_html( $w ); ?></li>
			<?php endforeach; ?>
		</ul></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_mbci_run">
		<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
		<?php wp_nonce_field( 'trp_mbci_run' ); ?>

		<?php if ( $plan['unknown'] ) : ?>
			<h2><?php esc_html_e( 'Badge names not recognized', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'Choose which badge each one is. The spelling is remembered for next time.', 'troop_press' ); ?></p>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
				<?php foreach ( array_keys( $plan['unknown'] ) as $name ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $name ); ?></strong></td>
						<td><select name="map[<?php echo esc_attr( md5( $name ) ); ?>]" required>
							<option value=""><?php esc_html_e( 'Choose…', 'troop_press' ); ?></option>
							<option value="new"><?php esc_html_e( 'Add it as a new badge', 'troop_press' ); ?></option>
							<option value="skip"><?php esc_html_e( 'Skip it', 'troop_press' ); ?></option>
							<optgroup label="<?php esc_attr_e( 'It is…', 'troop_press' ); ?>">
							<?php foreach ( $badges as $bid => $b ) : ?>
								<option value="<?php echo (int) $bid; ?>"><?php echo esc_html( $b['name'] ); ?></option>
							<?php endforeach; ?>
							</optgroup>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['new'] ) : ?>
			<h2><?php esc_html_e( 'New counselors', 'troop_press' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'Badges', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['new'] as $rid => $r ) : ?>
					<tr><td><?php echo esc_html( $r['name'] ); ?><?php echo 'active' !== $r['status'] ? ' <span class="trp-trn-muted">(' . esc_html( $r['status'] ) . ')</span>' : ''; ?></td><td><?php echo (int) $r['badges']; ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['changed'] ) : ?>
			<h2><?php esc_html_e( 'Changed', 'troop_press' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'Added', 'troop_press' ); ?></th><th><?php esc_html_e( 'No longer listed', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['changed'] as $rid => $r ) : ?>
					<tr>
						<td><?php echo esc_html( $r['name'] ); ?><?php echo $r['back'] ? ' <span class="trp-trn-muted">' . esc_html__( '(back on the list)', 'troop_press' ) . '</span>' : ''; ?></td>
						<td><?php echo esc_html( implode( ', ', array_filter( array_map( $bname, $r['add'] ) ) ) ); ?></td>
						<td>
							<?php foreach ( $r['drop'] as $b ) : ?>
								<label class="trp-mbci-rm"><input type="checkbox" name="drop[<?php echo (int) $rid; ?>][]" value="<?php echo (int) $b; ?>" checked> <?php echo esc_html( $bname( $b ) ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['gone'] ) : ?>
			<h2><?php esc_html_e( 'No longer on the list', 'troop_press' ); ?></h2>
			<p class="trp-trn-muted"><?php esc_html_e( 'Ticked counselors are marked and drop off the finder page. Nothing is deleted.', 'troop_press' ); ?></p>
			<p>
				<?php foreach ( $plan['gone'] as $rid => $gname ) : ?>
					<label class="trp-mbci-rm"><input type="checkbox" name="gone[]" value="<?php echo (int) $rid; ?>" checked> <?php echo esc_html( $gname ); ?></label>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>

		<?php if ( $plan['gone'] || array_filter( wp_list_pluck( $plan['changed'], 'drop' ) ) ) : ?>
			<p class="trp-trn-muted"><?php esc_html_e( 'Untick a counselor or badge to keep it. Kept ones become "added by hand", so later imports leave them alone too. You can remove them on the Merit Badges page.', 'troop_press' ); ?></p>
		<?php endif; ?>

		<?php if ( $plan['unmatched'] ) : ?>
			<h2><?php esc_html_e( 'Not on the roster', 'troop_press' ); ?></h2>
			<p class="trp-trn-muted"><?php esc_html_e( 'No one on the roster has these BSA IDs, so they are skipped. Import the roster first, or add the BSA ID to the person\'s roster record, then import this file again.', 'troop_press' ); ?></p>
			<table class="widefat striped" style="max-width:600px">
				<thead><tr><th><?php esc_html_e( 'Name', 'troop_press' ); ?></th><th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th><th><?php esc_html_e( 'Badges', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $plan['unmatched'] as $bsa => $r ) : ?>
					<tr><td><?php echo esc_html( $r['name'] ); ?></td><td><?php echo (int) $bsa; ?></td><td><?php echo (int) $r['badges']; ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<p class="submit"><?php submit_button( __( 'Import counselors', 'troop_press' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( trp_mbc_import_url() ); ?>"><?php esc_html_e( 'Upload a different file', 'troop_press' ); ?></a></p>
	</form>
	<?php
}

/** @return bool True if a result was shown. */
function trp_mbci_render_done() {
	$key    = 'trp_mbci_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		return false;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d new counselor.', '%d new counselors.', $result['new'], 'troop_press' ), $result['new'] ),
		/* translators: %d: count */
		sprintf( _n( '%d badge added to counselors.', '%d badges added to counselors.', $result['added'], 'troop_press' ), $result['added'] ),
		/* translators: %d: count */
		sprintf( _n( '%d badge marked no longer listed.', '%d badges marked no longer listed.', $result['dropped'], 'troop_press' ), $result['dropped'] ),
		/* translators: %d: count */
		sprintf( _n( '%d counselor marked no longer on the list.', '%d counselors marked no longer on the list.', $result['gone'], 'troop_press' ), $result['gone'] ),
		/* translators: %d: count */
		sprintf( _n( '%d training record added.', '%d training records added.', $result['training'], 'troop_press' ), $result['training'] ),
	);
	if ( $result['badges'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d new badge added to the list.', '%d new badges added to the list.', $result['badges'], 'troop_press' ), $result['badges'] );
	}
	if ( ! empty( $result['kept'] ) ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d unticked item kept (now added by hand).', '%d unticked items kept (now added by hand).', $result['kept'], 'troop_press' ), $result['kept'] );
	}
	if ( $result['emails'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d email address added.', '%d email addresses added.', $result['emails'], 'troop_press' ), $result['emails'] );
	}
	if ( $result['unmatched'] ) {
		/* translators: %d: count */
		$lines[] = sprintf( _n( '%d counselor skipped (not on the roster).', '%d counselors skipped (not on the roster).', $result['unmatched'], 'troop_press' ), $result['unmatched'] );
	}
	?>
	<div class="notice notice-success"><ul style="list-style:disc;padding-left:1.5em;">
		<?php foreach ( $lines as $line ) : ?>
			<li><?php echo esc_html( $line ); ?></li>
		<?php endforeach; ?>
	</ul></div>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( trp_mbc_url() ); ?>"><?php esc_html_e( 'See the counselors', 'troop_press' ); ?></a>
		<a class="button" href="<?php echo esc_url( trp_mbc_url( array( 'tab' => 'coverage' ) ) ); ?>"><?php esc_html_e( 'Coverage', 'troop_press' ); ?></a>
	</p>
	<?php
	return true;
}
