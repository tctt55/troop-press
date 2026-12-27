<?php
/**
 * One event's pages as tabs (0.5.0): Overview, Details, Registration, Roles,
 * Attendance, Expenses. Each tab shares the header from trp_ev_item_header().
 *
 *   Overview    admin.php?page=trp-events&action=view&id=N
 *   Details     admin.php?page=trp-events&action=edit&id=N&from=view (the edit form)
 *   Registration admin.php?page=trp-event-registration&event=N
 *   Roles       ...&action=view&id=N&tab=roles
 *   Attendance  ...&action=view&id=N&tab=attendance
 *   Expenses    ...&action=view&id=N&tab=expenses
 *
 * Money (Overview and Expenses) is read from the WooCommerce orders and the
 * expense reviews when the page is shown, not stored with the event.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registration is not used for meetings.
 *
 * @param array $event Event row.
 * @return bool
 */
function trp_ev_has_registration( $event ) {
	return ! in_array( $event['type'], array( 'troop_meeting', 'plc' ), true );
}

/**
 * How many were present (or day only).
 *
 * @param int $event_id Event.
 * @return int
 */
function trp_ev_attended_count( $event_id ) {
	global $wpdb;
	$in = "'" . implode( "','", array_map( 'esc_sql', trp_attendance_attended() ) ) . "'";
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . " WHERE event_id = %d AND status IN ({$in})", $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * The tabs this person can open for an event.
 *
 * @param array $event Event row.
 * @return array[] tab => { label, url }
 */
function trp_ev_tabs( $event ) {
	$id   = (int) $event['id'];
	$view = function ( $tab ) use ( $id ) {
		return trp_admin_url( 'events', array_filter( array( 'action' => 'view', 'id' => $id, 'tab' => $tab ) ) );
	};
	$tabs = array(
		'overview' => array(
			'label' => __( 'Overview', 'troop_press' ),
			'url'   => $view( '' ),
		),
	);
	if ( trp_can( 'events', 'edit' ) ) {
		$tabs['details'] = array(
			'label' => __( 'Details', 'troop_press' ),
			'url'   => trp_admin_url( 'events', array( 'action' => 'edit', 'id' => $id, 'from' => 'view' ) ),
		);
	}
	if ( trp_ev_has_registration( $event ) && trp_can( 'registrations', 'view' ) && function_exists( 'trp_reg_admin_url' ) ) {
		$n                    = trp_reg_count( $id );
		$tabs['registration'] = array(
			'label' => __( 'Registration', 'troop_press' ) . ( $n ? ' (' . $n . ')' : '' ),
			'url'   => trp_reg_admin_url( $id ),
		);
	}
	$tabs['roles'] = array(
		'label' => __( 'Roles', 'troop_press' ),
		'url'   => $view( 'roles' ),
	);
	$n                  = trp_ev_attended_count( $id );
	$tabs['attendance'] = array(
		'label' => __( 'Attendance', 'troop_press' ) . ( $n ? ' (' . $n . ')' : '' ),
		'url'   => $view( 'attendance' ),
	);
	if ( trp_can( 'expenses', 'view' ) ) {
		$tabs['expenses'] = array(
			'label' => __( 'Expenses', 'troop_press' ),
			'url'   => $view( 'expenses' ),
		);
	}
	return apply_filters( 'trp_event_tabs', $tabs, $event );
}

/**
 * The tab asked for on the event page (Overview when unknown).
 *
 * @param array $event Event row.
 * @return string
 */
function trp_ev_current_tab( $event ) {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['dk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = 'attendance'; // Doubleknot review.
	}
	return isset( trp_ev_tabs( $event )[ $tab ] ) && ! in_array( $tab, array( 'details', 'registration' ), true ) ? $tab : 'overview';
}

/**
 * The event's header: back link, title, Copy / View on site, notices and tabs.
 * Also the 'item_header' of the events entity (the Details tab).
 *
 * @param int    $id      Event.
 * @param string $current Current tab.
 */
function trp_ev_item_header( $id, $current ) {
	$event = trp_event_get( $id );
	if ( ! $event ) {
		return;
	}
	trp_ev_styles();
	?>
	<p class="trp-ev-back"><a href="<?php echo esc_url( trp_admin_url( 'events' ) ); ?>"><?php esc_html_e( '← Events', 'troop_press' ); ?></a></p>
	<h1 class="wp-heading-inline"><?php echo esc_html( $event['title'] ); ?></h1>
	<?php if ( trp_can( 'events', 'edit' ) ) : ?>
		<a href="<?php echo esc_url( trp_ev_copy_url( $id ) ); ?>" class="page-title-action"><?php esc_html_e( 'Copy', 'troop_press' ); ?></a>
	<?php endif; ?>
	<?php $site_url = trp_campouts_event_page_url( $id ); ?>
	<?php if ( $site_url ) : ?>
		<a href="<?php echo esc_url( $site_url ); ?>" class="page-title-action"><?php esc_html_e( 'View on site', 'troop_press' ); ?></a>
	<?php endif; ?>
	<span class="trp-ev-sub-head"><?php echo esc_html( trp_event_date_range( $event['start_date'], $event['end_date'] ) ); ?></span>
	<hr class="wp-header-end">
	<nav class="nav-tab-wrapper trp-ev-tabs" aria-label="<?php esc_attr_e( 'Event pages', 'troop_press' ); ?>">
		<?php foreach ( trp_ev_tabs( $event ) as $tab => $t ) : ?>
			<a href="<?php echo esc_url( $t['url'] ); ?>" class="nav-tab<?php echo $tab === $current ? ' nav-tab-active' : ''; ?>"<?php echo $tab === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $t['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
	trp_admin_render_notices();
}

/**
 * Keep TroopPress > Events highlighted on the Registration tab (a page that is not in the menu).
 *
 * @param string $parent_file Parent menu slug.
 * @return string
 */
function trp_ev_tabs_parent_file( $parent_file ) {
	global $submenu_file, $plugin_page;
	if ( 'trp-event-registration' === $plugin_page ) {
		$submenu_file = 'trp-events'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_ev_tabs_parent_file' );

/* ----- Money ----- */

/**
 * The card fee for one order (Settings > Registration > Card fees). None for
 * check, bank transfer, cash and free orders.
 *
 * @param WC_Order $order Order.
 * @return float
 */
function trp_ev_card_fee( $order ) {
	$total = (float) $order->get_total();
	if ( $total <= 0 || in_array( (string) $order->get_payment_method(), apply_filters( 'trp_no_card_fee_methods', array( '', 'cheque', 'bacs', 'cod' ) ), true ) ) {
		return 0.0;
	}
	return round( (float) trp_get_setting( 'card_fee_fixed' ) + $total * (float) trp_get_setting( 'card_fee_percent' ) / 100, 2 );
}

/**
 * Registration money for an event, from its orders.
 *
 * @param int $event_id Event.
 * @return array { gross, refunded, fees, net, grub, orders, people }
 */
function trp_ev_money( $event_id ) {
	global $wpdb;
	$out = array(
		'gross'    => 0.0,
		'refunded' => 0.0,
		'fees'     => 0.0,
		'net'      => 0.0,
		'grub'     => 0.0,
		'orders'   => 0,
		'people'   => 0,
	);
	if ( ! function_exists( 'wc_get_order' ) || ! function_exists( 'trp_reg_people_table' ) ) {
		return $out;
	}
	$lines = $wpdb->get_results( $wpdb->prepare( 'SELECT order_id, order_item_id, status FROM ' . trp_reg_people_table() . ' WHERE event_id = %d', $event_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$by    = array();
	foreach ( $lines as $l ) {
		$by[ (int) $l['order_id'] ][ (int) $l['order_item_id'] ] = $l['status'];
	}
	$reg = trp_reg_get( $event_id );
	foreach ( $by as $order_id => $items ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			continue;
		}
		$order_total = (float) $order->get_total();
		$fee         = trp_ev_card_fee( $order );
		$counted     = false;
		foreach ( $items as $item_id => $status ) {
			$item = $order->get_item( $item_id );
			if ( ! $item ) {
				continue;
			}
			$paid     = (float) $item->get_total() + (float) $item->get_total_tax();
			$refunded = (float) $order->get_total_refunded_for_item( $item_id );
			$out['gross']    += $paid;
			$out['refunded'] += $refunded;
			// The order's fee, shared by price (it is not given back on a refund).
			if ( $fee && $order_total > 0 ) {
				$out['fees'] += $fee * $paid / $order_total;
			}
			if ( 'registered' === $status ) {
				++$out['people'];
				$r = $item->get_meta( '_trp_reg', true );
				if ( is_array( $r ) && trp_reg_charges_grub( $reg ) ) {
					$out['grub'] += min( $paid, (float) trp_reg_grub_for( $reg, $r['who'] ?? 'youth', $r['own_food'] ?? '' ) );
				}
			}
			$counted = true;
		}
		if ( $counted ) {
			++$out['orders'];
		}
	}
	foreach ( array( 'gross', 'refunded', 'fees', 'grub' ) as $k ) {
		$out[ $k ] = round( $out[ $k ], 2 );
	}
	$out['net'] = round( $out['gross'] - $out['refunded'] - $out['fees'], 2 );
	return $out;
}

/**
 * Does an expense line look like food?
 *
 * @param array $item Expense item.
 * @param array $line One of its lines.
 * @return bool
 */
function trp_ev_is_grub_line( $item, $line ) {
	$text = $line['category'] . ' ' . $line['other'] . ( 'scout' === $item['kind'] ? ' ' . $item['type'] : '' );
	return (bool) preg_match( '/grub|food|grocer/i', $text );
}

/**
 * Expense requests linked to the event (on the Expenses review), with totals.
 *
 * @param int $event_id Event.
 * @return array { items, requested, approved, pending, grub }
 */
function trp_ev_expenses( $event_id ) {
	$out = array(
		'items'     => array(),
		'requested' => 0.0,
		'approved'  => 0.0,
		'pending'   => 0.0,
		'grub'      => 0.0,
		'n_approved' => 0,
	);
	if ( ! function_exists( 'trp_exp_items' ) ) {
		return $out;
	}
	foreach ( trp_exp_items() as $item ) {
		if ( (int) $item['event_id'] !== (int) $event_id ) {
			continue;
		}
		$out['items'][]    = $item;
		$out['requested'] += (float) $item['requested'];
		if ( 'pending' === $item['status'] ) {
			$out['pending'] += (float) $item['requested'];
		} elseif ( null !== $item['approved'] && 'denied' !== $item['status'] ) {
			$out['approved'] += (float) $item['approved'];
			++$out['n_approved'];
		}
		if ( 'denied' === $item['status'] ) {
			continue;
		}
		// Food: approved amount, shared over the lines when only some are food.
		$all  = 0.0;
		$food = 0.0;
		foreach ( $item['lines'] as $line ) {
			$all += (float) $line['amount'];
			if ( trp_ev_is_grub_line( $item, $line ) ) {
				$food += (float) $line['amount'];
			}
		}
		if ( $food > 0 ) {
			$amount       = null !== $item['approved'] ? (float) $item['approved'] : (float) $item['requested'];
			$out['grub'] += $all > 0 ? $amount * $food / $all : $food;
		}
	}
	foreach ( array( 'requested', 'approved', 'pending', 'grub' ) as $k ) {
		$out[ $k ] = round( $out[ $k ], 2 );
	}
	return $out;
}

/**
 * Money in, money out: the Overview's numbers and the Expenses tab's summary.
 *
 * @param array $event Event row.
 */
function trp_ev_money_summary( $event ) {
	$show_in  = trp_ev_has_registration( $event ) && trp_can( 'registrations', 'view' );
	$show_out = trp_can( 'expenses', 'view' );
	if ( ! $show_in && ! $show_out ) {
		return;
	}
	$in  = $show_in ? trp_ev_money( (int) $event['id'] ) : null;
	$out = $show_out ? trp_ev_expenses( (int) $event['id'] ) : null;
	if ( $in && ! $in['orders'] && $out && ! $out['items'] ) {
		return; // Nothing yet.
	}
	$fmt = function ( $n ) {
		return trp_exp_fmt( $n );
	};
	?>
	<table class="widefat trp-ev-money">
		<tbody>
			<?php if ( $in ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Registrations paid', 'troop_press' ); ?></th>
					<td><?php echo esc_html( $fmt( $in['gross'] ) ); ?>
						<span class="trp-ev-muted">
							<?php
							/* translators: 1: orders, 2: people */
							echo esc_html( sprintf( __( '%1$d orders, %2$d people registered', 'troop_press' ), $in['orders'], $in['people'] ) );
							?>
						</span></td>
				</tr>
				<?php if ( $in['refunded'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Refunded', 'troop_press' ); ?></th><td>−<?php echo esc_html( $fmt( $in['refunded'] ) ); ?></td></tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Card fees', 'troop_press' ); ?></th>
					<td>−<?php echo esc_html( $fmt( $in['fees'] ) ); ?>
						<span class="trp-ev-muted">
							<?php
							/* translators: 1: per transaction, 2: percent */
							echo esc_html( sprintf( __( '$%1$s + %2$s%% per card order', 'troop_press' ), number_format( (float) trp_get_setting( 'card_fee_fixed' ), 2 ), (float) trp_get_setting( 'card_fee_percent' ) ) );
							?>
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								· <a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#registration' ) ); ?>"><?php esc_html_e( 'Change', 'troop_press' ); ?></a>
							<?php endif; ?>
						</span></td>
				</tr>
				<tr class="trp-ev-money-total"><th scope="row"><?php esc_html_e( 'Net income', 'troop_press' ); ?></th><td><?php echo esc_html( $fmt( $in['net'] ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( $out ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Expenses', 'troop_press' ); ?></th>
					<td>−<?php echo esc_html( $fmt( $out['approved'] ) ); ?>
						<span class="trp-ev-muted">
							<?php
							/* translators: %d: number of requests */
							echo esc_html( sprintf( _n( '%d request approved or paid', '%d requests approved or paid', $out['n_approved'], 'troop_press' ), $out['n_approved'] ) );
							if ( $out['pending'] ) {
								/* translators: %s: amount */
								echo esc_html( ' · ' . sprintf( __( '%s still pending', 'troop_press' ), $fmt( $out['pending'] ) ) );
							}
							?>
						</span></td>
				</tr>
			<?php endif; ?>
			<?php if ( $in && $out ) : ?>
				<tr class="trp-ev-money-total"><th scope="row"><?php esc_html_e( 'Balance', 'troop_press' ); ?></th><td><?php echo esc_html( $fmt( $in['net'] - $out['approved'] ) ); ?>
					<?php if ( $out['pending'] ) : ?>
						<span class="trp-ev-muted">
							<?php
							/* translators: %s: amount */
							echo esc_html( sprintf( __( '%s if the pending requests are approved', 'troop_press' ), $fmt( $in['net'] - $out['approved'] - $out['pending'] ) ) );
							?>
						</span>
					<?php endif; ?>
				</td></tr>
			<?php endif; ?>
			<?php if ( $in && $out && ( $in['grub'] || $out['grub'] ) ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Grub', 'troop_press' ); ?></th>
					<td>
						<?php
						/* translators: 1: grub collected, 2: food receipts */
						echo esc_html( sprintf( __( '%1$s collected · %2$s in food receipts', 'troop_press' ), $fmt( $in['grub'] ), $fmt( $out['grub'] ) ) );
						?>
						<span class="trp-ev-muted"><?php esc_html_e( '(collected: at today\'s grub prices)', 'troop_press' ); ?></span>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
	</table>
	<?php
}

/* ----- Tabs ----- */

/**
 * Overview: what, when, where, registration, and the headline numbers.
 *
 * @param array $event Event row.
 */
function trp_ev_render_overview( $event ) {
	$id     = (int) $event['id'];
	$states = trp_event_attendance_states();
	?>
	<div class="trp-ev-cards">
		<div class="trp-ev-card">
			<span class="trp-ev-card-n"><?php echo (int) ( trp_ev_has_registration( $event ) && function_exists( 'trp_reg_count' ) ? trp_reg_count( $id ) : 0 ); ?></span>
			<span><?php esc_html_e( 'Registered', 'troop_press' ); ?></span>
		</div>
		<div class="trp-ev-card">
			<span class="trp-ev-card-n"><?php echo (int) trp_ev_attended_count( $id ); ?></span>
			<span><?php esc_html_e( 'Present', 'troop_press' ); ?> · <?php echo esc_html( $states[ $event['attendance_status'] ] ?? $event['attendance_status'] ); ?></span>
		</div>
		<?php
		$roles = function_exists( 'trp_er_assignments' ) ? count( trp_er_assignments( $id ) ) : 0;
		?>
		<div class="trp-ev-card">
			<span class="trp-ev-card-n"><?php echo (int) $roles; ?></span>
			<span><?php esc_html_e( 'Roles filled', 'troop_press' ); ?></span>
		</div>
	</div>
	<?php
	trp_ev_money_summary( $event );
}

/**
 * Expenses: the requests linked to this event, and money in vs out.
 *
 * @param array $event Event row.
 */
function trp_ev_render_expenses_tab( $event ) {
	$id  = (int) $event['id'];
	$out = trp_ev_expenses( $id );
	trp_ev_money_summary( $event );
	?>
	<h2><?php esc_html_e( 'Expense requests', 'troop_press' ); ?></h2>
	<?php if ( ! $out['items'] ) : ?>
		<p class="trp-ev-muted"><?php esc_html_e( 'No expense requests are linked to this event. Link one by choosing this event when you review it under Expenses.', 'troop_press' ); ?></p>
	<?php else : ?>
		<table class="widefat striped trp-ev-exp">
			<thead><tr>
				<th><?php esc_html_e( 'Date', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'From', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'For', 'troop_press' ); ?></th>
				<th class="num"><?php esc_html_e( 'Requested', 'troop_press' ); ?></th>
				<th class="num"><?php esc_html_e( 'Approved', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $out['items'] as $item ) : ?>
				<tr>
					<td><?php echo esc_html( date_i18n( 'M j, Y', strtotime( $item['date'] ) ) ); ?></td>
					<td><a href="<?php echo esc_url( trp_exp_url( array( 'id' => (int) $item['id'] ) ) ); ?>"><?php echo esc_html( '' !== $item['name'] ? $item['name'] : '#' . (int) $item['id'] ); ?></a></td>
					<td><?php echo esc_html( trp_exp_summary( $item ) ); ?></td>
					<td class="num"><?php echo esc_html( trp_exp_fmt( $item['requested'] ) ); ?></td>
					<td class="num"><?php echo esc_html( trp_exp_fmt( $item['approved'] ) ); ?></td>
					<td><?php echo trp_exp_badge( $item['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trp_exp_badge(). ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
			<tfoot><tr>
				<th colspan="3"><?php esc_html_e( 'Total', 'troop_press' ); ?></th>
				<th class="num"><?php echo esc_html( trp_exp_fmt( $out['requested'] ) ); ?></th>
				<th class="num"><?php echo esc_html( trp_exp_fmt( $out['approved'] ) ); ?></th>
				<th></th>
			</tr></tfoot>
		</table>
	<?php endif; ?>
	<p><a class="button" href="<?php echo esc_url( trp_exp_url( array( 'event' => $id ) ) ); ?>"><?php esc_html_e( 'Open in Expenses', 'troop_press' ); ?></a></p>
	<?php
	trp_exp_styles();
}
