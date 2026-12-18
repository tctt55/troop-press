<?php
/**
 * TroopPress > Expenses: review reimbursement requests from the scout and
 * adult expense forms (includes/expenses.php).
 *
 *   admin.php?page=trp-expenses              List (tabs: All, Scouts, Adults)
 *   admin.php?page=trp-expenses&id=N         One request: line items,
 *                                            receipts, review, the requestor's
 *                                            totals and, for grubmasters, who
 *                                            from the patrol was at the campout.
 * Saves go through admin-post.php (trp_exp_save, trp_exp_bulk).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_EXP_PAGE = 'trp-expenses';

/* ----- Menu ----- */

/**
 * Requests not reviewed yet (cheap: no need to read the forms).
 *
 * @return int
 */
function trp_exp_pending_count() {
	if ( ! trp_exp_wsf_available() ) {
		return 0;
	}
	global $wpdb;
	$ids = array();
	foreach ( trp_exp_forms() as $form ) {
		if ( $form['form_id'] > 0 ) {
			$ids[] = (int) $form['form_id'];
		}
	}
	if ( ! $ids ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names and integer IDs.
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wsf_submit s LEFT JOIN " . trp_exp_table() . " e ON e.submit_id = s.id WHERE s.form_id IN (" . implode( ',', $ids ) . ") AND s.status = 'publish' AND ( e.id IS NULL OR e.status = 'pending' )" );
}

function trp_exp_menu() {
	$count = trp_exp_pending_count();
	$label = __( 'Expenses', 'troop_press' );
	if ( $count ) {
		$label .= ' <span class="awaiting-mod">' . (int) $count . '</span>';
	}
	// add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Expenses', 'troop_press' ), $label, trp_admin_capability(), TRP_EXP_PAGE, 'trp_exp_render_page' ); (permissions by position, 1.24.0)
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Expenses', 'troop_press' ), $label, trp_cap( 'expenses' ), TRP_EXP_PAGE, 'trp_exp_render_page' );
}
add_action( 'admin_menu', 'trp_exp_menu', 20 );

/**
 * Dashboard URL.
 *
 * @param array $args Query args.
 * @return string
 */
function trp_exp_url( $args = array() ) {
	$args = array_filter(
		$args,
		function ( $v ) {
			return '' !== $v && null !== $v && 0 !== $v && 'all' !== $v;
		}
	);
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_EXP_PAGE ) );
}

/* ----- Filters ----- */

/**
 * List filters from the request.
 *
 * @param array|null $src Source (defaults to $_GET).
 * @return array { kind, status, year, event, s }
 */
function trp_exp_filter_args( $src = null ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters only.
	$src  = null === $src ? $_GET : $src;
	$kind = isset( $src['kind'] ) ? sanitize_key( wp_unslash( $src['kind'] ) ) : 'all';
	$st   = isset( $src['status'] ) ? sanitize_key( wp_unslash( $src['status'] ) ) : '';
	$out  = array(
		'kind'   => in_array( $kind, array( 'scout', 'adult' ), true ) ? $kind : 'all',
		'status' => isset( trp_exp_statuses()[ $st ] ) ? $st : '',
		'year'   => isset( $src['year'] ) ? absint( $src['year'] ) : 0,
		'event'  => isset( $src['event'] ) ? absint( $src['event'] ) : 0,
		's'      => isset( $src['s'] ) ? sanitize_text_field( wp_unslash( $src['s'] ) ) : '',
	);
	// phpcs:enable
	return $out;
}

/**
 * Items matching the filters, newest first.
 *
 * @param array $f             Filters.
 * @param bool  $ignore_status Leave out the status filter (for the status counts).
 * @return array[]
 */
function trp_exp_filtered( $f, $ignore_status = false ) {
	$out    = array();
	$needle = strtolower( trim( $f['s'] ) );
	foreach ( trp_exp_items() as $id => $item ) {
		if ( 'all' !== $f['kind'] && $item['kind'] !== $f['kind'] ) {
			continue;
		}
		if ( ! $ignore_status && '' !== $f['status'] && $item['status'] !== $f['status'] ) {
			continue;
		}
		if ( $f['year'] && $item['year'] !== $f['year'] ) {
			continue;
		}
		if ( $f['event'] && $item['event_id'] !== $f['event'] ) {
			continue;
		}
		if ( '' !== $needle ) {
			$hay = strtolower( implode( ' ', array( $item['name'], $item['email'], $item['patrol'], $item['type'], $item['notes'], $item['pay_to'], implode( ' ', wp_list_pluck( $item['lines'], 'vendor' ) ), implode( ' ', wp_list_pluck( $item['lines'], 'notes' ) ), '#' . $id ) ) );
			if ( false === strpos( $hay, $needle ) ) {
				continue;
			}
		}
		$out[ $id ] = $item;
	}
	return $out;
}

/* ----- Saving ----- */

