<?php
/**
 * Troop dues (0.4.54): who has paid the troop's yearly dues, from the WS Form
 * "Renewing Scout Dues" form and its WooCommerce orders.
 *
 *   trp_dues            One row per renewal submission: which scout it is
 *                       (roster_id) and its dues year. The typed name, grade,
 *                       Scout / Eagle rate and the order are read from WS Form
 *                       and WooCommerce when shown, not copied here.
 *                       school_done (1.48.0): whether its school has been
 *                       used for the scout (includes/schools.php).
 *   trp_dues_overrides  A scout marked for a dues year by a leader:
 *                       scholarship, paid another way, or aging out.
 *
 * Dues years run June 1 to May 31 and are called "2026-27". A renewal sent in
 * that window counts for that year, and a scout who joined in that window is
 * covered by their first registration.
 *
 * Payment: a submission counts only when its WooCommerce order line (order
 * item meta _wsf_submit_id) is on a paid order (processing or completed).
 * Pending and on-hold orders show as "payment not finished"; failed, cancelled
 * and refunded ones are ignored.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_dues_table( $which = '' ) {
	global $wpdb;
	return $wpdb->prefix . ( 'overrides' === $which ? 'trp_dues_overrides' : 'trp_dues' );
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_dues_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_dues_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  wsf_submit_id bigint(20) unsigned NOT NULL,
  wsf_form_id bigint(20) unsigned NOT NULL DEFAULT 0,
  dues_year varchar(7) NOT NULL DEFAULT '',
  roster_id bigint(20) unsigned DEFAULT NULL,
  matched varchar(10) NOT NULL DEFAULT '',
  matched_by bigint(20) unsigned DEFAULT NULL,
  matched_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  school_done varchar(10) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY wsf_submit_id (wsf_submit_id),
  KEY roster_id (roster_id),
  KEY dues_year (dues_year)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_dues_table( 'overrides' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned NOT NULL,
  dues_year varchar(7) NOT NULL DEFAULT '',
  kind varchar(20) NOT NULL DEFAULT '',
  note varchar(255) DEFAULT NULL,
  set_by bigint(20) unsigned DEFAULT NULL,
  set_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY roster_year (roster_id,dues_year)
) {$charset};"
	);
}

/**
 * A cache for this page load (cleared when links or marks change).
 *
 * @param string $name Which cache.
 * @return array Reference.
 */
function &trp_dues_cache( $name ) {
	if ( ! isset( $GLOBALS['trp_dues_cache'][ $name ] ) ) {
		$GLOBALS['trp_dues_cache'][ $name ] = array();
	}
	return $GLOBALS['trp_dues_cache'][ $name ];
}

/** Forget cached statuses and orders (after a change, or when an order's status changes). */
function trp_dues_flush() {
	unset( $GLOBALS['trp_dues_cache'] );
}

/* ----- Dues years ----- */

/** The month dues years start (June). */
function trp_dues_start_month() {
	return max( 1, min( 12, (int) apply_filters( 'trp_dues_year_start_month', 6 ) ) );
}

/**
 * The dues year a day falls in.
 *
 * @param string $date Y-m-d….
 * @return string e.g. "2026-27".
 */
function trp_dues_year_of( $date ) {
	$y     = (int) substr( (string) $date, 0, 4 );
	$m     = (int) substr( (string) $date, 5, 2 );
	$first = $m >= trp_dues_start_month() ? $y : $y - 1;
	return sprintf( '%d-%02d', $first, ( $first + 1 ) % 100 );
}

/** @return string This dues year. */
function trp_dues_year_current() {
	return trp_dues_year_of( current_time( 'Y-m-d' ) );
}

/**
 * First and last day of a dues year.
 *
 * @param string $year e.g. "2026-27".
 * @return string[] array( Y-m-d, Y-m-d )
 */
function trp_dues_year_bounds( $year ) {
	$first = (int) substr( (string) $year, 0, 4 );
	$start = sprintf( '%04d-%02d-01', $first, trp_dues_start_month() );
	$end   = gmdate( 'Y-m-d', strtotime( $start . ' +1 year -1 day UTC' ) );
	return array( $start, $end );
}

/** "2026-27 dues". */
function trp_dues_year_label( $year = '' ) {
	/* translators: %s: dues year, e.g. 2026-27 */
	return sprintf( __( '%s dues', 'troop_press' ), '' !== $year ? $year : trp_dues_year_current() );
}

/**
 * Renewals have opened for a dues year (September 1 of its first year), so a
 * scout with nothing yet shows as Not paid. Before then the roster list shows a dash.
 *
 * @param string $year Dues year.
 * @return bool
 */
