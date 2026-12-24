<?php
/**
 * TroopPress > Applications: list cells and the review screen.
 * The list itself is the generic one, defined in entities.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- List cells ----- */

/** Roster name (plus what was typed, if quite different), or the typed name flagged as unmatched. */
function trp_app_render_name_cell( $item ) {
	if ( empty( $item['roster_id'] ) || null === $item['last_name'] ) {
		return esc_html( $item['name_entered'] ) . ' <span class="trp-badge trp-badge-warn">' . esc_html__( 'not on roster', 'troop_press' ) . '</span>';
	}
	$roster = trim( ( $item['goes_by'] ? $item['goes_by'] : $item['first_name'] ) . ' ' . $item['last_name'] );
	$html   = esc_html( $roster );
	if ( trp_app_normalize_name( $roster ) !== trp_app_normalize_name( $item['name_entered'] ) ) {
		/* translators: %s: name as typed on the form */
		$html .= ' <span class="description">(' . esc_html( sprintf( __( 'typed "%s"', 'troop_press' ), $item['name_entered'] ) ) . ')</span>';
	}
	return $html;
}

/** Status, worded for the position ("Add to Ballot" for elected positions). */
function trp_app_render_status_cell( $item ) {
	// return '<span class="trp-status trp-status-' . esc_attr( $item['status'] ) . '">' . esc_html( trp_app_status_label( $item['status'], $item['position_id'] ) ) . '</span>';
	return '<span class="trp-status trp-status-' . esc_attr( $item['status'] ) . '">' . esc_html( trp_app_status_text( $item ) ) . '</span>'; // "Assigned: Scribe" (0.4.31).
}

function trp_app_render_patrol_cell( $item ) {
	return null === $item['patrol_name'] ? '—' : esc_html( $item['patrol_name'] );
}

/** Requirements summary: "Meets all", "2 missing", "1 preferred missing". */
function trp_app_render_check_cell( $item ) {
	$check = trp_app_check( $item );
	$parts = array();
	if ( $check['missing'] ) {
		/* translators: %d: number of requirements */
		$parts[] = '<span class="trp-badge trp-badge-bad">' . esc_html( sprintf( _n( '%d required missing', '%d required missing', $check['missing'], 'troop_press' ), $check['missing'] ) ) . '</span>';
	}
	if ( $check['short'] ) {
		/* translators: %d: number of preferences */
		$parts[] = '<span class="trp-badge trp-badge-warn">' . esc_html( sprintf( _n( '%d preferred missing', '%d preferred missing', $check['short'], 'troop_press' ), $check['short'] ) ) . '</span>';
	}
	if ( ! $parts ) {
		$parts[] = $check['items']
			? '<span class="trp-badge trp-badge-ok">' . esc_html__( 'Meets all', 'troop_press' ) . '</span>'
			: '<span class="description">' . esc_html__( 'None set', 'troop_press' ) . '</span>';
	}
	return implode( ' ', $parts );
}

/**
 * Short submitted time, e.g. "Dec 2, 8:56 pm" (with the year if it is not this year).
 *
 * @param string|null $utc created_at (UTC).
 * @return string
 */
function trp_app_short_time( $utc ) {
	if ( empty( $utc ) ) {
		return '';
	}
	$time = strtotime( $utc . ' UTC' );
	return wp_date( wp_date( 'Y', $time ) === wp_date( 'Y' ) ? 'M j, g:i a' : 'M j, Y, g:i a', $time );
}

function trp_app_render_submitted_cell( $item ) {
	if ( empty( $item['created_at'] ) ) {
		return '—';
	}
	$time = strtotime( $item['created_at'] . ' UTC' );
	return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) );
}

/**
 * Badges and narrow columns on the Applications screens.
 */
