<?php
/**
 * Online patrol selection > Placement board (0.4.57): a page of its own for
 * placing scouts. One column per patrol in the round, split into coloured
 * bands by activity level with a slot for each fair-share spot. Members
 * already in a patrol (Patrol Leader first) sit in their band, locked. Scouts
 * who chose start in their 1st choice; a scout past their band's fair share
 * has a dashed border. Scouts with no choices wait in the pool underneath.
 *
 * Moves are a draft (trp_pick_scouts.draft_patrol), saved as you go. Only
 * Apply placements writes Patrol Assignments.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $term Term start.
 * @return string
 */
function trp_pb_url( $term ) {
	return add_query_arg(
		array(
			'page' => 'trp-patrol-board',
			'term' => $term,
		),
		admin_url( 'admin.php' )
	);
}

function trp_pb_admin_menu() {
	$hook = add_submenu_page( '', __( 'Placement board', 'troop_press' ), __( 'Placement board', 'troop_press' ), trp_cap( 'patrols' ), 'trp-patrol-board', 'trp_pb_render' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Placement board', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_pb_admin_menu', 20 );

/** Keep Patrol Assignments highlighted. */
function trp_pb_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-patrol-board' === $plugin_page ) {
		$submenu_file = 'trp-patrol-members'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_pb_parent_file' );

/* ----- Where each scout is ----- */

/**
 * Patrols a scout can be put in on the board.
 *
 * @param array $round   Round.
 * @param array $scout   From trp_pick_scouts().
 * @param int[] $osp_ids OSP patrols active in the term.
 * @return int[]
 */
function trp_pb_allowed( $round, $scout, $osp_ids ) {
	return $scout['osp'] ? array_merge( $round['patrols'], $osp_ids ) : $round['patrols'];
}

/**
 * Where a scout is on the board: their draft, else their 1st choice, else
 * the pool (0).
 *
 * @param array $round   Round.
 * @param array $scout   From trp_pick_scouts().
 * @param int[] $osp_ids OSP patrols.
 * @return int Patrol ID, or 0 for the pool.
 */
function trp_pb_spot( $round, $scout, $osp_ids ) {
	$allowed = trp_pb_allowed( $round, $scout, $osp_ids );
	$draft   = $scout['pick']['draft_patrol'] ?? null;
	if ( null !== $draft ) {
		$draft = (int) $draft;
		return $draft && in_array( $draft, $allowed, true ) ? $draft : 0;
	}
	$first = $scout['choices'] ? (int) $scout['choices'][0] : 0;
	if ( TRP_PICK_OSP === $first ) {
		return $scout['osp'] && $osp_ids ? (int) $osp_ids[0] : 0;
	}
	return $first && in_array( $first, $round['patrols'], true ) ? $first : 0;
}

/**
 * Age at term start and rank for people shown on the board (patrol members).
 *
 * @param int[]  $ids  Roster IDs.
 * @param string $term Term start.
 * @return array roster ID => age, rank_level
 */
function trp_pb_people( $ids, $term ) {
	global $wpdb;
	$out = array();
	if ( ! $ids ) {
		return $out;
	}
	$P  = $wpdb->prefix;
	$in = implode( ',', array_map( 'intval', $ids ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $wpdb->get_results( "SELECT r.id, r.dob, r.school, r.grad_year, r.elementary_school_id, r.middle_school_id, r.high_school_id, ( SELECT MAX(sr.rank_level) FROM {$P}trp_scout_ranks sr WHERE sr.bsa_id = r.bsa_id AND sr.rank_level > 0 ) AS rank_level FROM {$P}trp_roster r WHERE r.id IN ({$in})", ARRAY_A ) as $r ) {
		$out[ (int) $r['id'] ] = array(
			'school'     => function_exists( 'trp_school_text' ) ? trp_school_text( $r, true ) : (string) $r['school'],
			'age'        => trp_pick_age( $r['dob'], $term ),
			'rank_level' => null !== $r['rank_level'] ? (int) $r['rank_level'] : null,
		);
	}
	return $out;
}

/* ----- Saving ----- */

/** A move on the board (the draft). AJAX. */
function trp_pb_ajax_move() {
	global $wpdb;
	if ( ! trp_can( 'patrols', 'edit' ) || ! check_ajax_referer( 'trp_pb', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that. Reload the page.', 'troop_press' ) ), 403 );
	}
	$term  = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$rid   = isset( $_POST['scout'] ) ? absint( $_POST['scout'] ) : 0;
	$pid   = isset( $_POST['patrol'] ) ? absint( $_POST['patrol'] ) : 0;
	$round = trp_pick_round( $term );
	if ( ! $round ) {
		wp_send_json_error( array( 'message' => __( 'There is no selection for this term.', 'troop_press' ) ), 400 );
	}
	$scouts = trp_pick_scouts( $round );
	if ( ! isset( $scouts[ $rid ] ) || $scouts[ $rid ]['patrol_id'] ) {
		wp_send_json_error( array( 'message' => __( 'That scout is no longer waiting to be placed. Reload the page.', 'troop_press' ) ), 400 );
	}
	$osp_ids = array_map( 'intval', wp_list_pluck( trp_pick_osp_patrols( $term ), 'id' ) );
	if ( $pid && ! in_array( $pid, trp_pb_allowed( $round, $scouts[ $rid ], $osp_ids ), true ) ) {
		wp_send_json_error( array( 'message' => __( 'That patrol isn\'t open to this scout.', 'troop_press' ) ), 400 );
	}
	$wpdb->update( trp_pick_table( 'scouts' ), array( 'draft_patrol' => $pid ), array( 'id' => (int) $scouts[ $rid ]['pick']['id'] ) );
	wp_send_json_success();
}
add_action( 'wp_ajax_trp_pb_move', 'trp_pb_ajax_move' );

/** Apply placements, or start over from 1st choices. */
function trp_pb_handle() {
	global $wpdb;
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_pb_apply' );
	$term  = trp_pick_admin_term();
	$round = trp_pick_round( $term );
	$do    = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	$msgs  = array();
	$type  = 'success';
	if ( ! $round ) {
		wp_safe_redirect( trp_pick_admin_url( array( 'term' => $term ) ) );
		exit;
	}
	if ( 'reset' === $do ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . trp_pick_table( 'scouts' ) . ' SET draft_patrol = NULL WHERE round_id = %d', $round['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$msgs[] = __( 'The board is back to everyone\'s 1st choice.', 'troop_press' );
	} elseif ( trp_term_is_locked( $term ) ) {
		$msgs[] = trp_term_locked_message( $term );
		$type   = 'error';
	} else {
		// The board's own saved draft (each move is saved as it happens).
		$scouts  = trp_pick_scouts( $round );
		$osp_ids = array_map( 'intval', wp_list_pluck( trp_pick_osp_patrols( $term ), 'id' ) );
		$n       = 0;
		foreach ( $scouts as $rid => $s ) {
			if ( $s['patrol_id'] ) {
				continue;
			}
			$pid = trp_pb_spot( $round, $s, $osp_ids );
			if ( ! $pid ) {
				continue;
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}trp_patrol_members (term_start, patrol_id, roster_id) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE patrol_id = VALUES(patrol_id)", $term, $pid, $rid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			++$n;
		}
		/* translators: %d: number of scouts */
		$msgs[] = $n ? sprintf( _n( '%d scout placed. They now show on Patrol Assignments.', '%d scouts placed. They now show on Patrol Assignments.', $n, 'troop_press' ), $n ) : __( 'Nobody is in a patrol on the board yet.', 'troop_press' );
		$type   = $n ? 'success' : 'warning';
	}
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( implode( ' ', $msgs ) ),
			),
		)
	);
	wp_safe_redirect( trp_pb_url( $term ) );
	exit;
}
add_action( 'admin_post_trp_pb_apply', 'trp_pb_handle' );