function trp_dues_season_open( $year ) {
	$md = (string) apply_filters( 'trp_dues_open_month_day', '09-01' );
	return current_time( 'Y-m-d' ) >= substr( (string) $year, 0, 4 ) . '-' . $md;
}

/* ----- WS Form ----- */

/** @return int[] The renewal form IDs (Settings > New Scouts). */
function trp_dues_forms() {
	$ids = array_filter( array_map( 'absint', explode( ',', (string) trp_get_setting( 'dues_forms' ) ) ) );
	return array_values( array_unique( $ids ) );
}

/**
 * Which field holds what on the renewal form ("Renewing Scout Dues (Integrated)").
 *
 * @return array key => field ID
 */
function trp_dues_fields() {
	return apply_filters(
		'trp_dues_fields',
		array(
			'name'         => 995,
			'type'         => 997,
			'grade'        => 1001,
			'school'       => 999, // 0.4.58: schools from renewals.
			'school_other' => 1020,
		)
	);
}

/** @return bool WS Form's submission tables are here. */
function trp_dues_wsf_available() {
	return (bool) apply_filters( 'trp_dues_wsf_available', function_exists( 'trp_ns_wsf_available' ) && trp_ns_wsf_available() );
}

/**
 * What was typed on some submissions: name, grade, Scout / Eagle rate, and the date sent.
 *
 * @param int[] $sids Submission IDs.
 * @return array sid => { name, grade, type (scout|eagle|''), type_label, date (local Y-m-d H:i:s) }
 */
function trp_dues_values( $sids ) {
	global $wpdb;
	$cache = &trp_dues_cache( 'values' );
	$sids = array_values( array_unique( array_filter( array_map( 'intval', (array) $sids ) ) ) );
	$need = array_values( array_diff( $sids, array_keys( $cache ) ) );
	if ( $need && trp_dues_wsf_available() ) {
		$fields = trp_dues_fields();
		$keys   = array();
		foreach ( $fields as $f ) {
			$keys[] = "'field_" . (int) $f . "'";
		}
		foreach ( array_chunk( $need, 300 ) as $chunk ) {
			$in = implode( ',', $chunk );
			foreach ( $chunk as $sid ) {
				$cache[ $sid ] = array(
					'name'       => '',
					'grade'      => null,
					'type'       => '',
					'type_label' => '',
					'date'       => '',
					'school'       => '',
					'school_other' => '',
				);
			}
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
			foreach ( (array) $wpdb->get_results( "SELECT id, date_added FROM {$wpdb->prefix}wsf_submit WHERE id IN ({$in})", ARRAY_A ) as $s ) {
				$cache[ (int) $s['id'] ]['date'] = get_date_from_gmt( $s['date_added'] );
			}
			$rows = $wpdb->get_results( "SELECT parent_id, meta_key, meta_value FROM {$wpdb->prefix}wsf_submit_meta WHERE parent_id IN ({$in}) AND meta_key IN (" . implode( ',', $keys ) . ')', ARRAY_A );
			// phpcs:enable
			foreach ( (array) $rows as $m ) {
				$sid  = (int) $m['parent_id'];
				$fid  = (int) substr( $m['meta_key'], 6 );
				$text = trp_ns_text( $m['meta_value'] );
				if ( $fid === (int) $fields['name'] ) {
					$cache[ $sid ]['name'] = trim( preg_replace( '/\s+/', ' ', $text ) );
				} elseif ( $fid === (int) $fields['grade'] ) {
					$g                      = (int) $text;
					$cache[ $sid ]['grade'] = $g >= 1 && $g <= 12 ? $g : null;
				} elseif ( $fid === (int) $fields['type'] ) {
					$cache[ $sid ]['type_label'] = $text;
					$cache[ $sid ]['type']       = '' === $text ? '' : ( false !== stripos( $text, 'eagle' ) ? 'eagle' : 'scout' );
				} elseif ( isset( $fields['school'] ) && $fid === (int) $fields['school'] ) {
					$cache[ $sid ]['school'] = trim( preg_replace( '/\s+/', ' ', $text ) );
				} elseif ( isset( $fields['school_other'] ) && $fid === (int) $fields['school_other'] ) {
					$cache[ $sid ]['school_other'] = trim( preg_replace( '/\s+/', ' ', $text ) );
				}
			}
		}
	}
	return array_intersect_key( $cache, array_flip( $sids ) );
}

/* ----- WooCommerce ----- */

/**
 * Where an order's state sits: paid, pending (not finished), or failed (ignored).
 *
 * @param string $status WooCommerce status without "wc-".
 * @return string paid|pending|failed
 */
function trp_dues_order_state( $status ) {
	$paid = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
	if ( in_array( $status, $paid, true ) ) {
		return 'paid';
	}
	return in_array( $status, array( 'pending', 'on-hold', 'checkout-draft' ), true ) ? 'pending' : 'failed';
}

