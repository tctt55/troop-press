<?php
/**
 * Event > Patrols tab (0.4.42): combine small patrols and move scouts to
 * another patrol for this event only. See includes/event-patrols.php.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** The tab, for people who can edit events, after Roles. */
add_filter(
	'trp_event_tabs',
	function ( $tabs, $event ) {
		if ( ! trp_can( 'events', 'edit' ) ) {
			return $tabs;
		}
		$out = array();
		foreach ( $tabs as $k => $t ) {
			$out[ $k ] = $t;
			if ( 'roles' === $k ) {
				$out['patrols'] = array(
					'label' => __( 'Patrols', 'troop_press' ),
					'url'   => trp_admin_url( 'events', array( 'action' => 'view', 'id' => (int) $event['id'], 'tab' => 'patrols' ) ),
				);
			}
		}
		return $out;
	},
	10,
	2
);

/**
 * The tab (called from trp_ev_render_view()).
 *
 * @param array $event Event row.
 */
function trp_evp_render_tab( $event ) {
	$id      = (int) $event['id'];
	$people  = trp_er_people( $event );
	$youth   = $people['youth'];
	$names   = trp_evp_patrol_names();
	$merges  = trp_evp_merges( $id );
	$term    = trp_term_for_date( $event['start_date'] )['start'];
	$active  = array_intersect_key( $names, array_flip( trp_patrol_active_ids( $term ) ) );
	$counts  = array(); // Weekend patrol (before combining) => scouts.
	foreach ( $youth as $p ) {
		if ( $p['patrol_id'] ) {
			$counts[ $p['patrol_id'] ] = ( $counts[ $p['patrol_id'] ] ?? 0 ) + 1;
		}
	}
	$here = array_intersect_key( $names, $counts + $merges + array_flip( $merges ) ); // Patrols at this event.
	$groups  = trp_evp_groups( $youth );
	$small   = (int) apply_filters( 'trp_evp_small_patrol', 4 );
	$options = $active + $here; // A patrol that is inactive this term still shows if someone is in it.
	asort( $options, SORT_NATURAL | SORT_FLAG_CASE );
	?>
	<div class="trp-evp">
		<?php if ( ! $youth ) : ?>
			<p class="trp-ev-muted"><?php esc_html_e( 'No scouts are registered or recorded for this event yet.', 'troop_press' ); ?></p>
			<?php return; ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'This weekend', 'troop_press' ); ?></h2>
		<div class="trp-evp-groups">
			<?php foreach ( $groups as $gid => $g ) : ?>
				<div class="trp-evp-group<?php echo $gid ? '' : ' is-none'; ?><?php echo $gid && count( $g['people'] ) < $small ? ' is-small' : ''; ?>">
					<strong><?php echo esc_html( $g['name'] ); ?></strong> <span class="trp-ev-muted"><?php echo (int) count( $g['people'] ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="description">
			<?php
			/* translators: %d: number of scouts */
			echo esc_html( sprintf( __( 'Groups with fewer than %d scouts are marked. This is what the event page and the check-in sheet show.', 'troop_press' ), $small ) );
			?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="trp_evp_save">
			<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'trp_event_' . $id ); ?>

			<h2><?php esc_html_e( 'Combine patrols', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'For this event only. A patrol that camps with another is shown together with it, e.g. "Eagles + Hawks".', 'troop_press' ); ?></p>
			<table class="widefat striped trp-evp-table">
				<thead><tr><th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th><th><?php esc_html_e( 'Scouts', 'troop_press' ); ?></th><th><?php esc_html_e( 'Camps with', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $here as $pid => $pname ) : ?>
					<tr>
						<td><?php echo esc_html( $pname ); ?></td>
						<td><?php echo (int) ( $counts[ $pid ] ?? 0 ); ?></td>
						<td><select name="camp_with[<?php echo (int) $pid; ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: patrol */ __( '%s camps with', 'troop_press' ), $pname ) ); ?>">
							<option value="0"><?php esc_html_e( 'Its own patrol', 'troop_press' ); ?></option>
							<?php foreach ( $here as $oid => $oname ) : ?>
								<?php
								if ( $oid === $pid ) {
									continue;
								}
								?>
								<option value="<?php echo (int) $oid; ?>" <?php selected( $merges[ $pid ] ?? 0, $oid ); ?>><?php echo esc_html( $oname ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Weekend patrol for each scout', 'troop_press' ); ?></h2>
			<p class="description"><?php esc_html_e( 'For this event only; their patrol for the term doesn\'t change.', 'troop_press' ); ?></p>
			<p><label><input type="search" class="trp-evp-filter" placeholder="<?php esc_attr_e( 'Filter by name or patrol', 'troop_press' ); ?>"></label></p>
			<table class="widefat striped trp-evp-table trp-evp-scouts">
				<thead><tr><th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th><th><?php esc_html_e( 'Patrol this term', 'troop_press' ); ?></th><th><?php esc_html_e( 'This weekend', 'troop_press' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $youth as $p ) : ?>
					<?php $current = $p['moved'] ? $p['patrol_id'] : 0; ?>
					<tr data-search="<?php echo esc_attr( strtolower( $p['name'] . ' ' . $p['term_patrol'] . ' ' . $p['patrol'] ) ); ?>"<?php echo $p['moved'] ? ' class="is-moved"' : ''; ?>>
						<td><?php echo esc_html( $p['name'] ); ?></td>
						<td><?php echo esc_html( '' !== $p['term_patrol'] ? $p['term_patrol'] : '—' ); ?></td>
						<td><select name="weekend[<?php echo (int) $p['id']; ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: scout */ __( 'Weekend patrol for %s', 'troop_press' ), $p['name'] ) ); ?>">
							<option value="0"><?php echo esc_html( '' !== $p['term_patrol'] ? sprintf( /* translators: %s: patrol */ __( 'Same as term (%s)', 'troop_press' ), $p['term_patrol'] ) : __( 'No patrol', 'troop_press' ) ); ?></option>
							<?php foreach ( $options as $oid => $oname ) : ?>
								<?php
								if ( (int) $oid === (int) $p['term_patrol_id'] ) {
									continue; // That's "Same as term".
								}
								?>
								<option value="<?php echo (int) $oid; ?>" <?php selected( $current, $oid ); ?>><?php echo esc_html( $oname ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Save patrols', 'troop_press' ) ); ?>
		</form>
	</div>
	<style>
		.trp-evp h2 { margin-top: 1.6em; }
		.trp-evp-table { max-width: 760px; }
		.trp-evp-groups { display: flex; flex-wrap: wrap; gap: 8px; }
		.trp-evp-group { padding: 6px 12px; border-left: 4px solid #337a3d; background: #eef6ef; border-radius: 0 4px 4px 0; }
		.trp-evp-group.is-small { border-left-color: #dba617; background: #fcf9e8; }
		.trp-evp-group.is-none { border-left-color: #b0b0b0; background: #f3f3f3; }
		.trp-evp-scouts tr.is-moved td { font-weight: 600; }
	</style>
	<script>
	( function () {
		var f = document.querySelector( ".trp-evp-filter" );
		if ( ! f ) { return; }
		f.addEventListener( "input", function () {
			var q = f.value.trim().toLowerCase();
			document.querySelectorAll( ".trp-evp-scouts tbody tr" ).forEach( function ( tr ) { tr.hidden = q !== "" && tr.dataset.search.indexOf( q ) === -1; } );
		} );
	} )();
	</script>
	<?php
}

/** Save the tab (admin-post: trp_evp_save). */
function trp_evp_handle_save() {
	$event = trp_er_request(); // Permission and nonce (admin/event-roles.php).
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
	$camp = isset( $_POST['camp_with'] ) && is_array( $_POST['camp_with'] ) ? array_map( 'absint', wp_unslash( $_POST['camp_with'] ) ) : array();
	$week = isset( $_POST['weekend'] ) && is_array( $_POST['weekend'] ) ? array_map( 'absint', wp_unslash( $_POST['weekend'] ) ) : array();
	// phpcs:enable
	$clean = array();
	foreach ( $camp as $k => $v ) {
		$clean[ absint( $k ) ] = $v;
	}
	trp_evp_save_merges( (int) $event['id'], $clean );
	$map = array();
	foreach ( $week as $k => $v ) {
		$map[ absint( $k ) ] = $v;
	}
	trp_evp_save_overrides( $event, $map );
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				'html' => esc_html__( 'Weekend patrols saved.', 'troop_press' ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => (int) $event['id'], 'tab' => 'patrols' ) ) );
	exit;
}
add_action( 'admin_post_trp_evp_save', 'trp_evp_handle_save' );