/* ----- Page ----- */

/**
 * A card.
 *
 * @param array  $c     id, name, age, rank, level, choices (int[]), osp, locked, pl, submitted.
 * @param array  $ranks Rank names.
 * @param array  $names Patrol names.
 * @return string HTML.
 */
function trp_pb_card( $c, $ranks, $names ) {
	$levels = trp_pick_levels();
	$rank   = null !== $c['rank'] && isset( $ranks[ $c['rank'] ] ) ? $ranks[ $c['rank'] ] : __( 'No rank', 'troop_press' );
	$age    = null !== $c['age'] ? number_format_i18n( $c['age'], 1 ) : '—';
	$list   = array();
	foreach ( $c['choices'] as $i => $pid ) {
		$list[] = ( $i + 1 ) . '. ' . ( TRP_PICK_OSP === $pid ? __( 'Move to OSP', 'troop_press' ) : ( $names[ $pid ] ?? '#' . $pid ) );
	}
	$tip = $c['locked'] ? __( 'Already in this patrol (locked; move on Patrol Assignments)', 'troop_press' ) : ( $list ? __( 'Their choices:', 'troop_press' ) . "\n" . implode( "\n", $list ) : __( 'No choices yet', 'troop_press' ) );
	$h   = '<div class="trp-pb-card lv-' . esc_attr( $c['level'] ) . ( $c['locked'] ? ' is-locked' : '' ) . '"';
	$h  .= ' data-id="' . (int) $c['id'] . '" data-level="' . esc_attr( $c['level'] ) . '" data-choices="' . esc_attr( implode( ',', array_map( 'intval', $c['choices'] ) ) ) . '" data-osp="' . ( $c['osp'] ? 1 : 0 ) . '"';
	$h  .= $c['locked'] ? '' : ' draggable="true" tabindex="0" role="button" aria-pressed="false"';
	$h  .= ' title="' . esc_attr( $tip ) . '">';
	$h  .= '<span class="trp-pb-name">' . ( $c['locked'] ? '<span class="trp-pb-lock" aria-hidden="true">🔒</span> ' : '<span class="trp-act-dot is-' . esc_attr( array_search( $c['level'], array( 'green' => 'active', 'yellow' => 'some', 'red' => 'low', 'grey' => 'none' ), true ) ) . '" title="' . esc_attr( $levels[ $c['level'] ] ) . '"></span> ' ) . esc_html( $c['name'] ) . ( $c['pl'] ? ' <span class="trp-pb-pl">' . esc_html__( 'PL', 'troop_press' ) . '</span>' : '' ) . '</span>';
	$h  .= '<span class="trp-pb-meta">' . esc_html( $age . ' · ' . $rank ) . '</span>';
	// School (0.4.58).
	if ( '' !== (string) ( $c['school'] ?? '' ) ) {
		$h .= '<span class="trp-pb-school">' . esc_html( $c['school'] ) . '</span>';
	}
	if ( ! $c['locked'] ) {
		$h .= '<span class="trp-pb-badge"></span>';
		$h .= '<span class="trp-pb-choices">' . esc_html( $list ? implode( ' · ', array_slice( $list, 0, 3 ) ) : __( 'No choices yet', 'troop_press' ) ) . '</span>';
	}
	return $h . '</div>';
}