/**
 * The WooCommerce order for each submission: found by the order line that
 * carries the submission ID, else the order ID WS Form saved on the submission.
 * When a submission is on more than one order, the paid one wins.
 *
 * @param int[] $sids Submission IDs.
 * @return array sid => { order_id, status, state (paid|pending|failed|none), total (float|null), date (Y-m-d) }
 */
function trp_dues_orders( $sids ) {
	global $wpdb;
	$cache = &trp_dues_cache( 'orders' );
	$sids = array_values( array_unique( array_filter( array_map( 'intval', (array) $sids ) ) ) );
	$need = array_values( array_diff( $sids, array_keys( $cache ) ) );
	if ( $need ) {
		$found = array(); // sid => [ [ order_id, item_id ] ].
		foreach ( array_chunk( $need, 300 ) as $chunk ) {
			$in = "'" . implode( "','", $chunk ) . "'";
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
			$items = $wpdb->get_results(
				"SELECT im.meta_value AS sid, oi.order_id, oi.order_item_id
				FROM {$wpdb->prefix}woocommerce_order_itemmeta im
				JOIN {$wpdb->prefix}woocommerce_order_items oi ON oi.order_item_id = im.order_item_id
				WHERE im.meta_key IN ('_wsf_submit_id', 'wsf_submit_id') AND im.meta_value IN ({$in})",
				ARRAY_A
			);
			foreach ( (array) $items as $it ) {
				$found[ (int) $it['sid'] ][] = array( (int) $it['order_id'], (int) $it['order_item_id'] );
			}
			if ( trp_dues_wsf_available() ) {
				$ids  = implode( ',', $chunk );
				$meta = $wpdb->get_results( "SELECT parent_id, meta_value FROM {$wpdb->prefix}wsf_submit_meta WHERE parent_id IN ({$ids}) AND meta_key = 'woocommerce_order_id'", ARRAY_A );
				foreach ( (array) $meta as $m ) {
					$oid = (int) trp_ns_text( $m['meta_value'] );
					if ( $oid && empty( $found[ (int) $m['parent_id'] ] ) ) {
						$found[ (int) $m['parent_id'] ][] = array( $oid, 0 );
					}
				}
			}
			// phpcs:enable
		}
		// Line totals.
		$item_ids = array();
		foreach ( $found as $list ) {
			foreach ( $list as $f ) {
				if ( $f[1] ) {
					$item_ids[] = $f[1];
				}
			}
		}
		$totals = array();
		foreach ( array_chunk( $item_ids, 300 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
			foreach ( (array) $wpdb->get_results( "SELECT order_item_id, meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = '_line_total' AND order_item_id IN (" . implode( ',', $chunk ) . ')', ARRAY_A ) as $t ) {
				$totals[ (int) $t['order_item_id'] ] = (float) $t['meta_value'];
			}
		}
		$rank = array(
			'paid'    => 3,
			'pending' => 2,
			'failed'  => 1,
			'none'    => 0,
		);
		foreach ( $need as $sid ) {
			$best = array(
				'order_id' => 0,
				'status'   => '',
				'state'    => 'none',
				'total'    => null,
				'paid_on'  => '',
			);
			foreach ( isset( $found[ $sid ] ) ? $found[ $sid ] : array() as $f ) {
				$o = trp_dues_order_info( $f[0] );
				if ( ! $o ) {
					continue;
				}
				if ( $rank[ $o['state'] ] > $rank[ $best['state'] ] ) {
					$best = array(
						'order_id' => $f[0],
						'status'   => $o['status'],
						'state'    => $o['state'],
						'total'    => $f[1] && isset( $totals[ $f[1] ] ) ? $totals[ $f[1] ] : null,
						'paid_on'  => $o['date'],
					);
				}
			}
			$cache[ $sid ] = $best;
		}
	}
	return array_intersect_key( $cache, array_flip( $sids ) );
}

/**
 * One order's status and when it was paid (or made).
 *
 * @param int $order_id Order.
 * @return array|null { status, state, date }
 */
function trp_dues_order_info( $order_id ) {
	$cache = &trp_dues_cache( 'order_info' );
	$order_id = (int) $order_id;
	if ( ! array_key_exists( $order_id, $cache ) ) {
		$cache[ $order_id ] = null;
		$order              = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( $order && is_a( $order, 'WC_Order' ) ) {
			$status = (string) $order->get_status();
			$when   = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
			$cache[ $order_id ] = array(
				'status' => $status,
				'state'  => trp_dues_order_state( $status ),
				'date'   => $when ? $when->date_i18n( 'Y-m-d' ) : '',
			);
		}
	}
	return $cache[ $order_id ];
}

/**
 * Link to an order in WooCommerce, for people who can edit orders.
 *
 * @param int $order_id Order.
 * @return string URL or ''.
 */
function trp_dues_order_url( $order_id ) {
	if ( ! $order_id || ! current_user_can( 'edit_shop_orders' ) || ! function_exists( 'wc_get_order' ) ) {
		return '';
	}
	$order = wc_get_order( $order_id );
	return $order && method_exists( $order, 'get_edit_order_url' ) ? (string) $order->get_edit_order_url() : '';
}

/* ----- Matching names ----- */

/** Letters only, lower case. */
function trp_dues_key( $s ) {
	return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
}

/**
 * A typed name in parts: possible first names (the first word, and any
 * nickname in brackets or quotes) and the other words, without suffixes.
 *
 * @param string $typed Name as typed.
 * @return array { firsts: string[], rest: string[] } as keys.
 */
function trp_dues_name_parts( $typed ) {
	$t     = remove_accents( (string) $typed );
	$nicks = array();
	if ( preg_match_all( '/\(([^)]*)\)|"([^"]*)"|“([^”]*)”/u', $t, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $g ) {
			$nick = trim( implode( '', array_slice( $g, 1 ) ) );
			if ( '' !== trp_dues_key( $nick ) ) {
				$nicks[] = trp_dues_key( $nick );
			}
		}
	}
	$t     = preg_replace( '/\([^)]*\)|"[^"]*"|“[^”]*”/u', ' ', $t );
	$t     = str_replace( array( ',', '.' ), ' ', $t );
	$words = array();
	foreach ( preg_split( '/\s+/', trim( $t ) ) as $w ) {
		$k = trp_dues_key( $w );
		if ( '' !== $k && ! in_array( $k, array( 'jr', 'sr', 'ii', 'iii', 'iv', 'v' ), true ) ) {
			$words[] = $k;
		}
	}
	if ( ! $words ) {
		return array(
			'firsts' => $nicks,
			'rest'   => array(),
		);
	}
	return array(
		'firsts' => array_values( array_unique( array_merge( array( $words[0] ), $nicks ) ) ),
		'rest'   => array_slice( $words, 1 ),
	);
}

/** Every youth on the roster (any status), for matching. */
function trp_dues_youth() {
	global $wpdb;
	$all = &trp_dues_cache( 'youth' );
	if ( ! $all ) {
		$all = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT id, first_name, goes_by, last_name, grad_year, status FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth'", ARRAY_A ) as $r ) {
			$all[ (int) $r['id'] ] = $r;
		}
	}
	return $all;
}