function trp_exp_handle_save() {
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'trp_exp_save_' . $id );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'expenses', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$items = trp_exp_items();
	if ( ! isset( $items[ $id ] ) ) {
		wp_die( esc_html__( 'That expense request was not found.', 'troop_press' ) );
	}
	$in     = array(
		'status'    => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'pending',
		'amount'    => isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '',
		'event_id'  => isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0,
		'patrol_id' => isset( $_POST['patrol_id'] ) ? absint( $_POST['patrol_id'] ) : 0,
		'paid_date' => isset( $_POST['paid_date'] ) ? sanitize_text_field( wp_unslash( $_POST['paid_date'] ) ) : '',
		'paid_ref'  => isset( $_POST['paid_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['paid_ref'] ) ) : '',
		'note'      => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
	);
	$result = trp_exp_save_review( $items[ $id ], $in );
	$f      = trp_exp_filter_args( isset( $_POST['ret'] ) ? (array) wp_unslash( $_POST['ret'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in trp_exp_filter_args().
	$args   = array_merge( $f, array( 'id' => $id ) );
	if ( ! $result['ok'] ) {
		set_transient( 'trp_exp_msg_' . get_current_user_id(), array( 'error', $result['message'] ), 60 );
		wp_safe_redirect( trp_exp_url( $args ) );
		exit;
	}
	set_transient( 'trp_exp_msg_' . get_current_user_id(), array( 'success', trim( __( 'Review saved.', 'troop_press' ) . ' ' . $result['message'] ) ), 60 );
	if ( ! empty( $_POST['next'] ) ) {
		trp_exp_items( true );
		$next = trp_exp_next_pending( $f, $id );
		$args = $next ? array_merge( $f, array( 'id' => $next ) ) : $f;
	}
	wp_safe_redirect( trp_exp_url( $args ) );
	exit;
}
add_action( 'admin_post_trp_exp_save', 'trp_exp_handle_save' );

/**
 * The next pending request after this one in the list (wrapping round).
 *
 * @param array $f       Filters.
 * @param int   $current Current submit ID.
 * @return int 0 when none.
 */
function trp_exp_next_pending( $f, $current ) {
	$f['status'] = '';
	$ids         = array();
	foreach ( trp_exp_filtered( $f ) as $id => $item ) {
		if ( 'pending' === $item['status'] && $id !== $current ) {
			$ids[] = $id;
		}
	}
	if ( ! $ids ) {
		return 0;
	}
	$order = array_keys( trp_exp_filtered( $f ) );
	$pos   = array_search( $current, $order, true );
	foreach ( $order as $i => $id ) {
		if ( false !== $pos && $i > $pos && in_array( $id, $ids, true ) ) {
			return $id;
		}
	}
	return $ids[0];
}

function trp_exp_handle_bulk() {
	check_admin_referer( 'trp_exp_bulk' );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'expenses', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	$action = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
	if ( '' === $action && isset( $_POST['bulk2'] ) ) {
		$action = sanitize_key( wp_unslash( $_POST['bulk2'] ) );
	}
	$ids   = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$f     = trp_exp_filter_args( isset( $_POST['ret'] ) ? (array) wp_unslash( $_POST['ret'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in trp_exp_filter_args().
	$items = trp_exp_items();
	$done  = 0;
	if ( isset( trp_exp_statuses()[ $action ] ) && 'partial' !== $action ) {
		foreach ( $ids as $id ) {
			if ( ! isset( $items[ $id ] ) ) {
				continue;
			}
			$item = $items[ $id ];
			$rev  = $item['review'];
			// Keep what was already set (event, patrol, note, amount when marking paid).
			$in = array(
				'status'    => $action,
				'amount'    => 'paid' === $action && null !== $item['approved'] ? (string) $item['approved'] : '',
				'event_id'  => $item['event_id'] ? $item['event_id'] : trp_exp_suggest_event( $item ),
				'patrol_id' => $item['patrol_id'],
				'paid_date' => $rev && $rev['paid_date'] ? $rev['paid_date'] : '',
				'paid_ref'  => $rev ? (string) $rev['paid_ref'] : '',
				'note'      => $rev ? (string) $rev['note'] : '',
				// Marking old requests paid in bulk: the date they were paid is not known.
				'no_paid_date' => true,
			);
			$r = trp_exp_save_review( $item, $in );
			if ( $r['ok'] ) {
				++$done;
			}
		}
	}
	/* translators: %d: number of requests */
	set_transient( 'trp_exp_msg_' . get_current_user_id(), array( 'success', sprintf( _n( '%d request updated.', '%d requests updated.', $done, 'troop_press' ), $done ) ), 60 );
	wp_safe_redirect( trp_exp_url( $f ) );
	exit;
}
add_action( 'admin_post_trp_exp_bulk', 'trp_exp_handle_bulk' );

/* ----- Page ----- */

function trp_exp_render_page() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'expenses', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	echo '<div class="wrap trp-exp">';
	trp_exp_styles();
	$msg = get_transient( 'trp_exp_msg_' . get_current_user_id() );
	if ( $msg ) {
		delete_transient( 'trp_exp_msg_' . get_current_user_id() );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $msg[0] ), esc_html( $msg[1] ) );
	}
	if ( ! trp_exp_wsf_available() ) {
		echo '<h1>' . esc_html__( 'Expenses', 'troop_press' ) . '</h1>';
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'WS Form\'s submissions are not in this site\'s database, so there are no expense requests to show.', 'troop_press' ) . '</p></div></div>';
		return;
	}
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $id ) {
		trp_exp_render_detail( $id );
	} else {
		trp_exp_render_list();
	}
	echo '</div>';
}

/**
 * Status badge.
 *
 * @param string $status Status.
 * @return string HTML.
 */
function trp_exp_badge( $status ) {
	$labels = trp_exp_statuses();
	return '<span class="trp-exp-badge is-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
}

/**
 * One line describing the request, e.g. "Grubmaster · December 2026 · OSP".
 *
 * @param array $item Item.
 * @return string Plain text.
 */
function trp_exp_summary( $item ) {
	if ( 'scout' === $item['kind'] ) {
		$parts = array( $item['type'] );
		if ( $item['month'] && $item['camp_year'] ) {
			$parts[] = date_i18n( 'M Y', gmmktime( 0, 0, 0, $item['month'], 1, $item['camp_year'] ) );
		}
		if ( '' !== $item['patrol'] ) {
			$parts[] = $item['patrol'];
		}
		$other = isset( $item['lines'][0] ) ? $item['lines'][0]['other'] : '';
		if ( '' !== $other ) {
			$parts[] = $other;
		}
		return implode( ' · ', $parts );
	}
	$cats    = array();
	$vendors = array();
	foreach ( $item['lines'] as $line ) {
		$c = '' !== $line['other'] ? $line['other'] : $line['category'];
		if ( '' !== $c ) {
			$cats[ $c ] = true;
		}
		if ( '' !== $line['vendor'] ) {
			$vendors[ $line['vendor'] ] = true;
		}
	}
	$text = implode( ', ', array_keys( $cats ) );
	if ( $vendors ) {
		$v     = array_keys( $vendors );
		$text .= ( '' !== $text ? ' · ' : '' ) . implode( ', ', array_slice( $v, 0, 2 ) ) . ( count( $v ) > 2 ? '…' : '' );
	}
	/* translators: %d: number of line items */
	return $text . ( count( $item['lines'] ) > 1 ? ' · ' . sprintf( __( '%d items', 'troop_press' ), count( $item['lines'] ) ) : '' );
}

function trp_exp_render_list() {
	$f      = trp_exp_filter_args();
	$items  = trp_exp_filtered( $f );
	$events = trp_exp_events();
	$labels = trp_exp_statuses();

	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Expenses', 'troop_press' ) . '</h1><hr class="wp-header-end">';

	// Tabs: All / Scouts / Adults (with pending counts).
	$forms = trp_exp_forms();
	echo '<nav class="nav-tab-wrapper" style="margin-bottom:8px">';
	foreach ( array( 'all' => __( 'All', 'troop_press' ), 'scout' => $forms['scout']['label'], 'adult' => $forms['adult']['label'] ) as $k => $label ) {
		$pending = count( trp_exp_filtered( array_merge( $f, array( 'kind' => $k, 'status' => 'pending' ) ) ) );
		printf(
			'<a href="%s" class="nav-tab%s">%s%s</a>',
			esc_url( trp_exp_url( array_merge( $f, array( 'kind' => $k ) ) ) ),
			$k === $f['kind'] ? ' nav-tab-active' : '',
			esc_html( $label ),
			$pending ? ' <span class="count">(' . (int) $pending . ' ' . esc_html__( 'pending', 'troop_press' ) . ')</span>' : ''
		);
	}
	echo '</nav>';

	// Status links with counts.
	$all_status = trp_exp_filtered( $f, true );
	$counts     = array_fill_keys( array_keys( $labels ), 0 );
	foreach ( $all_status as $item ) {
		++$counts[ $item['status'] ];
	}
	$links   = array();
	$links[] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( trp_exp_url( array_merge( $f, array( 'status' => '' ) ) ) ), '' === $f['status'] ? ' class="current" aria-current="page"' : '', esc_html__( 'All', 'troop_press' ), count( $all_status ) );
	foreach ( $labels as $k => $label ) {
		$links[] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( trp_exp_url( array_merge( $f, array( 'status' => $k ) ) ) ), $k === $f['status'] ? ' class="current" aria-current="page"' : '', esc_html( $label ), (int) $counts[ $k ] );
	}
	echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.

	// Year, event and search.
	$years = array();
	foreach ( trp_exp_items() as $item ) {
		$years[ $item['year'] ] = true;
	}
	krsort( $years );
	echo '<form method="get" class="trp-exp-filters"><input type="hidden" name="page" value="' . esc_attr( TRP_EXP_PAGE ) . '">';
	foreach ( array( 'kind', 'status' ) as $k ) {
		if ( '' !== $f[ $k ] && 'all' !== $f[ $k ] ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $f[ $k ] ) . '">';
		}
	}
	echo '<label class="screen-reader-text" for="trp-exp-year">' . esc_html__( 'Year', 'troop_press' ) . '</label><select name="year" id="trp-exp-year"><option value="">' . esc_html__( 'All years', 'troop_press' ) . '</option>';
	foreach ( array_keys( $years ) as $y ) {
		printf( '<option value="%1$d"%2$s>%1$d</option>', (int) $y, selected( $y, $f['year'], false ) );
	}
	echo '</select> ';
	if ( $f['event'] && isset( $events[ $f['event'] ] ) ) {
		echo '<input type="hidden" name="event" value="' . (int) $f['event'] . '">';
	}
	echo '<label class="screen-reader-text" for="trp-exp-s">' . esc_html__( 'Search', 'troop_press' ) . '</label><input type="search" id="trp-exp-s" name="s" value="' . esc_attr( $f['s'] ) . '" placeholder="' . esc_attr__( 'Name, email, patrol, vendor…', 'troop_press' ) . '"> ';
	submit_button( __( 'Filter', 'troop_press' ), '', '', false );
	echo '</form>';
	if ( $f['event'] && isset( $events[ $f['event'] ] ) ) {
		/* translators: %s: event */
		echo '<p class="trp-exp-eventfilter">' . esc_html( sprintf( __( 'Event: %s', 'troop_press' ), trp_exp_event_label( $events[ $f['event'] ] ) ) ) . ' <a href="' . esc_url( trp_exp_url( array_merge( $f, array( 'event' => 0 ) ) ) ) . '">' . esc_html__( 'Show all events', 'troop_press' ) . '</a></p>';
	}

	// Totals for what is listed.
	$sum = array(
		'requested' => 0.0,
		'approved'  => 0.0,
		'paid'      => 0.0,
		'owed'      => 0.0,
	);
	foreach ( $items as $item ) {
		$sum['requested'] += (float) $item['requested'];
		if ( in_array( $item['status'], trp_exp_approved_statuses(), true ) ) {
			$sum['approved'] += (float) $item['approved'];
		}
		if ( 'paid' === $item['status'] ) {
			$sum['paid'] += (float) $item['approved'];
		} elseif ( in_array( $item['status'], array( 'approved', 'partial' ), true ) ) {
			$sum['owed'] += (float) $item['approved'];
		}
	}
	printf(
		'<p class="trp-exp-sums">%s &nbsp;·&nbsp; %s <strong>%s</strong> &nbsp;·&nbsp; %s <strong>%s</strong> &nbsp;·&nbsp; %s <strong>%s</strong> &nbsp;·&nbsp; %s <strong>%s</strong></p>',
		/* translators: %d: number of requests */
		esc_html( sprintf( _n( '%d request', '%d requests', count( $items ), 'troop_press' ), count( $items ) ) ),
		esc_html__( 'Requested', 'troop_press' ),
		esc_html( trp_exp_fmt( $sum['requested'] ) ),
		esc_html__( 'Approved', 'troop_press' ),
		esc_html( trp_exp_fmt( $sum['approved'] ) ),
		esc_html__( 'Approved, not paid yet', 'troop_press' ),
		esc_html( trp_exp_fmt( $sum['owed'] ) ),
		esc_html__( 'Paid', 'troop_press' ),
		esc_html( trp_exp_fmt( $sum['paid'] ) )
	);

	$bulk_select = function ( $name ) use ( $labels ) {
		echo '<label class="screen-reader-text" for="trp-exp-' . esc_attr( $name ) . '">' . esc_html__( 'Bulk action', 'troop_press' ) . '</label><select name="' . esc_attr( $name ) . '" id="trp-exp-' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'Bulk actions', 'troop_press' ) . '</option>';
		foreach ( $labels as $k => $label ) {
			if ( 'partial' === $k ) {
				continue;
			}
			/* translators: %s: status */
			printf( '<option value="%s">%s</option>', esc_attr( $k ), esc_html( sprintf( __( 'Mark %s', 'troop_press' ), strtolower( $label ) ) ) );
		}
		echo '</select> ';
		submit_button( __( 'Apply', 'troop_press' ), 'action', '', false );
	};

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'trp_exp_bulk' );
	echo '<input type="hidden" name="action" value="trp_exp_bulk">';
	foreach ( $f as $k => $v ) {
		echo '<input type="hidden" name="ret[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '">';
	}
	echo '<div class="tablenav top"><div class="alignleft actions bulkactions">';
	$bulk_select( 'bulk' );
	echo '</div><p class="description alignleft" style="margin:6px 0 0 8px">' . esc_html__( 'Approve uses the amount requested; Mark paid keeps an approved amount, else the amount requested.', 'troop_press' ) . '</p><br class="clear"></div>';

	echo '<table class="wp-list-table widefat fixed striped trp-exp-table"><thead><tr>';
	echo '<td class="manage-column column-cb check-column"><input type="checkbox" id="trp-exp-all" aria-label="' . esc_attr__( 'Select all', 'troop_press' ) . '"></td>';
	foreach ( array( __( 'Submitted', 'troop_press' ), __( 'Requestor', 'troop_press' ), __( 'Request', 'troop_press' ), __( 'Event', 'troop_press' ), __( 'Requested', 'troop_press' ), __( 'Approved', 'troop_press' ), __( 'Status', 'troop_press' ) ) as $i => $h ) {
		echo '<th scope="col" class="' . ( in_array( $i, array( 4, 5 ), true ) ? 'num' : '' ) . '">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $items ) {
		echo '<tr><td colspan="8">' . esc_html__( 'No expense requests match.', 'troop_press' ) . '</td></tr>';
	}
	foreach ( $items as $id => $item ) {
		$url = trp_exp_url( array_merge( $f, array( 'id' => $id ) ) );
		echo '<tr>';
		echo '<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $id . '" aria-label="' . esc_attr( sprintf( '#%d %s', $id, $item['name'] ) ) . '"></th>';
		echo '<td>' . esc_html( mysql2date( 'M j, Y', $item['date'] ) ) . '<br><span class="trp-exp-muted">#' . (int) $id . '</span></td>';
		echo '<td><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( '' !== $item['name'] ? $item['name'] : __( '(no name)', 'troop_press' ) ) . '</a><br><span class="trp-exp-muted">' . esc_html( $item['email'] ) . '</span></td>';
		echo '<td><span class="trp-exp-kind is-' . esc_attr( $item['kind'] ) . '">' . esc_html( 'scout' === $item['kind'] ? __( 'Scout', 'troop_press' ) : __( 'Adult', 'troop_press' ) ) . '</span> ' . esc_html( trp_exp_summary( $item ) );
		if ( ! $item['receipts'] ) {
			echo ' <span class="trp-exp-warn">' . esc_html__( 'no receipt', 'troop_press' ) . '</span>';
		}
		echo '</td><td>';
		if ( $item['event_id'] && isset( $events[ $item['event_id'] ] ) ) {
			echo '<a href="' . esc_url( trp_exp_url( array_merge( $f, array( 'event' => $item['event_id'] ) ) ) ) . '">' . esc_html( trp_exp_event_label( $events[ $item['event_id'] ] ) ) . '</a>';
		} elseif ( 'pending' === $item['status'] ) {
			$sug = trp_exp_suggest_event( $item );
			if ( $sug ) {
				echo '<span class="trp-exp-muted" title="' . esc_attr__( 'Suggested; saved when the request is reviewed', 'troop_press' ) . '">' . esc_html( trp_exp_event_label( $events[ $sug ] ) ) . ' ?</span>';
			}
		}
		echo '</td>';
		echo '<td class="num">' . esc_html( trp_exp_fmt( $item['requested'] ) ) . '</td>';
		echo '<td class="num">' . esc_html( null === $item['approved'] ? '' : trp_exp_fmt( $item['approved'] ) ) . '</td>';
		echo '<td>' . trp_exp_badge( $item['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trp_exp_badge().
		echo '</tr>';
	}
	echo '</tbody></table>';
	echo '<div class="tablenav bottom"><div class="alignleft actions bulkactions">';
	$bulk_select( 'bulk2' );
	echo '</div></div></form>';
	?>
	<script>
	( function () {
		var all = document.getElementById( "trp-exp-all" );
		if ( all ) {
			all.addEventListener( "change", function () {
				document.querySelectorAll( '.trp-exp-table input[name="ids[]"]' ).forEach( function ( c ) { c.checked = all.checked; } );
			} );
		}
	}() );
	</script>
	<?php
}

/**
 * Other requests that look like the same one: same person, same amount,
 * within 60 days.
 *
 * @param array $item Item.
 * @return array[] Items.
 */
function trp_exp_possible_duplicates( $item ) {
	$out = array();
	$key = trp_exp_person_key( $item );
	$t   = strtotime( $item['date'] );
	foreach ( trp_exp_items() as $id => $other ) {
		if ( $id === $item['id'] || null === $item['requested'] || null === $other['requested'] ) {
			continue;
		}
		if ( abs( (float) $other['requested'] - (float) $item['requested'] ) < 0.005 && trp_exp_person_key( $other ) === $key && abs( strtotime( $other['date'] ) - $t ) <= 60 * DAY_IN_SECONDS ) {
			$out[ $id ] = $other;
		}
	}
	return $out;
}

/**
 * One request.
 *
 * @param int $id Submit ID.
 */
function trp_exp_render_detail( $id ) {
	$items = trp_exp_items();
	$f     = trp_exp_filter_args();
	$back  = trp_exp_url( $f );
	if ( ! isset( $items[ $id ] ) ) {
		echo '<h1>' . esc_html__( 'Expenses', 'troop_press' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'That expense request was not found.', 'troop_press' ) . '</p></div><p><a href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'Back to Expenses', 'troop_press' ) . '</a></p>';
		return;
	}
	$item   = $items[ $id ];
	$rev    = $item['review'];
	$events = trp_exp_events();
	$labels = trp_exp_statuses();
	$sug    = trp_exp_suggest_event( $item );
	$event  = $item['event_id'] ? $item['event_id'] : $sug;
	$is_gm  = 'scout' === $item['kind'] && 'grubmaster' === strtolower( $item['type'] );
	$patrol = $item['patrol_id'] ? $item['patrol_id'] : ( 'scout' === $item['kind'] ? trp_exp_match_patrol( $item['patrol'] ) : 0 );
	$next   = trp_exp_next_pending( $f, $id );

	echo '<p class="trp-exp-nav"><a href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'Back to Expenses', 'troop_press' ) . '</a>';
	if ( $next ) {
		echo ' &nbsp;|&nbsp; <a href="' . esc_url( trp_exp_url( array_merge( $f, array( 'id' => $next ) ) ) ) . '">' . esc_html__( 'Next pending', 'troop_press' ) . ' &rarr;</a>';
	}
	echo '</p>';
	echo '<h1>' . esc_html( $item['name'] ) . ' <span class="trp-exp-muted" style="font-size:14px">#' . (int) $id . '</span> ' . trp_exp_badge( $item['status'] ) . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trp_exp_badge().

	echo '<div class="trp-exp-grid"><div class="trp-exp-main">';

	// The request.
	echo '<div class="trp-exp-card"><h2>' . esc_html( 'scout' === $item['kind'] ? __( 'Scout expense', 'troop_press' ) . ' · ' . $item['type'] : __( 'Adult expense', 'troop_press' ) ) . '</h2><table class="trp-exp-facts">';
	$row = function ( $label, $html ) {
		if ( '' !== $html ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape.
		}
	};
	$row( __( 'Submitted', 'troop_press' ), esc_html( mysql2date( 'F j, Y g:i a', $item['date'] ) ) );
	$row( __( 'Email', 'troop_press' ), '' !== $item['email'] ? '<a href="mailto:' . esc_attr( $item['email'] ) . '">' . esc_html( $item['email'] ) . '</a>' : '' );
	$row( __( 'Phone', 'troop_press' ), esc_html( $item['phone'] ) );
	$rid = trp_exp_roster_for_email( $item['email'] );
	if ( $rid && function_exists( 'trp_profile_url' ) ) {
		global $wpdb;
		$person = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, goes_by, last_name, member_type FROM {$wpdb->prefix}trp_roster WHERE id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $person ) {
			$row( __( 'On the roster', 'troop_press' ), '<a href="' . esc_url( trp_profile_url( $rid ) ) . '">' . esc_html( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) . '</a> <span class="trp-exp-muted">(' . esc_html( $person['member_type'] ) . ')</span>' );
		}
	}
	if ( 'scout' === $item['kind'] ) {
		$row( __( 'Campout', 'troop_press' ), esc_html( trim( ( isset( $item['month_txt'] ) ? $item['month_txt'] : '' ) . ' ' . ( $item['camp_year'] ? $item['camp_year'] : '' ) ) ) );
		$row( __( 'Patrol (as typed)', 'troop_press' ), esc_html( $item['patrol'] ) );
		if ( $is_gm ) {
			$row( __( 'Patrol members (as entered)', 'troop_press' ), null === $item['members'] ? '' : esc_html( (string) $item['members'] ) );
			$row( __( 'Max on the form', 'troop_press' ), null === $item['max'] ? '' : esc_html( trp_exp_fmt( $item['max'] ) ) );
		}
	}
	$method = $item['method'];
	$pay    = esc_html( '' !== $method ? $method : __( 'Not given', 'troop_press' ) );
	if ( false !== stripos( $method, 'zelle' ) ) {
		$pay .= ' &rarr; ' . esc_html( $item['email'] );
	}
	$row( __( 'Pay by', 'troop_press' ), $pay );
	$row( __( 'Pay to', 'troop_press' ), esc_html( '' !== $item['pay_to'] ? $item['pay_to'] : '' ) );
	if ( $item['address'] && false === stripos( $method, 'zelle' ) ) {
		$row( __( 'Mail to', 'troop_press' ), implode( '<br>', array_map( 'esc_html', $item['address'] ) ) );
	}
	$row( __( 'Notes', 'troop_press' ), '' !== $item['notes'] ? nl2br( esc_html( $item['notes'] ) ) : '' );
	echo '</table>';

	// Line items and receipts.
	echo '<h3>' . esc_html__( 'Line items', 'troop_press' ) . '</h3>';
	echo '<table class="widefat striped trp-exp-lines"><thead><tr>';
	$cols = 'adult' === $item['kind'] ? array( __( 'Date', 'troop_press' ), __( 'Vendor', 'troop_press' ), __( 'Category', 'troop_press' ), __( 'Notes', 'troop_press' ), __( 'Amount', 'troop_press' ) ) : array( __( 'Category', 'troop_press' ), __( 'Amount', 'troop_press' ) );
	foreach ( $cols as $c ) {
		echo '<th scope="col"' . ( __( 'Amount', 'troop_press' ) === $c ? ' class="num"' : '' ) . '>' . esc_html( $c ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	$line_sum = 0.0;
	foreach ( $item['lines'] as $line ) {
		$line_sum += (float) $line['amount'];
		$cat       = $line['category'] . ( '' !== $line['other'] ? ' – ' . $line['other'] : '' );
		echo '<tr>';
		if ( 'adult' === $item['kind'] ) {
			echo '<td>' . esc_html( $line['date'] ? mysql2date( 'M j, Y', $line['date'] ) : '' ) . '</td><td>' . esc_html( $line['vendor'] ) . '</td><td>' . esc_html( $cat ) . '</td><td>' . nl2br( esc_html( $line['notes'] ) ) . '</td>';
		} else {
			echo '<td>' . esc_html( $cat ) . '</td>';
		}
		echo '<td class="num">' . esc_html( trp_exp_fmt( $line['amount'] ) ) . '</td></tr>';
		echo '<tr class="trp-exp-receipts"><td colspan="' . count( $cols ) . '">';
		if ( ! $line['files'] ) {
			echo '<span class="trp-exp-warn">' . esc_html__( 'No receipt uploaded', 'troop_press' ) . '</span>';
		}
		foreach ( $line['files'] as $file ) {
			$url = trp_exp_file_url( $file, $item['hash'] );
			if ( '' === $url ) {
				echo '<span class="trp-exp-file">' . esc_html( $file['name'] ) . '</span>';
			} elseif ( 0 === strpos( $file['type'], 'image/' ) ) {
				echo '<a class="trp-exp-thumb" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $file['name'] ) . '" loading="lazy"><span>' . esc_html( $file['name'] ) . '</span></a>';
			} else {
				echo '<a class="trp-exp-file" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-media-document" aria-hidden="true"></span> ' . esc_html( $file['name'] ) . '</a>';
			}
		}
		echo '</td></tr>';
	}
	echo '</tbody><tfoot><tr><th colspan="' . ( count( $cols ) - 1 ) . '">' . esc_html__( 'Total requested', 'troop_press' ) . '</th><th class="num">' . esc_html( trp_exp_fmt( $item['requested'] ) ) . '</th></tr></tfoot></table>';
	if ( 'adult' === $item['kind'] && null !== $item['requested'] && abs( $line_sum - (float) $item['requested'] ) >= 0.005 ) {
		/* translators: %s: amount */
		echo '<p class="trp-exp-warn">' . esc_html( sprintf( __( 'The line items add up to %s.', 'troop_press' ), trp_exp_fmt( $line_sum ) ) ) . '</p>';
	}
	if ( 'scout' === $item['kind'] && null !== $item['requested'] && null !== $item['lines'][0]['amount'] && abs( (float) $item['lines'][0]['amount'] - (float) $item['requested'] ) >= 0.005 ) {
		/* translators: 1: receipts total, 2: amount requested */
		echo '<p class="trp-exp-muted">' . esc_html( sprintf( __( 'Receipts total %1$s; the form capped the request at %2$s.', 'troop_press' ), trp_exp_fmt( $item['lines'][0]['amount'] ), trp_exp_fmt( $item['requested'] ) ) ) . '</p>';
	}
	echo '</div>'; // card.

	$dupes = trp_exp_possible_duplicates( $item );
	if ( $dupes ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Possible duplicate:', 'troop_press' ) . '</strong> ';
		$links = array();
		foreach ( $dupes as $did => $d ) {
			$links[] = '<a href="' . esc_url( trp_exp_url( array_merge( $f, array( 'id' => $did ) ) ) ) . '">#' . (int) $did . '</a> (' . esc_html( mysql2date( 'M j, Y', $d['date'] ) . ', ' . trp_exp_fmt( $d['requested'] ) . ', ' . $labels[ $d['status'] ] ) . ')';
		}
		echo implode( ', ', $links ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	echo '</div><div class="trp-exp-side">';

	// Review.
	$amount = null !== $item['approved'] && 'denied' !== $item['status'] ? $item['approved'] : $item['requested'];
	echo '<div class="trp-exp-card"><h2>' . esc_html__( 'Review', 'troop_press' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="trp-exp-review">';
	wp_nonce_field( 'trp_exp_save_' . $id );
	echo '<input type="hidden" name="action" value="trp_exp_save"><input type="hidden" name="id" value="' . (int) $id . '">';
	foreach ( $f as $k => $v ) {
		echo '<input type="hidden" name="ret[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '">';
	}
	echo '<fieldset class="trp-exp-statuses"><legend class="screen-reader-text">' . esc_html__( 'Status', 'troop_press' ) . '</legend>';
	foreach ( $labels as $k => $label ) {
		printf( '<label class="trp-exp-st is-%1$s"><input type="radio" name="status" value="%1$s"%2$s> %3$s</label>', esc_attr( $k ), checked( $k, $item['status'], false ), esc_html( $label ) );
	}
	echo '</fieldset>';
	printf(
		'<p><label for="trp-exp-amount"><strong>%s</strong></label><br>$<input type="text" inputmode="decimal" id="trp-exp-amount" name="amount" value="%s" class="small-text" style="width:7em" data-requested="%s"> <span class="trp-exp-muted">%s</span></p>',
		esc_html__( 'Amount approved', 'troop_press' ),
		esc_attr( null === $amount ? '' : number_format( (float) $amount, 2, '.', '' ) ),
		esc_attr( null === $item['requested'] ? '' : number_format( (float) $item['requested'], 2, '.', '' ) ),
		/* translators: %s: amount */
		esc_html( sprintf( __( 'requested %s', 'troop_press' ), trp_exp_fmt( $item['requested'] ) ) )
	);
	echo '<p class="description trp-exp-hint">' . esc_html__( 'Partial can be less or more than what was asked for.', 'troop_press' ) . '</p>';

	// Event: the ones around the time of the request.
	$t    = strtotime( $item['date'] );
	$from = gmdate( 'Y-m-d', $t - 400 * DAY_IN_SECONDS );
	$to   = gmdate( 'Y-m-d', $t + 400 * DAY_IN_SECONDS );
	echo '<p><label for="trp-exp-event"><strong>' . esc_html__( 'Event', 'troop_press' ) . '</strong></label><br><select id="trp-exp-event" name="event_id" style="max-width:100%"><option value="0">' . esc_html__( '— Not for an event —', 'troop_press' ) . '</option>';
	foreach ( array_reverse( $events, true ) as $eid => $e ) {
		if ( ( $e['start_date'] < $from || $e['start_date'] > $to ) && $eid !== $event ) {
			continue;
		}
		if ( 'troop_meeting' === $e['type'] && $eid !== $event ) {
			continue;
		}
		printf( '<option value="%d"%s>%s%s</option>', (int) $eid, selected( $eid, $event, false ), esc_html( trp_exp_event_label( $e ) ), $eid === $sug ? ' ' . esc_html__( '(suggested)', 'troop_press' ) : '' );
	}
	echo '</select>';
	if ( ! $item['event_id'] && $sug ) {
		echo '<br><span class="trp-exp-muted">' . esc_html__( 'Suggested from the request; saved when you save.', 'troop_press' ) . '</span>';
	}
	echo '</p>';

	if ( 'scout' === $item['kind'] ) {
		global $wpdb;
		$patrols = $wpdb->get_results( "SELECT id, name, is_active FROM {$wpdb->prefix}trp_patrols ORDER BY is_active DESC, name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<p><label for="trp-exp-patrol"><strong>' . esc_html__( 'Patrol', 'troop_press' ) . '</strong></label><br><select id="trp-exp-patrol" name="patrol_id"><option value="0">' . esc_html__( '— None —', 'troop_press' ) . '</option>';
		foreach ( $patrols as $p ) {
			printf( '<option value="%d"%s>%s%s</option>', (int) $p['id'], selected( (int) $p['id'], $patrol, false ), esc_html( $p['name'] ), $p['is_active'] ? '' : ' ' . esc_html__( '(inactive)', 'troop_press' ) );
		}
		echo '</select></p>';
	}

	echo '<div class="trp-exp-paid"><p><label for="trp-exp-paid-date"><strong>' . esc_html__( 'Paid on', 'troop_press' ) . '</strong></label><br><input type="date" id="trp-exp-paid-date" name="paid_date" value="' . esc_attr( $rev && $rev['paid_date'] ? $rev['paid_date'] : '' ) . '"></p>';
	echo '<p><label for="trp-exp-paid-ref"><strong>' . esc_html__( 'Check number / Zelle reference', 'troop_press' ) . '</strong></label><br><input type="text" id="trp-exp-paid-ref" name="paid_ref" maxlength="100" value="' . esc_attr( $rev ? (string) $rev['paid_ref'] : '' ) . '"></p></div>';
	echo '<p><label for="trp-exp-note"><strong>' . esc_html__( 'Note', 'troop_press' ) . '</strong></label><br><textarea id="trp-exp-note" name="note" rows="3" style="width:100%">' . esc_textarea( $rev ? (string) $rev['note'] : '' ) . '</textarea></p>';
	echo '<p>';
	submit_button( __( 'Save', 'troop_press' ), 'primary', 'save', false );
	echo ' ';
	submit_button( __( 'Save and next pending', 'troop_press' ), 'secondary', 'next', false );
	echo '</p>';
	if ( $rev && $rev['reviewed_at'] ) {
		/* translators: 1: name, 2: date */
		echo '<p class="trp-exp-muted">' . esc_html( sprintf( __( 'Last saved by %1$s, %2$s', 'troop_press' ), $rev['reviewed_by_name'] ? $rev['reviewed_by_name'] : __( 'someone', 'troop_press' ), mysql2date( 'M j, Y g:i a', $rev['reviewed_at'] ) ) ) . '</p>';
	}
	echo '</form></div>';

	// Grubmaster check.
	if ( $is_gm ) {
		trp_exp_render_grub_check( $item, $event, $patrol );
	}

	// Requestor totals.
	trp_exp_render_person_totals( $item, $f );

	echo '</div></div>'; // side, grid.
	?>
	<script>
	( function () {
		var form = document.querySelector( ".trp-exp-review" );
		if ( ! form ) { return; }
		var amount = document.getElementById( "trp-exp-amount" ), paid = form.querySelector( ".trp-exp-paid" );
		function sync( changed ) {
			var st = ( form.querySelector( 'input[name="status"]:checked' ) || {} ).value || "pending";
			paid.style.display = st === "paid" ? "" : "none";
			amount.disabled = st === "denied" || st === "pending";
			if ( changed && st === "approved" ) { amount.value = amount.getAttribute( "data-requested" ); }
			if ( changed && st === "paid" && ! document.getElementById( "trp-exp-paid-date" ).value ) {
				document.getElementById( "trp-exp-paid-date" ).value = <?php echo wp_json_encode( current_time( 'Y-m-d' ) ); ?>;
			}
		}
		form.querySelectorAll( 'input[name="status"]' ).forEach( function ( r ) { r.addEventListener( "change", function () { sync( true ); } ); } );
		amount.addEventListener( "input", function () {
			var req = parseFloat( amount.getAttribute( "data-requested" ) ), v = parseFloat( amount.value.replace( /[^0-9.]/g, "" ) );
			var st = form.querySelector( 'input[name="status"]:checked' );
			if ( st && st.value === "approved" && ! isNaN( v ) && Math.abs( v - req ) >= 0.005 ) {
				form.querySelector( 'input[name="status"][value="partial"]' ).checked = true;
			}
		} );
		sync( false );
	}() );
	</script>
	<?php
}

/**
 * Who from the patrol was at the campout, and the allowance that works out to.
 *
 * @param array $item      Item.
 * @param int   $event_id  Event (saved or suggested).
 * @param int   $patrol_id Patrol (saved or matched).
 */
function trp_exp_render_grub_check( $item, $event_id, $patrol_id ) {
	global $wpdb;
	$rate   = (float) trp_get_setting( 'expense_grub_rate' );
	$events = trp_exp_events();
	echo '<div class="trp-exp-card"><h2>' . esc_html__( 'Grubmaster check', 'troop_press' ) . '</h2>';
	if ( ! $patrol_id ) {
		/* translators: %s: patrol name as typed */
		echo '<p>' . esc_html( sprintf( __( 'No patrol matches "%s". Pick the patrol in the review and save to check attendance.', 'troop_press' ), $item['patrol'] ) ) . '</p></div>';
		return;
	}
	if ( ! $event_id || ! isset( $events[ $event_id ] ) ) {
		echo '<p>' . esc_html__( 'Pick the campout in the review and save to check attendance.', 'troop_press' ) . '</p></div>';
		return;
	}
	$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $patrol_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$a    = trp_exp_patrol_attendance( $patrol_id, $event_id );
	/* translators: 1: patrol, 2: event */
	echo '<p class="trp-exp-muted">' . esc_html( sprintf( __( '%1$s at %2$s', 'troop_press' ), $name, trp_exp_event_label( $events[ $event_id ] ) ) ) . '</p>';
	if ( ! $a['members'] ) {
		/* translators: %s: term */
		echo '<p>' . esc_html( sprintf( __( 'Nobody is in this patrol for %s on Patrol Assignments.', 'troop_press' ), $a['term'] ) ) . '</p></div>';
		return;
	}
	if ( ! $a['recorded'] ) {
		echo '<p>' . esc_html__( 'No attendance has been recorded for this event yet.', 'troop_press' ) . '</p>';
	}
	$present = count( $a['present'] );
	$cap     = $present * $rate;
	echo '<table class="trp-exp-facts">';
	/* translators: 1: present, 2: patrol members */
	echo '<tr><th scope="row">' . esc_html__( 'Present', 'troop_press' ) . '</th><td><strong>' . esc_html( sprintf( __( '%1$d of %2$d patrol members', 'troop_press' ), $present, $a['members'] ) ) . '</strong></td></tr>';
	if ( $a['day_only'] ) {
		echo '<tr><th scope="row">' . esc_html__( 'Day only', 'troop_press' ) . '</th><td>' . (int) count( $a['day_only'] ) . '</td></tr>';
	}
	echo '<tr><th scope="row">' . esc_html__( 'They entered', 'troop_press' ) . '</th><td>' . ( null === $item['members'] ? '—' : (int) $item['members'] ) . '</td></tr>';
	/* translators: 1: present, 2: rate */
	echo '<tr><th scope="row">' . esc_html__( 'Allowance', 'troop_press' ) . '</th><td><strong>' . esc_html( trp_exp_fmt( $cap ) ) . '</strong> <span class="trp-exp-muted">(' . esc_html( sprintf( __( '%1$d × %2$s', 'troop_press' ), $present, trp_exp_fmt( $rate ) ) ) . ')</span></td></tr>';
	$receipts = isset( $item['lines'][0] ) ? $item['lines'][0]['amount'] : null;
	echo '<tr><th scope="row">' . esc_html__( 'Receipts', 'troop_press' ) . '</th><td>' . esc_html( trp_exp_fmt( $receipts ) ) . '</td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Requested', 'troop_press' ) . '</th><td>' . esc_html( trp_exp_fmt( $item['requested'] ) ) . '</td></tr>';
	echo '</table>';
	if ( $a['recorded'] && null !== $item['requested'] ) {
		if ( (float) $item['requested'] > $cap + 0.004 ) {
			/* translators: %s: amount */
			echo '<p class="trp-exp-warn"><strong>' . esc_html( sprintf( __( '%s over the allowance.', 'troop_press' ), trp_exp_fmt( (float) $item['requested'] - $cap ) ) ) . '</strong></p>';
		} else {
			echo '<p class="trp-exp-ok">' . esc_html__( 'Within the allowance.', 'troop_press' ) . '</p>';
		}
	}
	if ( $a['present'] ) {
		echo '<details><summary>' . esc_html__( 'Who was there', 'troop_press' ) . '</summary><p>' . esc_html( implode( ', ', $a['present'] ) ) . ( $a['day_only'] ? '<br>' . esc_html__( 'Day only:', 'troop_press' ) . ' ' . esc_html( implode( ', ', $a['day_only'] ) ) : '' ) . '</p></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
	}
	echo '</div>';
}

/**
 * The requestor's totals: this calendar year and all time, and their requests.
 *
 * @param array $item Item.
 * @param array $f    Filters (for links).
 */
function trp_exp_render_person_totals( $item, $f ) {
	$key    = trp_exp_person_key( $item );
	$all    = trp_exp_person_totals();
	$mine   = isset( $all[ $key ] ) ? $all[ $key ] : null;
	$year   = (int) current_time( 'Y' );
	$labels = trp_exp_statuses();
	if ( ! $mine ) {
		return;
	}
	$blank = array(
		'count'     => 0,
		'requested' => 0.0,
		'approved'  => 0.0,
		'paid'      => 0.0,
		'pending'   => 0,
	);
	$cols  = array(
		/* translators: %d: year */
		sprintf( __( 'This year (%d)', 'troop_press' ), $year ) => isset( $mine['years'][ $year ] ) ? $mine['years'][ $year ] : $blank,
		__( 'All time', 'troop_press' ) => $mine['all'],
	);
	if ( $item['year'] !== $year ) {
		$cols = array_merge(
			/* translators: %d: year */
			array( sprintf( __( 'Year of this request (%d)', 'troop_press' ), $item['year'] ) => $mine['years'][ $item['year'] ] ),
			$cols
		);
	}
	echo '<div class="trp-exp-card"><h2>' . esc_html__( 'Requestor totals', 'troop_press' ) . '</h2>';
	echo '<p class="trp-exp-muted">' . esc_html( 0 === strpos( $key, 'r' ) ? __( 'Every request from their email addresses on the roster.', 'troop_press' ) : __( 'Every request from this email address.', 'troop_press' ) ) . '</p>';
	echo '<table class="widefat striped trp-exp-totals"><thead><tr><th></th>';
	foreach ( array_keys( $cols ) as $h ) {
		echo '<th scope="col" class="num">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	$rows = array(
		'count'     => __( 'Requests', 'troop_press' ),
		'requested' => __( 'Requested', 'troop_press' ),
		'approved'  => __( 'Approved', 'troop_press' ),
		'paid'      => __( 'Paid', 'troop_press' ),
		'pending'   => __( 'Pending', 'troop_press' ),
	);
	foreach ( $rows as $k => $label ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
		foreach ( $cols as $t ) {
			echo '<td class="num">' . esc_html( in_array( $k, array( 'count', 'pending' ), true ) ? (string) (int) $t[ $k ] : trp_exp_fmt( $t[ $k ] ) ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';

	// Their other requests.
	$others = array();
	foreach ( trp_exp_items() as $oid => $o ) {
		if ( $oid !== $item['id'] && trp_exp_person_key( $o ) === $key ) {
			$others[ $oid ] = $o;
		}
	}
	if ( $others ) {
		echo '<details style="margin-top:8px"><summary>' . esc_html( sprintf( /* translators: %d: number */ _n( '%d other request', '%d other requests', count( $others ), 'troop_press' ), count( $others ) ) ) . '</summary><ul class="trp-exp-others">';
		foreach ( $others as $oid => $o ) {
			echo '<li><a href="' . esc_url( trp_exp_url( array_merge( $f, array( 'id' => $oid ) ) ) ) . '">' . esc_html( mysql2date( 'M j, Y', $o['date'] ) ) . '</a> · ' . esc_html( trp_exp_fmt( $o['requested'] ) ) . ' · ' . esc_html( $labels[ $o['status'] ] ) . ' <span class="trp-exp-muted">' . esc_html( trp_exp_summary( $o ) ) . '</span></li>';
		}
		echo '</ul></details>';
	}
	echo '</div>';
}

function trp_exp_styles() {
	?>
	<style>
	.trp-exp-muted{color:#646970}
	.trp-exp-warn{color:#b32d2e}
	.trp-exp-ok{color:#00733d}
	.trp-exp-sums{font-size:14px;background:#fff;border:1px solid #c3c4c7;padding:8px 12px;clear:both}
	.trp-exp-filters{margin:8px 0;clear:both;padding-top:6px}
	.trp-exp-table .num,.trp-exp-lines .num,.trp-exp-totals .num{text-align:right}
	.trp-exp-table th.check-column,.trp-exp-table td.check-column{width:2.2em}
	.trp-exp-table th:nth-child(2){width:8em}.trp-exp-table th:nth-child(6),.trp-exp-table th:nth-child(7){width:7em}.trp-exp-table th:nth-child(8){width:6em}
	.trp-exp-kind{display:inline-block;font-size:11px;padding:0 6px;border-radius:3px;background:#f0f0f1;margin-right:4px}
	.trp-exp-kind.is-scout{background:#e7f2e7}.trp-exp-kind.is-adult{background:#e8eef8}
	.trp-exp-badge{display:inline-block;font-size:12px;line-height:1.6;padding:0 8px;border-radius:10px;background:#f0f0f1;vertical-align:middle;font-weight:400}
	.trp-exp-badge.is-pending{background:#fcf0c3}.trp-exp-badge.is-approved{background:#d1e7dd}.trp-exp-badge.is-partial{background:#dbe8f7}.trp-exp-badge.is-denied{background:#f8d7da}.trp-exp-badge.is-paid{background:#c3e6cb;font-weight:600}
	.trp-exp-grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:16px;align-items:start}
	@media (max-width:1100px){.trp-exp-grid{grid-template-columns:1fr}}
	.trp-exp-card{background:#fff;border:1px solid #c3c4c7;padding:4px 16px 14px;margin-bottom:16px}
	.trp-exp-card h2{font-size:15px}
	.trp-exp-facts{border-collapse:collapse}.trp-exp-facts th{text-align:left;font-weight:600;padding:3px 14px 3px 0;vertical-align:top;white-space:nowrap}.trp-exp-facts td{padding:3px 0}
	.trp-exp-receipts td{background:#fafafa}
	.trp-exp-thumb{display:inline-flex;flex-direction:column;align-items:center;margin:4px 10px 4px 0;text-decoration:none;max-width:200px;vertical-align:top}
	.trp-exp-thumb img{max-height:160px;max-width:200px;border:1px solid #dcdcde;background:#fff}
	.trp-exp-thumb span{font-size:11px;word-break:break-all}
	.trp-exp-file{display:inline-block;margin:4px 12px 4px 0}
	.trp-exp-statuses{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 8px}
	.trp-exp-st{border:1px solid #c3c4c7;border-radius:4px;padding:3px 8px;cursor:pointer}
	.trp-exp-st:has(input:checked){border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;background:#f0f6fc}
	.trp-exp-others{margin:6px 0 0 1em;list-style:disc}
	</style>
	<?php
}