function trp_pb_render() {
	if ( ! trp_can( 'patrols', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$term   = trp_pick_admin_term();
	$round  = trp_pick_round( $term );
	$edit   = trp_can( 'patrols', 'edit' );
	$locked = trp_term_is_locked( $term );
	$back   = trp_pick_admin_url( array( 'term' => $term ) );
	echo '<div class="wrap trp-pb">';
	echo '<p><a href="' . esc_url( $back ) . '">' . esc_html__( '← Online patrol selection', 'troop_press' ) . '</a></p>';
	if ( ! $round ) {
		echo '<h1>' . esc_html__( 'Placement board', 'troop_press' ) . '</h1><p>' . esc_html__( 'Start the selection for this term first.', 'troop_press' ) . '</p></div>';
		return;
	}
	trp_pick_ensure_scouts( $round );
	$scouts   = trp_pick_scouts( $round );
	$pats     = trp_pick_patrols( $round, $scouts );
	$levels   = trp_pick_levels();
	$ranks    = function_exists( 'trp_ranks' ) ? trp_ranks() : array();
	$osp_pats = trp_pick_osp_patrols( $term );
	$osp_ids  = array_map( 'intval', wp_list_pluck( $osp_pats, 'id' ) );
	$waiting  = array_filter(
		$scouts,
		function ( $s ) {
			return ! $s['patrol_id'];
		}
	);
	$names = wp_list_pluck( $pats, 'name', 'id' );
	foreach ( $osp_pats as $op ) {
		$names[ (int) $op['id'] ] = $op['name'];
	}
	$show_osp = $osp_pats && array_filter( wp_list_pluck( $waiting, 'osp' ) );

	// Members' age and rank for their cards.
	$mids = array();
	foreach ( $pats as $p ) {
		$mids = array_merge( $mids, wp_list_pluck( $p['members'], 'id' ) );
	}
	$people = trp_pb_people( $mids, $term );

	// Cards by spot: patrol ID => cards; 0 = pool.
	$at = array( 0 => array() );
	foreach ( $waiting as $rid => $s ) {
		$spot          = trp_pb_spot( $round, $s, $osp_ids );
		$at[ $spot ][] = array(
			'id'      => $rid,
			'name'    => trim( ( $s['goes_by'] ? $s['goes_by'] : $s['first_name'] ) . ' ' . $s['last_name'] ),
			'age'     => $s['age'],
			'school'  => $s['school'],
			'rank'    => $s['rank_level'],
			'level'   => $s['level'],
			'choices' => $s['choices'],
			'osp'     => $s['osp'],
			'locked'  => false,
			'pl'      => false,
		);
	}
	$chose = count(
		array_filter(
			$waiting,
			function ( $s ) {
				return (bool) $s['choices'];
			}
		)
	);
	?>
	<h1><?php echo esc_html( sprintf( /* translators: %s: term */ __( 'Placement board: %s', 'troop_press' ), trp_term_for_date( $term )['label'] ) ); ?></h1>
	<?php trp_admin_render_notices(); ?>
	<?php if ( $locked ) : ?>
		<?php trp_term_lock_notice( $term ); ?>
	<?php endif; ?>
	<div class="trp-pb-top">
		<p class="trp-pb-summary">
			<?php
			/* translators: 1: scouts to place, 2: who made choices */
			echo esc_html( sprintf( __( '%1$d scouts to place; %2$d made choices.', 'troop_press' ), count( $waiting ), $chose ) );
			?>
			<span class="trp-pb-saved" aria-live="polite"></span>
		</p>
		<?php if ( $edit ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-pb-actions">
				<input type="hidden" name="action" value="trp_pb_apply">
				<input type="hidden" name="term" value="<?php echo esc_attr( $term ); ?>">
				<?php wp_nonce_field( 'trp_pb_apply' ); ?>
				<button type="submit" name="do" value="apply" class="button button-primary" <?php disabled( $locked ); ?> data-confirm="<?php esc_attr_e( 'Place everyone who is in a patrol on the board? This saves them to Patrol Assignments. Scouts in the pool stay unplaced.', 'troop_press' ); ?>"><?php esc_html_e( 'Apply placements', 'troop_press' ); ?></button>
				<button type="submit" name="do" value="reset" class="button" data-confirm="<?php esc_attr_e( 'Put everyone back in their 1st choice (or the pool)? Your moves on the board are forgotten.', 'troop_press' ); ?>"><?php esc_html_e( 'Start over from 1st choices', 'troop_press' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<ul class="trp-pb-legend">
		<?php foreach ( $levels as $k => $label ) : ?>
			<li><span class="trp-pb-sw lv-<?php echo esc_attr( $k ); ?>"></span><?php echo esc_html( $label ); ?></li>
		<?php endforeach; ?>
		<li><span class="trp-pb-sw is-locked"></span><?php esc_html_e( '🔒 Already in the patrol (locked)', 'troop_press' ); ?></li>
		<li><span class="trp-pb-sw is-over"></span><?php esc_html_e( 'Dashed: past the fair share for their level', 'troop_press' ); ?></li>
		<li><span class="trp-pb-badge is-1"><?php esc_html_e( '1st', 'troop_press' ); ?></span> <?php esc_html_e( 'where they ranked this patrol', 'troop_press' ); ?></li>
	</ul>
	<p class="description"><?php esc_html_e( 'Drag a card to a patrol or the pool, or click a card and then click where it goes. A picked-up card shows where that scout ranked each patrol. Moves are saved as a draft; nothing changes on Patrol Assignments until you click Apply placements.', 'troop_press' ); ?></p>

	<div class="trp-pb-board" data-max="<?php echo (int) ( $round['max_size'] ?? 0 ); ?>">
		<?php foreach ( $pats as $p ) : ?>
			<section class="trp-pb-col" data-patrol="<?php echo (int) $p['id']; ?>" tabindex="-1" aria-label="<?php echo esc_attr( $p['name'] ); ?>">
				<header>
					<?php if ( $p['logo'] ) : ?>
						<img src="<?php echo esc_url( $p['logo'] ); ?>" alt="" width="28" height="28">
					<?php endif; ?>
					<strong><?php echo esc_html( $p['name'] ); ?></strong>
					<span class="trp-pb-size"></span>
					<span class="trp-pb-rankhint"></span>
				</header>
				<?php foreach ( $levels as $k => $label ) : ?>
					<?php
					$slots = (int) $p['counts'][ $k ] + (int) $p['open'][ $k ];
					$mine  = array_values( wp_list_filter( $at[ (int) $p['id'] ] ?? array(), array( 'level' => $k ) ) );
					$mem   = array_values( wp_list_filter( $p['members'], array( 'level' => $k ) ) );
					?>
					<div class="trp-pb-band lv-<?php echo esc_attr( $k ); ?>" data-level="<?php echo esc_attr( $k ); ?>" data-slots="<?php echo (int) $slots; ?>">
						<div class="trp-pb-bandhead"><?php echo esc_html( $label ); ?> <span class="trp-pb-count"></span></div>
						<?php
						foreach ( $mem as $m ) {
							echo trp_pb_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
								array(
									'id'      => $m['id'],
									'name'    => $m['name'],
									'age'     => $people[ $m['id'] ]['age'] ?? null,
									'school'  => $people[ $m['id'] ]['school'] ?? '',
									'rank'    => $people[ $m['id'] ]['rank_level'] ?? null,
									'level'   => $k,
									'choices' => array(),
									'osp'     => false,
									'locked'  => true,
									'pl'      => $m['pl'],
								),
								$ranks,
								$names
							);
						}
						foreach ( $mine as $c ) {
							echo trp_pb_card( $c, $ranks, $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						}
						?>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>
		<?php if ( $show_osp ) : ?>
			<?php foreach ( $osp_pats as $op ) : ?>
				<section class="trp-pb-col is-osp" data-patrol="<?php echo (int) $op['id']; ?>" data-osp="1" tabindex="-1" aria-label="<?php echo esc_attr( $op['name'] ); ?>">
					<header>
						<strong><?php echo esc_html( $op['name'] ); ?></strong>
						<span class="trp-pb-size"></span>
						<span class="trp-pb-rankhint"></span>
						<div class="trp-pb-muted"><?php esc_html_e( 'OSP: only scouts who are OSP eligible.', 'troop_press' ); ?></div>
					</header>
					<div class="trp-pb-band is-open" data-level="" data-slots="-1">
						<?php
						foreach ( $at[ (int) $op['id'] ] ?? array() as $c ) {
							echo trp_pb_card( $c, $ranks, $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						}
						?>
					</div>
				</section>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<section class="trp-pb-pool" data-patrol="0" tabindex="-1">
		<h2><?php esc_html_e( 'Pool: not in a patrol yet', 'troop_press' ); ?> <span class="trp-pb-muted trp-pb-poolcount"></span></h2>
		<div class="trp-pb-band is-open" data-level="" data-slots="-1">
			<?php
			foreach ( $at[0] as $c ) {
				echo trp_pb_card( $c, $ranks, $names ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
		</div>
	</section>
	</div>
	<?php trp_activity_styles(); ?>
	<style>
	.trp-pb-top{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between}
	.trp-pb-actions{display:flex;gap:8px;flex-wrap:wrap}
	.trp-pb-summary{margin:4px 0}
	.trp-pb-saved{color:#646970;margin-left:8px}.trp-pb-saved.is-err{color:#b32d2e;font-weight:600}
	.trp-pb-muted{color:#646970;font-size:12px;font-weight:400}
	.trp-pb-legend{display:flex;flex-wrap:wrap;gap:4px 16px;margin:8px 0;font-size:12px}
	.trp-pb-legend li{display:flex;align-items:center;gap:5px;margin:0}
	.trp-pb-sw{display:inline-block;width:22px;height:14px;border-radius:3px;border:1px solid #c3c4c7}
	.trp-pb-sw.is-locked{background:#dcdcde;border-color:#a7aaad}
	.trp-pb-sw.is-over{border:2px dashed #b32d2e;background:#fff}
	.trp-pb{--pb-active:#00a32a;--pb-some:#dba617;--pb-low:#d63638;--pb-none:#a7aaad}
	.lv-active{--lv:var(--pb-active);--lv-bg:#edf7ee}.lv-some{--lv:var(--pb-some);--lv-bg:#fcf6e3}.lv-low{--lv:var(--pb-low);--lv-bg:#fcecec}.lv-none{--lv:var(--pb-none);--lv-bg:#f2f2f3}
	.trp-pb-sw.lv-active,.trp-pb-sw.lv-some,.trp-pb-sw.lv-low,.trp-pb-sw.lv-none{background:var(--lv-bg);border-color:var(--lv)}
	.trp-pb-board{display:flex;gap:12px;overflow-x:auto;align-items:flex-start;padding:4px 2px 12px}
	.trp-pb-col{flex:0 0 230px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:8px;outline:none}
	.trp-pb-col header{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;margin-bottom:6px;min-height:28px}
	.trp-pb-col header img{border-radius:4px}
	.trp-pb-size{margin-left:auto;font-size:12px;color:#50575e;font-variant-numeric:tabular-nums}
	.trp-pb-size.is-over{color:#b32d2e;font-weight:700}
	.trp-pb-rankhint{width:100%;font-size:12px;font-weight:600;color:#2271b1;min-height:0}
	.trp-pb-rankhint:empty{display:none}
	.trp-pb-band{border-left:4px solid var(--lv,#c3c4c7);background:var(--lv-bg,#f6f7f7);border-radius:4px;padding:4px 5px;margin-bottom:6px;min-height:22px}
	.trp-pb-band.is-open{border-left-color:#c3c4c7}
	.trp-pb-band.is-empty{display:none}
	.trp-pb-bandhead{font-size:11px;font-weight:600;color:#50575e;margin-bottom:3px;display:flex;justify-content:space-between}
	.trp-pb-count.is-over{color:#b32d2e}
	.trp-pb-slot{height:38px;border:1px dashed #c3c4c7;border-radius:4px;margin:0 0 4px;background:rgba(255,255,255,.6)}
	.trp-pb-card{position:relative;background:#fff;border:1px solid #c3c4c7;border-left:4px solid var(--lv);border-radius:4px;padding:4px 6px;margin:0 0 4px;font-size:12px;line-height:1.35;cursor:grab;user-select:none}
	.trp-pb-card:focus{outline:2px solid #2271b1;outline-offset:1px}
	.trp-pb-card.is-locked{background:#dcdcde;border-color:#a7aaad;border-left-color:var(--lv);color:#3c434a;cursor:default}
	.trp-pb-card.is-over{border:2px dashed #b32d2e;border-left:4px dashed #b32d2e}
	.trp-pb-card.is-picked{box-shadow:0 0 0 3px #2271b1;background:#f0f6fc}
	.trp-pb-card.is-dragging{opacity:.45}
	.trp-pb-name{display:block;font-weight:600;padding-right:30px}
	.trp-pb-meta{display:block;color:#50575e}
	.trp-pb-school{display:block;color:#50575e;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
	.trp-pb-choices{display:none;color:#646970;font-size:11px}
	.trp-pb-pool .trp-pb-choices{display:block}
	.trp-pb-pl{display:inline-block;padding:0 4px;border-radius:3px;background:#1d2327;color:#fff;font-size:10px}
	.trp-pb-lock{font-size:10px}
	.trp-pb-badge{position:absolute;top:4px;right:5px;font-size:10px;font-weight:700;padding:0 5px;border-radius:8px;background:#f0f0f1;color:#50575e}
	.trp-pb-badge:empty{display:none}
	.trp-pb-badge.is-1{background:#00a32a;color:#fff}.trp-pb-badge.is-2{background:#72aee6;color:#fff}.trp-pb-badge.is-3{background:#c5d9ed;color:#1d2327}.trp-pb-badge.is-no{background:#fcecec;color:#b32d2e}
	.trp-pb-legend .trp-pb-badge{position:static}
	.trp-pb-pool{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:8px 10px;margin-top:6px;outline:none}
	.trp-pb-pool h2{margin:0 0 6px;font-size:14px}
	.trp-pb-pool .trp-pb-band{display:flex;flex-wrap:wrap;gap:6px;background:none;border:0;padding:0}
	.trp-pb-pool .trp-pb-card{flex:0 0 200px;margin:0}
	.trp-pb-col.is-target,.trp-pb-pool.is-target{box-shadow:0 0 0 3px #72aee6}
	.trp-pb-col.is-closed{opacity:.5}
	.trp-pb-col.is-osp{flex-basis:200px;background:#f6f7f7}
	</style>
	<script>
	( function () {
		var board = document.querySelector( ".trp-pb" );
		if ( ! board ) { return; }
		var canEdit = <?php echo $edit ? 'true' : 'false'; ?>;
		var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, nonce = <?php echo wp_json_encode( wp_create_nonce( 'trp_pb' ) ); ?>, term = <?php echo wp_json_encode( $term ); ?>;
		var max = +board.querySelector( ".trp-pb-board" ).dataset.max;
		var T = <?php echo wp_json_encode( array( 'saving' => __( 'Saving…', 'troop_press' ), 'saved' => __( 'Draft saved', 'troop_press' ), 'failed' => __( 'Not saved: ', 'troop_press' ), 'their' => __( 'Their %s choice', 'troop_press' ), 'notranked' => __( 'Not one of their choices', 'troop_press' ), 'noosp' => __( 'Only OSP eligible scouts', 'troop_press' ), 'none' => __( 'no choice', 'troop_press' ), 'inpool' => __( '%d scouts', 'troop_press' ) ) ); ?>;
		function ord( n ) { var s = [ "th", "st", "nd", "rd" ], v = n % 100; return n + ( s[ ( v - 20 ) % 10 ] || s[ v ] || s[ 0 ] ); }
		var spots = [].slice.call( board.querySelectorAll( ".trp-pb-col, .trp-pb-pool" ) );
		var picked = null;

		function choicesOf( card ) { return card.dataset.choices ? card.dataset.choices.split( "," ).map( Number ) : []; }
		function accepts( spot, card ) { return ! spot.dataset.osp || card.dataset.osp === "1"; }
		// Where the scout ranked this spot's patrol (OSP patrols: where they ranked "Move to OSP").
		function rankIn( spot, card ) {
			var ch = choicesOf( card ), pid = +spot.dataset.patrol;
			var at = spot.dataset.osp ? ch.indexOf( -1 ) : ch.indexOf( pid );
			return at;
		}

		function refresh( spot ) {
			if ( +spot.dataset.patrol === 0 ) {
				spot.querySelector( ".trp-pb-poolcount" ).textContent = "(" + spot.querySelectorAll( ".trp-pb-card" ).length + ")";
				spot.querySelectorAll( ".trp-pb-card" ).forEach( function ( c ) { c.classList.remove( "is-over" ); c.querySelector( ".trp-pb-badge" ).textContent = ""; } );
				return;
			}
			spot.querySelectorAll( ".trp-pb-band" ).forEach( function ( band ) {
				var slots = +band.dataset.slots, cards = [].slice.call( band.querySelectorAll( ".trp-pb-card" ) );
				band.querySelectorAll( ".trp-pb-slot" ).forEach( function ( s ) { s.remove(); } );
				cards.forEach( function ( c, i ) { c.classList.toggle( "is-over", slots >= 0 && i >= slots && ! c.classList.contains( "is-locked" ) ); } );
				band.classList.toggle( "is-empty", 0 === slots && ! cards.length ); // No spot and nobody: hidden.
				if ( slots >= 0 ) {
					for ( var i = cards.length; i < slots; i++ ) { var s = document.createElement( "div" ); s.className = "trp-pb-slot"; band.appendChild( s ); }
					var cnt = band.querySelector( ".trp-pb-count" );
					cnt.textContent = cards.length + " / " + slots;
					cnt.classList.toggle( "is-over", cards.length > slots );
				}
			} );
			spot.querySelectorAll( ".trp-pb-card:not(.is-locked)" ).forEach( function ( c ) {
				var at = rankIn( spot, c ), b = c.querySelector( ".trp-pb-badge" );
				b.textContent = at > -1 ? ord( at + 1 ) : ( choicesOf( c ).length ? "—" : "" );
				b.className = "trp-pb-badge" + ( at > -1 ? ( at < 3 ? " is-" + ( at + 1 ) : "" ) : " is-no" );
				b.title = at > -1 ? T.their.replace( "%s", ord( at + 1 ) ) : T.notranked;
			} );
			var n = spot.querySelectorAll( ".trp-pb-card" ).length, size = spot.querySelector( ".trp-pb-size" );
			size.textContent = max ? n + " / " + max : String( n );
			size.classList.toggle( "is-over", max > 0 && n > max );
		}

		function hints( card ) {
			spots.forEach( function ( spot ) {
				var h = spot.querySelector( ".trp-pb-rankhint" );
				spot.classList.toggle( "is-closed", !! card && ! accepts( spot, card ) );
				if ( ! h ) { return; }
				if ( ! card ) { h.textContent = ""; return; }
				if ( ! accepts( spot, card ) ) { h.textContent = T.noosp; return; }
				var at = rankIn( spot, card );
				h.textContent = at > -1 ? T.their.replace( "%s", ord( at + 1 ) ) : ( choicesOf( card ).length ? T.notranked : "" );
			} );
		}

		var status = board.querySelector( ".trp-pb-saved" );
		function save( card, pid ) {
			status.classList.remove( "is-err" );
			status.textContent = T.saving;
			var body = new URLSearchParams( { action: "trp_pb_move", nonce: nonce, term: term, scout: card.dataset.id, patrol: pid } );
			fetch( ajax, { method: "POST", credentials: "same-origin", body: body } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
				if ( r && r.success ) { status.textContent = T.saved; } else { throw new Error( r && r.data && r.data.message ? r.data.message : "?" ); }
			} ).catch( function ( e ) { status.classList.add( "is-err" ); status.textContent = T.failed + e.message; } );
		}

		function place( card, spot ) {
			var from = card.closest( ".trp-pb-col, .trp-pb-pool" );
			if ( ! accepts( spot, card ) || from === spot ) { return; }
			var band = spot.querySelector( '.trp-pb-band[data-level="' + card.dataset.level + '"]' ) || spot.querySelector( ".trp-pb-band" );
			var slot = band.querySelector( ".trp-pb-slot" );
			band.insertBefore( card, slot );
			refresh( from );
			refresh( spot );
			save( card, spot.dataset.patrol );
		}

		function pick( card ) {
			if ( picked ) { picked.classList.remove( "is-picked" ); picked.setAttribute( "aria-pressed", "false" ); }
			picked = card && card !== picked ? card : null;
			if ( picked ) { picked.classList.add( "is-picked" ); picked.setAttribute( "aria-pressed", "true" ); }
			hints( picked );
		}

		spots.forEach( refresh );
		if ( ! canEdit ) { return; }

		board.addEventListener( "click", function ( e ) {
			var card = e.target.closest( ".trp-pb-card:not(.is-locked)" );
			if ( card ) { e.stopPropagation(); if ( picked && picked !== card && card.closest( ".trp-pb-col, .trp-pb-pool" ) !== picked.closest( ".trp-pb-col, .trp-pb-pool" ) ) { place( picked, card.closest( ".trp-pb-col, .trp-pb-pool" ) ); pick( null ); return; } pick( card ); return; }
			var spot = e.target.closest( ".trp-pb-col, .trp-pb-pool" );
			if ( spot && picked ) { place( picked, spot ); pick( null ); }
		} );
		board.addEventListener( "keydown", function ( e ) {
			var card = e.target.closest( ".trp-pb-card:not(.is-locked)" );
			if ( "Escape" === e.key ) { pick( null ); return; }
			if ( card && ( "Enter" === e.key || " " === e.key ) ) {
				e.preventDefault();
				pick( card );
				// Move focus to the first patrol, so Tab/Enter chooses where it goes.
				if ( picked ) { spots.forEach( function ( s ) { s.tabIndex = 0; } ); }
				return;
			}
			var spot = e.target.classList && ( e.target.classList.contains( "trp-pb-col" ) || e.target.classList.contains( "trp-pb-pool" ) ) ? e.target : null;
			if ( spot && picked && ( "Enter" === e.key || " " === e.key ) ) {
				e.preventDefault();
				var c = picked; place( c, spot ); pick( null ); c.focus();
				spots.forEach( function ( s ) { s.tabIndex = -1; } );
			}
		} );

		var dragging = null;
		board.addEventListener( "dragstart", function ( e ) {
			var card = e.target.closest && e.target.closest( ".trp-pb-card:not(.is-locked)" );
			if ( ! card ) { return; }
			dragging = card;
			card.classList.add( "is-dragging" );
			e.dataTransfer.effectAllowed = "move";
			e.dataTransfer.setData( "text/plain", card.dataset.id );
			hints( card );
		} );
		board.addEventListener( "dragend", function () {
			if ( dragging ) { dragging.classList.remove( "is-dragging" ); }
			dragging = null;
			spots.forEach( function ( s ) { s.classList.remove( "is-target" ); } );
			hints( picked );
		} );
		spots.forEach( function ( spot ) {
			spot.addEventListener( "dragover", function ( e ) {
				if ( dragging && accepts( spot, dragging ) ) { e.preventDefault(); spot.classList.add( "is-target" ); }
			} );
			spot.addEventListener( "dragleave", function ( e ) { if ( ! spot.contains( e.relatedTarget ) ) { spot.classList.remove( "is-target" ); } } );
			spot.addEventListener( "drop", function ( e ) {
				e.preventDefault();
				spot.classList.remove( "is-target" );
				if ( dragging ) { place( dragging, spot ); }
			} );
		} );
		board.querySelectorAll( "[data-confirm]" ).forEach( function ( b ) {
			b.addEventListener( "click", function ( e ) { if ( ! confirm( b.dataset.confirm ) ) { e.preventDefault(); } } );
		} );
	} )();
	</script>
	<?php
}