/**
 * Whether a roster youth's last name is in the typed words (one word, or
 * several run together: "De Souza").
 *
 * @param array $p    Roster row.
 * @param array $rest Typed words after the first.
 * @return bool
 */
function trp_dues_last_in( $p, $rest ) {
	$last = trp_dues_key( $p['last_name'] );
	if ( '' === $last ) {
		return false;
	}
	$n = count( $rest );
	for ( $i = 0; $i < $n; $i++ ) {
		$run = '';
		for ( $j = $i; $j < $n; $j++ ) {
			$run .= $rest[ $j ];
			if ( $run === $last ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The youth a renewal is for, when there is exactly one: last name among the
 * typed words and first name (or the name they go by) the first word or a
 * nickname. More than one: the one whose graduation year fits the grade, then
 * the one still active.
 *
 * @param string   $typed Name as typed.
 * @param int|null $grade Grade typed.
 * @param string   $date  When it was sent (Y-m-d…).
 * @return int Roster ID or 0.
 */
function trp_dues_find( $typed, $grade = null, $date = '' ) {
	$parts = trp_dues_name_parts( $typed );
	if ( ! $parts['firsts'] || ! $parts['rest'] ) {
		return 0;
	}
	$found = array();
	foreach ( trp_dues_youth() as $id => $p ) {
		$firsts = array_filter( array( trp_dues_key( $p['first_name'] ), trp_dues_key( $p['goes_by'] ) ) );
		if ( array_intersect( $firsts, $parts['firsts'] ) && trp_dues_last_in( $p, $parts['rest'] ) ) {
			$found[ $id ] = $p;
		}
	}
	if ( count( $found ) > 1 && $grade && $date ) {
		$grad  = trp_ns_grad_year( $grade, $date );
		$fits  = array_filter(
			$found,
			function ( $p ) use ( $grad ) {
				return (int) $p['grad_year'] === (int) $grad;
			}
		);
		$found = $fits ? $fits : $found;
	}
	if ( count( $found ) > 1 ) {
		$active = array_filter(
			$found,
			function ( $p ) {
				return 'active' === $p['status'];
			}
		);
		$found  = $active ? $active : $found;
	}
	return 1 === count( $found ) ? (int) key( $found ) : 0;
}

/**
 * Youth whose name is close to a typed one, closest first (to pick from by hand).
 *
 * @param string   $typed Name as typed.
 * @param int|null $grade Grade typed.
 * @param string   $date  When it was sent.
 * @param int      $limit Most to return.
 * @return int[] Roster IDs.
 */
function trp_dues_suggest( $typed, $grade = null, $date = '', $limit = 6 ) {
	$parts = trp_dues_name_parts( $typed );
	$whole = implode( '', array_merge( array_slice( $parts['firsts'], 0, 1 ), $parts['rest'] ) );
	$short = $parts['rest'] ? $parts['firsts'][0] . end( $parts['rest'] ) : $whole;
	$grad  = $grade && $date ? trp_ns_grad_year( $grade, $date ) : null;
	$score = array();
	foreach ( trp_dues_youth() as $id => $p ) {
		$best = 99;
		foreach ( array_filter( array( $p['first_name'], $p['goes_by'] ) ) as $first ) {
			$k    = trp_dues_key( $first . $p['last_name'] );
			$best = min( $best, levenshtein( $short, $k ), levenshtein( $whole, $k ) );
		}
		$last = trp_dues_last_in( $p, $parts['rest'] );
		if ( ! $last && $best > 3 ) {
			continue;
		}
		$s = $best - ( $last ? 3 : 0 ) - ( $grad && (int) $p['grad_year'] === (int) $grad ? 2 : 0 ) - ( 'active' === $p['status'] ? 1 : 0 );
		$score[ $id ] = $s;
	}
	asort( $score );
	return array_slice( array_keys( $score ), 0, $limit );
}

/* ----- Bringing renewals in ----- */

/**
 * Bring in new renewal submissions and match them to the roster. Safe to
 * call often: each submission is added once, and one run happens at a time.
 *
 * @return int How many were added.
 */
function trp_dues_sync() {
	global $wpdb;
	$forms = trp_dues_forms();
	if ( ! $forms || ! trp_dues_wsf_available() || get_transient( 'trp_dues_sync_lock' ) ) {
		return 0;
	}
	set_transient( 'trp_dues_sync_lock', 1, MINUTE_IN_SECONDS );
	$table = trp_dues_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
	$subs = $wpdb->get_results(
		"SELECT s.id, s.form_id, s.date_added FROM {$wpdb->prefix}wsf_submit s
		LEFT JOIN {$table} d ON d.wsf_submit_id = s.id
		WHERE s.form_id IN (" . implode( ',', $forms ) . ") AND s.status NOT IN ('draft', 'spam', 'trash') AND d.id IS NULL
		ORDER BY s.id",
		ARRAY_A
	);
	// phpcs:enable
	$added = 0;
	$now   = current_time( 'mysql', true );
	$vals  = trp_dues_values( wp_list_pluck( (array) $subs, 'id' ) );
	foreach ( (array) $subs as $s ) {
		$sid  = (int) $s['id'];
		$date = get_date_from_gmt( $s['date_added'] );
		$v    = isset( $vals[ $sid ] ) ? $vals[ $sid ] : array(
			'name'  => '',
			'grade' => null,
		);
		$rid  = '' !== $v['name'] ? trp_dues_find( $v['name'], $v['grade'], $date ) : 0;
		$ok   = $wpdb->insert(
			$table,
			array(
				'wsf_submit_id' => $sid,
				'wsf_form_id'   => (int) $s['form_id'],
				'dues_year'     => trp_dues_year_of( $date ),
				'roster_id'     => $rid ? $rid : null,
				'matched'       => $rid ? 'auto' : '',
				'matched_at'    => $rid ? $now : null,
				'created_at'    => $now,
			)
		);
		if ( $ok ) {
			++$added;
		}
	}
	delete_transient( 'trp_dues_sync_lock' );
	if ( $added ) {
		trp_dues_flush();
	}
	// Schools named on matched renewals (0.4.58).
	if ( function_exists( 'trp_school_sync_renewals' ) ) {
		trp_school_sync_renewals();
	}
	return $added;
}

/** Run the pull soon after a submission or a paid order. */
function trp_dues_sync_soon() {
	if ( trp_dues_forms() && ! wp_next_scheduled( 'trp_dues_sync_event' ) ) {
		wp_schedule_single_event( time() + 30, 'trp_dues_sync_event' );
	}
}
add_action( 'wsf_submit_post_complete', 'trp_dues_sync_soon', 99 );
add_action( 'woocommerce_order_status_processing', 'trp_dues_sync_soon', 99 );
add_action( 'woocommerce_order_status_completed', 'trp_dues_sync_soon', 99 );
add_action( 'trp_dues_sync_event', 'trp_dues_sync' );

/** Hourly pull, in case the hooks above did not fire. */
function trp_dues_schedule() {
	if ( trp_dues_forms() && ! wp_next_scheduled( 'trp_dues_sync_hourly' ) ) {
		wp_schedule_event( time() + 600, 'hourly', 'trp_dues_sync_hourly' );
	}
}
add_action( 'init', 'trp_dues_schedule' );
add_action( 'trp_dues_sync_hourly', 'trp_dues_sync' );

/* ----- Links and overrides ----- */

/**
 * Link a submission to a scout, or to nobody.
 *
 * @param int    $sid     Submission.
 * @param int    $rid     Roster ID (0 = none).
 * @param string $matched manual, ignored, unlinked or ''.
 * @return bool
 */
function trp_dues_set_link( $sid, $rid, $matched ) {
	global $wpdb;
	trp_dues_flush();
	// return false !== $wpdb->update(
	$ok = false !== $wpdb->update(
		trp_dues_table(),
		array(
			'roster_id'   => $rid ? (int) $rid : null,
			'matched'     => $matched,
			'matched_by'  => get_current_user_id() ? get_current_user_id() : null,
			'matched_at'  => current_time( 'mysql', true ),
			'school_done' => '', // 0.4.58: use its school for the scout now matched.
		),
		array( 'wsf_submit_id' => (int) $sid )
	);
	if ( $ok && $rid && function_exists( 'trp_school_sync_renewals' ) ) {
		trp_school_sync_renewals();
	}
	return $ok;
}

/** @return array kind => label */
function trp_dues_override_kinds() {
	return array(
		'scholarship' => __( 'Scholarship', 'troop_press' ),
		'paid_other'  => __( 'Paid another way', 'troop_press' ),
		'aging_out'   => __( 'Aging out (not renewing)', 'troop_press' ),
	);
}

/**
 * Mark a scout for a dues year, or clear the mark ($kind '').
 *
 * @param int    $rid  Roster ID.
 * @param string $year Dues year.
 * @param string $kind A key of trp_dues_override_kinds(), or ''.
 * @param string $note Note.
 * @return bool
 */
function trp_dues_set_override( $rid, $year, $kind, $note = '' ) {
	global $wpdb;
	trp_dues_flush();
	$table = trp_dues_table( 'overrides' );
	$wpdb->delete(
		$table,
		array(
			'roster_id' => (int) $rid,
			'dues_year' => $year,
		)
	);
	if ( '' === $kind ) {
		return true;
	}
	if ( ! isset( trp_dues_override_kinds()[ $kind ] ) ) {
		return false;
	}
	return (bool) $wpdb->insert(
		$table,
		array(
			'roster_id' => (int) $rid,
			'dues_year' => $year,
			'kind'      => $kind,
			'note'      => '' !== trim( $note ) ? mb_substr( trim( $note ), 0, 255 ) : null,
			'set_by'    => get_current_user_id() ? get_current_user_id() : null,
			'set_at'    => current_time( 'mysql', true ),
		)
	);
}

/* ----- Status ----- */

/** Empty renewal fields (no order found, or WS Form values missing). */
function trp_dues_blank() {
	return array(
		'order_id'   => 0,
		'status'     => '',
		'state'      => 'none',
		'total'      => null,
		'date'       => '',
		'paid_on'    => '',
		'name'       => '',
		'grade'      => null,
		'type'       => '',
		'type_label' => '',
	);
}

/**
 * Everything known for one dues year: each scout's renewals (with their
 * order) and marks.
 *
 * @param string $year Dues year.
 * @return array { subs: roster ID => [ entry ], overrides: roster ID => row }
 */
function trp_dues_year_data( $year ) {
	global $wpdb;
	$cache = &trp_dues_cache( 'year' );
	if ( ! isset( $cache[ $year ] ) ) {
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$links = $wpdb->get_results( $wpdb->prepare( 'SELECT wsf_submit_id, roster_id FROM ' . trp_dues_table() . " WHERE dues_year = %s AND roster_id IS NOT NULL AND matched IN ('auto', 'manual')", $year ), ARRAY_A );
		$over  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . trp_dues_table( 'overrides' ) . ' WHERE dues_year = %s', $year ), ARRAY_A );
		// phpcs:enable
		$sids   = wp_list_pluck( (array) $links, 'wsf_submit_id' );
		$orders = trp_dues_orders( $sids );
		$vals   = trp_dues_values( $sids );
		$subs   = array();
		foreach ( (array) $links as $l ) {
			$sid                               = (int) $l['wsf_submit_id'];
			$subs[ (int) $l['roster_id'] ][] = array( 'sid' => $sid ) + ( isset( $orders[ $sid ] ) ? $orders[ $sid ] : array() ) + ( isset( $vals[ $sid ] ) ? $vals[ $sid ] : array() ) + trp_dues_blank();
		}
		$by = array();
		foreach ( (array) $over as $o ) {
			$by[ (int) $o['roster_id'] ] = $o;
		}
		$cache[ $year ] = array(
			'subs'      => $subs,
			'overrides' => $by,
		);
	}
	return $cache[ $year ];
}

/**
 * A scout's dues for a year.
 *
 * @param array  $person Roster row (id, date_joined, dob).
 * @param string $year   Dues year ('' = this one).
 * @return array state (paid|pending|scholarship|paid_other|aging_out|covered|none), label, class (ok|warn|bad|muted),
 *               detail, entry (the paid or pending renewal, if any), override (row, if any), eagle_mismatch, ages_out (Y-m-d or '').
 */
function trp_dues_status( $person, $year = '' ) {
	$year  = '' !== $year ? $year : trp_dues_year_current();
	$data  = trp_dues_year_data( $year );
	$rid   = (int) $person['id'];
	$kinds = trp_dues_override_kinds();
	$best  = null;
	foreach ( isset( $data['subs'][ $rid ] ) ? $data['subs'][ $rid ] : array() as $e ) {
		if ( 'paid' === $e['state'] && ( ! $best || 'paid' !== $best['state'] ) ) {
			$best = $e;
		} elseif ( 'pending' === $e['state'] && ! $best ) {
			$best = $e;
		}
	}
	$over   = isset( $data['overrides'][ $rid ] ) ? $data['overrides'][ $rid ] : null;
	$bounds = trp_dues_year_bounds( $year );
	$out    = array(
		'state'          => 'none',
		'label'          => __( 'Not paid', 'troop_press' ),
		'class'          => 'bad',
		'detail'         => '',
		'entry'          => $best,
		'override'       => $over,
		'eagle_mismatch' => false,
		'ages_out'       => '',
	);
	if ( ! empty( $person['dob'] ) && '0000-00-00' !== $person['dob'] ) {
		$eighteen = gmdate( 'Y-m-d', strtotime( $person['dob'] . ' +18 years UTC' ) );
		if ( $eighteen <= $bounds[1] ) {
			$out['ages_out'] = $eighteen;
		}
	}
	$fmt = get_option( 'date_format' );
	if ( $best && 'paid' === $best['state'] ) {
		$out['state'] = 'paid';
		$out['class'] = 'ok';
		$out['label'] = 'eagle' === $best['type'] ? __( 'Paid (Eagle rate)', 'troop_press' ) : __( 'Paid', 'troop_press' );
		$out['detail'] = $best['paid_on'] ? mysql2date( $fmt, $best['paid_on'] ) : '';
		if ( 'eagle' === $best['type'] && function_exists( 'trp_rank_on_record' ) ) {
			$rank                  = trp_rank_on_record( $rid );
			$out['eagle_mismatch'] = ! $rank || (int) $rank['rank'] < 7;
		}
	} elseif ( $over && isset( $kinds[ $over['kind'] ] ) ) {
		$out['state']  = $over['kind'];
		$out['label']  = $kinds[ $over['kind'] ];
		$out['class']  = 'aging_out' === $over['kind'] ? 'muted' : 'ok';
		$out['detail'] = (string) $over['note'];
	} elseif ( $best && 'pending' === $best['state'] ) {
		$out['state'] = 'pending';
		$out['class'] = 'warn';
		$out['label'] = __( 'Payment not finished', 'troop_press' );
		/* translators: %s: WooCommerce order status */
		$out['detail'] = sprintf( __( 'order %s', 'troop_press' ), function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $best['status'] ) : $best['status'] );
	} elseif ( ! empty( $person['date_joined'] ) && $person['date_joined'] >= $bounds[0] && $person['date_joined'] <= $bounds[1] ) {
		$out['state'] = 'covered';
		$out['class'] = 'ok';
		$out['label'] = __( 'New this year', 'troop_press' );
		/* translators: %s: date */
		$out['detail'] = sprintf( __( 'joined %s', 'troop_press' ), mysql2date( $fmt, $person['date_joined'] ) );
	}
	return $out;
}

/**
 * A small coloured label for a status.
 *
 * @param array $st From trp_dues_status().
 * @param bool  $detail Add the detail after it.
 * @return string HTML.
 */
function trp_dues_pill( $st, $detail = true ) {
	static $css = false;
	$html = '';
	if ( ! $css ) {
		$css  = true;
		$html = '<style>.trp-dues-pill{display:inline-block;font-size:11px;line-height:18px;padding:0 7px;border-radius:9px;background:#f0f0f1;color:#50575e;white-space:nowrap}.trp-dues-pill.is-ok{background:#e6f4ea;color:#1e6b34}.trp-dues-pill.is-warn{background:#fcf0d8;color:#8a5a00}.trp-dues-pill.is-bad{background:#fbe5e5;color:#a12626}.trp-dues-pill.is-muted{background:#f0f0f1;color:#646970}.trp-dues-more{display:block;font-size:11px;color:#646970}.trp-dues-flag{display:block;font-size:11px;color:#8a5a00}</style>';
	}
	$html .= '<span class="trp-dues-pill is-' . esc_attr( $st['class'] ) . '">' . esc_html( $st['label'] ) . '</span>';
	if ( $detail && '' !== $st['detail'] ) {
		$html .= '<span class="trp-dues-more">' . esc_html( $st['detail'] ) . '</span>';
	}
	if ( $st['eagle_mismatch'] ) {
		$html .= '<span class="trp-dues-flag">' . esc_html__( 'Eagle rate, but no Eagle on record', 'troop_press' ) . '</span>';
	}
	if ( 'none' === $st['state'] && '' !== $st['ages_out'] ) {
		/* translators: %s: date */
		$html .= '<span class="trp-dues-more">' . esc_html( sprintf( __( 'turns 18 on %s', 'troop_press' ), mysql2date( get_option( 'date_format' ), $st['ages_out'] ) ) ) . '</span>';
	}
	return $html;
}

/**
 * Every renewal and mark for one scout, newest year first.
 *
 * @param int $rid Roster ID.
 * @return array year => { subs: [ entry + matched ], override: row|null }
 */
function trp_dues_history( $rid ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$links = $wpdb->get_results( $wpdb->prepare( 'SELECT wsf_submit_id, dues_year, matched FROM ' . trp_dues_table() . " WHERE roster_id = %d AND matched IN ('auto', 'manual') ORDER BY wsf_submit_id", $rid ), ARRAY_A );
	$over  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . trp_dues_table( 'overrides' ) . ' WHERE roster_id = %d', $rid ), ARRAY_A );
	// phpcs:enable
	$sids   = wp_list_pluck( (array) $links, 'wsf_submit_id' );
	$orders = trp_dues_orders( $sids );
	$vals   = trp_dues_values( $sids );
	$out    = array();
	foreach ( (array) $links as $l ) {
		$sid = (int) $l['wsf_submit_id'];
		$out[ $l['dues_year'] ]['subs'][] = array(
			'sid'     => $sid,
			'matched' => $l['matched'],
		) + ( isset( $orders[ $sid ] ) ? $orders[ $sid ] : array() ) + ( isset( $vals[ $sid ] ) ? $vals[ $sid ] : array() ) + trp_dues_blank();
	}
	foreach ( (array) $over as $o ) {
		$out[ $o['dues_year'] ]['override'] = $o;
	}
	foreach ( $out as $y => $v ) {
		$out[ $y ] += array(
			'subs'     => array(),
			'override' => null,
		);
	}
	krsort( $out );
	return $out;
}