function trp_app_admin_styles() {
	if ( 'applications' !== trp_admin_current_key() ) {
		return;
	}
	wp_add_inline_style(
		'common',
		'.trp-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;line-height:18px;white-space:nowrap}
.trp-badge-ok{background:#d1f0d9;color:#0a5c22}
.trp-badge-bad{background:#fbe0e0;color:#8a1f1f}
.trp-badge-warn{background:#fcf0cf;color:#6b4e00}
.trp-review{display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap}
.trp-review-main{flex:1 1 480px;max-width:50%;min-width:0}
.trp-review-side{flex:1 1 480px;min-width:0;display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap}
.trp-review-col{flex:1 1 260px;min-width:0}
.trp-review-side .postbox{margin-bottom:16px;min-width:0}
@media (max-width:1100px){.trp-review-main{max-width:none}}
.trp-review-side .inside{margin:0;padding:8px 12px 12px}
.trp-review .postbox-header h2{font-size:14px;padding:8px 12px;margin:0}
.trp-review table.trp-summary th{width:34%;vertical-align:top}
.trp-review table.trp-summary td{white-space:pre-wrap}
.trp-checks{margin:0}
.trp-checks li{margin:0 0 6px;padding-left:22px;position:relative}
.trp-checks li:before{position:absolute;left:0;font-weight:700}
.trp-checks .ok:before{content:"✔";color:#0a7a2f}
.trp-checks .bad:before{content:"✖";color:#b32d2e}
.trp-checks .warn:before{content:"–";color:#996800}
.trp-checks .flag:before{content:"⚠";color:#996800}
.trp-review-side select,.trp-review-side textarea{width:100%;max-width:100%}
.wp-list-table .column-check{width:12em}.wp-list-table .column-status{width:8em}
.trp-review-top{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}
.trp-review-top .page-title-action{position:static;top:auto}
.trp-review-nav{display:inline-flex;align-items:center;gap:8px;margin-left:auto}
.trp-review-pos{color:#50575e;white-space:nowrap}
.trp-review-unsaved{margin:0 0 8px;padding:6px 10px;background:#fcf0cf;border-left:4px solid #dba617;color:#50390a}
.trp-review-buttons{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.trp-loading{opacity:.45;transition:opacity .15s}'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_app_admin_styles' );

/* ----- Review screen ----- */

/**
 * Edit screen for an application: what was submitted, the requirements
 * check, the scout's record, and the review fields (status, roster match,
 * notes), which save through the generic trp_save handler.
 *
 * @param string $key    Entity key.
 * @param array  $entity Entity definition.
 * @param int    $id     Application ID.
 */
function trp_app_render_review( $key, $entity, $id ) {
	global $wpdb;

	$table = $entity['table'];
	$app   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $app ) {
		echo '<h1>' . esc_html( $entity['plural'] ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Application not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
		echo '<p><a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( '← Back to list', 'troop_press' ) . '</a></p>';
		return;
	}

	// After a failed save, show what was chosen along with the errors.
	$values    = $app;
	$errors    = array();
	$transient = 'trp_form_' . get_current_user_id();
	$saved     = get_transient( $transient );
	if ( is_array( $saved ) && $saved['key'] === $key && (int) $saved['id'] === $id ) {
		$values = array_merge( $values, $saved['input'] );
		$errors = $saved['errors'];
		delete_transient( $transient );
	}

	// $check = trp_app_check( $app ); // Now in trp_app_review_check_html(), which the roster-match script also uses.
	$summary = trp_app_summary( $app );
	$title   = trp_app_position_title( $app['position_id'] );
	$all     = trp_app_all_positions();
	$method  = isset( $all[ (int) $app['position_id'] ] ) ? $all[ (int) $app['position_id'] ]['selection_method'] : '';
	$methods = trp_selection_methods();

	$person = null;
	if ( $app['roster_id'] ) {
		$person = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_roster WHERE id = %d", $app['roster_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// Other applications by the same scout for the same term: now in trp_app_review_others_html().
	// phpcs:disable Squiz.PHP.CommentedOutCode.Found
	/*
	$others = $wpdb->get_results(
		$app['roster_id']
			? $wpdb->prepare( "SELECT id, position_id, status, created_at FROM {$table} WHERE term_start = %s AND roster_id = %d AND id <> %d ORDER BY created_at", $app['term_start'], $app['roster_id'], $id )
			: $wpdb->prepare( "SELECT id, position_id, status, created_at FROM {$table} WHERE term_start = %s AND roster_id IS NULL AND name_entered = %s AND id <> %d ORDER BY created_at", $app['term_start'], $app['name_entered'], $id ),
		ARRAY_A
	);
	*/
	// phpcs:enable
	// Everyone else who applied for this position this term.
	$rivals = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ap.id, ap.status, ap.assigned_position_id, ap.created_at, ap.name_entered, ap.roster_id, r.first_name, r.last_name, r.goes_by
			FROM {$table} ap LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = ap.roster_id
			WHERE ap.term_start = %s AND ap.position_id = %d AND ap.id <> %d
			ORDER BY COALESCE(r.last_name, ap.name_entered), r.first_name",
			$app['term_start'],
			$app['position_id'],
			$id
		), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);

	$scout = $person ? trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) : $app['name_entered'];

	// The list this review was opened from (tab, term, sort), for Previous / Next and after saving.
	$return = isset( $_GET['trp_return'] ) ? wp_unslash( $_GET['trp_return'] ) : (string) wp_get_referer(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in trp_app_return_url().
	$return = trp_app_return_url( $return );
	$return = $return ? $return : trp_admin_url( $key );
	$nav    = trp_app_review_nav( $id, $return );
	?>
	<div class="trp-review-top">
		<h1 class="wp-heading-inline">
			<?php
			// $scout is the roster name when matched; the script below updates it when the match changes.
			/* translators: 1: applicant name, 2: position */
			echo '<span id="trp-review-name">' . esc_html( $scout ) . '</span>' . esc_html( sprintf( __( '%1$s – %2$s', 'troop_press' ), '', $title ) );
			?>
		</h1>
		<a href="<?php echo esc_url( $return ); ?>" class="page-title-action"><?php esc_html_e( '← All applications', 'troop_press' ); ?></a>
		<span class="trp-review-nav">
			<?php if ( $nav['prev'] ) : ?>
				<a class="button" href="<?php echo esc_url( trp_app_review_url( $nav['prev'], $return ) ); ?>" title="<?php esc_attr_e( 'Previous application', 'troop_press' ); ?>" data-trp-nav="prev">‹ <?php esc_html_e( 'Previous', 'troop_press' ); ?></a>
			<?php else : ?>
				<span class="button disabled" aria-disabled="true">‹ <?php esc_html_e( 'Previous', 'troop_press' ); ?></span>
			<?php endif; ?>
			<?php if ( $nav['pos'] ) : ?>
				<span class="trp-review-pos">
					<?php
					/* translators: 1: position in the list, 2: list size, 3: tab name */
					echo esc_html( sprintf( __( '%1$d of %2$d · %3$s', 'troop_press' ), $nav['pos'], $nav['total'], $nav['label'] ) );
					?>
				</span>
			<?php else : ?>
				<span class="trp-review-pos"><?php echo esc_html( sprintf( /* translators: %s: tab name */ __( 'Not in %s', 'troop_press' ), $nav['label'] ) ); ?></span>
			<?php endif; ?>
			<?php if ( $nav['next'] ) : ?>
				<a class="button" href="<?php echo esc_url( trp_app_review_url( $nav['next'], $return ) ); ?>" title="<?php esc_attr_e( 'Next application', 'troop_press' ); ?>" data-trp-nav="next"><?php esc_html_e( 'Next', 'troop_press' ); ?> ›</a>
			<?php else : ?>
				<span class="button disabled" aria-disabled="true"><?php esc_html_e( 'Next', 'troop_press' ); ?> ›</span>
			<?php endif; ?>
		</span>
	</div>
	<hr class="wp-header-end">
	<?php trp_admin_render_notices(); ?>

	<?php if ( $errors ) : ?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Not saved. Please fix the following:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $errors as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<p>
		<?php
		printf(
			/* translators: 1: term, 2: submitted date/time, 3: how the position is filled */
			esc_html__( '%1$s term · submitted %2$s · %3$s', 'troop_press' ),
			esc_html( trp_term_label( $app['term_start'] ) ),
			trp_app_render_submitted_cell( $app ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped.
			esc_html( isset( $methods[ $method ] ) ? $methods[ $method ] : '' )
		);
		?>
	</p>

	<div class="trp-review">
		<div class="trp-review-main">
			<table class="widefat striped trp-summary">
				<tbody>
					<?php foreach ( $summary as $label => $value ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td><?php echo esc_html( '' === (string) $value ? '—' : $value ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="trp-review-side">
			<?php // Two columns: the check and the other applicants on the left, Review on the right. ?>
			<div class="trp-review-col">
			<div class="postbox">
				<div class="postbox-header"><h2><?php esc_html_e( 'Requirements check', 'troop_press' ); ?></h2></div>
				<div class="inside" id="trp-review-check">
					<?php echo trp_app_review_check_html( $app ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</div>
			</div>

			<div class="postbox">
				<div class="postbox-header">
					<h2>
						<?php
						/* translators: %s: position */
						echo esc_html( sprintf( __( 'Other applicants for %s', 'troop_press' ), $title ) );
						?>
					</h2>
				</div>
				<div class="inside">
					<?php if ( ! $rivals ) : ?>
						<p class="description"><?php esc_html_e( 'Nobody else has applied for this position this term.', 'troop_press' ); ?></p>
					<?php else : ?>
						<ul style="margin:0;">
							<?php foreach ( $rivals as $rival ) : ?>
								<?php
								$rival['position_id'] = $app['position_id'];
								$rival_name           = null !== $rival['last_name'] ? trim( ( $rival['goes_by'] ? $rival['goes_by'] : $rival['first_name'] ) . ' ' . $rival['last_name'] ) : $rival['name_entered'];
								?>
								<li>
									<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'edit', 'id' => (int) $rival['id'] ) ) ); ?>"><?php echo esc_html( $rival_name ); ?></a>
									– <?php echo trp_app_render_status_cell( $rival ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped. ?>
									<span class="description"><?php echo esc_html( trp_app_short_time( $rival['created_at'] ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
			<div class="postbox" id="trp-review-others">
				<?php echo trp_app_review_others_html( $app, $return ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
			</div>

			</div>
			<div class="trp-review-col">
			<div class="postbox">
				<div class="postbox-header"><h2><?php esc_html_e( 'Review', 'troop_press' ); ?></h2></div>
				<div class="inside">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="trp-review-form">
						<input type="hidden" name="action" value="trp_save">
						<input type="hidden" name="entity" value="<?php echo esc_attr( $key ); ?>">
						<?php
						// Back to the list (tab, term, page) the review was opened from. $return is worked out at the top.
						// $return = isset( $_GET['trp_return'] ) ? wp_unslash( $_GET['trp_return'] ) : (string) wp_get_referer();
						?>
						<input type="hidden" name="trp_return" value="<?php echo esc_attr( $return ); ?>">
						<?php // "Save review" moves on to this one (the next in the list when the page was opened). ?>
						<input type="hidden" name="trp_next" value="<?php echo (int) $nav['next']; ?>">
						<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
						<?php wp_nonce_field( 'trp_save_' . $key . '_' . $id ); ?>
						<?php foreach ( $entity['fields'] as $name => $field ) : ?>
							<?php
							if ( 'status' === $name ) {
								$field['options'] = trp_app_status_options( $method ? $method : 'coordinator' );
							}
							?>
							<?php // <p> ?>
							<p id="trp-field-<?php echo esc_attr( $name ); ?>"<?php echo 'assigned_position_id' === $name && 'assigned' !== ( isset( $values['status'] ) ? $values['status'] : '' ) ? ' hidden' : ''; ?>>
								<label for="trp-<?php echo esc_attr( $name ); ?>"><strong><?php echo esc_html( $field['label'] ); ?></strong></label><br>
								<?php trp_admin_render_input( $name, $field, isset( $values[ $name ] ) ? $values[ $name ] : null ); ?>
								<?php if ( ! empty( $field['description'] ) ) : ?>
									<br><span class="description"><?php echo esc_html( $field['description'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endforeach; ?>
						<p class="trp-review-unsaved" id="trp-review-unsaved" hidden><?php esc_html_e( 'Changes not saved yet.', 'troop_press' ); ?></p>
						<p class="trp-review-buttons">
							<?php // submit_button( __( 'Save review', 'troop_press' ), 'primary', 'submit', false ); ?>
							<button type="submit" class="button button-primary" name="submit" value="1">
								<?php echo esc_html( $nav['next'] ? __( 'Save review & next ›', 'troop_press' ) : __( 'Save review', 'troop_press' ) ); ?>
							</button>
							<button type="submit" class="button" name="trp_stay" value="1"><?php esc_html_e( 'Save', 'troop_press' ); ?></button>
							<a href="<?php echo esc_url( trp_admin_delete_url( $key, $id ) ); ?>" class="submitdelete" style="margin-left:1em;color:#b32d2e;" onclick="return confirm('<?php echo esc_js( __( 'Delete this application permanently?', 'troop_press' ) ); ?>');"><?php esc_html_e( 'Delete', 'troop_press' ); ?></a>
						</p>
					</form>
				</div>
			</div>

			<div class="postbox">
				<div class="postbox-header"><h2><?php esc_html_e( 'On the roster', 'troop_press' ); ?></h2></div>
				<div class="inside" id="trp-review-roster">
					<?php echo trp_app_review_roster_html( $app ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</div>
			</div>

			</div>
		</div>
	</div>
	<script>
	( function () {
		var cfg = <?php echo wp_json_encode( array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'trp_app_review_panels' ),
			'id'      => (int) $id,
			'ret'     => $return,
			'changed' => __( 'Changes not saved yet.', 'troop_press' ),
			'roster'  => __( 'Roster match changed: the checks and roster details now show the new match. Save to keep it.', 'troop_press' ),
		) ); ?>;
		var form  = document.getElementById( 'trp-review-form' );
		var note  = document.getElementById( 'trp-review-unsaved' );
		var sel   = document.getElementById( 'trp-roster_id' );
		var start = sel ? sel.value : '';
		var dirty = false, sent = false, seq = 0;

		function markDirty() {
			dirty = true;
			note.hidden = false;
			note.textContent = sel && sel.value !== start ? cfg.roster : cfg.changed;
		}
		form.addEventListener( 'input', markDirty );
		form.addEventListener( 'change', markDirty );
		form.addEventListener( 'submit', function () { sent = true; } );
		// Assigned (0.4.31): show the position to give them.
		var status = document.getElementById( 'trp-status' ), assignRow = document.getElementById( 'trp-field-assigned_position_id' );
		if ( status && assignRow ) {
			status.addEventListener( 'change', function () {
				assignRow.hidden = 'assigned' !== status.value;
				if ( ! assignRow.hidden ) { document.getElementById( 'trp-assigned_position_id' ).focus(); }
			} );
		}
		// Leaving with unsaved changes (Previous / Next, links, closing the tab) asks first.
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty && ! sent ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		if ( ! sel ) {
			return;
		}
		// New roster match: redraw the panels that depend on it (nothing is saved).
		sel.addEventListener( 'change', function () {
			var mine = ++seq;
			var ids  = [ 'trp-review-check', 'trp-review-roster', 'trp-review-others' ];
			var body = new FormData();
			body.append( 'action', 'trp_app_review_panels' );
			body.append( '_ajax_nonce', cfg.nonce );
			body.append( 'id', cfg.id );
			body.append( 'roster_id', sel.value );
			body.append( 'trp_return', cfg.ret );
			ids.forEach( function ( id ) { document.getElementById( id ).classList.add( 'trp-loading' ); } );
			fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( mine !== seq || ! res || ! res.success ) {
						return;
					}
					document.getElementById( 'trp-review-check' ).innerHTML  = res.data.check;
					document.getElementById( 'trp-review-roster' ).innerHTML = res.data.roster;
					document.getElementById( 'trp-review-others' ).innerHTML = res.data.others;
					document.getElementById( 'trp-review-name' ).textContent = res.data.name;
				} )
				.catch( function () {} )
				.then( function () {
					if ( mine === seq ) {
						ids.forEach( function ( id ) { document.getElementById( id ).classList.remove( 'trp-loading' ); } );
					}
				} );
		} );
	} )();
	</script>
	<?php
}

/**
 * Applications in the list a review was opened from, in list order.
 *
 * @param string $return List URL (tab, filters, search, sort).
 * @return int[]
 */
function trp_app_list_ids( $return ) {
	$query = array();
	wp_parse_str( (string) wp_parse_url( $return, PHP_URL_QUERY ), $query );
	$query['page'] = 'trp-applications';

	// The list reads its filters from the request; borrow it for a moment.
	$get      = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$request  = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$_GET     = $query;
	$_REQUEST = $query;
	try {
		$table = new TRP_Records_Table( 'applications', trp_admin_entities()['applications'] );
		$ids   = $table->all_ids();
	} finally {
		$_GET     = $get;
		$_REQUEST = $request;
	}
	return $ids;
}

/**
 * Previous / next application in that list.
 *
 * @param int    $id     Current application.
 * @param string $return List URL.
 * @return array prev, next (IDs or 0), pos (1-based, 0 if not in the list), total, label (tab name).
 */
function trp_app_review_nav( $id, $return ) {
	$ids   = trp_app_list_ids( $return );
	$at    = array_search( (int) $id, $ids, true );
	$query = array();
	wp_parse_str( (string) wp_parse_url( $return, PHP_URL_QUERY ), $query );
	$views = trp_admin_entities()['applications']['list']['views'];
	$view  = isset( $query['view'], $views[ $query['view'] ] ) ? $query['view'] : key( $views );

	return array(
		'prev'  => false !== $at && $at > 0 ? $ids[ $at - 1 ] : 0,
		'next'  => false !== $at && $at < count( $ids ) - 1 ? $ids[ $at + 1 ] : 0,
		'pos'   => false !== $at ? $at + 1 : 0,
		'total' => count( $ids ),
		'label' => $views[ $view ][0],
	);
}

/**
 * Review screen URL that keeps the list it came from.
 *
 * @param int    $id     Application ID.
 * @param string $return List URL.
 * @return string
 */
function trp_app_review_url( $id, $return ) {
	return trp_admin_url(
		'applications',
		array(
			'action'     => 'edit',
			'id'         => (int) $id,
			'trp_return' => rawurlencode( $return ),
		)
	);
}

/**
 * Name to show for an application: the roster name when matched.
 *
 * @param array $app Application row.
 * @return string
 */
function trp_app_review_name( $app ) {
	global $wpdb;
	if ( ! empty( $app['roster_id'] ) ) {
		$person = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $app['roster_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $person ) {
			return trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] );
		}
	}
	return $app['name_entered'];
}

/**
 * Requirements check panel.
 *
 * @param array $app Application row (roster_id may be a match not yet saved).
 * @return string HTML.
 */
function trp_app_review_check_html( $app ) {
	$check = trp_app_check( $app );
	ob_start();
	if ( ! $check['items'] && ! $check['flags'] ) {
		echo '<p class="description">' . esc_html__( 'This position has no requirements set.', 'troop_press' ) . '</p>';
		return ob_get_clean();
	}
	echo '<ul class="trp-checks">';
	foreach ( $check['flags'] as $flag ) {
		echo '<li class="flag">' . esc_html( $flag ) . '</li>';
	}
	foreach ( $check['items'] as $item ) {
		$class = $item['met'] ? 'ok' : ( 'required' === $item['level'] ? 'bad' : 'warn' );
		echo '<li class="' . esc_attr( $class ) . '">' . esc_html( $item['text'] );
		if ( $item['note'] ) {
			echo ' <span class="description">(' . esc_html( $item['note'] ) . ')</span>';
		}
		echo '</li>';
	}
	echo '</ul>';
	// echo '<p class="description">' . esc_html__( 'Rank and training are as reported by the scout. Prior positions are checked against Assignments history first.', 'troop_press' ) . '</p>';
	echo '<p class="description">' . esc_html__( 'Rank and prior positions are checked against the scout\'s records first (rank records, Assignments); training is as reported.', 'troop_press' ) . '</p>';
	return ob_get_clean();
}

/**
 * "Other applications this term" panel (header and body).
 *
 * @param array  $app    Application row.
 * @param string $return List URL, kept on the links.
 * @return string HTML.
 */
function trp_app_review_others_html( $app, $return ) {
	global $wpdb;
	$table  = $wpdb->prefix . 'trp_applications';
	$others = $wpdb->get_results(
		! empty( $app['roster_id'] )
			? $wpdb->prepare( "SELECT id, position_id, status, assigned_position_id, created_at FROM {$table} WHERE term_start = %s AND roster_id = %d AND id <> %d ORDER BY created_at", $app['term_start'], $app['roster_id'], $app['id'] ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: $wpdb->prepare( "SELECT id, position_id, status, assigned_position_id, created_at FROM {$table} WHERE term_start = %s AND roster_id IS NULL AND name_entered = %s AND id <> %d ORDER BY created_at", $app['term_start'], $app['name_entered'], $app['id'] ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);
	ob_start();
	?>
	<div class="postbox-header">
		<h2>
			<?php
			/* translators: %s: scout's name */
			echo esc_html( sprintf( __( '%s\'s other applications this term', 'troop_press' ), trp_app_review_name( $app ) ) );
			?>
		</h2>
	</div>
	<div class="inside">
		<?php if ( ! $others ) : ?>
			<p class="description"><?php esc_html_e( 'None.', 'troop_press' ); ?></p>
		<?php else : ?>
			<ul style="margin:0;">
				<?php foreach ( $others as $other ) : ?>
					<li>
						<a href="<?php echo esc_url( trp_app_review_url( $other['id'], $return ) ); ?>"><?php echo esc_html( trp_app_position_title( $other['position_id'] ) ); ?></a>
						– <?php echo trp_app_render_status_cell( $other ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped. ?>
						<span class="description"><?php echo esc_html( trp_app_short_time( $other['created_at'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * "On the roster" panel: the matched person's patrol, rank, age and positions.
 *
 * @param array $app Application row.
 * @return string HTML.
 */
function trp_app_review_roster_html( $app ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$person = ! empty( $app['roster_id'] ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$P}trp_roster WHERE id = %d", $app['roster_id'] ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	ob_start();
	if ( ! $person ) {
		echo '<p>' . esc_html__( 'Not matched to anyone on the roster. Choose the person under Review > Roster match.', 'troop_press' ) . '</p>';
		return ob_get_clean();
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$patrol  = $wpdb->get_var( $wpdb->prepare( "SELECT p.name FROM {$P}trp_patrol_members m JOIN {$P}trp_patrols p ON p.id = m.patrol_id WHERE m.roster_id = %d AND m.term_start = %s", $person['id'], trp_term_current()['start'] ) );
	$history = $wpdb->get_results( $wpdb->prepare( "SELECT term_start, position_id FROM {$P}trp_assignments WHERE roster_id = %d ORDER BY term_start DESC", $person['id'] ), ARRAY_A );
	// phpcs:enable
	$record = trp_rank_on_record( (int) $person['id'] );
	$ranks  = trp_ranks( true );
	?>
	<p>
		<?php // Name goes to the profile (was the Edit screen). ?>
		<a href="<?php echo esc_url( trp_profile_url( (int) $person['id'] ) ); ?>"><strong><?php echo esc_html( trp_admin_person_label( $person ) ); ?></strong></a><br>
		<?php
		/* translators: %s: patrol name */
		echo esc_html( sprintf( __( 'Current patrol: %s', 'troop_press' ), $patrol ? $patrol : __( 'none', 'troop_press' ) ) );
		?>
		<br>
		<?php
		if ( $record ) {
			/* translators: 1: rank, 2: date earned */
			echo esc_html( sprintf( __( 'Rank: %1$s (%2$s)', 'troop_press' ), $ranks[ $record['rank'] ] ?? '#' . $record['rank'], trp_profile_date( $record['date'] ) ) );
		} else {
			echo esc_html__( 'Rank: not recorded', 'troop_press' ) . ' <a href="' . esc_url( trp_profile_url( (int) $person['id'] ) ) . '">' . esc_html__( 'add', 'troop_press' ) . '</a>';
		}
		?>
		<?php if ( $person['dob'] ) : ?>
			<br>
			<?php
			/* translators: %d: age in years */
			echo esc_html( sprintf( __( 'Age: %d', 'troop_press' ), ( new DateTime( $person['dob'] ) )->diff( new DateTime( wp_date( 'Y-m-d' ) ) )->y ) );
			?>
		<?php endif; ?>
		<?php if ( $person['date_joined'] ) : ?>
			<br>
			<?php
			/* translators: %s: date */
			echo esc_html( sprintf( __( 'Joined: %s', 'troop_press' ), mysql2date( get_option( 'date_format' ), $person['date_joined'] ) ) );
			?>
		<?php endif; ?>
	</p>
	<p><strong><?php esc_html_e( 'Positions on record', 'troop_press' ); ?></strong></p>
	<?php if ( ! $history ) : ?>
		<p class="description"><?php esc_html_e( 'None in Assignments.', 'troop_press' ); ?></p>
	<?php else : ?>
		<ul style="margin:0;">
			<?php foreach ( $history as $row ) : ?>
				<li><?php echo esc_html( trp_app_position_title( $row['position_id'] ) . ' – ' . trp_term_label( $row['term_start'] ) ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
	return ob_get_clean();
}

/**
 * AJAX: redraw the panels for a roster match chosen but not saved yet.
 */
function trp_app_ajax_review_panels() {
	global $wpdb;
	check_ajax_referer( 'trp_app_review_panels' );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
		wp_send_json_error( null, 403 );
	}
	$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_applications WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $app ) {
		wp_send_json_error( null, 404 );
	}
	$roster_id = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	if ( $roster_id && ! isset( trp_admin_roster_options()[ $roster_id ] ) ) {
		$roster_id = 0;
	}
	$app['roster_id'] = $roster_id ? $roster_id : null;
	$return           = isset( $_POST['trp_return'] ) ? trp_app_return_url( wp_unslash( $_POST['trp_return'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked there.

	wp_send_json_success(
		array(
			'check'  => trp_app_review_check_html( $app ),
			'roster' => trp_app_review_roster_html( $app ),
			'others' => trp_app_review_others_html( $app, $return ? $return : trp_admin_url( 'applications' ) ),
			'name'   => trp_app_review_name( $app ),
		)
	);
}
add_action( 'wp_ajax_trp_app_review_panels', 'trp_app_ajax_review_panels' );

/**
 * A URL of the Applications list (any tab/filters), or '' if it is anything else.
 *
 * @param string $url Candidate.
 * @return string
 */
function trp_app_return_url( $url ) {
	$url = wp_validate_redirect( (string) $url, '' );
	if ( '' === $url ) {
		return '';
	}
	$query = array();
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	if ( ! isset( $query['page'] ) || 'trp-applications' !== $query['page'] || ! empty( $query['action'] ) ) {
		return '';
	}
	return remove_query_arg( array( 'trp_saved', 'trp_deleted', 'trp_blocked', 'trp_locked' ), $url );
}

/**
 * After saving a review: "Save" stays on it; "Save review" goes on to the
 * next application in the list it was opened from, or back to that list
 * after the last one.
 */
function trp_app_after_save_redirect( $id, $is_new ) {
	global $wpdb;
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by the save handler.
	$return = isset( $_POST['trp_return'] ) ? trp_app_return_url( wp_unslash( $_POST['trp_return'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- URL checked there.
	$list   = $return ? $return : trp_admin_url( 'applications' );

	if ( ! empty( $_POST['trp_stay'] ) ) {
		return add_query_arg( 'trp_saved', 1, trp_app_review_url( $id, $list ) );
	}

	$next = isset( $_POST['trp_next'] ) ? absint( $_POST['trp_next'] ) : 0;
	// phpcs:enable
	if ( $next && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_applications WHERE id = %d", $next ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_applications WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		trp_admin_flash(
			array(
				array(
					'type' => 'success',
					'html' => sprintf(
						/* translators: 1: link to the saved review (name – position), 2: status */
						esc_html__( 'Saved %1$s as %2$s.', 'troop_press' ),
						'<a href="' . esc_url( trp_app_review_url( $id, $list ) ) . '">' . esc_html( trp_app_review_name( $app ) . ' – ' . trp_app_position_title( $app['position_id'] ) ) . '</a>',
						'<strong>' . esc_html( trp_app_status_text( $app ) ) . '</strong>'
					),
				),
			)
		);
		return trp_app_review_url( $next, $list );
	}
	return $return ? add_query_arg( 'trp_saved', 1, $return ) : '';
}

/**
 * Review save: the status must be one offered for the position (e.g. no
 * "Accepted" for SPL, which is elected).
 *
 * @param array $data Review fields.
 * @param int   $id   Application ID.
 * @return string[] Errors.
 */
function trp_app_validate_review( $data, $id ) {
	global $wpdb;
	$position = (int) $wpdb->get_var( $wpdb->prepare( "SELECT position_id FROM {$wpdb->prefix}trp_applications WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$options  = trp_app_status_options( trp_app_position_method( $position ) );
	if ( isset( $data['status'] ) && ! isset( $options[ $data['status'] ] ) ) {
		/* translators: 1: status, 2: position */
		return array( sprintf( __( '"%1$s" is not used for %2$s. Choose one of the statuses listed.', 'troop_press' ), trp_app_status_label( $data['status'] ), trp_app_position_title( $position ) ) );
	}
	// Assigned (0.4.31): needs the position, and not the one applied for (that is Accepted).
	if ( isset( $data['status'] ) && 'assigned' === $data['status'] ) {
		if ( empty( $data['assigned_position_id'] ) ) {
			return array( __( 'Choose the position they are assigned, under Assigned position.', 'troop_press' ) );
		}
		if ( (int) $data['assigned_position_id'] === $position ) {
			/* translators: %s: position */
			return array( sprintf( __( 'That is the position they applied for (%s). Use Accepted instead, or choose another position.', 'troop_press' ), trp_app_position_title( $position ) ) );
		}
	}
	return array();
}

/* ----- Accepting makes the assignment ----- */

/**
 * After an application is saved: when it is (newly) accepted for a position
 * that is appointed, give the scout that position for the application's
 * term. Elected positions are skipped ("Add to Ballot": the election makes
 * the assignment). Un-accepting never removes an assignment; it only says
 * that one is still there.
 *
 * @param int        $id   Application ID.
 * @param array      $data Saved review fields (status, roster_id, reviewer_notes).
 * @param array|null $old  The application before saving.
 * @return array[] Notices for trp_admin_flash().
 */
// Before 0.4.31 (Accepted only), kept for reference:
// function trp_app_after_save( $id, $data, $old ) {
// 	global $wpdb;
//
// 	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_applications WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// 	if ( ! $app ) {
// 		return array();
// 	}
// 	$was_accepted = $old && 'accepted' === $old['status'];
// 	$is_accepted  = 'accepted' === $app['status'];
// 	$changed      = ! $old || $old['status'] !== $app['status'] || (int) $old['roster_id'] !== (int) $app['roster_id'];
// 	if ( ! $changed ) {
// 		return array();
// 	}
//
// 	$all      = trp_app_all_positions();
// 	$method   = isset( $all[ (int) $app['position_id'] ] ) ? $all[ (int) $app['position_id'] ]['selection_method'] : 'coordinator';
// 	$title    = trp_app_position_title( $app['position_id'] );
// 	$term     = trp_term_label( $app['term_start'] );
// 	$board    = admin_url( 'admin.php?page=trp-assignment-board&term=' . rawurlencode( $app['term_start'] ) );
// 	$link     = ' <a href="' . esc_url( $board ) . '">' . esc_html__( 'Bulk Assign', 'troop_press' ) . '</a>';
// 	$table    = $wpdb->prefix . 'trp_assignments';
// 	$person   = $app['roster_id'] ? $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $app['roster_id'] ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// 	$name     = $person ? trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) : $app['name_entered'];
// 	// $existing = $app['roster_id'] ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE term_start = %s AND roster_id = %d AND position_id = %d", $app['term_start'], $app['roster_id'], $app['position_id'] ) ) : 0;
// 	// Held in the term, ongoing runs included (includes/ongoing.php).
// 	$existing = $app['roster_id'] ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT a.id FROM {$table} a WHERE a.roster_id = %d AND a.position_id = %d AND ", $app['roster_id'], $app['position_id'] ) . trp_assignment_in_term_sql( $app['term_start'], 'a' ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
//
// 	// No longer accepted: leave any assignment alone, but say so.
// 	if ( ! $is_accepted ) {
// 		if ( $was_accepted && $existing && 'elected' !== $method ) {
// 			return array(
// 				array(
// 					'type' => 'warning',
// 					/* translators: 1: name, 2: position, 3: term */
// 					'html' => esc_html( sprintf( __( '%1$s is still assigned %2$s for %3$s. Remove it on', 'troop_press' ), $name, $title, $term ) ) . $link . esc_html__( ' if they should not hold it.', 'troop_press' ),
// 				),
// 			);
// 		}
// 		return array();
// 	}
//
// 	if ( 'elected' === $method ) {
// 		return array(); // On the ballot; the election makes the assignment.
// 	}
// 	if ( ! $app['roster_id'] ) {
// 		return array(
// 			array(
// 				'type' => 'warning',
// 				/* translators: %s: name as typed */
// 				'html' => esc_html( sprintf( __( 'Accepted, but %s is not matched to anyone on the roster, so no assignment was made. Choose them under Roster match and save again.', 'troop_press' ), $name ) ),
// 			),
// 		);
// 	}
// 	if ( $existing ) {
// 		return array(
// 			array(
// 				'type' => 'info',
// 				/* translators: 1: name, 2: position, 3: term */
// 				'html' => esc_html( sprintf( __( '%1$s already holds %2$s for %3$s.', 'troop_press' ), $name, $title, $term ) ),
// 			),
// 		);
// 	}
//
// 	$errors = trp_admin_validate_assignment(
// 		array(
// 			'term_start'  => $app['term_start'],
// 			'position_id' => (int) $app['position_id'],
// 			'start_date'  => '',
// 			'end_date'    => '',
// 		),
// 		0
// 	);
// 	if ( $errors ) {
// 		return array(
// 			array(
// 				'type' => 'warning',
// 				/* translators: 1: name, 2: position, 3: why not */
// 				'html' => esc_html( sprintf( __( 'Accepted, but %1$s was not assigned %2$s: %3$s', 'troop_press' ), $name, $title, implode( ' ', $errors ) ) ) . $link,
// 			),
// 		);
// 	}
//
// 	$row    = array(
// 		'term_start'  => $app['term_start'],
// 		'roster_id'   => (int) $app['roster_id'],
// 		'position_id' => (int) $app['position_id'],
// 		'sort_order'  => 0,
// 	);
// 	$format = array( '%s', '%d', '%d', '%d' );
// 	// The patrol they applied from, for positions tied to a patrol (Patrol Leader, Troop Guide).
// 	if ( $app['patrol_id'] && function_exists( 'trp_ab_position_uses_patrol' ) && trp_ab_position_uses_patrol( (int) $app['position_id'] ) ) {
// 		$row['patrol_id'] = (int) $app['patrol_id'];
// 		$format[]         = '%d';
// 	}
// 	if ( ! $wpdb->insert( $table, $row, $format ) ) {
// 		return array(
// 			array(
// 				'type' => 'error',
// 				'html' => esc_html__( 'Accepted, but the assignment could not be saved. Please add it on', 'troop_press' ) . $link . '.',
// 			),
// 		);
// 	}
// 	return array(
// 		array(
// 			'type' => 'success',
// 			/* translators: 1: name, 2: position, 3: term */
// 			'html' => esc_html( sprintf( __( '%1$s is now assigned %2$s for %3$s.', 'troop_press' ), $name, $title, $term ) ) . $link,
// 		),
// 	);
// }

/**
 * Which position an application gives the scout: the one applied for when
 * Accepted (not elected positions: the election does that), the chosen one
 * when Assigned (0.4.31), else none.
 *
 * @param array|null $app    Application.
 * @param string     $method How the applied-for position is filled.
 * @return int Position ID, or 0.
 */
function trp_app_target_position( $app, $method ) {
	if ( ! $app ) {
		return 0;
	}
	if ( 'accepted' === $app['status'] ) {
		return 'elected' === $method ? 0 : (int) $app['position_id'];
	}
	if ( 'assigned' === $app['status'] ) {
		return isset( $app['assigned_position_id'] ) ? (int) $app['assigned_position_id'] : 0;
	}
	return 0;
}

/**
 * Does the scout hold a position in a term (ongoing runs included)?
 *
 * @param int    $roster_id Person.
 * @param int    $position  Position.
 * @param string $term      Term start.
 * @return int Assignment ID, or 0.
 */
function trp_app_held_assignment( $roster_id, $position, $term ) {
	global $wpdb;
	if ( ! $roster_id || ! $position ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT a.id FROM {$wpdb->prefix}trp_assignments a WHERE a.roster_id = %d AND a.position_id = %d AND ", $roster_id, $position ) . trp_assignment_in_term_sql( $term, 'a' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * After an application is saved: when it is (newly) Accepted for an appointed
 * position, or Assigned another position (0.4.31), give the scout that
 * position for the application's term. Elected positions are skipped ("Add
 * to Ballot": the election makes the assignment). Taking it back never
 * removes an assignment; it only says that one is still there.
 *
 * @param int        $id   Application ID.
 * @param array      $data Saved review fields (status, assigned_position_id, roster_id, reviewer_notes).
 * @param array|null $old  The application before saving.
 * @return array[] Notices for trp_admin_flash().
 */
function trp_app_after_save( $id, $data, $old ) {
	global $wpdb;

	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_applications WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $app ) {
		return array();
	}
	// The Assigned position only goes with the Assigned status.
	if ( 'assigned' !== $app['status'] && null !== $app['assigned_position_id'] ) {
		$wpdb->update( $wpdb->prefix . 'trp_applications', array( 'assigned_position_id' => null ), array( 'id' => (int) $id ) );
		$app['assigned_position_id'] = null;
	}
	$old_assigned = $old && isset( $old['assigned_position_id'] ) ? (int) $old['assigned_position_id'] : 0;
	$changed      = ! $old || $old['status'] !== $app['status'] || (int) $old['roster_id'] !== (int) $app['roster_id'] || $old_assigned !== (int) $app['assigned_position_id'];
	if ( ! $changed ) {
		return array();
	}

	$method  = trp_app_position_method( (int) $app['position_id'] );
	$was     = trp_app_target_position( $old, $method );
	$now     = trp_app_target_position( $app, $method );
	$term    = trp_term_label( $app['term_start'] );
	$board   = admin_url( 'admin.php?page=trp-assignment-board&term=' . rawurlencode( $app['term_start'] ) );
	$link    = ' <a href="' . esc_url( $board ) . '">' . esc_html__( 'Bulk Assign', 'troop_press' ) . '</a>';
	$person  = $app['roster_id'] ? $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $app['roster_id'] ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$name    = $person ? trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) : $app['name_entered'];
	$did     = trp_app_status_label( $app['status'] ); // "Accepted" / "Assigned".
	$notices = array();

	// The position this application used to give: leave the assignment alone, but say so.
	$old_roster = $old ? (int) $old['roster_id'] : 0;
	if ( $was && ( $was !== $now || $old_roster !== (int) $app['roster_id'] ) && trp_app_held_assignment( $old_roster, $was, $app['term_start'] ) ) {
		$who       = $old_roster === (int) $app['roster_id'] ? $name : trp_app_review_name( $old );
		$notices[] = array(
			'type' => 'warning',
			/* translators: 1: name, 2: position, 3: term */
			'html' => esc_html( sprintf( __( '%1$s is still assigned %2$s for %3$s. Remove it on', 'troop_press' ), $who, trp_app_position_title( $was ), $term ) ) . $link . esc_html__( ' if they should not hold it.', 'troop_press' ),
		);
	}
	if ( ! $now ) {
		return $notices;
	}
	$title = trp_app_position_title( $now );

	if ( ! $app['roster_id'] ) {
		$notices[] = array(
			'type' => 'warning',
			/* translators: 1: Accepted / Assigned, 2: name as typed */
			'html' => esc_html( sprintf( __( '%1$s, but %2$s is not matched to anyone on the roster, so no assignment was made. Choose them under Roster match and save again.', 'troop_press' ), $did, $name ) ),
		);
		return $notices;
	}
	if ( trp_app_held_assignment( (int) $app['roster_id'], $now, $app['term_start'] ) ) {
		$notices[] = array(
			'type' => 'info',
			/* translators: 1: name, 2: position, 3: term */
			'html' => esc_html( sprintf( __( '%1$s already holds %2$s for %3$s.', 'troop_press' ), $name, $title, $term ) ),
		);
		return $notices;
	}

	$errors = trp_admin_validate_assignment(
		array(
			'term_start'  => $app['term_start'],
			'position_id' => $now,
			'start_date'  => '',
			'end_date'    => '',
		),
		0
	);
	if ( $errors ) {
		$notices[] = array(
			'type' => 'warning',
			/* translators: 1: Accepted / Assigned, 2: name, 3: position, 4: why not */
			'html' => esc_html( sprintf( __( '%1$s, but %2$s was not assigned %3$s: %4$s', 'troop_press' ), $did, $name, $title, implode( ' ', $errors ) ) ) . $link,
		);
		return $notices;
	}

	$row    = array(
		'term_start'  => $app['term_start'],
		'roster_id'   => (int) $app['roster_id'],
		'position_id' => $now,
		'sort_order'  => 0,
	);
	$format = array( '%s', '%d', '%d', '%d' );
	// The patrol they applied from, for positions tied to a patrol (Patrol Leader, Troop Guide).
	if ( $app['patrol_id'] && function_exists( 'trp_ab_position_uses_patrol' ) && trp_ab_position_uses_patrol( $now ) ) {
		$row['patrol_id'] = (int) $app['patrol_id'];
		$format[]         = '%d';
	}
	if ( ! $wpdb->insert( $wpdb->prefix . 'trp_assignments', $row, $format ) ) {
		$notices[] = array(
			'type' => 'error',
			/* translators: %s: Accepted / Assigned */
			'html' => esc_html( sprintf( __( '%s, but the assignment could not be saved. Please add it on', 'troop_press' ), $did ) ) . $link . '.',
		);
		return $notices;
	}
	$notices[] = array(
		'type' => 'success',
		/* translators: 1: name, 2: position, 3: term */
		'html' => esc_html( sprintf( __( '%1$s is now assigned %2$s for %3$s.', 'troop_press' ), $name, $title, $term ) ) . $link,
	);
	return $notices;
}

/**
 * Number of applications still waiting for review, shown on the menu.
 */
function trp_app_menu_count() {
	global $submenu, $wpdb;

	$parent = 'trp-' . key( trp_admin_entities() );
	if ( empty( $submenu[ $parent ] ) ) {
		return;
	}
	$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}trp_applications WHERE status = 'submitted'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $count ) {
		return;
	}
	foreach ( $submenu[ $parent ] as $i => $item ) {
		if ( 'trp-applications' === $item[2] ) {
			$submenu[ $parent ][ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . (int) $count . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
}
add_action( 'admin_menu', 'trp_app_menu_count', 100 );
