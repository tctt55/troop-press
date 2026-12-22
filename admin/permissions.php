<?php
/**
 * TroopPress > Permissions (WordPress admins only): what each position can
 * see and change in TroopPress, area by area (None / View / Edit), whether it
 * hides personal details, and who holds it now, with their sign-in invites.
 *
 * Areas come from trp_access_areas() (includes/permissions.php), so a new
 * area registered there shows up here as a new column with nothing else to do.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_PERM_PAGE', 'trp-permissions' );

function trp_perm_menu() {
	add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'TroopPress Permissions', 'troop_press' ),
		__( 'Permissions', 'troop_press' ),
		trp_admin_capability(),
		TRP_PERM_PAGE,
		'trp_perm_render_page'
	);
}
add_action( 'admin_menu', 'trp_perm_menu', 21 ); // Just after Settings.

/**
 * Every position, each with its own access (1.28.0; sub-positions used to
 * share their parent's): top-level ones, each followed by its sub-positions.
 *
 * @return array[] id, title, category, is_active, hide_personal, subs (string[], now always empty), parent_title ('' for top-level)
 */
function trp_perm_positions() {
	global $wpdb;
	$P    = $wpdb->prefix;
	$rows = (array) $wpdb->get_results( "SELECT id, parent_id, title, category, is_active, hide_personal FROM {$P}trp_positions ORDER BY sort_order, title", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	/*
	Before 1.28.0 sub-positions shared their parent's access, so only top-level positions were listed:
	$out  = array();
	foreach ( $rows as $r ) {
		if ( ! $r['parent_id'] ) {
			$out[ (int) $r['id'] ] = $r + array( 'subs' => array() );
		}
	}
	foreach ( $rows as $r ) {
		if ( $r['parent_id'] && isset( $out[ (int) $r['parent_id'] ] ) ) {
			$out[ (int) $r['parent_id'] ]['subs'][] = $r['title'];
		}
	}
	return $out;
	*/
	// Every position has its own line: each top-level one, then its sub-positions (parent_title set).
	$top = array();
	$sub = array();
	foreach ( $rows as $r ) {
		if ( $r['parent_id'] ) {
			$sub[ (int) $r['parent_id'] ][] = $r;
		} else {
			$top[ (int) $r['id'] ] = $r;
		}
	}
	$out = array();
	foreach ( $top as $id => $r ) {
		$out[ $id ] = $r + array(
			'subs'         => array(),
			'parent_title' => '',
		);
		foreach ( isset( $sub[ $id ] ) ? $sub[ $id ] : array() as $s ) {
			$out[ (int) $s['id'] ] = $s + array(
				'subs'         => array(),
				'parent_title' => $r['title'],
			);
		}
		unset( $sub[ $id ] );
	}
	foreach ( $sub as $list ) { // A sub-position whose parent is gone: on its own.
		foreach ( $list as $s ) {
			$out[ (int) $s['id'] ] = $s + array(
				'subs'         => array(),
				'parent_title' => '',
			);
		}
	}
	return $out;
}

/**
 * People holding each top-level position now (the same rule as access,
 * ongoing positions included:
 * trp_access_current_sql()).
 *
 * @return array position id => list of roster rows (id, first_name, last_name, goes_by, wp_user_id)
 */
function trp_perm_holders() {
	global $wpdb;
	$P   = $wpdb->prefix;
	$out = array();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = (array) $wpdb->get_results(
		// "SELECT DISTINCT COALESCE(pos.parent_id, pos.id) AS pid, r.id, ... (before 1.28.0: sub-positions counted under their parent)
		"SELECT DISTINCT pos.id AS pid, r.id, r.first_name, r.last_name, r.goes_by, r.wp_user_id
		FROM {$P}trp_assignments a
		JOIN {$P}trp_positions pos ON pos.id = a.position_id
		JOIN {$P}trp_roster r ON r.id = a.roster_id
		WHERE " . trp_access_current_sql( 'a' ) . '
		ORDER BY r.last_name, r.first_name',
		ARRAY_A
	);
	// phpcs:enable
	foreach ( $rows as $r ) {
		$out[ (int) $r['pid'] ][ (int) $r['id'] ] = $r;
	}
	return $out;
}

/** Save the grid (admin-post: trp_perm_save). */
function trp_perm_handle_save() {
	global $wpdb;
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_perm_save' );

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast per value below.
	$levels = isset( $_POST['lvl'] ) && is_array( $_POST['lvl'] ) ? wp_unslash( $_POST['lvl'] ) : array();
	$hide   = isset( $_POST['hide'] ) && is_array( $_POST['hide'] ) ? array_map( 'absint', array_keys( wp_unslash( $_POST['hide'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$shown  = isset( $_POST['pids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['pids'] ) ) ) ) : array();
	$known  = trp_perm_positions();

	foreach ( $shown as $pid ) {
		if ( ! isset( $known[ $pid ] ) ) {
			continue;
		}
		$set = array();
		foreach ( array_keys( trp_access_areas() ) as $area ) {
			$set[ $area ] = isset( $levels[ $pid ][ $area ] ) ? (int) $levels[ $pid ][ $area ] : TRP_ACCESS_NONE;
		}
		trp_access_save_position( $pid, $set );
		$wpdb->update( $wpdb->prefix . 'trp_positions', array( 'hide_personal' => in_array( $pid, $hide, true ) ? 1 : 0 ), array( 'id' => $pid ), array( '%d' ), array( '%d' ) );
	}
	trp_access_for_user( 0, true );

	$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'adult';
	wp_safe_redirect(
		add_query_arg(
			array(
				'page'      => TRP_PERM_PAGE,
				'tab'       => $tab,
				'trp_saved' => 1,
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
add_action( 'admin_post_trp_perm_save', 'trp_perm_handle_save' );

function trp_perm_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$tab = isset( $_GET['tab'] ) && 'youth' === $_GET['tab'] ? 'youth' : 'adult';
	$all = ! empty( $_GET['inactive'] );
	// phpcs:enable
	$areas     = trp_access_areas();
	$levels    = trp_access_levels();
	$grid      = trp_access_grid();
	$holders   = trp_perm_holders();
	$positions = array_filter(
		trp_perm_positions(),
		function ( $p ) use ( $tab, $all ) {
			return ( 'adult' === $tab ? 'adult' === $p['category'] : 'adult' !== $p['category'] ) && ( $all || (int) $p['is_active'] );
		}
	);
	$url = function ( $args ) {
		return add_query_arg( array_merge( array( 'page' => TRP_PERM_PAGE ), $args ), admin_url( 'admin.php' ) );
	};
	?>
	<div class="wrap trp-perm">
		<style>
			.trp-perm table.trp-perm-grid{border-collapse:collapse;background:#fff;margin-top:8px}
			.trp-perm-grid th,.trp-perm-grid td{border:1px solid #dcdcde;padding:6px 8px;vertical-align:top}
			.trp-perm-grid thead th{background:#f6f7f7;font-weight:600;text-align:center;font-size:12px;line-height:1.3}
			.trp-perm-grid thead th.pos{text-align:left;min-width:200px}
			.trp-perm-grid td.lvl{text-align:center}
			.trp-perm-grid select{min-width:72px}
			.trp-perm-grid select.l1{background:#fcf3d9}
			.trp-perm-grid select.l2{background:#dff3e4}
			.trp-perm-grid tr.no-access .pos strong{color:#787c82}
			.trp-perm-grid tr.inactive .pos strong{text-decoration:line-through}
			.trp-perm-sub,.trp-perm-who{display:block;font-size:12px;color:#646970;margin-top:2px}
			.trp-perm-who a{color:#2271b1}
			.trp-perm-people td{vertical-align:middle}
			.trp-perm .trp-muted{color:#646970}
			.trp-perm-areas{margin:0 0 0 1.2em;list-style:disc}
			.trp-perm-grid tr.is-sub td.pos{padding-left:26px}
			.trp-perm-grid tr.is-sub td.pos .trp-perm-sub:first-child{margin:0 0 2px}
			/* Frozen header row and Position column: the grid scrolls inside its own box. */
			.trp-perm-scroll{overflow:auto;max-height:calc(100vh - 140px);min-height:240px;max-width:100%;display:inline-block;border:1px solid #dcdcde;margin-top:8px;background:#fff}
			.trp-perm-scroll:focus{outline:2px solid #2271b1;outline-offset:1px}
			.trp-perm .trp-perm-scroll table.trp-perm-grid{border-collapse:separate;border-spacing:0;margin-top:0}
			.trp-perm-scroll .trp-perm-grid th,.trp-perm-scroll .trp-perm-grid td{border:0;border-right:1px solid #dcdcde;border-bottom:1px solid #dcdcde}
			.trp-perm-scroll .trp-perm-grid thead th{position:sticky;top:0;z-index:2;box-shadow:0 1px 0 #c3c4c7}
			.trp-perm-scroll .trp-perm-grid td.pos{position:sticky;left:0;z-index:1;background:#fff;box-shadow:1px 0 0 #c3c4c7}
			.trp-perm-scroll .trp-perm-grid thead th.pos{left:0;z-index:3}
		</style>
		<h1><?php esc_html_e( 'Permissions', 'troop_press' ); ?></h1>
		<?php if ( ! empty( $_GET['trp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Permissions saved.', 'troop_press' ); ?></p></div>
		<?php endif; ?>
		<p>
			<?php esc_html_e( 'Choose what each position can do in TroopPress. Sub-positions have their own lines and do not get their parent\'s access. Someone gets the highest level of any position they hold now (this term, or an ongoing position not limited to terms), once they have a TroopPress sign-in linked to their roster record (use the invite buttons below). WordPress admins always see and change everything, and only they can open this page, Settings, Import and Merge.', 'troop_press' ); ?>
		</p>
		<details>
			<summary><?php esc_html_e( 'What each area covers', 'troop_press' ); ?></summary>
			<ul class="trp-perm-areas">
				<?php foreach ( $areas as $area ) : ?>
					<li><strong><?php echo esc_html( $area['label'] ); ?></strong><?php echo $area['description'] ? ': ' . esc_html( $area['description'] ) : ''; ?></li>
				<?php endforeach; ?>
				<li><strong><?php esc_html_e( 'Hide personal details', 'troop_press' ); ?></strong>: <?php esc_html_e( 'dates of birth, email addresses and phone numbers show as a dash everywhere, and are left as saved when this person edits a record. Someone who also holds a position without this ticked sees them.', 'troop_press' ); ?></li>
			</ul>
		</details>

		<h2 class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $url( array( 'tab' => 'adult' ) ) ); ?>" class="nav-tab<?php echo 'adult' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Adult positions', 'troop_press' ); ?></a>
			<a href="<?php echo esc_url( $url( array( 'tab' => 'youth' ) ) ); ?>" class="nav-tab<?php echo 'youth' === $tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Youth positions', 'troop_press' ); ?></a>
		</h2>
		<p>
			<?php if ( $all ) : ?>
				<a href="<?php echo esc_url( $url( array( 'tab' => $tab ) ) ); ?>"><?php esc_html_e( 'Hide inactive positions', 'troop_press' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $url( array( 'tab' => $tab, 'inactive' => 1 ) ) ); ?>"><?php esc_html_e( 'Show inactive positions too', 'troop_press' ); ?></a>
			<?php endif; ?>
		</p>

		<?php if ( ! $positions ) : ?>
			<p><?php esc_html_e( 'No positions here yet. Add them under TroopPress > POR > Positions.', 'troop_press' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_perm_save">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
				<input type="hidden" name="pids" value="<?php echo esc_attr( implode( ',', array_keys( $positions ) ) ); ?>">
				<?php wp_nonce_field( 'trp_perm_save' ); ?>
				<?php // Before 0.4.23: <div style="overflow-x:auto">. The box now scrolls both ways so the header and Position column stay in view. ?>
				<div class="trp-perm-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Permissions by position', 'troop_press' ); ?>">
				<table class="trp-perm-grid">
					<thead>
						<tr>
							<th class="pos"><?php esc_html_e( 'Position', 'troop_press' ); ?></th>
							<?php foreach ( $areas as $area ) : ?>
								<th scope="col"><?php echo esc_html( $area['label'] ); ?></th>
							<?php endforeach; ?>
							<th scope="col"><?php esc_html_e( 'Hide personal details', 'troop_press' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $positions as $pid => $p ) : ?>
							<?php
							$row    = isset( $grid[ $pid ] ) ? $grid[ $pid ] : array();
							$people = isset( $holders[ $pid ] ) ? $holders[ $pid ] : array();
							$class  = ( $row ? '' : 'no-access' ) . ( (int) $p['is_active'] ? '' : ' inactive' );
							?>
							<?php $class .= $p['parent_title'] ? ' is-sub' : ''; ?>
							<tr class="<?php echo esc_attr( trim( $class ) ); ?>">
								<td class="pos">
									<?php if ( $p['parent_title'] ) : ?>
										<span class="trp-perm-sub">
											<?php /* translators: %s: parent position */ ?>
											<?php echo esc_html( sprintf( __( 'Sub-position of %s', 'troop_press' ), $p['parent_title'] ) ); ?>
										</span>
									<?php endif; ?>
									<strong><?php echo esc_html( $p['title'] ); ?></strong>
									<?php if ( $p['subs'] ) : // Always empty since 1.28.0: sub-positions have their own lines. ?>
										<?php /* translators: %s: sub-position titles */ ?>
										<span class="trp-perm-sub"><?php echo esc_html( sprintf( __( 'Also: %s', 'troop_press' ), implode( ', ', $p['subs'] ) ) ); ?></span>
									<?php endif; ?>
									<span class="trp-perm-who">
										<?php
										if ( $people ) {
											$names = array();
											foreach ( $people as $h ) {
												$names[] = '<a href="' . esc_url( trp_profile_url( (int) $h['id'] ) ) . '">' . esc_html( trim( ( $h['goes_by'] ? $h['goes_by'] : $h['first_name'] ) . ' ' . $h['last_name'] ) ) . '</a>';
											}
											echo implode( ', ', $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
										} else {
											esc_html_e( 'Nobody right now', 'troop_press' );
										}
										?>
									</span>
								</td>
								<?php foreach ( $areas as $akey => $area ) : ?>
									<?php $lv = isset( $row[ $akey ] ) ? (int) $row[ $akey ] : TRP_ACCESS_NONE; ?>
									<td class="lvl">
										<select name="lvl[<?php echo (int) $pid; ?>][<?php echo esc_attr( $akey ); ?>]" class="l<?php echo (int) $lv; ?>" aria-label="<?php echo esc_attr( $p['title'] . ': ' . $area['label'] ); ?>" onchange="this.className='l'+this.value">
											<?php foreach ( $levels as $value => $label ) : ?>
												<option value="<?php echo (int) $value; ?>" <?php selected( $lv, $value ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								<?php endforeach; ?>
								<td class="lvl">
									<input type="checkbox" name="hide[<?php echo (int) $pid; ?>]" value="1" <?php checked( (int) $p['hide_personal'], 1 ); ?> aria-label="<?php echo esc_attr( $p['title'] . ': ' . __( 'Hide personal details', 'troop_press' ) ); ?>">
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php submit_button( __( 'Save permissions', 'troop_press' ) ); ?>
			</form>

			<?php
			// Everyone holding a position here that gives some access, with their sign-in.
			$people = array();
			foreach ( $positions as $pid => $p ) {
				if ( empty( $grid[ $pid ] ) || empty( $holders[ $pid ] ) ) {
					continue;
				}
				foreach ( $holders[ $pid ] as $rid => $h ) {
					if ( ! isset( $people[ $rid ] ) ) {
						$people[ $rid ] = $h + array( 'titles' => array() );
					}
					$people[ $rid ]['titles'][] = $p['title'];
				}
			}
			uasort(
				$people,
				function ( $a, $b ) {
					return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
				}
			);
			?>
			<h2><?php esc_html_e( 'Sign-ins', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'People who hold one of these positions now and so get some access. An invite emails them a link to make their own sign-in (with a personal address) or link the one they have; it lasts 7 days.', 'troop_press' ); ?></p>
			<p class="description">
				<?php
				printf(
					/* translators: 1: sign-in address, 2: shortcode, 3: menu link address */
					esc_html__( 'After that they sign in at %1$s and land on TroopPress. For a link on the website, put %2$s on a page, or add a Custom Link with the URL %3$s to a menu (Appearance > Menus): it reads "Sign in", then "Go to TroopPress" once signed in.', 'troop_press' ),
					'<code>' . esc_html( wp_login_url() ) . '</code>',
					'<code>[trp_sign_in]</code>',
					'<code>#trp-sign-in</code>'
				);
				?>
			</p>
			<?php if ( ! $people ) : ?>
				<p><?php esc_html_e( 'Nobody yet: give a position some access above, then assign someone to it.', 'troop_press' ); ?></p>
			<?php else : ?>
				<table class="widefat striped trp-perm-people" style="max-width:1000px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Positions', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'TroopPress sign-in', 'troop_press' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $people as $rid => $h ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( trp_profile_url( (int) $rid ) ); ?>"><?php echo esc_html( trim( ( $h['goes_by'] ? $h['goes_by'] : $h['first_name'] ) . ' ' . $h['last_name'] ) ); ?></a></td>
								<td><?php echo esc_html( implode( ', ', $h['titles'] ) ); ?></td>
								<td><?php echo trp_invite_status_html( $h ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endif; ?>

		<?php
		// The old Eagle Tracker / New Scouts roles still work until they are retired.
		$legacy = array();
		foreach ( array( TRP_EAGLE_CAP, TRP_NS_CAP ) as $cap ) {
			foreach ( wp_roles()->roles as $role_key => $role ) {
				if ( ! empty( $role['capabilities'][ $cap ] ) && 'administrator' !== $role_key ) {
					$users = get_users(
						array(
							'role'   => $role_key,
							'fields' => array( 'display_name' ),
						)
					);
					if ( $users ) {
						$legacy[ translate_user_role( $role['name'] ) ] = wp_list_pluck( $users, 'display_name' );
					}
				}
			}
		}
		?>
		<?php if ( $legacy ) : ?>
			<h2><?php esc_html_e( 'Old roles still in use', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'These WordPress roles still give Edit on the Eagle Tracker or New Scouts, whatever the positions say. Once the positions above are set up, these roles can be retired.', 'troop_press' ); ?></p>
			<ul class="trp-perm-areas">
				<?php foreach ( $legacy as $role => $names ) : ?>
					<li><strong><?php echo esc_html( $role ); ?></strong>: <?php echo esc_html( implode( ', ', $names ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}