/**
 * Paid or unfinished renewals not yet matched to a scout (failed orders are left out).
 *
 * @param bool $ignored The ones marked "not a scout of ours" instead.
 * @return array[] { sid, dues_year, matched } + order + values, newest first.
 */
function trp_dues_unmatched( $ignored = false ) {
	global $wpdb;
	$where = $ignored ? "matched = 'ignored'" : "roster_id IS NULL AND matched IN ('', 'unlinked')";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows   = $wpdb->get_results( 'SELECT wsf_submit_id, dues_year, matched FROM ' . trp_dues_table() . " WHERE {$where} ORDER BY wsf_submit_id DESC", ARRAY_A );
	$sids   = wp_list_pluck( (array) $rows, 'wsf_submit_id' );
	$orders = trp_dues_orders( $sids );
	$vals   = trp_dues_values( $sids );
	$out    = array();
	foreach ( (array) $rows as $r ) {
		$sid = (int) $r['wsf_submit_id'];
		$o   = isset( $orders[ $sid ] ) ? $orders[ $sid ] : array( 'state' => 'none' );
		if ( ! $ignored && ! in_array( $o['state'], array( 'paid', 'pending' ), true ) ) {
			continue;
		}
		$out[] = array(
			'sid'       => $sid,
			'dues_year' => $r['dues_year'],
			'matched'   => $r['matched'],
		) + $o + ( isset( $vals[ $sid ] ) ? $vals[ $sid ] : array() ) + trp_dues_blank();
	}
	return $out;
}
